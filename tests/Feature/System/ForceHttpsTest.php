<?php

namespace Tests\Feature\System;

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\URL;
use Tests\Feature\FeatureTestCase;

class ForceHttpsTest extends FeatureTestCase
{
    protected function tearDown(): void
    {
        URL::forceScheme(null);
        parent::tearDown();
    }

    public function test_production_with_https_app_url_generates_https_links(): void
    {
        $this->app['env'] = 'production';
        config(['app.url' => 'https://pos.contoh.test']);
        (new AppServiceProvider($this->app))->boot();

        $this->assertStringStartsWith('https://', asset('css/app.css'));
    }

    public function test_local_environment_keeps_request_scheme(): void
    {
        config(['app.url' => 'https://pos.contoh.test']);
        (new AppServiceProvider($this->app))->boot();

        $this->assertStringStartsWith('http://', asset('css/app.css'));
    }
}
