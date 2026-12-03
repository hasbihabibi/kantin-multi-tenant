<?php

namespace App\Modules\Admin\Services;

use App\Models\CommissionScheme;
use App\Models\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class ChangeCommissionSchedule
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(Tenant $tenant, float $commissionRate, CarbonInterface $effectiveAt): CommissionScheme
    {
        return DB::transaction(function () use ($tenant, $commissionRate, $effectiveAt): CommissionScheme {
            CommissionScheme::query()
                ->withoutGlobalScope('tenant')
                ->where('tenant_id', $tenant->id)
                ->where(function ($query) use ($effectiveAt): void {
                    $query->whereNull('valid_to')->orWhere('valid_to', '>', $effectiveAt);
                })
                ->where('valid_from', '<', $effectiveAt)
                ->update(['valid_to' => $effectiveAt]);

            $scheme = new CommissionScheme;
            $scheme->forceFill([
                'tenant_id' => $tenant->id,
                'commission_rate' => $commissionRate,
                'valid_from' => $effectiveAt,
                'valid_to' => null,
            ])->save();

            $this->audit->record(
                'commission_scheme',
                $scheme->id,
                'scheduled',
                null,
                ['commission_rate' => $commissionRate, 'valid_from' => $effectiveAt->toIso8601String()],
                $tenant->id,
                $tenant->canteen_id
            );

            return $scheme;
        });
    }
}
