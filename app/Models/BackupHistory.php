<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BackupHistory extends Model
{
    public const TYPES = ['manual' => 'Manual', 'scheduled' => 'Terjadwal', 'pre_restore' => 'Sebelum restore'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime', 'restored_at' => 'datetime', 'size_bytes' => 'integer', 'rows_count' => 'integer'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function path(): string
    {
        return config('pos.backup.path').DIRECTORY_SEPARATOR.$this->filename;
    }

    public function fileExists(): bool
    {
        return is_file($this->path());
    }
}
