<?php

namespace App\Services\Ai\Cloud;

/**
 * Pemeriksa angka pada teks AI cloud. Model bahasa bisa "mengarang" angka;
 * kelas ini mengambil setiap angka dari teks lalu mencocokkannya dengan angka
 * pada fakta yang dikirim. Angka yang tidak cocok ditampilkan sebagai peringatan.
 *
 * Ini heuristik, bukan bukti: angka kecil (≤ 31, biasanya tanggal atau jumlah
 * hari) dan tahun diabaikan agar tidak terlalu banyak peringatan palsu.
 */
class NumberVerifier
{
    private const MULTIPLIERS = ['ribu' => 1e3, 'rb' => 1e3, 'juta' => 1e6, 'jt' => 1e6, 'miliar' => 1e9, 'm' => 1e9];

    /** @return array<int, string> angka (seperti tertulis) yang tidak cocok dengan fakta */
    public function unverified(string $text, array $facts): array
    {
        $allowed = [];
        array_walk_recursive($facts, function ($v) use (&$allowed) {
            if (is_int($v) || is_float($v)) {
                $allowed[] = (float) $v;
                $allowed[] = abs((float) $v);
            }
        });

        // Contoh yang dikenali: 1.234.567 | 12,5% | Rp 1,2 juta | 45 porsi
        preg_match_all('/(?<![\w.,])(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d+))?\s*(%|ribu|rb|juta|jt|miliar)?/iu', $text, $matches, PREG_SET_ORDER);

        $bad = [];
        foreach ($matches as $m) {
            $integer = (float) str_replace('.', '', $m[1]);
            $value = isset($m[2]) && $m[2] !== '' ? (float) ($integer.'.'.$m[2]) : $integer;
            $unit = strtolower($m[3] ?? '');
            $multiplier = self::MULTIPLIERS[$unit] ?? 1.0;
            $isPercent = $unit === '%';

            if (! $isPercent && $multiplier === 1.0 && ($value <= 31 || ($value >= 1990 && $value <= 2100 && floor($value) === $value))) {
                continue;
            }
            if (! $this->matches($value * $multiplier, $allowed, $multiplier > 1.0, $isPercent)) {
                $bad[] = trim($m[0]);
            }
        }

        return array_values(array_unique(array_slice($bad, 0, 10)));
    }

    private function matches(float $value, array $allowed, bool $rounded, bool $percent): bool
    {
        foreach ($allowed as $a) {
            $tolerance = $rounded ? 0.05 * abs($a) : max($percent ? 0.6 : 1.0, 0.01 * abs($a));
            if (abs($value - $a) <= $tolerance) {
                return true;
            }
        }

        return false;
    }
}
