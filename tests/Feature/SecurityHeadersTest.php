<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use App\Providers\AppServiceProvider;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/** The public website enforces the Content-Security-Policy; the dashboards only report against it (see HostHeaderTest). */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContentSeeder::class);
    }

    protected function tearDown(): void
    {
        Request::setTrustedHosts([]);
        parent::tearDown();
    }

    private function production(): void
    {
        config(['app.url' => 'https://site.example.sa']);
        $this->app->detectEnvironment(fn () => 'production');
        $this->app->getProvider(AppServiceProvider::class)->boot();
    }

    public function test_public_pages_enforce_the_content_security_policy_in_production(): void
    {
        $this->production();

        foreach (['/en', '/ar/consultation'] as $path) {
            $this->get('https://site.example.sa'.$path)->assertOk()
                ->assertHeader('Content-Security-Policy', SecurityHeaders::POLICY)
                ->assertHeaderMissing('Content-Security-Policy-Report-Only');
        }
    }

    public function test_the_policy_is_not_sent_outside_production(): void
    {
        $this->get('/en')->assertOk()
            ->assertHeaderMissing('Content-Security-Policy')
            ->assertHeaderMissing('Content-Security-Policy-Report-Only');
    }

    public function test_pages_do_not_announce_the_php_version(): void
    {
        $this->get('/en')->assertOk()->assertHeaderMissing('X-Powered-By');
    }
}
