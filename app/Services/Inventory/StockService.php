<?php

namespace App\Services\Inventory;

use App\Exceptions\InsufficientStockException;
use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Services\AuditLogger;
use App\Services\Menu\ProductCostService;
use App\Support\Quantity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * SATU-SATUNYA pintu untuk mengubah saldo bahan baku.
 *
 * Setiap panggilan (1) mengunci baris bahan (SELECT … FOR UPDATE), (2) menolak
 * saldo negatif, (3) memperbarui biaya rata-rata bergerak untuk stok masuk,
 * (4) menulis satu baris ledger, dan (5) memperbarui saldo — semuanya dalam
 * satu database transaction.
 */
class StockService
{
    /** Jenis yang wajib bernilai positif (stok masuk). */
    private const INBOUND = [
        IngredientMovement::OPENING, IngredientMovement::PURCHASE_RECEIPT,
        IngredientMovement::SALE_REVERSAL, IngredientMovement::ADJUSTMENT_IN,
    ];

    /** Jenis yang wajib bernilai negatif (stok keluar). */
    private const OUTBOUND = [
        IngredientMovement::SALE, IngredientMovement::ADJUSTMENT_OUT, IngredientMovement::WASTE,
        IngredientMovement::EXPIRED, IngredientMovement::PURCHASE_RETURN,
    ];

    /** Jenis manual yang juga dicatat di audit log (penjualan cukup di ledger). */
    private const AUDITED = [
        IngredientMovement::OPENING, IngredientMovement::ADJUSTMENT_IN, IngredientMovement::ADJUSTMENT_OUT,
        IngredientMovement::WASTE, IngredientMovement::EXPIRED, IngredientMovement::OPNAME,
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ProductCostService $productCosts,
    ) {}

    /**
     * @param  string|BigDecimal  $quantity  jumlah bertanda dalam satuan dasar (+ masuk, − keluar)
     * @param  string|BigDecimal|null  $unitCost  harga per satuan dasar untuk stok masuk; null = biaya rata-rata saat ini
     */
    public function record(
        Ingredient $ingredient,
        string $type,
        string|BigDecimal $quantity,
        string|BigDecimal|null $unitCost,
        string $reason,
        ?Model $reference = null,
        ?int $userId = null,
        ?Carbon $occurredAt = null,
    ): IngredientMovement {
        $qty = BigDecimal::of((string) $quantity)->toScale(4, RoundingMode::HalfUp);
        $this->assertValid($type, $qty, $reason);

        return DB::transaction(function () use ($ingredient, $type, $qty, $unitCost, $reason, $reference, $userId, $occurredAt) {
            /** @var Ingredient $locked */
            $locked = Ingredient::withTrashed()->whereKey($ingredient->getKey())->lockForUpdate()->firstOrFail();

            $oldStock = BigDecimal::of((string) $locked->current_stock);
            $oldAvg = BigDecimal::of((string) $locked->average_cost);
            $newStock = $oldStock->plus($qty);

            if ($newStock->isNegative()) {
                $unit = $locked->baseUnit?->code ?? '';
                throw new InsufficientStockException([[
                    'ingredient_id' => $locked->id,
                    'name' => $locked->name,
                    'required' => Quantity::format($qty->abs()),
                    'available' => Quantity::format($oldStock),
                    'unit' => $unit,
                ]]);
            }

            if ($qty->isPositive()) {
                $cost = $unitCost !== null ? BigDecimal::of((string) $unitCost)->toScale(4, RoundingMode::HalfUp) : $oldAvg;
                if ($cost->isNegative()) {
                    throw new InvalidArgumentException('Harga satuan tidak boleh negatif.');
                }
                // Rata-rata tertimbang bergerak. Bila stok lama ≤ 0, harga baru menjadi rata-rata.
                $newAvg = $oldStock->isPositive()
                    ? $oldStock->multipliedBy($oldAvg)->plus($qty->multipliedBy($cost))->dividedBy($newStock, 4, RoundingMode::HalfUp)
                    : $cost;
            } else {
                // Stok keluar dibebankan dengan biaya rata-rata saat ini; rata-rata tidak berubah.
                $cost = $oldAvg;
                $newAvg = $oldAvg;
            }

            $movement = IngredientMovement::create([
                'ingredient_id' => $locked->id,
                'type' => $type,
                'quantity' => $qty->toString(),
                'unit_cost' => $cost->toString(),
                'total_cost' => $qty->multipliedBy($cost)->toScale(4, RoundingMode::HalfUp)->toString(),
                'balance_after' => $newStock->toString(),
                'average_cost_after' => $newAvg->toString(),
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'user_id' => $userId ?? Auth::id(),
                'reason' => $reason,
                'occurred_at' => $occurredAt ?? now(),
            ]);

            $locked->forceFill([
                'current_stock' => $newStock->toString(),
                'average_cost' => $newAvg->toString(),
            ])->saveQuietly();

            // Salin saldo ke instance pemanggil agar konsisten tanpa reload.
            $ingredient->setRawAttributes(array_merge($ingredient->getAttributes(), [
                'current_stock' => $newStock->toString(),
                'average_cost' => $newAvg->toString(),
            ]), true);

            if (in_array($type, self::AUDITED, true)) {
                $this->audit->log('stock.'.$type, $locked,
                    ['stock' => $oldStock->toString(), 'average_cost' => $oldAvg->toString()],
                    ['stock' => $newStock->toString(), 'average_cost' => $newAvg->toString(), 'quantity' => $qty->toString()],
                    $reason, $userId);
            }

            if (! $newAvg->isEqualTo($oldAvg)) {
                $this->productCosts->refreshForIngredient($locked->id);
            }

            return $movement;
        });
    }

    /**
     * Pastikan seluruh kebutuhan bahan tersedia, tanpa mengubah apa pun.
     * Dipakai POS sebelum submit pesanan (Phase 3) untuk menampilkan semua
     * kekurangan sekaligus.
     *
     * @param  array<int, BigDecimal>  $requirements  ingredient_id => kebutuhan (satuan dasar, positif)
     *
     * @throws InsufficientStockException
     */
    public function assertAvailable(array $requirements, bool $lock = false): void
    {
        if ($requirements === []) {
            return;
        }

        $query = Ingredient::withTrashed()->with('baseUnit')->whereIn('id', array_keys($requirements))->orderBy('id');
        $ingredients = ($lock ? $query->lockForUpdate() : $query)->get()->keyBy('id');

        $shortages = [];
        foreach ($requirements as $id => $required) {
            $ingredient = $ingredients[$id] ?? null;
            $available = BigDecimal::of((string) ($ingredient?->current_stock ?? '0'));
            if ($available->isLessThan($required)) {
                $shortages[] = [
                    'ingredient_id' => (int) $id,
                    'name' => $ingredient?->name ?? "#{$id}",
                    'required' => Quantity::format($required),
                    'available' => Quantity::format($available),
                    'unit' => $ingredient?->baseUnit?->code ?? '',
                ];
            }
        }

        if ($shortages !== []) {
            throw new InsufficientStockException($shortages);
        }
    }

    private function assertValid(string $type, BigDecimal $qty, string $reason): void
    {
        if (! array_key_exists($type, IngredientMovement::LABELS)) {
            throw new InvalidArgumentException("Jenis pergerakan stok tidak dikenal: {$type}");
        }
        if ($qty->isZero()) {
            throw new InvalidArgumentException('Jumlah pergerakan stok tidak boleh nol.');
        }
        if (in_array($type, self::INBOUND, true) && $qty->isNegative()) {
            throw new InvalidArgumentException("Pergerakan {$type} harus bernilai positif.");
        }
        if (in_array($type, self::OUTBOUND, true) && $qty->isPositive()) {
            throw new InvalidArgumentException("Pergerakan {$type} harus bernilai negatif.");
        }
        if (trim($reason) === '') {
            throw new InvalidArgumentException('Alasan pergerakan stok wajib diisi.');
        }
    }
}
