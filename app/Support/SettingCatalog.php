<?php

namespace App\Support;

/**
 * Definisi pengaturan sistem beserta nilai bawaan dan aturan validasinya.
 *
 * Tarif pajak dan service charge hanyalah titik awal; pemilik usaha wajib
 * menyesuaikannya dengan perda setempat (lihat docs/TECHNICAL_SPECIFICATION.md §5).
 */
final class SettingCatalog
{
    /**
     * @return array<string, array{group: string, type: string, label: string, default: mixed, rules: array<int, string>, description?: string}>
     */
    public static function definitions(): array
    {
        return [
            'business_name' => [
                'group' => 'Usaha', 'type' => 'string', 'label' => 'Nama usaha',
                'default' => 'Nama Usaha Anda', 'rules' => ['required', 'string', 'max:100'],
            ],
            'business_address' => [
                'group' => 'Usaha', 'type' => 'string', 'label' => 'Alamat',
                'default' => '', 'rules' => ['nullable', 'string', 'max:255'],
            ],
            'business_phone' => [
                'group' => 'Usaha', 'type' => 'string', 'label' => 'Telepon',
                'default' => '', 'rules' => ['nullable', 'string', 'max:30'],
            ],
            'business_tax_id' => [
                'group' => 'Usaha', 'type' => 'string', 'label' => 'NPWPD / NPWP',
                'default' => '', 'rules' => ['nullable', 'string', 'max:40'],
                'description' => 'Ditampilkan pada struk bila diisi.',
            ],
            'tax_enabled' => [
                'group' => 'Transaksi', 'type' => 'boolean', 'label' => 'Kenakan pajak (PBJT)',
                'default' => true, 'rules' => ['boolean'],
            ],
            'tax_rate' => [
                'group' => 'Transaksi', 'type' => 'decimal', 'label' => 'Tarif pajak (%)',
                'default' => '10.00', 'rules' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
                'description' => 'UU 1/2022 menetapkan tarif PBJT makanan/minuman paling tinggi 10%; tarif pasti mengikuti perda setempat.',
            ],
            'service_charge_enabled' => [
                'group' => 'Transaksi', 'type' => 'boolean', 'label' => 'Kenakan service charge',
                'default' => false, 'rules' => ['boolean'],
            ],
            'service_charge_rate' => [
                'group' => 'Transaksi', 'type' => 'decimal', 'label' => 'Tarif service charge (%)',
                'default' => '0.00', 'rules' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            ],
            'service_charge_taxable' => [
                'group' => 'Transaksi', 'type' => 'boolean', 'label' => 'Service charge termasuk dasar pajak',
                'default' => true, 'rules' => ['boolean'],
                'description' => 'Verifikasi dengan perda setempat.',
            ],
            'cash_rounding' => [
                'group' => 'Transaksi', 'type' => 'integer', 'label' => 'Pembulatan tunai (Rp)',
                'default' => 0, 'rules' => ['required', 'integer', 'in:0,100,500,1000'],
                'description' => '0 berarti tanpa pembulatan.',
            ],
            'order_number_prefix' => [
                'group' => 'Transaksi', 'type' => 'string', 'label' => 'Awalan nomor pesanan',
                'default' => 'ORD', 'rules' => ['required', 'string', 'max:6', 'alpha_num:ascii'],
            ],
            'receipt_paper_width' => [
                'group' => 'Struk', 'type' => 'integer', 'label' => 'Lebar kertas struk (mm)',
                'default' => 80, 'rules' => ['required', 'integer', 'in:58,80'],
            ],
            'receipt_auto_print' => [
                'group' => 'Struk', 'type' => 'boolean', 'label' => 'Cetak struk otomatis setelah pembayaran',
                'default' => true, 'rules' => ['boolean'],
            ],
            'receipt_show_logo' => [
                'group' => 'Struk', 'type' => 'boolean', 'label' => 'Tampilkan logo pada struk',
                'default' => true, 'rules' => ['boolean'],
            ],
            'ai_cloud_enabled' => [
                'group' => 'AI Cloud', 'type' => 'boolean', 'label' => 'Izinkan interpretasi AI cloud',
                'default' => false, 'rules' => ['boolean'],
                'description' => 'Bila aktif dan API key diisi di .env, ringkasan angka agregat (tanpa data pelanggan) dikirim ke penyedia AI untuk dibuatkan penjelasan. Penyedia mengenakan biaya per pemakaian.',
            ],
            'ai_cloud_send_menu_names' => [
                'group' => 'AI Cloud', 'type' => 'boolean', 'label' => 'Sertakan nama menu dan bahan',
                'default' => true, 'rules' => ['boolean'],
                'description' => 'Bila dimatikan, nama menu/bahan diganti kode (Menu 1, Bahan 1) sebelum dikirim.',
            ],
            'receipt_footer' => [
                'group' => 'Struk', 'type' => 'string', 'label' => 'Catatan kaki struk',
                'default' => 'Terima kasih atas kunjungan Anda', 'rules' => ['nullable', 'string', 'max:200'],
            ],
        ];
    }
}
