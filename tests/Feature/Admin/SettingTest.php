<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Services\SettingService;
use Tests\Feature\FeatureTestCase;

class SettingTest extends FeatureTestCase
{
    private function validPayload(array $override = []): array
    {
        return array_merge([
            'business_name' => 'Kopi Senja',
            'business_address' => 'Jl. Dr. Mansyur No. 9, Medan',
            'business_phone' => '0612345678',
            'business_tax_id' => '',
            'tax_enabled' => '1',
            'tax_rate' => '10',
            'service_charge_enabled' => '1',
            'service_charge_rate' => '5.5',
            'service_charge_taxable' => '1',
            'cash_rounding' => '100',
            'order_number_prefix' => 'KS',
            'receipt_paper_width' => '58',
            'receipt_footer' => 'Sampai jumpa',
        ], $override);
    }

    public function test_defaults_are_seeded(): void
    {
        $settings = app(SettingService::class);
        $this->assertSame('10.00', $settings->get('tax_rate'));
        $this->assertTrue($settings->get('tax_enabled'));
        $this->assertSame(80, $settings->get('receipt_paper_width'));
    }

    public function test_admin_can_update_settings_with_exact_decimals_and_audit(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->put('/admin/settings', $this->validPayload())->assertRedirect('/admin/settings');

        $settings = app(SettingService::class);
        $this->assertSame('Kopi Senja', $settings->get('business_name'));
        $this->assertSame('5.50', $settings->get('service_charge_rate'));
        $this->assertSame(58, $settings->get('receipt_paper_width'));
        $this->assertTrue($settings->get('service_charge_enabled'));

        $log = AuditLog::where('event', 'settings.updated')->firstOrFail();
        $this->assertSame('Nama Usaha Anda', $log->old_values['business_name']);
        $this->assertSame('Kopi Senja', $log->new_values['business_name']);
        $this->assertSame($admin->id, $log->user_id);
    }

    public function test_unchecked_boolean_is_saved_as_false(): void
    {
        $admin = $this->superAdmin();
        $payload = $this->validPayload();
        unset($payload['tax_enabled']);

        $this->actingAs($admin)->put('/admin/settings', $payload);

        $this->assertFalse(app(SettingService::class)->get('tax_enabled'));
    }

    public function test_out_of_range_values_are_rejected(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->put('/admin/settings', $this->validPayload([
            'tax_rate' => '150', 'service_charge_rate' => '-1', 'receipt_paper_width' => '72',
            'cash_rounding' => '250', 'tax_rate_extra' => 'x', 'order_number_prefix' => 'A B',
        ]))->assertSessionHasErrors(['tax_rate', 'service_charge_rate', 'receipt_paper_width', 'cash_rounding', 'order_number_prefix']);

        $this->assertSame('10.00', app(SettingService::class)->get('tax_rate'));
    }

    public function test_no_audit_entry_when_nothing_changes(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->put('/admin/settings', $this->validPayload());
        $count = AuditLog::where('event', 'settings.updated')->count();

        $this->actingAs($admin)->put('/admin/settings', $this->validPayload())->assertSessionHas('success', 'Tidak ada perubahan.');
        $this->assertSame($count, AuditLog::where('event', 'settings.updated')->count());
    }
}
