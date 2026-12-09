<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'role_id', 'name', 'username', 'email', 'password', 'is_active', 'must_change_password',
    ];

    protected $hidden = ['password', 'remember_token', 'pin_hash'];

    /** Kolom yang tidak dicatat di audit log. */
    protected array $auditExclude = ['password', 'remember_token', 'pin_hash', 'pin_set_at', 'last_login_at', 'last_login_ip'];

    /** @var array<int, string>|null */
    private ?array $permissionCache = null;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
            'pin_set_at' => 'datetime',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function isSuperAdmin(): bool
    {
        return (bool) $this->role?->isSuperAdmin();
    }

    /**
     * Super Admin selalu memiliki semua permission; peran lain diperiksa
     * terhadap pivot role_permissions (di-cache per instance/request).
     */
    public function hasPermission(string $permission): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        $this->permissionCache ??= $this->role?->permissions()->pluck('name')->all() ?? [];

        return in_array($permission, $this->permissionCache, true);
    }

    public function flushPermissionCache(): void
    {
        $this->permissionCache = null;
    }
}
