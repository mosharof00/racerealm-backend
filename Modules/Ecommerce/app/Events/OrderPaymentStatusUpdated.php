<?php

namespace Modules\Ecommerce\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Ecommerce\Models\Order;

class OrderPaymentStatusUpdated
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Order $order,
        public ?string $previousPaymentStatus = null,
        public ?string $newPaymentStatus = null,
    ) {}
}
