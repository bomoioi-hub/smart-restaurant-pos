<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Satu-satunya pintu untuk menulis audit log. Mengisi pengguna, IP, dan
 * user agent dari request aktif bila tersedia.
 */
class AuditLogger
{
    /** Kunci yang tidak boleh pernah tersimpan di audit log. */
    private const SENSITIVE_KEYS = ['password', 'password_confirmation', 'current_password', 'remember_token', 'pin', 'api_key', 'token'];

    public function __construct(private readonly Request $request) {}

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    public function log(string $event, ?Model $subject = null, array $old = [], array $new = [], ?string $description = null, ?int $userId = null): AuditLog
    {
        return AuditLog::create([
            'user_id' => $userId ?? Auth::id(),
            'event' => $event,
            'auditable_type' => $subject ? $subject::class : null,
            'auditable_id' => $subject?->getKey(),
            'old_values' => $this->clean($old) ?: null,
            'new_values' => $this->clean($new) ?: null,
            'description' => $description ? Str::limit($description, 250) : null,
            'ip_address' => $this->request->ip(),
            'user_agent' => Str::limit((string) $this->request->userAgent(), 250, ''),
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function clean(array $values): array
    {
        return array_diff_key($values, array_flip(self::SENSITIVE_KEYS));
    }
}
