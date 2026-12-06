<?php

namespace App\Modules\Kitchen;

use App\Models\User;
use App\Modules\Kitchen\Realtime\TenantChannels;
use App\Modules\ModuleServiceProvider;
use Illuminate\Support\Facades\Broadcast;

final class KitchenServiceProvider extends ModuleServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        parent::boot();

        Broadcast::channel(TenantChannels::ORDERS_PATTERN, fn (User $user, int $tenantId): bool => TenantChannels::canAccessOrders($user, $tenantId));
    }

    protected function moduleAlias(): string
    {
        return 'kitchen';
    }
}
