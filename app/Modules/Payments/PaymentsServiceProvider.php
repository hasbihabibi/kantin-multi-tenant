<?php

namespace App\Modules\Payments;

use App\Modules\ModuleServiceProvider;
use App\Modules\Payments\Console\ReprocessFailedSettlements;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Gateways\FakeQrisGateway;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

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

        RateLimiter::for('qris-webhook', fn (Request $request): Limit => Limit::perMinute(120)->by($request->ip() ?? 'unknown'));
    }

    protected function moduleAlias(): string
    {
        return 'payments';
    }
}
