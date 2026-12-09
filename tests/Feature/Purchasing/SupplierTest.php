<?php

namespace Tests\Feature\Purchasing;

use App\Models\Supplier;
use App\Support\PermissionCatalog;
use Tests\Feature\FeatureTestCase;

class SupplierTest extends FeatureTestCase
{
    public function test_inventory_staff_manages_suppliers(): void
    {
        $staff = $this->userWithRole(PermissionCatalog::INVENTORY);

        $this->actingAs($staff)->post('/purchasing/suppliers', [
            'name' => 'CV Susu Segar', 'phone' => '+62 61-4567', 'email' => 'cv@example.com', 'lead_time_days' => 2, 'is_active' => '1',
        ])->assertRedirect('/purchasing/suppliers');
        $s = Supplier::firstOrFail();

        $this->actingAs($staff)->put("/purchasing/suppliers/{$s->id}", ['name' => 'CV Susu Segar Jaya', 'lead_time_days' => 3])->assertRedirect();
        $this->assertSame(3, $s->fresh()->lead_time_days);
        $this->assertFalse($s->fresh()->is_active, 'Checkbox tidak dicentang = nonaktif');

        $this->actingAs($staff)->delete("/purchasing/suppliers/{$s->id}")->assertRedirect();
        $this->assertSoftDeleted($s);
        $this->assertDatabaseHas('audit_logs', ['event' => 'deleted', 'auditable_type' => Supplier::class]);
    }

    public function test_validation(): void
    {
        $this->actingAs($this->userWithRole(PermissionCatalog::MANAGER))->post('/purchasing/suppliers', [
            'name' => '', 'phone' => 'abc', 'email' => 'bukan-email', 'lead_time_days' => -1,
        ])->assertSessionHasErrors(['name', 'phone', 'email', 'lead_time_days']);
    }
}
