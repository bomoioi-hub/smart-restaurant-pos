<?php

namespace App\Services\Ai;

use App\Support\Money;

/**
 * Insight berbasis aturan (tanpa internet). Selalu dibuat, sehingga pemilik tetap
 * mendapat ringkasan walaupun AI cloud dimatikan atau gagal. Setiap kalimat hanya
 * memakai angka yang ada di fakta.
 */
class LocalInsightWriter
{
    public function write(array $f): string
    {
        $p = [];
        $s = $f['penjualan'];
        $M = fn ($v) => Money::format((int) $v);
        $pct = fn ($v) => number_format(abs((float) $v), 1, ',', '.').'%';

        if ($s['jumlah_pesanan'] === 0) {
            return 'Belum ada penjualan lunas dalam 7 hari terakhir, sehingga belum ada insight yang dapat disusun.';
        }

        $trend = match (true) {
            $s['perubahan_pendapatan_persen'] === null => 'Belum ada data minggu sebelumnya sebagai pembanding.',
            $s['perubahan_pendapatan_persen'] >= 5 => 'Angka ini naik '.$pct($s['perubahan_pendapatan_persen']).' dibanding 7 hari sebelumnya ('.$M($s['pendapatan_bersih_sebelumnya']).').',
            $s['perubahan_pendapatan_persen'] <= -5 => 'Angka ini turun '.$pct($s['perubahan_pendapatan_persen']).' dibanding 7 hari sebelumnya ('.$M($s['pendapatan_bersih_sebelumnya']).'), sehingga perlu dicari penyebabnya.',
            default => 'Angka ini relatif stabil dibanding 7 hari sebelumnya ('.$M($s['pendapatan_bersih_sebelumnya']).').',
        };
        $p[] = 'Dalam 7 hari terakhir pendapatan bersih (tanpa pajak, setelah refund) mencapai '.$M($s['pendapatan_bersih']).' dari '.$s['jumlah_pesanan'].' pesanan, dengan rata-rata '.$M($s['rata_rata_per_pesanan']).' per pesanan. '.$trend;

        $h = $f['hari'];
        if (isset($h['tertinggi'])) {
            $line = 'Hari paling ramai adalah '.$h['tertinggi']['tanggal'].' ('.$M($h['tertinggi']['total_tagihan']).'), sedangkan yang paling sepi '.$h['terendah']['tanggal'].' ('.$M($h['terendah']['total_tagihan']).').';
            if ($h['hari_tanpa_penjualan'] > 0) {
                $line .= ' Ada '.$h['hari_tanpa_penjualan'].' hari tanpa penjualan sama sekali.';
            }
            $p[] = $line;
        }

        $m = $f['menu'];
        $menu = [];
        if ($m['terlaris'] !== []) {
            $menu[] = 'Menu terlaris adalah '.collect($m['terlaris'])->take(3)->map(fn ($r) => $r['nama'].' ('.$r['porsi'].' porsi)')->join(', ', ' dan ').'.';
        }
        if ($m['naik'] !== []) {
            $menu[] = 'Penjualan '.collect($m['naik'])->map(fn ($r) => $r['nama'].' (+'.$r['selisih_porsi'].' porsi)')->join(', ', ' dan ').' meningkat.';
        }
        if ($m['turun'] !== []) {
            $menu[] = 'Sebaliknya, '.collect($m['turun'])->map(fn ($r) => $r['nama'].' ('.$r['selisih_porsi'].' porsi)')->join(', ', ' dan ').' menurun dan layak dievaluasi.';
        }
        if ($menu !== []) {
            $p[] = implode(' ', $menu);
        }

        $l = $f['laba'];
        $profit = 'Laba kotor tercatat '.$M($l['laba_kotor']);
        if ($l['margin_kotor_persen'] !== null) {
            $profit .= ' dengan margin '.$pct($l['margin_kotor_persen']);
            if ($l['margin_kotor_persen_sebelumnya'] !== null && abs($l['margin_kotor_persen'] - $l['margin_kotor_persen_sebelumnya']) >= 2) {
                $profit .= ($l['margin_kotor_persen'] < $l['margin_kotor_persen_sebelumnya'] ? ', lebih rendah' : ', lebih tinggi').' dari minggu sebelumnya ('.$pct($l['margin_kotor_persen_sebelumnya']).')';
            }
        }
        $profit .= '. Setelah selisih persediaan '.$M($l['selisih_persediaan']).' dan pengeluaran operasional '.$M($l['pengeluaran']).', laba bersih menjadi '.($l['laba_bersih'] < 0 ? 'minus '.$M(-$l['laba_bersih']) : $M($l['laba_bersih'])).'.';
        if ($l['selisih_persediaan'] > 0 && $l['laba_kotor'] > 0 && $l['selisih_persediaan'] / $l['laba_kotor'] >= 0.05) {
            $profit .= ' Kerugian persediaan cukup besar dibanding laba kotor, sehingga pencatatan waste dan stock opname perlu diperiksa.';
        }
        $p[] = $profit;

        $st = $f['stok'];
        $stock = [];
        if ($st['diperkirakan_habis_kurang_3_hari'] !== []) {
            $stock[] = 'Menurut prakiraan, '.collect($st['diperkirakan_habis_kurang_3_hari'])->map(fn ($r) => $r['nama'].' (±'.number_format($r['cukup_untuk_hari'], 1, ',', '.').' hari)')->join(', ', ' dan ').' akan habis dalam kurang dari 3 hari.';
        }
        if ($st['di_bawah_minimum'] !== []) {
            $stock[] = count($st['di_bawah_minimum']).' bahan sudah di bawah stok minimum: '.collect($st['di_bawah_minimum'])->pluck('nama')->join(', ', ' dan ').'.';
        }
        $u = $f['utang_supplier'];
        if ($u['jatuh_tempo_7_hari'] > 0) {
            $stock[] = 'Ada '.$u['jatuh_tempo_7_hari'].' tagihan supplier senilai '.$M($u['total']).' yang jatuh tempo dalam 7 hari.';
        }
        if ($stock !== []) {
            $p[] = implode(' ', $stock);
        }

        $fc = $f['prakiraan'];
        if ($fc['tersedia']) {
            $line = 'Prakiraan lokal untuk 7 hari ke depan adalah '.$M($fc['prakiraan_7_hari']);
            if ($fc['perubahan_vs_7_hari_terakhir_persen'] !== null) {
                $line .= ' ('.($fc['perubahan_vs_7_hari_terakhir_persen'] >= 0 ? 'naik ' : 'turun ').$pct($fc['perubahan_vs_7_hari_terakhir_persen']).' dari minggu ini)';
            }
            if ($fc['rata_rata_meleset_persen'] !== null) {
                $line .= ', dengan rata-rata meleset sekitar '.$pct($fc['rata_rata_meleset_persen']).' pada pengujian data lalu';
            }
            $p[] = $line.'.';
        }

        return implode("\n\n", $p);
    }
}
