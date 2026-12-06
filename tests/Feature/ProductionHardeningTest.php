<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_reports_ok_and_includes_security_headers(): void
    {
        $response = $this->get(route('health'));

        $response->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database', true)
            ->assertJsonPath('checks.redis', true)
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_production_check_fails_when_debug_is_enabled(): void
    {
        config([
            'app.env' => 'local',
            'app.debug' => true,
            'queue.default' => 'sync',
        ]);

        $this->artisan('app:production-check')->assertFailed();
    }

    public function test_production_check_passes_when_all_production_configs_are_valid(): void
    {
        config([
            'app.env' => 'production',
            'app.debug' => false,
            'app.key' => 'base64:testkey12345678901234567890123456789012=',
            'services.qris.webhook_secret' => 'prod-secret-key',
            'queue.default' => 'redis',
            'session.encrypt' => true,
        ]);

        $this->artisan('app:production-check')->assertSuccessful();
    }
}
