<?php

namespace Database\Seeders;

use App\Models\PaymentMethod;
use Illuminate\Database\Seeder;

class PaymentMethodSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['cash', 'Tunai', true, false, 1],
            ['transfer', 'Transfer bank', false, true, 2],
            ['qris', 'QRIS', false, true, 3],
        ] as [$code, $name, $isCash, $requiresRef, $sort]) {
            PaymentMethod::firstOrCreate(['code' => $code], [
                'name' => $name, 'is_cash' => $isCash, 'requires_reference' => $requiresRef,
                'is_active' => true, 'sort_order' => $sort,
            ]);
        }
    }
}
