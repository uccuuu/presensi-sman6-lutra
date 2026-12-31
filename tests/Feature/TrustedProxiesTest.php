<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxiesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Route::get('/_skema', fn () => request()->getScheme().' '.request()->ip());
    }

    protected function tearDown(): void
    {
        TrustProxies::flushState();
        parent::tearDown();
    }

    public function test_forwarded_headers_are_ignored_by_default()
    {
        $this->get('/_skema', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.9'])
            ->assertSeeText('http 127.0.0.1');
    }

    public function test_listed_proxy_may_set_https_and_client_ip()
    {
        config(['app.trusted_proxies' => '127.0.0.1']);
        (new AppServiceProvider($this->app))->boot();

        $this->get('/_skema', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.9'])
            ->assertSeeText('https 203.0.113.9');

        // Domain kiriman pengunjung diabaikan, supaya alihan tidak bisa dibelokkan ke situs lain.
        $response = $this->get('/beranda', ['X-Forwarded-Host' => 'jahat.test'])->assertRedirect();
        $this->assertStringNotContainsString('jahat.test', (string) $response->headers->get('Location'));
    }
}
