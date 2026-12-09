<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            SettingSeeder::class,
            IngredientUnitSeeder::class,
            PaymentMethodSeeder::class,
            ExpenseCategorySeeder::class,
            SuperAdminSeeder::class,
        ]);
    }
}
