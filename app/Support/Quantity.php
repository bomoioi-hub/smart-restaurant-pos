<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Format kuantitas desimal gaya Indonesia (koma desimal, titik ribuan) tanpa float. */
final class Quantity
{
    public static function format(string|BigDecimal|null $value, int $maxDecimals = 4): string
    {
        $decimal = BigDecimal::of((string) ($value ?? '0'))->toScale($maxDecimals, RoundingMode::HalfUp);
        $negative = $decimal->isNegative();
        [$int, $frac] = array_pad(explode('.', $decimal->abs()->toString()), 2, '');
        $frac = rtrim($frac, '0');
        $int = number_format((int) $int, 0, ',', '.');

        return ($negative ? '-' : '').$int.($frac !== '' ? ','.$frac : '');
    }
}
