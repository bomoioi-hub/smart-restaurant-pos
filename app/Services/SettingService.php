<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Support\SettingCatalog;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Membaca dan menulis pengaturan sistem. Nilai di-cache dan cache dibuang
 * setiap kali pengaturan diubah. Setiap perubahan dicatat di audit log.
 */
class SettingService
{
    private const CACHE_KEY = 'system_settings.all';

    public function __construct(private readonly AuditLogger $audit) {}

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        if (array_key_exists($key, $all)) {
            return $all[$key];
        }

        return $default ?? (SettingCatalog::definitions()[$key]['default'] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function () {
            return SystemSetting::query()->get()
                ->mapWithKeys(fn (SystemSetting $s) => [$s->key => $this->cast($s->value, $s->type)])
                ->all();
        });
    }

    /**
     * Simpan beberapa pengaturan sekaligus dalam satu transaksi.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, array{old: mixed, new: mixed}> daftar yang berubah
     */
    public function update(array $values, ?int $userId = null): array
    {
        $definitions = SettingCatalog::definitions();
        $changed = [];

        DB::transaction(function () use ($values, $definitions, $userId, &$changed) {
            foreach ($values as $key => $value) {
                if (! isset($definitions[$key])) {
                    continue;
                }
                $def = $definitions[$key];
                $stored = $this->serialize($value, $def['type']);
                $setting = SystemSetting::query()->firstOrNew(['key' => $key]);
                $old = $setting->exists ? $setting->value : null;

                if ($setting->exists && $old === $stored) {
                    continue;
                }

                $setting->fill([
                    'value' => $stored,
                    'type' => $def['type'],
                    'group' => $def['group'],
                    'label' => $def['label'],
                    'description' => $def['description'] ?? null,
                    'updated_by' => $userId,
                ])->save();

                $changed[$key] = ['old' => $old, 'new' => $stored];
            }

            if ($changed !== []) {
                $this->audit->log(
                    'settings.updated',
                    null,
                    array_map(fn ($c) => $c['old'], $changed),
                    array_map(fn ($c) => $c['new'], $changed),
                    'Perubahan pengaturan: '.implode(', ', array_keys($changed)),
                );
            }
        });

        Cache::forget(self::CACHE_KEY);

        return $changed;
    }

    /** Simpan pengaturan di luar katalog formulir (mis. path logo) dengan audit. */
    public function setRaw(string $key, ?string $value, string $label, ?int $userId = null): void
    {
        DB::transaction(function () use ($key, $value, $label, $userId) {
            $setting = SystemSetting::query()->firstOrNew(['key' => $key]);
            $old = $setting->value;
            $setting->fill(['value' => $value, 'type' => 'string', 'group' => 'Usaha', 'label' => $label, 'updated_by' => $userId])->save();
            $this->audit->log('settings.updated', null, [$key => $old], [$key => $value], "Perubahan pengaturan: {$key}");
        });
        Cache::forget(self::CACHE_KEY);
    }

    /** Isi pengaturan yang belum ada dengan nilai bawaan (dipakai seeder). */
    public function seedDefaults(): void
    {
        foreach (SettingCatalog::definitions() as $key => $def) {
            SystemSetting::query()->firstOrCreate(['key' => $key], [
                'value' => $this->serialize($def['default'], $def['type']),
                'type' => $def['type'],
                'group' => $def['group'],
                'label' => $def['label'],
                'description' => $def['description'] ?? null,
            ]);
        }
        Cache::forget(self::CACHE_KEY);
    }

    private function serialize(mixed $value, string $type): string
    {
        return match ($type) {
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
            'integer' => (string) (int) $value,
            // Desimal dinormalisasi ke 2 angka di belakang koma tanpa melalui float.
            'decimal' => BigDecimal::of((string) $value)->toScale(2, RoundingMode::HalfUp)->toString(),
            default => (string) ($value ?? ''),
        };
    }

    private function cast(?string $value, string $type): mixed
    {
        return match ($type) {
            'boolean' => $value === '1',
            'integer' => (int) $value,
            'decimal' => $value ?? '0.00', // tetap string agar tidak menjadi float
            default => $value ?? '',
        };
    }
}
