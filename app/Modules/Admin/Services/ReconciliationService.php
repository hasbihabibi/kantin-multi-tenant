<?php

namespace App\Modules\Admin\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class ReconciliationService
{
    /**
     * Memeriksa keseimbangan antara total pembayaran masuk (paid) dengan total alokasi (tenant + kantin)
     * serta kesesuaian saldo tenant_balances terhadap agregat ledger_entries.
     *
     * @return array{
     *     paid_total: int,
     *     allocated_total: int,
     *     allocation_diff: int,
     *     needs_review_count: int,
     *     settlement_failed_count: int,
     *     balance_mismatches: list<array{tenant_id: int, balance: int, ledger: int}>,
     *     balanced: bool
     * }
     */
    public function summary(int $canteenId, CarbonInterface $from, CarbonInterface $until): array
    {
        $paidTotal = (int) DB::table('payments as p')
            ->join('orders as o', 'o.id', '=', 'p.order_id')
            ->where('o.canteen_id', $canteenId)
            ->where('p.status', 'paid')
            ->whereBetween('p.settled_at', [$from, $until])
            ->sum('p.amount');

        $allocatedTotal = (int) DB::table('payment_allocations as pa')
            ->join('payments as p', 'p.id', '=', 'pa.payment_id')
            ->join('orders as o', 'o.id', '=', 'p.order_id')
            ->where('o.canteen_id', $canteenId)
            ->where('p.status', 'paid')
            ->whereBetween('p.settled_at', [$from, $until])
            ->sum('pa.amount');

        $needsReview = (int) DB::table('payments as p')
            ->join('orders as o', 'o.id', '=', 'p.order_id')
            ->where('o.canteen_id', $canteenId)
            ->where('p.status', 'needs_review')
            ->count();

        $settlementFailed = (int) DB::table('payments as p')
            ->join('orders as o', 'o.id', '=', 'p.order_id')
            ->where('o.canteen_id', $canteenId)
            ->where('p.status', 'settlement_failed')
            ->count();

        $mismatches = [];
        $tenants = DB::table('tenants')->where('canteen_id', $canteenId)->pluck('id');
        foreach ($tenants as $tenantId) {
            $balance = (int) DB::table('tenant_balances')->where('tenant_id', $tenantId)->value('available_amount');
            $ledger = (int) DB::table('ledger_entries')->where('tenant_id', $tenantId)->sum('available_delta');
            if ($balance !== $ledger) {
                $mismatches[] = ['tenant_id' => (int) $tenantId, 'balance' => $balance, 'ledger' => $ledger];
            }
        }

        $diff = $paidTotal - $allocatedTotal;

        return [
            'paid_total' => $paidTotal,
            'allocated_total' => $allocatedTotal,
            'allocation_diff' => $diff,
            'needs_review_count' => $needsReview,
            'settlement_failed_count' => $settlementFailed,
            'balance_mismatches' => $mismatches,
            'balanced' => $diff === 0 && $mismatches === [] && $needsReview === 0 && $settlementFailed === 0,
        ];
    }
}
