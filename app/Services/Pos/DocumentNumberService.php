<?php

namespace App\Services\Pos;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Nomor dokumen berurutan per hari (mis. ORD-261209-0001). Baris counter dikunci
 * FOR UPDATE sehingga dua kasir tidak pernah mendapat nomor yang sama.
 */
class DocumentNumberService
{
    public function next(string $key, string $prefix, ?Carbon $date = null): string
    {
        $date ??= now();
        $period = $date->format('Ymd');

        return DB::transaction(function () use ($key, $prefix, $date, $period) {
            DB::table('document_sequences')->insertOrIgnore([
                'key' => $key, 'period' => $period, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $row = DB::table('document_sequences')->where('key', $key)->where('period', $period)->lockForUpdate()->first();
            $number = $row->last_number + 1;
            DB::table('document_sequences')->where('id', $row->id)->update(['last_number' => $number, 'updated_at' => now()]);

            return sprintf('%s-%s-%04d', strtoupper($prefix), $date->format('ymd'), $number);
        });
    }
}
