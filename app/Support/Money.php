<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Format dan pembulatan Rupiah. Nilai uang transaksi selalu integer Rupiah;
 * nilai biaya per satuan (DECIMAL) dibulatkan half-up hanya saat ditampilkan
 * atau saat dikonversi ke integer Rupiah.
 */
final class Money
{
    public static function format(int|string|BigDecimal|null $amount, bool $withSymbol = true): string
    {
        $value = BigDecimal::of((string) ($amount ?? 0))->toScale(0, RoundingMode::HalfUp);
        $negative = $value->isNegative();
        $digits = number_format((int) $value->abs()->toString(), 0, ',', '.');

        return ($negative ? '-' : '').($withSymbol ? 'Rp '.$digits : $digits);
    }

    /** Biaya per satuan kecil (mis. Rp 0,2750/gram) dengan 2–4 angka desimal. */
    public static function formatUnitCost(string|BigDecimal $amount): string
    {
        $value = BigDecimal::of((string) $amount)->toScale(4, RoundingMode::HalfUp);

        return 'Rp '.Quantity::format($value, 4);
    }

    public static function toRupiah(string|BigDecimal $amount): int
    {
        return (int) BigDecimal::of((string) $amount)->toScale(0, RoundingMode::HalfUp)->toString();
    }
}
