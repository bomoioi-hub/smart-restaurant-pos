<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;

/**
 * Idempoten: aman dijalankan ulang. Permission baru ditambahkan, tetapi
 * matriks peran yang sudah ada TIDAK ditimpa agar perubahan Super Admin
 * melalui antarmuka tidak hilang. Peran baru mendapat matriks bawaan.
 */
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (PermissionCatalog::permissions() as $name => $meta) {
            Permission::updateOrCreate(['name' => $name], [
                'display_name' => $meta['display'],
                'group' => $meta['group'],
            ]);
        }

        foreach (PermissionCatalog::roles() as $name => $meta) {
            $role = Role::firstOrNew(['name' => $name]);
            $isNew = ! $role->exists;
            $role->fill([
                'display_name' => $meta['display'],
                'description' => $meta['description'],
                'is_system' => true,
            ])->save();

            if ($isNew || $role->isSuperAdmin()) {
                $role->permissions()->sync(
                    Permission::whereIn('name', PermissionCatalog::permissionsFor($name))->pluck('id')
                );
            }
        }
    }
}
