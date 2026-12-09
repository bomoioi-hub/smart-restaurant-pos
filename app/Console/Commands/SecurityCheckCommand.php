<?php

namespace App\Console\Commands;

use App\Services\Security\SecurityCheckService;
use Illuminate\Console\Command;

/** php artisan pos:security-check — keluar dengan kode gagal bila ada pemeriksaan berstatus FAIL. */
class SecurityCheckCommand extends Command
{
    protected $signature = 'pos:security-check';

    protected $description = 'Periksa kesiapan keamanan instalasi (debug, kunci, akun database, password awal, PIN, backup)';

    public function handle(SecurityCheckService $security): int
    {
        $checks = $security->run();
        $this->table(['Status', 'Pemeriksaan', 'Keterangan'], array_map(fn ($c) => [
            ['pass' => 'OK', 'warn' => 'PERHATIAN', 'fail' => 'GAGAL'][$c['status']], $c['label'], $c['message'],
        ], $checks));
        $s = $security->summary($checks);
        $this->line("Ringkasan: {$s['pass']} OK, {$s['warn']} perhatian, {$s['fail']} gagal.");

        return $s['fail'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
