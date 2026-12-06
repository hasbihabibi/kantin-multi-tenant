<?php

namespace App\Modules\Ordering;

use App\Modules\Kitchen\Events\TenantOrderStatusChanged;
use App\Modules\ModuleServiceProvider;
use App\Modules\Ordering\Console\ReleaseScheduledOrders;
use App\Modules\Ordering\Contracts\NotificationGateway;
use App\Modules\Ordering\Gateways\FakeWhatsAppGateway;
use App\Modules\Ordering\Listeners\NotifyCustomerOfOrderEvents;
use App\Modules\Ordering\Realtime\CustomerChannelUser;
use App\Modules\Ordering\Realtime\OrderChannels;
use App\Modules\Payments\Events\PaymentVerified;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;

final class OrderingServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->bind(NotificationGateway::class, fn (): FakeWhatsAppGateway => new FakeWhatsAppGateway(
            unavailable: (bool) config('services.whatsapp.fake_unavailable'),
        ));
    }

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

        Broadcast::channel(OrderChannels::PATTERN, fn (mixed $user, string $publicId): bool => $user instanceof CustomerChannelUser
            && OrderChannels::canTrack($user, $publicId, is_string($token = request()->cookie('order_tracking')) ? $token : null));

        Event::listen(PaymentVerified::class, [NotifyCustomerOfOrderEvents::class, 'onPaymentVerified']);
        Event::listen(TenantOrderStatusChanged::class, [NotifyCustomerOfOrderEvents::class, 'onTenantOrderStatusChanged']);
    }

    protected function moduleAlias(): string
    {
        return 'ordering';
    }
}
