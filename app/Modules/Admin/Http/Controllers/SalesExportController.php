<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Canteen;
use App\Modules\Admin\Services\SalesReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class SalesExportController extends Controller
{
    public function __invoke(Request $request, SalesReportService $reports): StreamedResponse
    {
        $canteen = Canteen::query()->findOrFail((int) $request->query('canteen_id', Canteen::query()->value('id')));
        $from = CarbonImmutable::parse((string) $request->query('from', now()->startOfMonth()->toDateString()))->startOfDay();
        $until = CarbonImmutable::parse((string) $request->query('until', now()->toDateString()))->endOfDay();

        $rows = $reports->perTenant($canteen->id, $from, $until);
        $filename = sprintf('laporan-penjualan-%s-%s.csv', $from->format('Ymd'), $until->format('Ymd'));

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['Tenant', 'Jumlah Pesanan', 'Omzet Kotor', 'Komisi', 'Netto Tenant', 'Pajak', 'Biaya Layanan']);
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row->tenant_name,
                    $row->order_count,
                    $row->gross_sales,
                    $row->commission_total,
                    $row->net_sales,
                    $row->tax_total,
                    $row->service_fee_total,
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
