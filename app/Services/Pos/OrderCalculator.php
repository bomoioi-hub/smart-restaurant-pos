<?php

namespace App\Services\Pos;

use App\Exceptions\PosException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Perhitungan nilai pesanan tanpa efek samping (tanpa database).
 *
 *   gross_item     = (harga unit + harga modifier per unit) × qty
 *   diskon_item    = persen × gross_item (half-up) atau nominal ≤ gross_item
 *   subtotal       = Σ (gross_item − diskon_item)
 *   diskon_trans   = persen × subtotal (half-up) atau nominal ≤ subtotal
 *   dasar          = subtotal − diskon_trans
 *   service charge = dasar × tarif
 *   dasar pajak    = dasar + service charge (bila service charge kena pajak)
 *   pajak          = dasar pajak × tarif
 *   total          = dasar + service charge + pajak, lalu dibulatkan ke kelipatan
 *                    pembulatan (half-up) bila diatur; selisihnya = rounding_amount
 *
 * Semua hasil integer Rupiah; persentase dihitung dengan BigDecimal.
 */
class OrderCalculator
{
    /**
     * @param  list<array{unit_price:int, modifiers_price:int, quantity:int, discount_type:?string, discount_value:?string}>  $lines
     * @param  array{discount_type:?string, discount_value:?string, service_charge_rate:string, service_charge_taxable:bool, tax_rate:string, rounding:int}  $order
     * @return array{lines: list<array{gross:int, discount_amount:int, line_total:int}>, item_discount_total:int, subtotal:int, discount_amount:int, service_charge_amount:int, tax_amount:int, rounding_amount:int, grand_total:int}
     */
    public function calculate(array $lines, array $order): array
    {
        $out = [];
        $subtotal = 0;
        $itemDiscounts = 0;
        foreach ($lines as $line) {
            if ($line['quantity'] < 1) {
                throw new PosException('Jumlah item minimal 1.');
            }
            $gross = ($line['unit_price'] + $line['modifiers_price']) * $line['quantity'];
            $discount = $this->discount($gross, $line['discount_type'] ?? null, $line['discount_value'] ?? null, 'item');
            $out[] = ['gross' => $gross, 'discount_amount' => $discount, 'line_total' => $gross - $discount];
            $subtotal += $gross - $discount;
            $itemDiscounts += $discount;
        }

        $orderDiscount = $this->discount($subtotal, $order['discount_type'] ?? null, $order['discount_value'] ?? null, 'transaksi');
        $base = $subtotal - $orderDiscount;
        $service = $this->percentOf($base, $order['service_charge_rate']);
        $taxBase = $base + ($order['service_charge_taxable'] ? $service : 0);
        $tax = $this->percentOf($taxBase, $order['tax_rate']);
        $total = $base + $service + $tax;

        $rounding = 0;
        $step = (int) ($order['rounding'] ?? 0);
        if ($step > 0 && $total > 0) {
            $rounded = BigDecimal::of($total)->dividedBy($step, 0, RoundingMode::HalfUp)->multipliedBy($step)->toInt();
            $rounding = $rounded - $total;
            $total = $rounded;
        }

        return [
            'lines' => $out,
            'item_discount_total' => $itemDiscounts,
            'subtotal' => $subtotal,
            'discount_amount' => $orderDiscount,
            'service_charge_amount' => $service,
            'tax_amount' => $tax,
            'rounding_amount' => $rounding,
            'grand_total' => $total,
        ];
    }

    public function discount(int $base, ?string $type, string|int|float|null $value, string $label): int
    {
        if ($type === null || $type === '' || $value === null || $value === '') {
            return 0;
        }
        $v = BigDecimal::of((string) $value);
        if ($v->isNegative()) {
            throw new PosException("Diskon {$label} tidak boleh negatif.");
        }

        return match ($type) {
            'percent' => $v->isGreaterThan(100)
                ? throw new PosException("Diskon {$label} maksimal 100%.")
                : $this->percentOf($base, $v),
            'amount' => $v->isGreaterThan($base)
                ? throw new PosException("Diskon {$label} melebihi nilai yang didiskon.")
                : $v->toScale(0, RoundingMode::HalfUp)->toInt(),
            default => throw new PosException('Jenis diskon tidak dikenal.'),
        };
    }

    public function percentOf(int $amount, string|BigDecimal $rate): int
    {
        return BigDecimal::of($amount)->multipliedBy((string) $rate)
            ->dividedBy(100, 0, RoundingMode::HalfUp)->toInt();
    }
}
