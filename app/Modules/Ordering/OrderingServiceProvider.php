<?php

namespace App\Modules\Ordering;

use App\Modules\ModuleServiceProvider;
use App\Modules\Ordering\Console\ReleaseScheduledOrders;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

final class OrderingServiceProvider extends ModuleServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        parent::boot();

        RateLimiter::for('qr-scan', fn (Request $request): Limit => Limit::perMinute(30)->by($request->ip() ?? 'unknown'));
        EncryptCookies::except('order_tracking');

        if ($this->app->runningInConsole()) {
            $this->commands([ReleaseScheduledOrders::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('ordering:release-scheduled')->everyMinute()->withoutOverlapping();
        });
    }

    protected function moduleAlias(): string
    {
        return 'ordering';
    }
}
