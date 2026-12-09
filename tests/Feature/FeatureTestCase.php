<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PermissionCatalog;
use Database\Seeders\ExpenseCategorySeeder;
use Database\Seeders\IngredientUnitSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class FeatureTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, SettingSeeder::class, IngredientUnitSeeder::class, PaymentMethodSeeder::class, ExpenseCategorySeeder::class]);
    }

    protected function userWithRole(string $role = PermissionCatalog::CASHIER, array $attributes = []): User
    {
        return User::factory()->role($role)->create($attributes);
    }

    protected function superAdmin(array $attributes = []): User
    {
        return $this->userWithRole(PermissionCatalog::SUPER_ADMIN, $attributes);
    }
}
