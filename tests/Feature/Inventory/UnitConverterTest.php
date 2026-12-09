<?php

namespace Tests\Feature\Inventory;

use App\Exceptions\UnitConversionException;
use App\Models\Ingredient;
use App\Models\IngredientUnit;
use App\Services\Inventory\UnitConverter;
use Tests\Feature\FeatureTestCase;

class UnitConverterTest extends FeatureTestCase
{
    private function unit(string $code): IngredientUnit
    {
        return IngredientUnit::where('code', $code)->firstOrFail();
    }

    public function test_same_dimension_conversions_are_exact(): void
    {
        $converter = app(UnitConverter::class);
        $sugar = Ingredient::factory()->unit('g')->create();
        $milk = Ingredient::factory()->unit('ml')->create();
        $cup = Ingredient::factory()->unit('pcs')->create();

        $this->assertSame('1500.0000', $converter->toBase($sugar, '1.5', $this->unit('kg'))->toString());
        $this->assertSame('250.0000', $converter->toBase($sugar, '2.5', $this->unit('ons'))->toString());
        $this->assertSame('18.0000', $converter->toBase($sugar, '18', $this->unit('g'))->toString());
        $this->assertSame('150.0000', $converter->toBase($milk, '0.15', $this->unit('l'))->toString());
        $this->assertSame('36.0000', $converter->toBase($cup, '3', $this->unit('lusin'))->toString());
        // Pecahan kecil tetap presisi (tanpa floating point).
        $this->assertSame('0.1000', $converter->toBase($sugar, '0.0001', $this->unit('kg'))->toString());
    }

    public function test_cross_dimension_conversion_is_refused_without_custom_factor(): void
    {
        $milk = Ingredient::factory()->unit('ml')->create(['name' => 'Susu']);

        $this->expectException(UnitConversionException::class);
        app(UnitConverter::class)->toBase($milk, '1', $this->unit('kg'));
    }

    public function test_package_unit_requires_and_uses_ingredient_specific_factor(): void
    {
        $converter = app(UnitConverter::class);
        $milk = Ingredient::factory()->unit('ml')->create(['name' => 'Susu UHT']);
        $karton = $this->unit('karton');

        try {
            $converter->toBase($milk, '1', $karton);
            $this->fail('Konversi kemasan tanpa faktor seharusnya ditolak.');
        } catch (UnitConversionException $e) {
            $this->assertStringContainsString('Susu UHT', $e->getMessage());
        }

        $milk->conversions()->create(['unit_id' => $karton->id, 'factor_to_base' => '12000']);
        $this->assertSame('24000.0000', $converter->toBase($milk->fresh(), '2', $karton)->toString());
    }

    public function test_custom_factor_can_bridge_dimensions(): void
    {
        $egg = Ingredient::factory()->unit('g')->create(['name' => 'Telur']);
        $egg->conversions()->create(['unit_id' => $this->unit('butir')->id, 'factor_to_base' => '60']);

        $this->assertSame('180.0000', app(UnitConverter::class)->toBase($egg->fresh(), '3', $this->unit('butir'))->toString());
    }

    public function test_usable_units_lists_dimension_units_and_custom_ones(): void
    {
        $milk = Ingredient::factory()->unit('ml')->create();
        $milk->conversions()->create(['unit_id' => $this->unit('botol')->id, 'factor_to_base' => '1000']);

        $codes = app(UnitConverter::class)->usableUnits($milk)->pluck('code')->all();
        $this->assertEqualsCanonicalizing(['ml', 'l', 'botol'], $codes);
    }
}
