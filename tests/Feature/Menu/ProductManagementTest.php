<?php

namespace Tests\Feature\Menu;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Product;
use App\Support\PermissionCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\FeatureTestCase;

class ProductManagementTest extends FeatureTestCase
{
    private function manager()
    {
        return $this->userWithRole(PermissionCatalog::MANAGER);
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'category_id' => Category::firstOrCreate(['name' => 'Kopi'])->id,
            'sku' => 'kopi-susu',
            'barcode' => '899100200300',
            'name' => 'Kopi Susu',
            'description' => 'Kopi susu gula aren',
            'price' => '22.000',
            'is_available' => '1',
        ], $override);
    }

    public function test_manager_can_create_product_with_normalized_sku_and_price(): void
    {
        $this->actingAs($this->manager())->post('/menu/products', $this->payload())->assertRedirect();

        $p = Product::where('sku', 'KOPI-SUSU')->firstOrFail();
        $this->assertSame(22000, $p->price);
        $this->assertSame('899100200300', $p->barcode);
        $this->assertDatabaseHas('audit_logs', ['event' => 'created', 'auditable_type' => Product::class, 'auditable_id' => $p->id]);
    }

    public function test_price_change_is_audited_with_before_and_after(): void
    {
        $manager = $this->manager();
        $this->actingAs($manager)->post('/menu/products', $this->payload());
        $p = Product::firstOrFail();

        $this->actingAs($manager)->put("/menu/products/{$p->id}", $this->payload(['price' => '24000']))->assertRedirect();

        $log = AuditLog::where('event', 'updated')->where('auditable_id', $p->id)->where('auditable_type', Product::class)->latest('id')->firstOrFail();
        $this->assertSame(22000, $log->old_values['price']);
        $this->assertSame(24000, $log->new_values['price']);
        $this->assertSame($manager->id, $log->user_id);
    }

    public function test_validation_rejects_duplicates_and_bad_values(): void
    {
        $manager = $this->manager();
        $this->actingAs($manager)->post('/menu/products', $this->payload());

        $this->actingAs($manager)->post('/menu/products', $this->payload(['name' => '', 'price' => '', 'sku' => 'kopi susu!', 'category_id' => 9999]))
            ->assertSessionHasErrors(['name', 'price', 'sku', 'category_id']);
        $this->actingAs($manager)->post('/menu/products', $this->payload(['sku' => 'LAIN']))
            ->assertSessionHasErrors('barcode');
        $this->assertSame(1, Product::count());
    }

    public function test_photo_upload_accepts_images_and_rejects_other_files(): void
    {
        Storage::fake('public');
        $manager = $this->manager();

        $this->actingAs($manager)->post('/menu/products', $this->payload(['photo' => UploadedFile::fake()->image('latte.jpg', 600, 600)]))->assertRedirect();
        $p = Product::firstOrFail();
        Storage::disk('public')->assertExists($p->photo_path);
        $this->assertStringStartsWith('products/', $p->photo_path);
        $this->assertStringNotContainsString('latte', $p->photo_path, 'Nama file asli tidak dipakai');

        $this->actingAs($manager)->post('/menu/products', $this->payload([
            'sku' => 'X1', 'barcode' => null, 'photo' => UploadedFile::fake()->create('shell.php', 10, 'application/x-php'),
        ]))->assertSessionHasErrors('photo');
        $this->actingAs($manager)->post('/menu/products', $this->payload([
            'sku' => 'X2', 'barcode' => null, 'photo' => UploadedFile::fake()->image('besar.jpg')->size(3000),
        ]))->assertSessionHasErrors('photo');
    }

    public function test_replacing_and_removing_photo_deletes_old_file(): void
    {
        Storage::fake('public');
        $manager = $this->manager();
        $this->actingAs($manager)->post('/menu/products', $this->payload(['photo' => UploadedFile::fake()->image('a.png')]));
        $p = Product::firstOrFail();
        $first = $p->photo_path;

        $this->actingAs($manager)->put("/menu/products/{$p->id}", $this->payload(['photo' => UploadedFile::fake()->image('b.png')]));
        Storage::disk('public')->assertMissing($first);
        $second = $p->fresh()->photo_path;
        Storage::disk('public')->assertExists($second);

        $this->actingAs($manager)->put("/menu/products/{$p->id}", $this->payload(['remove_photo' => '1']));
        $this->assertNull($p->fresh()->photo_path);
        Storage::disk('public')->assertMissing($second);
    }

    public function test_delete_is_soft_and_marks_unavailable(): void
    {
        $p = Product::factory()->create();

        $this->actingAs($this->manager())->delete("/menu/products/{$p->id}")->assertRedirect('/menu/products');

        $this->assertSoftDeleted($p);
        $this->assertFalse(Product::withTrashed()->find($p->id)->is_available);
    }

    public function test_index_filters_and_shows_recipe_warning(): void
    {
        Product::factory()->create(['name' => 'Americano']);
        Product::factory()->create(['name' => 'Teh Tarik', 'is_available' => false]);

        $this->actingAs($this->userWithRole(PermissionCatalog::CASHIER))->get('/menu/products?q=Ameri')
            ->assertOk()->assertSee('Americano')->assertDontSee('Teh Tarik')->assertSee('Belum ada resep');
        $this->actingAs($this->manager())->get('/menu/products?status=unavailable')
            ->assertOk()->assertSee('Teh Tarik')->assertDontSee('Americano');
    }

    public function test_category_crud_and_delete_guard(): void
    {
        $manager = $this->manager();
        $this->actingAs($manager)->post('/menu/categories', ['name' => 'Makanan', 'sort_order' => 2, 'is_active' => '1'])->assertSessionHas('success');
        $cat = Category::where('name', 'Makanan')->firstOrFail();
        $this->actingAs($manager)->post('/menu/categories', ['name' => 'Makanan'])->assertSessionHasErrors('name');

        Product::factory()->create(['category_id' => $cat->id]);
        $this->actingAs($manager)->delete("/menu/categories/{$cat->id}")->assertSessionHas('error');
        $this->assertDatabaseHas('categories', ['id' => $cat->id]);
    }

    public function test_schedule_controls_availability(): void
    {
        $p = Product::factory()->create();
        $this->actingAs($this->manager())->post("/menu/products/{$p->id}/schedules", [
            'days' => [1, 2, 3, 4, 5], 'start_time' => '07:00', 'end_time' => '11:00',
        ])->assertRedirect();

        $p = $p->fresh();
        $this->assertCount(5, $p->schedules);
        $this->assertTrue($p->isAvailableAt(Carbon::parse('2026-12-07 08:30'))); // Senin
        $this->assertFalse($p->isAvailableAt(Carbon::parse('2026-12-07 11:00')), 'Batas akhir eksklusif');
        $this->assertFalse($p->isAvailableAt(Carbon::parse('2026-12-12 08:30'))); // Sabtu
        $p->update(['is_available' => false]);
        $this->assertFalse($p->fresh()->isAvailableAt(Carbon::parse('2026-12-07 08:30')));

        $this->actingAs($this->manager())->post("/menu/products/{$p->id}/schedules", [
            'days' => [6], 'start_time' => '22:00', 'end_time' => '02:00',
        ])->assertSessionHasErrors('end_time');
    }

    public function test_variants_and_modifiers_management(): void
    {
        $manager = $this->manager();
        $p = Product::factory()->create(['price' => 20000]);

        $this->actingAs($manager)->post("/menu/products/{$p->id}/variants", ['name' => 'Regular', 'price_adjustment' => '0', 'is_default' => '1']);
        $this->actingAs($manager)->post("/menu/products/{$p->id}/variants", ['name' => 'Large', 'price_adjustment' => '5.000', 'is_default' => '1']);
        $this->assertSame(['Large'], $p->variants()->where('is_default', true)->pluck('name')->all(), 'Hanya satu default');
        $this->assertSame(25000, $p->variants()->where('name', 'Large')->first()->finalPrice());

        $this->actingAs($manager)->post("/menu/products/{$p->id}/variants", ['name' => 'Large'])->assertSessionHasErrors('name', null, 'variant');
        $this->actingAs($manager)->post("/menu/products/{$p->id}/variants", ['name' => 'Mini', 'price_adjustment' => '-25000'])->assertSessionHasErrors('price_adjustment', null, 'variant');

        $this->actingAs($manager)->post("/menu/products/{$p->id}/modifiers", ['type' => 'topping', 'name' => 'Boba', 'price' => '4000'])->assertRedirect();
        $this->actingAs($manager)->post("/menu/products/{$p->id}/modifiers", ['type' => 'lainnya', 'name' => 'X'])->assertSessionHasErrors('type', null, 'modifier');
        $this->assertSame(4000, $p->modifiers()->first()->price);

        // Varian produk lain tidak bisa diubah lewat URL produk ini.
        $other = Product::factory()->create();
        $foreign = $other->variants()->create(['name' => 'Asing']);
        $this->actingAs($manager)->delete("/menu/products/{$p->id}/variants/{$foreign->id}")->assertNotFound();
    }
}
