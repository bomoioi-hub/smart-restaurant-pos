<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\DiningTable;
use App\Models\Ingredient;
use App\Models\IngredientCategory;
use App\Models\IngredientMovement;
use App\Models\IngredientUnit;
use App\Models\Product;
use App\Models\ProductModifier;
use App\Models\Supplier;
use App\Services\Inventory\StockService;
use App\Services\Menu\RecipeService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * DATA CONTOH untuk uji coba lokal — bukan data usaha nyata dan tidak
 * dijalankan oleh `migrate --seed`. Jalankan manual:
 *   php artisan db:seed --class=DemoDataSeeder
 * Harga dan resep hanyalah ilustrasi; ganti dengan data outlet Anda.
 */
class DemoDataSeeder extends Seeder
{
    public function run(StockService $stock, RecipeService $recipes): void
    {
        if (Product::where('sku', 'DEMO-LATTE')->exists()) {
            $this->command?->info('Data contoh sudah ada, dilewati.');

            return;
        }

        DB::transaction(function () use ($stock, $recipes) {
            $unit = fn (string $code) => IngredientUnit::where('code', $code)->value('id');
            $supplier = Supplier::create(['name' => 'Supplier Contoh', 'phone' => '0610000000', 'lead_time_days' => 2, 'is_active' => true]);
            $dairy = IngredientCategory::firstOrCreate(['name' => 'Susu & olahan']);
            $coffee = IngredientCategory::firstOrCreate(['name' => 'Kopi & teh']);
            $dry = IngredientCategory::firstOrCreate(['name' => 'Bahan kering']);

            // [kode, nama, kategori, satuan dasar, stok awal (satuan dasar), harga per satuan dasar, minimum]
            $rows = [
                ['DEMO-KOPI', 'Biji kopi espresso', $coffee, 'g', '3000', '250', '1000'],
                ['DEMO-SUSU', 'Susu segar', $dairy, 'ml', '10000', '20', '3000'],
                ['DEMO-GULA', 'Gula pasir', $dry, 'g', '5000', '16', '1000'],
                ['DEMO-COKLAT', 'Bubuk coklat', $dry, 'g', '1000', '120', '300'],
                ['DEMO-TEH', 'Daun teh', $coffee, 'g', '500', '180', '100'],
                ['DEMO-CUP', 'Gelas plastik 16oz', null, 'pcs', '200', '900', '100'],
            ];
            $ing = [];
            foreach ($rows as [$code, $name, $cat, $u, $qty, $cost, $min]) {
                $ing[$code] = Ingredient::create([
                    'code' => $code, 'name' => $name, 'ingredient_category_id' => $cat?->id, 'base_unit_id' => $unit($u),
                    'default_supplier_id' => $supplier->id, 'min_stock' => $min, 'is_active' => true,
                ]);
                $stock->record($ing[$code], IngredientMovement::OPENING, $qty, $cost, 'Stok awal data contoh', $ing[$code]);
            }
            $ing['DEMO-SUSU']->conversions()->create(['unit_id' => $unit('karton'), 'factor_to_base' => '12000']);

            $drinks = Category::firstOrCreate(['name' => 'Kopi'], ['sort_order' => 1, 'is_active' => true]);
            $tea = Category::firstOrCreate(['name' => 'Non-kopi'], ['sort_order' => 2, 'is_active' => true]);

            // Contoh resep dari master prompt: Cafe Latte = espresso 18 g, susu 150 ml, gula 10 g.
            $latte = Product::create(['category_id' => $drinks->id, 'sku' => 'DEMO-LATTE', 'name' => 'Cafe Latte', 'price' => 28000, 'is_available' => true]);
            $recipes->saveVersion($latte, [
                ['ingredient_id' => $ing['DEMO-KOPI']->id, 'quantity' => '18', 'unit_id' => $unit('g')],
                ['ingredient_id' => $ing['DEMO-SUSU']->id, 'quantity' => '150', 'unit_id' => $unit('ml'), 'waste_percentage' => '2'],
                ['ingredient_id' => $ing['DEMO-GULA']->id, 'quantity' => '10', 'unit_id' => $unit('g')],
            ], 'Resep contoh');
            $latte->variants()->create(['name' => 'Regular', 'is_default' => true]);
            $large = $latte->variants()->create(['name' => 'Large', 'price_adjustment' => 6000]);
            $recipes->saveVersion($large, [
                ['ingredient_id' => $ing['DEMO-KOPI']->id, 'quantity' => '27', 'unit_id' => $unit('g')],
                ['ingredient_id' => $ing['DEMO-SUSU']->id, 'quantity' => '0.22', 'unit_id' => $unit('l'), 'waste_percentage' => '2'],
                ['ingredient_id' => $ing['DEMO-GULA']->id, 'quantity' => '15', 'unit_id' => $unit('g')],
            ], 'Resep contoh ukuran besar');
            $shot = $latte->modifiers()->create(['type' => ProductModifier::TOPPING, 'name' => 'Extra shot', 'price' => 6000]);
            $recipes->saveVersion($shot, [['ingredient_id' => $ing['DEMO-KOPI']->id, 'quantity' => '18', 'unit_id' => $unit('g')]]);
            $latte->modifiers()->create(['type' => ProductModifier::MODIFIER, 'name' => 'Less sugar', 'price' => 0]);

            $choco = Product::create(['category_id' => $tea->id, 'sku' => 'DEMO-CHOCO', 'name' => 'Es Coklat', 'price' => 25000, 'is_available' => true]);
            $recipes->saveVersion($choco, [
                ['ingredient_id' => $ing['DEMO-COKLAT']->id, 'quantity' => '30', 'unit_id' => $unit('g')],
                ['ingredient_id' => $ing['DEMO-SUSU']->id, 'quantity' => '180', 'unit_id' => $unit('ml')],
                ['ingredient_id' => $ing['DEMO-GULA']->id, 'quantity' => '15', 'unit_id' => $unit('g')],
                ['ingredient_id' => $ing['DEMO-CUP']->id, 'quantity' => '1', 'unit_id' => $unit('pcs')],
            ], 'Resep contoh');

            foreach (['A1' => 'Indoor', 'A2' => 'Indoor', 'A3' => 'Indoor', 'B1' => 'Teras', 'B2' => 'Teras'] as $no => $area) {
                DiningTable::firstOrCreate(['number' => $no], ['area' => $area, 'capacity' => 4]);
            }

            Product::create(['category_id' => $tea->id, 'sku' => 'DEMO-TEA', 'name' => 'Teh Tarik', 'price' => 18000, 'is_available' => true]);
        });

        $this->command?->info('Data contoh menu dan bahan baku dibuat.');
    }
}
