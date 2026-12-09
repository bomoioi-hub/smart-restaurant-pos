<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Tests\Feature\FeatureTestCase;

/**
 * Laravel menonaktifkan pemeriksaan CSRF saat unit test. Di sini middleware
 * diganti subclass yang tetap memeriksa token agar perlindungan CSRF benar-benar diuji.
 */
class CsrfTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    public function test_login_without_csrf_token_is_rejected(): void
    {
        $this->userWithRole(attributes: ['username' => 'kasir1']);

        $this->post('/login', ['login' => 'kasir1', 'password' => 'Password123'])->assertStatus(419);
        $this->assertGuest();
    }

    public function test_state_changing_admin_request_without_token_is_rejected(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->put('/admin/settings', ['business_name' => 'Diretas'])->assertStatus(419);
        $this->assertDatabaseMissing('system_settings', ['key' => 'business_name', 'value' => 'Diretas']);
    }

    public function test_request_with_valid_token_is_accepted(): void
    {
        $this->userWithRole(attributes: ['username' => 'kasir1']);

        $this->withSession(['_token' => 'token-uji'])
            ->post('/login', ['_token' => 'token-uji', 'login' => 'kasir1', 'password' => 'Password123'])
            ->assertRedirect('/');
        $this->assertAuthenticated();
    }
}
