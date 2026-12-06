<?php

namespace Tests\Feature;

use App\Models\Canteen;
use App\Models\Tenant;
use App\Models\TenantBalance;
use App\Models\User;
use App\Modules\Payments\Exceptions\WithdrawalException;
use App\Modules\Payments\Services\WithdrawalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WithdrawalServiceTest extends TestCase
{
    use RefreshDatabase;

    private function seedBalance(Tenant $tenant, int $amount): void
    {
        DB::table('tenant_balances')->insert([
            'tenant_id' => $tenant->id,
            'available_amount' => $amount,
            'held_amount' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_request_holds_balance_and_mark_paid_clears_held(): void
    {
        $canteen = Canteen::factory()->create();
        $tenant = Tenant::factory()->create(['canteen_id' => $canteen->id]);
        $user = User::factory()->create(['role' => 'tenant', 'status' => 'active']);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->seedBalance($tenant, 100000);

        $service = app(WithdrawalService::class);
        $wd = $service->request($tenant, $user, 40000, [
            'bank_name' => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'Warung Bu Rina',
        ]);

        $balance = TenantBalance::query()->find($tenant->id);
        $this->assertSame(60000, (int) $balance->available_amount);
        $this->assertSame(40000, (int) $balance->held_amount);

        $service->markPaid($wd, $admin, 'TRF-001');
        $balance->refresh();
        $this->assertSame(60000, (int) $balance->available_amount);
        $this->assertSame(0, (int) $balance->held_amount);
        $this->assertSame('paid', $wd->fresh()->status);
    }

    public function test_reject_restores_available_balance(): void
    {
        $canteen = Canteen::factory()->create();
        $tenant = Tenant::factory()->create(['canteen_id' => $canteen->id]);
        $user = User::factory()->create(['role' => 'tenant', 'status' => 'active']);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->seedBalance($tenant, 50000);

        $service = app(WithdrawalService::class);
        $wd = $service->request($tenant, $user, 30000, [
            'bank_name' => 'BRI',
            'account_number' => '987654',
            'account_holder' => 'Kopi Serambi',
        ]);

        $service->reject($wd, $admin, 'Nomor rekening tidak valid');
        $balance = TenantBalance::query()->find($tenant->id);
        $this->assertSame(50000, (int) $balance->available_amount);
        $this->assertSame(0, (int) $balance->held_amount);
        $this->assertSame('rejected', $wd->fresh()->status);
    }

    public function test_insufficient_balance_is_rejected(): void
    {
        $canteen = Canteen::factory()->create();
        $tenant = Tenant::factory()->create(['canteen_id' => $canteen->id]);
        $user = User::factory()->create(['role' => 'tenant', 'status' => 'active']);
        $this->seedBalance($tenant, 15000);

        $this->expectException(WithdrawalException::class);
        app(WithdrawalService::class)->request($tenant, $user, 20000, [
            'bank_name' => 'BCA',
            'account_number' => '123',
            'account_holder' => 'Test',
        ]);
    }
}
