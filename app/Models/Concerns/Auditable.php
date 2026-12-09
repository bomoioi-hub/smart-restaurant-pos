<?php

namespace App\Models\Concerns;

use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;

/**
 * Mencatat created/updated/deleted/restored ke audit_logs secara otomatis.
 * Kolom pada $auditExclude, $hidden, dan timestamp tidak pernah dicatat.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model) {
            app(AuditLogger::class)->log('created', $model, [], $model->auditableAttributes($model->getAttributes()));
        });

        static::updated(function (Model $model) {
            $changes = $model->auditableAttributes($model->getChanges());
            if ($changes === []) {
                return;
            }
            // Nilai dicatat setelah cast model agar sebelum/sesudah sebanding (mis. integer vs string).
            $after = [];
            foreach (array_keys($changes) as $key) {
                $after[$key] = $model->getAttributeValue($key);
            }
            $original = array_intersect_key($model->getOriginal(), $changes);
            app(AuditLogger::class)->log('updated', $model, $model->auditableAttributes($original), $after);
        });

        static::deleted(function (Model $model) {
            app(AuditLogger::class)->log('deleted', $model, $model->auditableAttributes($model->getAttributes()), []);
        });

        if (method_exists(static::class, 'restored')) {
            static::restored(function (Model $model) {
                app(AuditLogger::class)->log('restored', $model, [], []);
            });
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function auditableAttributes(array $attributes): array
    {
        $exclude = array_merge(
            $this->auditExclude ?? [],
            $this->getHidden(),
            ['created_at', 'updated_at', 'deleted_at'],
        );

        return array_diff_key($attributes, array_flip($exclude));
    }
}
