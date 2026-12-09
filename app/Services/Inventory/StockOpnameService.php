<?php

namespace App\Services\Inventory;

use App\Exceptions\PosException;
use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Services\AuditLogger;
use App\Services\Pos\DocumentNumberService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Stock opname (hitung fisik). Lembar hitung dibuat dengan salinan stok sistem;
 * saat difinalkan, stok sistem dibaca ulang dengan kunci baris sehingga selisih
 * dihitung terhadap saldo terbaru, lalu dicatat sebagai pergerakan "opname".
 */
class StockOpnameService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly DocumentNumberService $numbers,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array<int>|null $ingredientIds null = semua bahan aktif */
    public function create(string $countDate, ?string $notes, ?array $ingredientIds, int $userId): StockOpname
    {
        if (StockOpname::where('status', StockOpname::DRAFT)->exists()) {
            throw new PosException('Masih ada stock opname draft. Selesaikan atau batalkan dulu.');
        }

        return DB::transaction(function () use ($countDate, $notes, $ingredientIds, $userId) {
            $query = Ingredient::where('is_active', true)->orderBy('name');
            if ($ingredientIds) {
                $query->whereIn('id', $ingredientIds);
            }
            $ingredients = $query->get();
            if ($ingredients->isEmpty()) {
                throw new PosException('Tidak ada bahan yang dapat dihitung.');
            }

            $opname = StockOpname::create([
                'number' => $this->numbers->next('stock_opname', 'SO', Carbon::parse($countDate)),
                'status' => StockOpname::DRAFT,
                'count_date' => $countDate,
                'notes' => $notes,
                'created_by' => $userId,
            ]);
            foreach ($ingredients as $ingredient) {
                $opname->items()->create([
                    'ingredient_id' => $ingredient->id,
                    'system_qty' => (string) $ingredient->current_stock,
                    'unit_cost' => (string) $ingredient->average_cost,
                ]);
            }
            $this->audit->log('stock_opname.created', $opname, [], ['number' => $opname->number, 'items' => $ingredients->count()], null, $userId);

            return $opname;
        });
    }

    /** @param array<int, array{counted_qty:?string, notes?:?string}> $counts item_id => isian */
    public function saveCounts(StockOpname $opname, array $counts): void
    {
        $this->assertDraft($opname);
        DB::transaction(function () use ($opname, $counts) {
            foreach ($opname->items()->get() as $item) {
                if (! array_key_exists($item->id, $counts)) {
                    continue;
                }
                $raw = $counts[$item->id]['counted_qty'] ?? null;
                $counted = ($raw === null || $raw === '') ? null : BigDecimal::of((string) $raw)->toScale(4, RoundingMode::HalfUp);
                if ($counted?->isNegative()) {
                    throw new PosException('Jumlah hitung fisik tidak boleh negatif.');
                }
                $item->forceFill([
                    'counted_qty' => $counted?->toString(),
                    'notes' => $counts[$item->id]['notes'] ?? $item->notes,
                ])->save();
            }
        });
    }

    public function finalize(StockOpname $opname, int $userId): StockOpname
    {
        return DB::transaction(function () use ($opname, $userId) {
            $locked = StockOpname::whereKey($opname->id)->lockForUpdate()->firstOrFail();
            $this->assertDraft($locked);
            $items = $locked->items()->with('ingredient')->get();
            if ($items->contains(fn (StockOpnameItem $i) => $i->counted_qty === null)) {
                throw new PosException('Semua bahan harus diisi hasil hitungnya sebelum difinalkan (isi 0 bila habis).');
            }

            $changed = 0;
            foreach ($items as $item) {
                $ingredient = Ingredient::withTrashed()->whereKey($item->ingredient_id)->lockForUpdate()->firstOrFail();
                $system = BigDecimal::of((string) $ingredient->current_stock);
                $counted = BigDecimal::of((string) $item->counted_qty);
                $diff = $counted->minus($system);
                $cost = BigDecimal::of((string) $ingredient->average_cost);

                $item->forceFill([
                    'system_qty' => $system->toString(),
                    'difference' => $diff->toString(),
                    'unit_cost' => $cost->toString(),
                    'value_difference' => $diff->multipliedBy($cost)->toScale(4, RoundingMode::HalfUp)->toString(),
                ])->save();

                if (! $diff->isZero()) {
                    $this->stock->record($ingredient, IngredientMovement::OPNAME, $diff, null,
                        "Stock opname {$locked->number}".($item->notes ? ": {$item->notes}" : ''), $locked, $userId);
                    $changed++;
                }
            }

            $locked->forceFill(['status' => StockOpname::FINALIZED, 'finalized_by' => $userId, 'finalized_at' => now()])->save();
            $this->audit->log('stock_opname.finalized', $locked, ['status' => StockOpname::DRAFT],
                ['status' => StockOpname::FINALIZED, 'adjusted_items' => $changed], null, $userId);

            return $locked;
        });
    }

    public function cancel(StockOpname $opname, int $userId): StockOpname
    {
        $this->assertDraft($opname);
        $opname->forceFill(['status' => StockOpname::CANCELLED])->save();
        $this->audit->log('stock_opname.cancelled', $opname, ['status' => StockOpname::DRAFT], ['status' => StockOpname::CANCELLED], null, $userId);

        return $opname;
    }

    private function assertDraft(StockOpname $opname): void
    {
        if ($opname->status !== StockOpname::DRAFT) {
            throw new PosException('Stock opname ini sudah final atau dibatalkan.');
        }
    }
}
