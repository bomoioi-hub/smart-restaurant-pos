<?php

namespace Tests\Feature\Auth;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\AuditLog;
use Tests\Feature\FeatureTestCase;

class LoginTest extends FeatureTestCase
{
    public function test_login_page_is_displayed_with_csrf_field(): void
    {
        $this->get('/login')->assertOk()->assertSee('Masuk')->assertSee('name="_token"', false);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/admin/users')->assertRedirect('/login');
    }

    public function test_user_can_login_with_username(): void
    {
        $user = $this->userWithRole(attributes: ['username' => 'kasir1']);

        $this->post('/login', ['login' => 'kasir1', 'password' => 'Password123'])->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseHas('audit_logs', ['event' => 'login', 'user_id' => $user->id]);
    }

    public function test_user_can_login_with_email_case_insensitively(): void
    {
        $user = $this->userWithRole(attributes: ['email' => 'kasir@example.com']);

        $this->post('/login', ['login' => 'KASIR@example.com', 'password' => 'Password123'])->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_is_rejected_with_generic_message(): void
    {
        $this->userWithRole(attributes: ['username' => 'kasir1']);

        $this->from('/login')->post('/login', ['login' => 'kasir1', 'password' => 'salah123'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['login' => 'Username/email atau password salah.']);

        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['event' => 'login.failed']);
    }

    public function test_unknown_user_gets_same_message_as_wrong_password(): void
    {
        $this->post('/login', ['login' => 'tidakada', 'password' => 'Password123'])
            ->assertSessionHasErrors(['login' => 'Username/email atau password salah.']);
        $this->assertGuest();
    }

    public function test_inactive_user_cannot_login(): void
    {
        $this->userWithRole(attributes: ['username' => 'nonaktif', 'is_active' => false]);

        $this->post('/login', ['login' => 'nonaktif', 'password' => 'Password123'])->assertSessionHasErrors('login');

        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['event' => 'login.blocked']);
    }

    public function test_login_is_rate_limited_after_max_attempts(): void
    {
        $this->userWithRole(attributes: ['username' => 'kasir1']);

        for ($i = 0; $i < LoginRequest::MAX_ATTEMPTS; $i++) {
            $this->post('/login', ['login' => 'kasir1', 'password' => 'salah'.$i]);
        }

        // Password benar pun ditolak selama masa kunci.
        $response = $this->post('/login', ['login' => 'kasir1', 'password' => 'Password123']);
        $response->assertSessionHasErrors('login');
        $this->assertStringContainsString('Terlalu banyak percobaan', session('errors')->first('login'));
        $this->assertGuest();
    }

    public function test_login_validation_requires_fields(): void
    {
        $this->post('/login', [])->assertSessionHasErrors(['login', 'password']);
    }

    public function test_session_is_regenerated_on_login(): void
    {
        $this->userWithRole(attributes: ['username' => 'kasir1']);
        $this->get('/login');
        $before = session()->getId();

        $this->post('/login', ['login' => 'kasir1', 'password' => 'Password123']);

        $this->assertNotSame($before, session()->getId());
    }

    public function test_user_can_logout(): void
    {
        $user = $this->userWithRole();

        $this->actingAs($user)->post('/logout')->assertRedirect('/login');

        $this->assertGuest();
        $this->assertSame(1, AuditLog::where('event', 'logout')->where('user_id', $user->id)->count());
    }

    public function test_logout_requires_post(): void
    {
        $this->actingAs($this->userWithRole())->get('/logout')->assertStatus(405);
    }

    public function test_user_deactivated_mid_session_is_logged_out(): void
    {
        $user = $this->userWithRole();
        $this->actingAs($user)->get('/')->assertOk();

        $user->update(['is_active' => false]);

        $this->actingAs($user->fresh())->get('/')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_authenticated_user_is_redirected_away_from_login(): void
    {
        $this->actingAs($this->userWithRole())->get('/login')->assertRedirect('/');
    }
}
