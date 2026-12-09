<?php

namespace Tests\Feature\Auth;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\FeatureTestCase;

class PasswordChangeTest extends FeatureTestCase
{
    public function test_user_who_must_change_password_is_forced_to_change_page(): void
    {
        $user = $this->superAdmin(['must_change_password' => true]);

        $this->actingAs($user)->get('/')->assertRedirect('/password');
        $this->actingAs($user)->get('/admin/users')->assertRedirect('/password');
        $this->actingAs($user)->get('/password')->assertOk();
    }

    public function test_password_can_be_changed_and_flag_is_cleared(): void
    {
        $user = $this->userWithRole(attributes: ['must_change_password' => true]);

        $this->actingAs($user)->put('/password', [
            'current_password' => 'Password123',
            'password' => 'BaruSekali2026',
            'password_confirmation' => 'BaruSekali2026',
        ])->assertRedirect('/');

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('BaruSekali2026', $user->password));
        $this->assertDatabaseHas('audit_logs', ['event' => 'password.changed', 'user_id' => $user->id]);
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $user = $this->userWithRole();

        $this->actingAs($user)->put('/password', [
            'current_password' => 'Salah12345',
            'password' => 'BaruSekali2026',
            'password_confirmation' => 'BaruSekali2026',
        ])->assertSessionHasErrors('current_password');
    }

    public function test_weak_or_same_password_is_rejected(): void
    {
        $user = $this->userWithRole();

        $this->actingAs($user)->put('/password', [
            'current_password' => 'Password123', 'password' => 'pendek', 'password_confirmation' => 'pendek',
        ])->assertSessionHasErrors('password');

        $this->actingAs($user)->put('/password', [
            'current_password' => 'Password123', 'password' => 'Password123', 'password_confirmation' => 'Password123',
        ])->assertSessionHasErrors('password');
    }

    public function test_password_is_never_written_to_audit_log(): void
    {
        $user = $this->userWithRole();
        $this->actingAs($user)->put('/password', [
            'current_password' => 'Password123',
            'password' => 'BaruSekali2026',
            'password_confirmation' => 'BaruSekali2026',
        ]);

        $this->assertGreaterThan(0, AuditLog::count());
        foreach (AuditLog::all() as $log) {
            $json = json_encode([$log->old_values, $log->new_values]);
            $this->assertStringNotContainsString('BaruSekali2026', $json);
            $this->assertStringNotContainsString('"password"', $json);
        }
    }
}
