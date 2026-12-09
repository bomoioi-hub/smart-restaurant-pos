<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Beranda setelah login. Dashboard penjualan baru tersedia di Phase 6,
 * sehingga halaman ini hanya menampilkan informasi akun dan status sistem
 * yang benar-benar terukur (tanpa angka contoh).
 */
class HomeController extends Controller
{
    public function __invoke(Request $request): View
    {
        try {
            DB::connection()->getPdo();
            $dbStatus = DB::connection()->getDriverName().' terhubung';
        } catch (\Throwable) {
            $dbStatus = 'tidak terhubung';
        }

        return view('home', [
            'user' => $request->user()->load('role'),
            'system' => [
                'Versi aplikasi' => config('app.version'),
                'Laravel' => app()->version(),
                'PHP' => PHP_VERSION,
                'Database' => $dbStatus,
                'Zona waktu' => config('app.timezone'),
                'Waktu server' => now()->translatedFormat('l, d F Y H:i'),
            ],
        ]);
    }
}
