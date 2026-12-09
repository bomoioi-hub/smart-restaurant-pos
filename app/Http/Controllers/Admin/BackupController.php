<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BackupHistory;
use App\Services\AuditLogger;
use App\Services\Backup\BackupService;
use App\Services\Security\SecurityCheckService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Backup lewat web: membuat, memverifikasi, dan mengunduh. Restore sengaja hanya
 * lewat terminal (php artisan pos:restore) karena mengganti seluruh database.
 */
class BackupController extends Controller
{
    public function __construct(private readonly BackupService $backups) {}

    public function index(SecurityCheckService $security): View
    {
        $checks = $security->run();

        return view('admin.backups.index', [
            'backups' => BackupHistory::with('creator')->latest('id')->paginate(20),
            'checks' => $checks,
            'summary' => $security->summary($checks),
            'path' => config('pos.backup.path'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        try {
            $h = $this->backups->create('manual', $request->user()->id);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        $check = $this->backups->verify($h->path(), $h->checksum);
        if ($check['ok']) {
            $h->forceFill(['verified_at' => now()])->save();
        }

        return back()->with($check['ok'] ? 'success' : 'error', "Backup {$h->filename} dibuat. ".$check['message']);
    }

    public function verify(Request $request, BackupHistory $backup): RedirectResponse
    {
        $result = $this->backups->verify($backup->path(), $backup->checksum);
        if ($result['ok']) {
            $backup->forceFill(['verified_at' => now()])->save();
        }
        app(AuditLogger::class)->log('backup.verified', $backup, [], ['ok' => $result['ok']], $result['message'], $request->user()->id);

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function download(Request $request, BackupHistory $backup): BinaryFileResponse|RedirectResponse
    {
        if ($backup->status !== 'success' || ! $backup->fileExists()) {
            return back()->with('error', 'File backup tidak ditemukan di folder backup.');
        }
        // Backup berisi data pelanggan dan transaksi: setiap unduhan dicatat.
        app(AuditLogger::class)->log('backup.downloaded', $backup, [], ['file' => $backup->filename], null, $request->user()->id);

        return response()->download($backup->path(), $backup->filename, [
            'Content-Type' => 'application/gzip', 'Cache-Control' => 'no-store, private',
        ]);
    }
}
