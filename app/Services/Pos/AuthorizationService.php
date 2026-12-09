<?php

namespace App\Services\Pos;

use App\Exceptions\PosException;
use App\Models\Authorization;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Persetujuan atasan untuk diskon, void, dan refund.
 *
 * Atasan memasukkan username + PIN di perangkat kasir; bila valid dan ia
 * memiliki permission yang sesuai, terbit token sekali pakai (berlaku 5 menit)
 * yang kemudian dikonsumsi oleh transaksi. Pengguna yang sendiri memiliki
 * permission tersebut tidak perlu token: persetujuannya tercatat atas namanya.
 */
class AuthorizationService
{
    public const TTL_MINUTES = 5;

    public const MAX_ATTEMPTS = 5;

    public function __construct(private readonly AuditLogger $audit, private readonly Request $request) {}

    /** @return array{0: Authorization, 1: string} */
    public function grant(string $action, User $requester, string $username, string $pin): array
    {
        $this->assertAction($action);
        $key = 'pos-auth:'.$requester->id.'|'.$this->request->ip();
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages(['pin' => 'Terlalu banyak percobaan PIN. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.']);
        }

        $approver = User::query()->where('username', Str::lower(trim($username)))->first();
        $valid = $approver && $approver->is_active && $approver->pin_hash && Hash::check($pin, $approver->pin_hash);
        if (! $valid || ! $approver->hasPermission(Authorization::PERMISSIONS[$action])) {
            RateLimiter::hit($key, 60);
            $this->audit->log('authorization.failed', $approver, [], ['action' => $action, 'username' => Str::lower(trim($username))],
                'Persetujuan ditolak', $requester->id);
            throw ValidationException::withMessages([
                'pin' => $valid ? 'Pengguna ini tidak berwenang menyetujui aksi tersebut.' : 'Username atau PIN salah.',
            ]);
        }
        RateLimiter::clear($key);

        $token = Str::random(40);
        $authorization = Authorization::create([
            'action' => $action,
            'token_hash' => hash('sha256', $token),
            'requested_by' => $requester->id,
            'approved_by' => $approver->id,
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);
        $this->audit->log('authorization.granted', $authorization, [], ['action' => $action, 'approved_by' => $approver->name],
            "Persetujuan {$action} oleh {$approver->name}", $requester->id);

        return [$authorization, $token];
    }

    /**
     * Ambil persetujuan untuk satu transaksi. Bila pelaku sendiri berwenang,
     * buat catatan persetujuan atas namanya; bila tidak, token wajib valid.
     */
    public function approve(string $action, User $actor, ?int $authorizationId, ?string $token, ?int $orderId = null): Authorization
    {
        $this->assertAction($action);

        if ($actor->hasPermission(Authorization::PERMISSIONS[$action])) {
            return Authorization::create([
                'action' => $action, 'token_hash' => hash('sha256', Str::random(40)),
                'requested_by' => $actor->id, 'approved_by' => $actor->id, 'order_id' => $orderId,
                'expires_at' => now(), 'used_at' => now(),
            ]);
        }

        if (! $authorizationId || ! $token) {
            throw new PosException($this->requiredMessage($action));
        }

        return DB::transaction(function () use ($action, $authorizationId, $token, $orderId, $actor) {
            $auth = Authorization::query()->whereKey($authorizationId)->lockForUpdate()->first();
            $ok = $auth
                && $auth->action === $action
                && $auth->requested_by === $actor->id
                && $auth->used_at === null
                && $auth->expires_at->isFuture()
                && hash_equals($auth->token_hash, hash('sha256', $token));
            if (! $ok) {
                throw new PosException('Persetujuan tidak valid, sudah dipakai, atau kedaluwarsa. Minta persetujuan ulang.');
            }
            $auth->forceFill(['used_at' => now(), 'order_id' => $orderId])->save();

            return $auth;
        });
    }

    private function requiredMessage(string $action): string
    {
        return match ($action) {
            Authorization::DISCOUNT => 'Diskon wajib disetujui manager.',
            Authorization::VOID => 'Pembatalan transaksi wajib disetujui manager.',
            default => 'Refund wajib disetujui manager.',
        };
    }

    private function assertAction(string $action): void
    {
        if (! isset(Authorization::PERMISSIONS[$action])) {
            throw new PosException('Jenis persetujuan tidak dikenal.');
        }
    }
}
