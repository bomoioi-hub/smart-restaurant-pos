<?php

namespace App\Services\Purchasing;

use App\Exceptions\PosException;
use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\IngredientUnit;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReturn;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\AuditLogger;
use App\Services\Inventory\StockService;
use App\Services\Inventory\UnitConverter;
use App\Services\Pos\DocumentNumberService;
use App\Support\Quantity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Alur pembelian: PO (draft → dipesan) → penerimaan barang (draft → divalidasi)
 * → pembayaran / retur ke supplier.
 *
 * Aturan penting: stok HANYA bertambah ketika penerimaan divalidasi, dan setiap
 * perubahan stok lewat StockService sehingga tercatat di ledger pergerakan.
 */
class PurchaseService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly UnitConverter $units,
        private readonly DocumentNumberService $numbers,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Membuat atau mengubah PO berstatus draft.
     *
     * @param  array{supplier_id:int, order_date:string, expected_date?:?string, notes?:?string}  $header
     * @param  array<int, array{ingredient_id:int, unit_id:int, quantity:string|int|float, unit_price:int}>  $lines
     */
    public function saveDraft(?Purchase $purchase, array $header, array $lines, int $userId): Purchase
    {
        if ($purchase && $purchase->status !== Purchase::DRAFT) {
            throw new PosException('PO yang sudah dipesan tidak dapat diubah lagi.');
        }
        if ($lines === []) {
            throw new PosException('PO minimal berisi satu bahan.');
        }

        $supplier = Supplier::findOrFail($header['supplier_id']);
        if (! $supplier->is_active) {
            throw new PosException("Supplier {$supplier->name} sedang nonaktif.");
        }

        return DB::transaction(function () use ($purchase, $header, $lines, $userId) {
            $isNew = $purchase === null;
            $purchase ??= new Purchase([
                'po_number' => $this->numbers->next('purchase', 'PO', Carbon::parse($header['order_date'])),
                'status' => Purchase::DRAFT,
                'payment_status' => 'unpaid',
                'created_by' => $userId,
            ]);
            $purchase->fill([
                'supplier_id' => $header['supplier_id'],
                'order_date' => $header['order_date'],
                'expected_date' => $header['expected_date'] ?? null,
                'notes' => $header['notes'] ?? null,
                'total_amount' => 0,
            ])->save();

            $purchase->items()->delete();
            $total = 0;
            foreach ($lines as $line) {
                $ingredient = Ingredient::findOrFail($line['ingredient_id']);
                $unit = IngredientUnit::findOrFail($line['unit_id']);
                $qty = BigDecimal::of((string) $line['quantity'])->toScale(4, RoundingMode::HalfUp);
                if (! $qty->isPositive()) {
                    throw new PosException("Jumlah {$ingredient->name} harus lebih dari nol.");
                }
                $price = (int) $line['unit_price'];
                if ($price < 0) {
                    throw new PosException('Harga tidak boleh negatif.');
                }
                $factor = $this->units->factor($ingredient, $unit); // melempar bila satuan tidak cocok
                $lineTotal = $qty->multipliedBy($price)->toScale(0, RoundingMode::HalfUp)->toInt();
                $total += $lineTotal;
                $purchase->items()->create([
                    'ingredient_id' => $ingredient->id,
                    'unit_id' => $unit->id,
                    'quantity' => $qty->toString(),
                    'factor_to_base' => $factor->toScale(6, RoundingMode::HalfUp)->toString(),
                    'unit_price' => $price,
                    'line_total' => $lineTotal,
                    'received_quantity' => '0',
                    'returned_quantity' => '0',
                ]);
            }
            $purchase->forceFill(['total_amount' => $total])->save();

            $this->audit->log($isNew ? 'purchase.created' : 'purchase.updated', $purchase, [],
                ['po_number' => $purchase->po_number, 'total' => $total, 'lines' => count($lines)], null, $userId);

            return $purchase->fresh(['items']);
        });
    }

    public function markOrdered(Purchase $purchase, int $userId): Purchase
    {
        if ($purchase->status !== Purchase::DRAFT) {
            throw new PosException('Hanya PO draft yang dapat dikirim ke supplier.');
        }
        if (! $purchase->items()->exists()) {
            throw new PosException('PO masih kosong.');
        }
        $purchase->forceFill(['status' => Purchase::ORDERED, 'ordered_at' => now()])->save();
        $this->audit->log('purchase.ordered', $purchase, ['status' => Purchase::DRAFT], ['status' => Purchase::ORDERED], null, $userId);

        return $purchase;
    }

    public function cancel(Purchase $purchase, string $reason, int $userId): Purchase
    {
        if (in_array($purchase->status, [Purchase::CANCELLED, Purchase::RECEIVED], true)) {
            throw new PosException('PO ini tidak dapat dibatalkan.');
        }
        if ($purchase->receipts()->where('status', PurchaseReceipt::VALIDATED)->exists()) {
            throw new PosException('PO yang sudah memiliki penerimaan tervalidasi tidak dapat dibatalkan. Gunakan retur.');
        }

        return DB::transaction(function () use ($purchase, $reason, $userId) {
            $purchase->receipts()->where('status', PurchaseReceipt::DRAFT)->update(['status' => PurchaseReceipt::CANCELLED]);
            $old = $purchase->status;
            $purchase->forceFill(['status' => Purchase::CANCELLED, 'cancelled_at' => now()])->save();
            $this->audit->log('purchase.cancelled', $purchase, ['status' => $old], ['status' => Purchase::CANCELLED], $reason, $userId);

            return $purchase;
        });
    }

    /**
     * Catat barang datang (belum menambah stok).
     *
     * @param  array<int, array{purchase_item_id:int, quantity:string|int|float, expiry_date?:?string}>  $lines
     */
    public function createReceipt(Purchase $purchase, array $data, array $lines, int $userId): PurchaseReceipt
    {
        if (! in_array($purchase->status, [Purchase::ORDERED, Purchase::PARTIAL], true)) {
            throw new PosException('Penerimaan hanya untuk PO yang sudah dipesan dan belum lengkap.');
        }

        return DB::transaction(function () use ($purchase, $data, $lines, $userId) {
            $items = $purchase->items()->with('ingredient')->get()->keyBy('id');
            $pending = $this->pendingDraftQuantities($purchase);
            $receipt = $purchase->receipts()->create([
                'receipt_number' => $this->numbers->next('purchase_receipt', 'GR', Carbon::parse($data['received_date'])),
                'status' => PurchaseReceipt::DRAFT,
                'received_date' => $data['received_date'],
                'delivery_note' => $data['delivery_note'] ?? null,
                'notes' => $data['notes'] ?? null,
                'received_by' => $userId,
            ]);

            $count = 0;
            foreach ($lines as $line) {
                $qty = BigDecimal::of((string) ($line['quantity'] ?? '0'))->toScale(4, RoundingMode::HalfUp);
                if ($qty->isZero()) {
                    continue;
                }
                if ($qty->isNegative()) {
                    throw new PosException('Jumlah diterima tidak boleh negatif.');
                }
                /** @var PurchaseItem|null $item */
                $item = $items->get((int) $line['purchase_item_id']);
                if (! $item) {
                    throw new PosException('Baris penerimaan tidak sesuai dengan PO.');
                }
                $open = $item->remainingQuantity()->minus($pending[$item->id] ?? BigDecimal::zero());
                if ($qty->isGreaterThan($open)) {
                    throw new PosException("Jumlah {$item->ingredient->name} melebihi sisa pesanan (".Quantity::format($open).').');
                }
                $receipt->items()->create([
                    'purchase_item_id' => $item->id,
                    'quantity' => $qty->toString(),
                    'quantity_base' => $qty->multipliedBy((string) $item->factor_to_base)->toScale(4, RoundingMode::HalfUp)->toString(),
                    'unit_cost_base' => $item->unitCostBase()->toString(),
                    'expiry_date' => $line['expiry_date'] ?? null,
                ]);
                $count++;
            }
            if ($count === 0) {
                throw new PosException('Isi minimal satu jumlah barang yang diterima.');
            }

            $this->audit->log('purchase_receipt.created', $receipt, [],
                ['receipt_number' => $receipt->receipt_number, 'po' => $purchase->po_number], null, $userId);

            return $receipt->load('items');
        });
    }

    /** Validasi penerimaan: di sinilah stok bertambah dan HPP rata-rata diperbarui. */
    public function validateReceipt(PurchaseReceipt $receipt, int $userId): PurchaseReceipt
    {
        return DB::transaction(function () use ($receipt, $userId) {
            /** @var PurchaseReceipt $locked */
            $locked = PurchaseReceipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== PurchaseReceipt::DRAFT) {
                throw new PosException('Penerimaan ini sudah diproses.');
            }
            $purchase = Purchase::whereKey($locked->purchase_id)->lockForUpdate()->firstOrFail();
            if (! in_array($purchase->status, [Purchase::ORDERED, Purchase::PARTIAL], true)) {
                throw new PosException('PO tidak lagi menerima barang.');
            }

            foreach ($locked->items()->with('purchaseItem.ingredient')->get() as $line) {
                /** @var PurchaseItem $item */
                $item = PurchaseItem::whereKey($line->purchase_item_id)->lockForUpdate()->firstOrFail();
                $newReceived = BigDecimal::of((string) $item->received_quantity)->plus((string) $line->quantity);
                if ($newReceived->isGreaterThan((string) $item->quantity)) {
                    throw new PosException("Penerimaan {$line->purchaseItem->ingredient->name} melebihi jumlah PO.");
                }
                $item->forceFill(['received_quantity' => $newReceived->toString()])->save();

                $this->stock->record(
                    $line->purchaseItem->ingredient,
                    IngredientMovement::PURCHASE_RECEIPT,
                    (string) $line->quantity_base,
                    (string) $line->unit_cost_base,
                    "Penerimaan {$locked->receipt_number} ({$purchase->po_number})",
                    $locked,
                    $userId,
                );
            }

            $locked->forceFill(['status' => PurchaseReceipt::VALIDATED, 'validated_by' => $userId, 'validated_at' => now()])->save();
            $this->refreshStatus($purchase);
            $this->audit->log('purchase_receipt.validated', $locked, ['status' => PurchaseReceipt::DRAFT],
                ['status' => PurchaseReceipt::VALIDATED, 'po_status' => $purchase->status], null, $userId);

            return $locked->fresh();
        });
    }

    public function cancelReceipt(PurchaseReceipt $receipt, int $userId): PurchaseReceipt
    {
        if ($receipt->status !== PurchaseReceipt::DRAFT) {
            throw new PosException('Hanya penerimaan draft yang dapat dibatalkan.');
        }
        $receipt->forceFill(['status' => PurchaseReceipt::CANCELLED])->save();
        $this->audit->log('purchase_receipt.cancelled', $receipt, ['status' => PurchaseReceipt::DRAFT], ['status' => PurchaseReceipt::CANCELLED], null, $userId);

        return $receipt;
    }

    /** @param array{invoice_number?:?string, invoice_date?:?string, due_date?:?string} $data */
    public function updateInvoice(Purchase $purchase, array $data, int $userId): Purchase
    {
        $old = $purchase->only(['invoice_number', 'invoice_date', 'due_date']);
        $purchase->fill([
            'invoice_number' => $data['invoice_number'] ?? null,
            'invoice_date' => $data['invoice_date'] ?? null,
            'due_date' => $data['due_date'] ?? null,
        ])->save();
        $this->audit->log('purchase.invoice_updated', $purchase, $old, $purchase->only(['invoice_number', 'invoice_date', 'due_date']), null, $userId);

        return $purchase;
    }

    /** @param array{amount:int, method:string, paid_date:string, reference_no?:?string, notes?:?string} $data */
    public function recordPayment(Purchase $purchase, array $data, int $userId): SupplierPayment
    {
        return DB::transaction(function () use ($purchase, $data, $userId) {
            $locked = Purchase::with('items')->whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === Purchase::CANCELLED) {
                throw new PosException('PO yang dibatalkan tidak dapat dibayar.');
            }
            $amount = (int) $data['amount'];
            $due = $locked->amountDue();
            if ($amount <= 0) {
                throw new PosException('Nominal pembayaran harus lebih dari nol.');
            }
            if ($amount > $due) {
                throw new PosException('Pembayaran melebihi utang yang tersisa ('.number_format($due, 0, ',', '.').').');
            }
            $payment = $locked->payments()->create([
                'payment_number' => $this->numbers->next('supplier_payment', 'SP', Carbon::parse($data['paid_date'])),
                'amount' => $amount,
                'method' => $data['method'],
                'paid_date' => $data['paid_date'],
                'reference_no' => $data['reference_no'] ?? null,
                'notes' => $data['notes'] ?? null,
                'paid_by' => $userId,
            ]);
            $locked->paid_amount += $amount;
            $locked->save();
            $this->refreshPaymentStatus($locked);
            $this->audit->log('supplier_payment.created', $locked, [],
                ['payment_number' => $payment->payment_number, 'amount' => $amount, 'payment_status' => $locked->payment_status], null, $userId);

            return $payment;
        });
    }

    /**
     * Retur barang yang sudah diterima. Stok keluar dibebankan pada biaya
     * rata-rata saat ini (sesuai metode HPP), sedangkan nilai retur ke supplier
     * dihitung dari harga beli di PO.
     *
     * @param  array<int, array{purchase_item_id:int, quantity:string|int|float}>  $lines
     */
    public function createReturn(Purchase $purchase, array $data, array $lines, int $userId): PurchaseReturn
    {
        return DB::transaction(function () use ($purchase, $data, $lines, $userId) {
            $locked = Purchase::whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, [Purchase::PARTIAL, Purchase::RECEIVED], true)) {
                throw new PosException('Retur hanya untuk PO yang barangnya sudah diterima.');
            }
            $return = $locked->returns()->create([
                'return_number' => $this->numbers->next('purchase_return', 'RT', Carbon::parse($data['return_date'])),
                'return_date' => $data['return_date'],
                'reason' => $data['reason'],
                'amount' => 0,
                'created_by' => $userId,
            ]);

            $total = 0;
            foreach ($lines as $line) {
                $qty = BigDecimal::of((string) ($line['quantity'] ?? '0'))->toScale(4, RoundingMode::HalfUp);
                if ($qty->isZero()) {
                    continue;
                }
                if ($qty->isNegative()) {
                    throw new PosException('Jumlah retur tidak boleh negatif.');
                }
                $item = PurchaseItem::with('ingredient')->where('purchase_id', $locked->id)
                    ->whereKey((int) $line['purchase_item_id'])->lockForUpdate()->first();
                if (! $item) {
                    throw new PosException('Baris retur tidak sesuai dengan PO.');
                }
                if ($qty->isGreaterThan($item->returnableQuantity())) {
                    throw new PosException("Retur {$item->ingredient->name} melebihi jumlah yang diterima.");
                }
                $qtyBase = $qty->multipliedBy((string) $item->factor_to_base)->toScale(4, RoundingMode::HalfUp);
                $amount = $qty->multipliedBy($item->unit_price)->toScale(0, RoundingMode::HalfUp)->toInt();
                $return->items()->create([
                    'purchase_item_id' => $item->id,
                    'quantity' => $qty->toString(),
                    'quantity_base' => $qtyBase->toString(),
                    'amount' => $amount,
                ]);
                $item->forceFill(['returned_quantity' => BigDecimal::of((string) $item->returned_quantity)->plus($qty)->toString()])->save();

                $this->stock->record($item->ingredient, IngredientMovement::PURCHASE_RETURN, $qtyBase->negated(), null,
                    "Retur {$return->return_number} ({$locked->po_number}): {$data['reason']}", $return, $userId);
                $total += $amount;
            }
            if ($total === 0 && ! $return->items()->exists()) {
                throw new PosException('Isi minimal satu jumlah barang yang diretur.');
            }

            $return->forceFill(['amount' => $total])->save();
            $locked->returned_amount += $total;
            $locked->save();
            $this->refreshPaymentStatus($locked->load('items'));
            $this->audit->log('purchase_return.created', $return, [],
                ['return_number' => $return->return_number, 'amount' => $total, 'po' => $locked->po_number], $data['reason'], $userId);

            return $return->load('items');
        });
    }

    /** @return array<int, BigDecimal> purchase_item_id => jumlah pada penerimaan draft */
    private function pendingDraftQuantities(Purchase $purchase): array
    {
        $rows = DB::table('purchase_receipt_items')
            ->join('purchase_receipts', 'purchase_receipts.id', '=', 'purchase_receipt_items.purchase_receipt_id')
            ->where('purchase_receipts.purchase_id', $purchase->id)
            ->where('purchase_receipts.status', PurchaseReceipt::DRAFT)
            ->get(['purchase_receipt_items.purchase_item_id', 'purchase_receipt_items.quantity']);

        $pending = [];
        foreach ($rows as $row) {
            $pending[$row->purchase_item_id] = ($pending[$row->purchase_item_id] ?? BigDecimal::zero())->plus((string) $row->quantity);
        }

        return $pending;
    }

    private function refreshStatus(Purchase $purchase): void
    {
        $items = $purchase->items()->get();
        $complete = $items->every(fn (PurchaseItem $i) => ! $i->remainingQuantity()->isPositive());
        $purchase->forceFill(['status' => $complete ? Purchase::RECEIVED : Purchase::PARTIAL])->save();
        $this->refreshPaymentStatus($purchase->setRelation('items', $items));
    }

    private function refreshPaymentStatus(Purchase $purchase): void
    {
        $net = $purchase->receivedValue() - $purchase->returned_amount;
        $status = match (true) {
            $purchase->paid_amount <= 0 => 'unpaid',
            $purchase->paid_amount >= $net => 'paid',
            default => 'partial',
        };
        $purchase->forceFill(['payment_status' => $status])->save();
    }
}
