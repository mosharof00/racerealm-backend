<?php

namespace Modules\Ecommerce\Listeners;

use App\Enums\NotificationType;
use App\Services\NotificationService;
use Modules\Ecommerce\Events\OrderStatusUpdated;

class SendOrderStatusNotification
{
    /**
     * Handle the event.
     */
    public function handle(OrderStatusUpdated $event): void
    {
        $order = $event->order;
        $user = $order->user;

        if (! $user) {
            return;
        }

        $newStatus = $event->newStatus ?? $order->status;
        $statusTitle = ucfirst($newStatus);

        NotificationService::send(
            user: $user,
            type: NotificationType::Participant,
            title: "Order #{$order->uid} Status Updated",
            body: "Your order #{$order->uid} status has been updated to {$statusTitle}.",
            notificationIcon: '/images/icons/icons8-order-48.png',
            pushTitle: "Order #{$order->uid} Status Updated",
            pushBody: "Your order status is now {$statusTitle}.",
            data: [
                'type' => 'shop_order',
                'order_id' => $order->id,
                'order_uid' => $order->uid,
                'status' => $newStatus,
                'previous_status' => $event->previousStatus,
            ]
        );
    }
}
