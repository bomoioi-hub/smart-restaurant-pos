<?php

namespace Database\Seeders;

use App\Models\ExpenseCategory;
use Illuminate\Database\Seeder;

/** Kategori pengeluaran umum kafe/restoran. Aman dijalankan ulang (idempoten). */
class ExpenseCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            'Gaji & upah' => 'Gaji, lembur, dan insentif karyawan',
            'Sewa tempat' => null,
            'Listrik & air' => null,
            'Gas & bahan bakar' => null,
            'Internet & telepon' => null,
            'Perlengkapan & kemasan non-resep' => 'Sabun, tisu, alat kebersihan, dan kemasan yang tidak ada di resep',
            'Perawatan & perbaikan' => null,
            'Pemasaran & promosi' => null,
            'Transportasi & pengiriman' => null,
            'Pajak & perizinan' => 'Bukan PBJT yang dipungut dari pelanggan',
            ExpenseCategory::PETTY_CASH => 'Pengeluaran kas dari laci kasir saat shift berjalan',
            'Lain-lain' => null,
        ];
        foreach ($categories as $name => $description) {
            ExpenseCategory::firstOrCreate(['name' => $name], ['description' => $description, 'is_active' => true]);
        }
    }
}
