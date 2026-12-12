<?php

namespace Modules\Ecommerce\Services;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Ecommerce\Events\OrderPaymentStatusUpdated;
use Modules\Ecommerce\Events\OrderStatusUpdated;
use Modules\Ecommerce\Models\Order;

class OrderService
{
    /**
     * Get paginated orders for admin or user filter.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(int $perPage = 15, array $filters = []): LengthAwarePaginator
    {
        return Order::query()
            ->with(['user:id,first_name,last_name,email', 'items.product:id,name,featured_image'])
            ->when(! empty($filters['user_id']), fn ($q) => $q->where('user_id', $filters['user_id']))
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(! empty($filters['payment_method']), fn ($q) => $q->where('payment_method', $filters['payment_method']))
            ->when(! empty($filters['search']), function ($q) use ($filters) {
                $search = trim((string) $filters['search']);
                $q->where(function ($sub) use ($search) {
                    $sub->where('uid', 'like', "%{$search}%")
                        ->orWhere('transaction_id', 'like', "%{$search}%")
                        ->orWhere('checkout_token', 'like', "%{$search}%")
                        ->orWhere('note', 'like', "%{$search}%")
                        ->orWhereHas('user', function ($u) use ($search) {
                            $u->where('first_name', 'like', "%{$search}%")
                                ->orWhere('last_name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%")
                                ->orWhereRaw("CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) LIKE ?", ["%{$search}%"]);
                        });
                });
            })
            ->orderBy('created_at', 'desc')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Find order by UID.
     */
    public function findByUid(string $uid, ?User $user = null): ?Order
    {
        return Order::query()
            ->where('uid', $uid)
            ->when($user, fn ($q) => $q->where('user_id', $user->id))
            ->with(['user:id,first_name,last_name,email', 'items.product', 'items.variation'])
            ->first();
    }

    /**
     * Update order status.
     */
    public function updateStatus(Order $order, string $status): Order
    {
        $previousStatus = $order->status;
        $order->update(['status' => $status]);

        $freshOrder = $order->fresh(['user', 'items']);

        OrderStatusUpdated::dispatch($freshOrder, $previousStatus, $status);

        return $freshOrder;
    }

    /**
     * Update order payment status.
     */
    public function updatePaymentStatus(Order $order, string $paymentStatus): Order
    {
        $previousPaymentStatus = $order->payment_status;
        $order->update(['payment_status' => $paymentStatus]);

        $freshOrder = $order->fresh(['user', 'items']);

        OrderPaymentStatusUpdated::dispatch($freshOrder, $previousPaymentStatus, $paymentStatus);

        return $freshOrder;
    }
}
