<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $role = Role::where('name', PermissionCatalog::SUPER_ADMIN)->firstOrFail();

        if (User::where('role_id', $role->id)->exists()) {
            $this->command?->info('Super Admin sudah ada, dilewati.');

            return;
        }

        $config = config('pos.initial_admin');
        $password = $config['password'] ?: Str::password(16, symbols: false);

        User::create([
            'role_id' => $role->id,
            'name' => $config['name'],
            'username' => Str::lower($config['username']),
            'email' => $config['email'] ? Str::lower($config['email']) : null,
            'password' => $password,
            'is_active' => true,
            'must_change_password' => true,
        ]);

        $this->command?->warn('Akun Super Admin dibuat. Username: '.Str::lower($config['username']));
        if (! $config['password']) {
            $this->command?->warn('Password sementara (catat sekarang, tidak ditampilkan lagi): '.$password);
        }
        $this->command?->warn('Password wajib diganti saat login pertama.');
    }
}
