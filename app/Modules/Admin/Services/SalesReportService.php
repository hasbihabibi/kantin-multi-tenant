<?php

namespace App\Modules\Admin\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class SalesReportService
{
    /**
     * Ringkasan penjualan per tenant untuk rentang tanggal tertentu (hanya pesanan berstatus paid).
     *
     * @return Collection<int, object>
     */
    public function perTenant(int $canteenId, CarbonInterface $from, CarbonInterface $until, ?int $tenantId = null): Collection
    {
        return DB::table('tenant_orders as to')
            ->join('orders as o', 'o.id', '=', 'to.order_id')
            ->join('tenants as t', 't.id', '=', 'to.tenant_id')
            ->where('o.canteen_id', $canteenId)
            ->where('o.status', 'paid')
            ->where('to.status', '!=', 'cancelled')
            ->whereBetween('o.placed_at', [$from, $until])
            ->when($tenantId !== null, fn ($q) => $q->where('to.tenant_id', $tenantId))
            ->groupBy('to.tenant_id', 't.display_name')
            ->orderBy('t.display_name')
            ->get([
                'to.tenant_id',
                't.display_name as tenant_name',
                DB::raw('COUNT(to.id) as order_count'),
                DB::raw('SUM(to.subtotal_amount) as gross_sales'),
                DB::raw('SUM(to.commission_amount) as commission_total'),
                DB::raw('SUM(to.net_amount) as net_sales'),
                DB::raw('SUM(to.tax_amount) as tax_total'),
                DB::raw('SUM(to.service_fee_amount) as service_fee_total'),
            ]);
    }
}
