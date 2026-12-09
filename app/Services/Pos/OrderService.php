<?php

namespace App\Services\Pos;

use App\Exceptions\PosException;
use App\Models\Authorization;
use App\Models\DiningTable;
use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductModifier;
use App\Models\ProductVariant;
use App\Models\Refund;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Inventory\StockService;
use App\Services\Menu\RecipeCostingService;
use App\Services\SettingService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Alur transaksi kasir. Setiap metode publik berjalan dalam satu database
 * transaction: bila satu langkah gagal (stok kurang, persetujuan tidak valid,
 * pembayaran tidak sesuai), tidak ada perubahan yang tersimpan.
 *
 * Status: held (ditahan, stok belum berkurang) → open (dikirim ke dapur, stok
 * berkurang) → paid. Void untuk pesanan yang belum dibayar; refund untuk yang
 * sudah dibayar.
 */
class OrderService
{
    public function __construct(
        private readonly OrderCalculator $calculator,
        private readonly StockService $stock,
        private readonly RecipeCostingService $costing,
        private readonly SettingService $settings,
        private readonly AuthorizationService $authorizations,
        private readonly ShiftService $shifts,
        private readonly DocumentNumberService $numbers,
        private readonly AuditLogger $audit,
        private readonly KitchenService $kitchen,
        private readonly TableService $tables,
    ) {}

    /**
     * Buat pesanan baru atau perbarui pesanan yang ditahan.
     *
     * @param  array{order_id?:?int, action:string, order_type:string, dining_table_id?:?int, customer_id?:?int, customer_name?:?string,
     *               notes?:?string, items:list<array>, discount?:?array{type:?string, value:?string},
     *               authorization?:?array{id:?int, token:?string}, payments?:list<array>}  $data
     */
    public function save(User $cashier, array $data): Order
    {
        return DB::transaction(function () use ($cashier, $data) {
            $shift = $this->shifts->requireOpen($cashier);
            $action = $data['action'];
            if (! in_array($action, ['hold', 'submit'], true)) {
                throw new PosException('Aksi pesanan tidak dikenal.');
            }
            $this->validateHeader($data);

            if (! empty($data['order_id'])) {
                $order = Order::query()->whereKey($data['order_id'])->lockForUpdate()->firstOrFail();
                if (! $order->isEditable()) {
                    throw new PosException('Hanya pesanan yang ditahan yang dapat diubah. Gunakan "tambah item" untuk pesanan terbuka.');
                }
                $order->items()->each(fn (OrderItem $i) => $i->delete());
            } else {
                $order = new Order([
                    'order_number' => $this->numbers->next('order', (string) $this->settings->get('order_number_prefix')),
                    'user_id' => $cashier->id,
                ]);
            }

            $lines = $this->buildLines($data['items']);
            $discount = $data['discount'] ?? null;
            $hasDiscount = ! empty($discount['type']) || collect($lines)->contains(fn ($l) => ! empty($l['discount_type']));

            $order->fill([
                'order_type' => $data['order_type'],
                'dining_table_id' => $data['order_type'] === 'dine_in' ? ($data['dining_table_id'] ?? null) : null,
                'customer_id' => $data['customer_id'] ?? null,
                'customer_name' => $data['customer_name'] ?? null,
                'notes' => $data['notes'] ?? null,
                'cashier_shift_id' => $shift->id,
                'status' => $action === 'hold' ? Order::HELD : Order::OPEN,
                'discount_type' => $discount['type'] ?? null,
                'discount_value' => $discount['type'] ?? null ? $discount['value'] : null,
            ] + $this->rateSnapshot())->save();

            $this->createItems($order, $lines);
            $this->recalculate($order);

            if ($hasDiscount) {
                $auth = $this->authorizations->approve(Authorization::DISCOUNT, $cashier,
                    $data['authorization']['id'] ?? null, $data['authorization']['token'] ?? null, $order->id);
                $order->update(['discount_authorization_id' => $auth->id]);
            } else {
                $order->update(['discount_authorization_id' => null]);
            }

            if ($action === 'submit') {
                $this->submit($order);
            }

            $this->audit->log($action === 'hold' ? 'order.held' : 'order.submitted', $order, [], [
                'order_number' => $order->order_number, 'grand_total' => $order->grand_total, 'items' => $order->items()->count(),
            ], "Pesanan {$order->order_number}");

            if ($action === 'submit' && ! empty($data['payments'])) {
                $this->pay($order, $cashier, $data['payments']);
            }

            return $order->fresh(['items.modifiers', 'payments.method', 'table']);
        });
    }

    /** Tambah item ke pesanan terbuka (open bill), stok bahan item baru langsung dikurangi. */
    public function appendItems(Order $order, User $cashier, array $items, ?array $authorization = null): Order
    {
        return DB::transaction(function () use ($order, $cashier, $items, $authorization) {
            $this->shifts->requireOpen($cashier);
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! $order->isPayable() || $order->paid_total > 0) {
                throw new PosException('Item hanya dapat ditambahkan ke pesanan terbuka yang belum dibayar.');
            }
            $lines = $this->buildLines($items);
            if (collect($lines)->contains(fn ($l) => ! empty($l['discount_type']))) {
                $this->authorizations->approve(Authorization::DISCOUNT, $cashier, $authorization['id'] ?? null, $authorization['token'] ?? null, $order->id);
            }
            $created = $this->createItems($order, $lines);
            $this->deductStock($order, $created);
            $this->recalculate($order);
            $this->kitchen->createTicket($order, $created);
            $this->audit->log('order.items_added', $order, [], ['items' => count($created), 'grand_total' => $order->grand_total],
                "Tambah item {$order->order_number}");

            return $order->fresh(['items.modifiers', 'payments.method']);
        });
    }

    /**
     * Pembayaran (bisa beberapa metode sekaligus / split payment). Metode non-tunai
     * diterapkan dulu, lalu tunai; kembalian = uang tunai diterima − sisa tagihan.
     *
     * @param  list<array{payment_method_id:int, amount?:int|null, tendered?:int|null, reference_no?:string|null}>  $payments
     */
    public function pay(Order $order, User $cashier, array $payments): Order
    {
        return DB::transaction(function () use ($order, $cashier, $payments) {
            $shift = $this->shifts->requireOpen($cashier);
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! $order->isPayable()) {
                throw new PosException('Pesanan ini tidak dapat dibayar (status: '.$order->statusLabel().').');
            }
            if ($payments === []) {
                throw new PosException('Pilih minimal satu metode pembayaran.');
            }

            $methods = PaymentMethod::query()->where('is_active', true)->get()->keyBy('id');
            $remaining = $order->balanceDue();
            $rows = [];
            $nonCash = array_filter($payments, fn ($p) => ! ($methods[$p['payment_method_id']]->is_cash ?? false));
            $cash = array_filter($payments, fn ($p) => $methods[$p['payment_method_id']]->is_cash ?? false);

            foreach ($payments as $p) {
                if (! isset($methods[$p['payment_method_id']])) {
                    throw new PosException('Metode pembayaran tidak tersedia.');
                }
            }
            foreach ($nonCash as $p) {
                $method = $methods[$p['payment_method_id']];
                $amount = (int) ($p['amount'] ?? 0);
                if ($amount <= 0) {
                    throw new PosException("Nominal {$method->name} harus lebih dari nol.");
                }
                if ($amount > $remaining) {
                    throw new PosException("Nominal {$method->name} melebihi sisa tagihan.");
                }
                if ($method->requires_reference && blank($p['reference_no'] ?? null)) {
                    throw new PosException("Nomor referensi {$method->name} wajib diisi.");
                }
                $rows[] = ['method' => $method, 'amount' => $amount, 'tendered' => null, 'change' => 0, 'ref' => $p['reference_no'] ?? null];
                $remaining -= $amount;
            }
            foreach ($cash as $p) {
                $method = $methods[$p['payment_method_id']];
                $tendered = (int) ($p['tendered'] ?? $p['amount'] ?? 0);
                if ($tendered <= 0) {
                    throw new PosException('Uang tunai yang diterima harus lebih dari nol.');
                }
                $amount = min($tendered, $remaining);
                if ($amount <= 0) {
                    throw new PosException('Tagihan sudah tertutup oleh metode lain; pembayaran tunai tidak diperlukan.');
                }
                $rows[] = ['method' => $method, 'amount' => $amount, 'tendered' => $tendered, 'change' => $tendered - $amount, 'ref' => null];
                $remaining -= $amount;
            }

            $paid = 0;
            $change = 0;
            foreach ($rows as $r) {
                Payment::create([
                    'order_id' => $order->id, 'payment_method_id' => $r['method']->id, 'cashier_shift_id' => $shift->id,
                    'type' => Payment::PAYMENT, 'amount' => $r['amount'], 'tendered_amount' => $r['tendered'],
                    'change_amount' => $r['change'], 'reference_no' => $r['ref'], 'received_by' => $cashier->id,
                ]);
                $paid += $r['amount'];
                $change += $r['change'];
            }

            $order->paid_total += $paid;
            $order->change_total += $change;
            if ($order->paid_total >= $order->grand_total) {
                $order->status = Order::PAID;
                $order->paid_at = now();
                $this->tables->release($order, 'paid');
            }
            $order->save();

            $this->audit->log('order.payment', $order, [], [
                'paid' => $paid, 'change' => $change, 'methods' => array_map(fn ($r) => $r['method']->code, $rows),
                'balance_due' => $order->balanceDue(),
            ], "Pembayaran {$order->order_number}");

            return $order->fresh(['items.modifiers', 'payments.method', 'table']);
        });
    }

    /**
     * Split bill: pindahkan sebagian item (dan kuantitas) ke pesanan baru.
     *
     * @param  list<array{order_item_id:int, quantity:int}>  $selection
     */
    public function split(Order $order, User $cashier, array $selection): Order
    {
        return DB::transaction(function () use ($order, $cashier, $selection) {
            $this->shifts->requireOpen($cashier);
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! in_array($order->status, [Order::OPEN, Order::HELD], true) || $order->paid_total > 0) {
                throw new PosException('Split bill hanya untuk pesanan yang belum dibayar.');
            }
            if ($order->discount_type) {
                throw new PosException('Hapus diskon transaksi sebelum split bill agar diskon tidak terbagi tanpa persetujuan.');
            }

            $items = $order->items()->with('modifiers')->get()->keyBy('id');
            $moveQty = [];
            foreach ($selection as $sel) {
                $item = $items[$sel['order_item_id']] ?? throw new PosException('Item tidak termasuk pesanan ini.');
                $qty = (int) $sel['quantity'];
                if ($qty < 1 || $qty > $item->quantity) {
                    throw new PosException("Jumlah split {$item->displayName()} tidak valid.");
                }
                if ($qty < $item->quantity && $item->discount_amount > 0) {
                    throw new PosException("Item berdiskon {$item->displayName()} harus dipindah seluruhnya.");
                }
                $moveQty[$item->id] = $qty;
            }
            $remainingUnits = $items->sum('quantity') - array_sum($moveQty);
            if ($moveQty === [] || $remainingUnits < 1) {
                throw new PosException('Pilih sebagian item untuk dipisah; minimal satu item tetap di tagihan asal.');
            }

            $child = $order->replicate(['order_number', 'created_at', 'updated_at']);
            $child->fill([
                'order_number' => $this->numbers->next('order', (string) $this->settings->get('order_number_prefix')),
                'parent_order_id' => $order->id, 'user_id' => $cashier->id,
            ])->save();

            foreach ($moveQty as $itemId => $qty) {
                $item = $items[$itemId];
                if ($qty === $item->quantity) {
                    $item->update(['order_id' => $child->id]);

                    continue;
                }
                // Pecah baris: biaya HPP dibagi proporsional; snapshot resep per unit tetap sama.
                $unitCost = BigDecimal::of((string) $item->cost_total)->dividedBy($item->quantity, 4, RoundingMode::HalfUp);
                $movedCost = $unitCost->multipliedBy($qty)->toScale(4, RoundingMode::HalfUp);
                $copy = $item->replicate(['created_at', 'updated_at']);
                $copy->fill(['order_id' => $child->id, 'quantity' => $qty, 'cost_total' => $movedCost->toString(), 'line_total' => 0])->save();
                foreach ($item->modifiers as $m) {
                    $copy->modifiers()->create($m->only(['product_modifier_id', 'type', 'name', 'price']));
                }
                $item->update([
                    'quantity' => $item->quantity - $qty,
                    'cost_total' => BigDecimal::of((string) $item->cost_total)->minus($movedCost)->toString(),
                ]);
            }

            $this->recalculate($order);
            $this->recalculate($child);
            if ($child->status === Order::OPEN && $child->dining_table_id) {
                $this->tables->occupy($child, $child->dining_table_id);
            }
            $this->audit->log('order.split', $order, [], ['new_order' => $child->order_number, 'moved' => $moveQty],
                "Split bill {$order->order_number} → {$child->order_number}");

            return $child->fresh(['items.modifiers']);
        });
    }

    /**
     * Void pesanan yang belum dibayar. restock=true mengembalikan bahan ke stok;
     * false mencatat bahan sebagai waste (sudah terpakai/terbuang); null = otomatis
     * per item sesuai status dapur (belum dimasak → kembali ke stok, sudah dimasak → waste).
     */
    public function void(Order $order, User $actor, string $reason, ?bool $restock, ?array $authorization = null): Order
    {
        return DB::transaction(function () use ($order, $actor, $reason, $restock, $authorization) {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! in_array($order->status, [Order::HELD, Order::OPEN], true)) {
                throw new PosException('Hanya pesanan yang belum dibayar yang dapat di-void. Gunakan refund untuk pesanan lunas.');
            }
            if ($order->paid_total > 0) {
                throw new PosException('Pesanan sudah dibayar sebagian; selesaikan atau refund pembayarannya terlebih dahulu.');
            }
            if (trim($reason) === '') {
                throw new PosException('Alasan pembatalan wajib diisi.');
            }
            $auth = $this->authorizations->approve(Authorization::VOID, $actor, $authorization['id'] ?? null, $authorization['token'] ?? null, $order->id);

            $cooked = $restock === null ? $this->kitchen->cookedItemIds($order) : [];
            foreach ($order->items as $item) {
                if ($item->stock_deducted) {
                    $back = $restock ?? ! in_array($item->id, $cooked, true);
                    $this->returnStock($item, $item->quantity, $back, "Void {$order->order_number}: {$reason}");
                }
            }
            $this->kitchen->cancelForOrder($order);

            $order->update([
                'status' => Order::VOID, 'voided_at' => now(), 'voided_by' => $actor->id,
                'void_authorization_id' => $auth->id, 'void_reason' => $reason,
            ]);
            $this->tables->release($order, 'void');
            $this->audit->log('order.void', $order, ['status' => 'open'], [
                'status' => 'void', 'reason' => $reason, 'restock' => $restock ?? 'otomatis (status dapur)', 'approved_by' => $auth->approved_by,
            ], "Void {$order->order_number}");

            return $order;
        });
    }

    /**
     * Refund pesanan lunas, penuh atau per item. Nilai refund dialokasikan
     * proporsional terhadap total akhir (termasuk diskon, service, pajak,
     * pembulatan); refund terakhir suatu baris mengambil sisa alokasinya sehingga
     * total refund penuh selalu sama persis dengan total dibayar.
     *
     * @param  list<array{order_item_id:int, quantity:int}>  $selection
     */
    public function refund(Order $order, User $actor, array $selection, string $reason, bool $restock, int $paymentMethodId, ?array $authorization = null): Refund
    {
        return DB::transaction(function () use ($order, $actor, $selection, $reason, $restock, $paymentMethodId, $authorization) {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! in_array($order->status, [Order::PAID, Order::PARTIALLY_REFUNDED], true)) {
                throw new PosException('Refund hanya untuk pesanan yang sudah lunas.');
            }
            if (trim($reason) === '') {
                throw new PosException('Alasan refund wajib diisi.');
            }
            $method = PaymentMethod::query()->whereKey($paymentMethodId)->where('is_active', true)->first()
                ?? throw new PosException('Metode pengembalian dana tidak tersedia.');
            $shift = $this->shifts->current($actor);
            if ($method->is_cash && ! $shift) {
                throw new PosException('Refund tunai memerlukan shift kasir yang terbuka.');
            }

            $items = $order->items()->get()->keyBy('id');
            $allocation = $this->allocate($order, $items);
            $alreadyRefunded = DB::table('refund_items')->join('refunds', 'refunds.id', '=', 'refund_items.refund_id')
                ->where('refunds.order_id', $order->id)->groupBy('refund_items.order_item_id')
                ->selectRaw('refund_items.order_item_id, SUM(refund_items.amount) as refunded')->pluck('refunded', 'order_item_id');

            $lines = [];
            $total = 0;
            foreach ($selection as $sel) {
                $item = $items[$sel['order_item_id']] ?? throw new PosException('Item tidak termasuk pesanan ini.');
                $qty = (int) $sel['quantity'];
                if ($qty < 1 || $qty > $item->refundableQuantity()) {
                    throw new PosException("Jumlah refund {$item->displayName()} melebihi yang dapat direfund.");
                }
                $amount = $qty === $item->refundableQuantity()
                    ? $allocation[$item->id] - (int) ($alreadyRefunded[$item->id] ?? 0)
                    : BigDecimal::of($allocation[$item->id])->multipliedBy($qty)->dividedBy($item->quantity, 0, RoundingMode::HalfUp)->toInt();
                $lines[] = ['item' => $item, 'qty' => $qty, 'amount' => $amount];
                $total += $amount;
            }
            if ($lines === []) {
                throw new PosException('Pilih item yang akan direfund.');
            }
            if ($total > $order->paid_total - $order->refunded_total) {
                throw new PosException('Nilai refund melebihi jumlah yang telah dibayar.');
            }

            $auth = $this->authorizations->approve(Authorization::REFUND, $actor, $authorization['id'] ?? null, $authorization['token'] ?? null, $order->id);
            $refund = Refund::create([
                'refund_number' => $this->numbers->next('refund', 'RF'),
                'order_id' => $order->id, 'amount' => $total, 'reason' => $reason, 'restock' => $restock,
                'payment_method_id' => $method->id, 'cashier_shift_id' => $shift?->id,
                'authorization_id' => $auth->id, 'refunded_by' => $actor->id,
            ]);
            foreach ($lines as $l) {
                $refund->items()->create(['order_item_id' => $l['item']->id, 'quantity' => $l['qty'], 'amount' => $l['amount']]);
                $l['item']->increment('refunded_quantity', $l['qty']);
                if ($restock && $l['item']->stock_deducted) {
                    $this->returnStock($l['item'], $l['qty'], true, "Refund {$refund->refund_number}: {$reason}");
                }
            }
            Payment::create([
                'order_id' => $order->id, 'payment_method_id' => $method->id, 'cashier_shift_id' => $shift?->id,
                'type' => Payment::REFUND, 'amount' => $total, 'refund_id' => $refund->id, 'received_by' => $actor->id,
            ]);

            $order->refunded_total += $total;
            $fully = $order->items()->get()->every(fn (OrderItem $i) => $i->refunded_quantity >= $i->quantity);
            $order->status = $fully ? Order::REFUNDED : Order::PARTIALLY_REFUNDED;
            $order->save();

            $this->audit->log('order.refund', $order, [], [
                'refund_number' => $refund->refund_number, 'amount' => $total, 'restock' => $restock,
                'method' => $method->code, 'approved_by' => $auth->approved_by,
            ], "Refund {$order->order_number}");

            return $refund->load('items');
        });
    }

    /** Hitung ulang total pesanan dari item-itemnya dengan tarif yang tersimpan di pesanan. */
    public function recalculate(Order $order): void
    {
        $items = $order->items()->orderBy('id')->get();
        $result = $this->calculator->calculate(
            $items->map(fn (OrderItem $i) => [
                'unit_price' => $i->unit_price, 'modifiers_price' => $i->modifiers_price, 'quantity' => $i->quantity,
                'discount_type' => $i->discount_type, 'discount_value' => $i->discount_value,
            ])->all(),
            [
                'discount_type' => $order->discount_type, 'discount_value' => $order->discount_value,
                'service_charge_rate' => (string) $order->service_charge_rate,
                'service_charge_taxable' => (bool) $order->service_charge_taxable,
                'tax_rate' => (string) $order->tax_rate, 'rounding' => (int) $this->settings->get('cash_rounding'),
            ],
        );
        foreach ($items->values() as $idx => $item) {
            $item->update([
                'discount_amount' => $result['lines'][$idx]['discount_amount'],
                'line_total' => $result['lines'][$idx]['line_total'],
            ]);
        }
        $order->update(collect($result)->except('lines')->all());
    }

    /**
     * Validasi produk/varian/modifier, ketersediaan saat ini, dan susun data baris
     * beserta kebutuhan bahan per unit.
     */
    private function buildLines(array $inputs): array
    {
        if ($inputs === []) {
            throw new PosException('Keranjang masih kosong.');
        }
        $lines = [];
        $now = now();
        foreach ($inputs as $in) {
            $product = Product::with('schedules', 'activeRecipe.items')->find($in['product_id'] ?? 0)
                ?? throw new PosException('Menu tidak ditemukan.');
            if (! $product->isAvailableAt($now)) {
                throw new PosException("{$product->name} sedang tidak tersedia.");
            }
            $variant = null;
            if (! empty($in['product_variant_id'])) {
                $variant = ProductVariant::with('activeRecipe.items')->where('product_id', $product->id)
                    ->where('is_active', true)->find($in['product_variant_id'])
                    ?? throw new PosException("Varian untuk {$product->name} tidak valid.");
            } elseif ($product->variants()->where('is_active', true)->exists()) {
                throw new PosException("Pilih varian untuk {$product->name}.");
            }
            $modifierIds = array_values(array_unique(array_map('intval', $in['modifier_ids'] ?? [])));
            $modifiers = ProductModifier::with('activeRecipe.items')->where('product_id', $product->id)
                ->where('is_active', true)->whereIn('id', $modifierIds)->get();
            if ($modifiers->count() !== count($modifierIds)) {
                throw new PosException("Topping/modifier untuk {$product->name} tidak valid.");
            }

            $requirements = $this->costing->requirements($this->costing->effectiveRecipes($product, $variant, $modifiers));
            $lines[] = [
                'product' => $product, 'variant' => $variant, 'modifiers' => $modifiers,
                'unit_price' => $product->price + ($variant?->price_adjustment ?? 0),
                'modifiers_price' => (int) $modifiers->sum('price'),
                'quantity' => (int) $in['quantity'],
                'discount_type' => $in['discount']['type'] ?? null ?: null,
                'discount_value' => ($in['discount']['type'] ?? null) ? ($in['discount']['value'] ?? null) : null,
                'notes' => $in['notes'] ?? null,
                'requirements' => $requirements,
            ];
        }

        return $lines;
    }

    /** @return list<OrderItem> */
    private function createItems(Order $order, array $lines): array
    {
        $created = [];
        foreach ($lines as $l) {
            $item = $order->items()->create([
                'product_id' => $l['product']->id,
                'product_variant_id' => $l['variant']?->id,
                'product_name' => $l['product']->name,
                'variant_name' => $l['variant']?->name,
                'unit_price' => $l['unit_price'],
                'modifiers_price' => $l['modifiers_price'],
                'quantity' => $l['quantity'],
                'discount_type' => $l['discount_type'],
                'discount_value' => $l['discount_value'],
                'line_total' => 0,
                'notes' => $l['notes'],
                'stock_snapshot' => collect($l['requirements'])->map(fn (BigDecimal $q, $id) => [
                    'ingredient_id' => (int) $id, 'quantity_per_unit' => $q->toString(),
                ])->values()->all(),
            ]);
            foreach ($l['modifiers'] as $m) {
                $item->modifiers()->create(['product_modifier_id' => $m->id, 'type' => $m->type, 'name' => $m->name, 'price' => $m->price]);
            }
            $created[] = $item;
        }

        return $created;
    }

    private function submit(Order $order): void
    {
        $items = $order->items()->get();
        $this->deductStock($order, $items->all());
        $order->update(['submitted_at' => now()]);
        if ($order->dining_table_id) {
            $this->tables->occupy($order, $order->dining_table_id);
        }
        $this->kitchen->createTicket($order, $items);
    }

    /**
     * Kurangi stok bahan sesuai snapshot resep. Kecukupan seluruh bahan diperiksa
     * dulu (dengan kunci baris) agar kasir melihat semua kekurangan sekaligus.
     *
     * @param  list<OrderItem>  $items
     */
    private function deductStock(Order $order, array $items): void
    {
        $total = [];
        foreach ($items as $item) {
            foreach ($item->stock_snapshot ?? [] as $row) {
                $need = BigDecimal::of($row['quantity_per_unit'])->multipliedBy($item->quantity);
                $total[$row['ingredient_id']] = isset($total[$row['ingredient_id']]) ? $total[$row['ingredient_id']]->plus($need) : $need;
            }
        }
        ksort($total);
        $this->stock->assertAvailable($total, lock: true);

        foreach ($items as $item) {
            $cost = BigDecimal::zero();
            $snapshot = [];
            foreach ($item->stock_snapshot ?? [] as $row) {
                $qty = BigDecimal::of($row['quantity_per_unit'])->multipliedBy($item->quantity);
                $ingredient = Ingredient::withTrashed()->findOrFail($row['ingredient_id']);
                $movement = $this->stock->record($ingredient, IngredientMovement::SALE, $qty->negated(), null,
                    "Penjualan {$order->order_number}", $item);
                $cost = $cost->plus(BigDecimal::of((string) $movement->total_cost)->abs());
                $snapshot[] = $row + ['unit_cost' => (string) $movement->unit_cost];
            }
            $item->update(['stock_deducted' => true, 'cost_total' => $cost->toScale(4, RoundingMode::HalfUp)->toString(), 'stock_snapshot' => $snapshot]);
        }
    }

    /** Kembalikan bahan untuk sejumlah unit item, dengan biaya saat terjual (snapshot). */
    private function returnStock(OrderItem $item, int $units, bool $restock, string $reason): void
    {
        foreach ($item->stock_snapshot ?? [] as $row) {
            $qty = BigDecimal::of($row['quantity_per_unit'])->multipliedBy($units);
            if ($qty->isZero()) {
                continue;
            }
            $ingredient = Ingredient::withTrashed()->findOrFail($row['ingredient_id']);
            $this->stock->record($ingredient, IngredientMovement::SALE_REVERSAL, $qty, $row['unit_cost'] ?? null, $reason, $item);
            if (! $restock) {
                $this->stock->record($ingredient, IngredientMovement::WASTE, $qty->negated(), null, $reason.' (terbuang)', $item);
            }
        }
    }

    /**
     * Alokasi total akhir pesanan ke tiap item secara proporsional terhadap
     * line_total, dengan metode sisa terbesar agar jumlahnya tepat sama.
     *
     * @return array<int, int> order_item_id => Rupiah
     */
    private function allocate(Order $order, $items): array
    {
        $subtotal = (int) $items->sum('line_total');
        if ($subtotal === 0) {
            return $items->mapWithKeys(fn ($i) => [$i->id => 0])->all();
        }
        $alloc = [];
        $remainders = [];
        foreach ($items as $i) {
            $exact = BigDecimal::of($order->grand_total)->multipliedBy($i->line_total)->dividedBy($subtotal, 6, RoundingMode::Down);
            $alloc[$i->id] = $exact->toScale(0, RoundingMode::Down)->toInt();
            $remainders[$i->id] = $exact->minus($alloc[$i->id]);
        }
        $left = $order->grand_total - array_sum($alloc);
        uasort($remainders, fn ($a, $b) => $b->compareTo($a));
        foreach (array_keys($remainders) as $id) {
            if ($left <= 0) {
                break;
            }
            $alloc[$id]++;
            $left--;
        }

        return $alloc;
    }

    /** @return array<string, mixed> */
    private function rateSnapshot(): array
    {
        return [
            'tax_rate' => $this->settings->get('tax_enabled') ? $this->settings->get('tax_rate') : '0.00',
            'service_charge_rate' => $this->settings->get('service_charge_enabled') ? $this->settings->get('service_charge_rate') : '0.00',
            'service_charge_taxable' => (bool) $this->settings->get('service_charge_taxable'),
        ];
    }

    private function validateHeader(array $data): void
    {
        if (! array_key_exists($data['order_type'] ?? '', Order::TYPES)) {
            throw new PosException('Jenis pesanan tidak valid.');
        }
        if (($data['order_type'] === 'dine_in') && empty($data['dining_table_id'])) {
            throw new PosException('Pilih meja untuk pesanan dine-in.');
        }
        if (! empty($data['dining_table_id']) && ! DiningTable::query()->whereKey($data['dining_table_id'])->where('is_active', true)->exists()) {
            throw new PosException('Meja tidak tersedia.');
        }
    }
}
