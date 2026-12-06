<?php

namespace App\Modules\Ordering\Listeners;

use App\Models\Order;
use App\Modules\Kitchen\Events\TenantOrderStatusChanged;
use App\Modules\Ordering\Events\OrderTrackingUpdated;
use App\Modules\Ordering\Services\CustomerNotifier;
use App\Modules\Payments\Events\PaymentVerified;

final class NotifyCustomerOfOrderEvents
{
    public function __construct(private CustomerNotifier $notifier) {}

    public function onPaymentVerified(PaymentVerified $event): void
    {
        $order = Order::query()->with('canteen')->find($event->payment->order_id);
        if ($order !== null) {
            $this->notifier->paymentVerified($order);
        }
    }

    public function onTenantOrderStatusChanged(TenantOrderStatusChanged $event): void
    {
        $tenantOrder = $event->tenantOrder->loadMissing(['order', 'tenant']);
        OrderTrackingUpdated::dispatch((string) $tenantOrder->order->public_id, (string) $tenantOrder->tenant?->display_name, (string) $tenantOrder->status);
        $this->notifier->statusChanged($tenantOrder);
    }
}
