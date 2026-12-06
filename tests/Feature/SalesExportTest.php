<?php

namespace Tests\Feature;

use App\Models\Canteen;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_download_sales_csv(): void
    {
        $canteen = Canteen::factory()->create();
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active', 'email_verified_at' => now()]);

        $response = $this->actingAs($admin)->get(route('admin.reports.sales.export', ['canteen_id' => $canteen->id]));
        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));
    }
}
