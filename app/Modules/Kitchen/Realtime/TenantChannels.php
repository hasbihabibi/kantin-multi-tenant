<?php

namespace App\Modules\Kitchen\Realtime;

use App\Models\User;
use App\Models\UserTenantRole;

final class TenantChannels
{
    public const ORDERS_PATTERN = 'tenant.{tenantId}.orders';

    public static function orders(int $tenantId): string
    {
        return 'tenant.'.$tenantId.'.orders';
    }

    public static function canAccessOrders(User $user, int $tenantId): bool
    {
        return UserTenantRole::query()
            ->where('user_id', $user->id)
            ->where('tenant_id', $tenantId)
            ->exists();
    }
}
