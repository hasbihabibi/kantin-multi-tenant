<?php

namespace App\Modules\Payments;

use App\Modules\ModuleServiceProvider;
use App\Modules\Payments\Console\ReprocessFailedSettlements;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Gateways\FakeQrisGateway;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

final class PaymentsServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PaymentGateway::class, fn (): FakeQrisGateway => new FakeQrisGateway(
            unavailable: (bool) config('services.qris.fake_unavailable'),
        ));
    }

    public function boot(): void
    {
        parent::boot();

        PreventRequestForgery::except('webhooks/*');

        if ($this->app->runningInConsole()) {
            $this->commands([ReprocessFailedSettlements::class]);
        }
    }

    protected function moduleAlias(): string
    {
        return 'payments';
    }
}
