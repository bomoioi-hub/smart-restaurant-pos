<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'role_id' => fn () => Role::firstOrCreate(
                ['name' => PermissionCatalog::CASHIER],
                ['display_name' => 'Kasir', 'is_system' => true],
            )->id,
            'name' => fake()->name(),
            'username' => Str::lower(fake()->unique()->userName()).fake()->unique()->numberBetween(1, 99999),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('Password123'),
            'is_active' => true,
            'must_change_password' => false,
            'remember_token' => Str::random(10),
        ];
    }

    /** Pengguna dengan peran tertentu (peran harus sudah di-seed). */
    public function role(string $roleName): static
    {
        return $this->state(fn () => ['role_id' => Role::where('name', $roleName)->firstOrFail()->id]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    public function mustChangePassword(): static
    {
        return $this->state(fn () => ['must_change_password' => true]);
    }
}
