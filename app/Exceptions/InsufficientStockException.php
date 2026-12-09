<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Dilempar ketika sebuah pengeluaran akan membuat saldo bahan negatif.
 * Sesuai keputusan bisnis, transaksi diblokir (bukan diizinkan minus).
 *
 * @property-read array<int, array{ingredient_id:int, name:string, required:string, available:string, unit:string}> $shortages
 */
class InsufficientStockException extends RuntimeException
{
    /** @param array<int, array{ingredient_id:int, name:string, required:string, available:string, unit:string}> $shortages */
    public function __construct(public readonly array $shortages)
    {
        $names = implode(', ', array_map(
            fn ($s) => "{$s['name']} (butuh {$s['required']} {$s['unit']}, tersedia {$s['available']} {$s['unit']})",
            $shortages,
        ));
        parent::__construct('Stok bahan tidak cukup: '.$names);
    }
}
