<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Services\CheckoutService;

class OrderApiController extends Controller
{
    public function __construct(private readonly CheckoutService $checkoutService) {}

    /**
     * The buyer's orders, newest first. Card orders that were never paid
     * (the payment sheet was closed) are left out.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('per_page', 15), 1), 50);

        $orders = $this->visibleOrders($request)
            ->with('items.product', 'items.variation')
            ->latest('id')
            ->paginate($perPage);

        return $this->success([
            'orders' => collect($orders->items())->map(fn (Order $o) => $this->checkoutService->formatOrder($o))->all(),
            'pagination' => [
                'total' => $orders->total(),
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
            ],
        ], 'Orders retrieved successfully.');
    }

    public function show(Request $request, string $uid): JsonResponse
    {
        $order = Order::query()->where('user_id', $request->user()->id)->where('uid', $uid)->first();

        if (! $order) {
            return $this->error('Order not found.', 404);
        }

        return $this->success($this->checkoutService->formatOrder($order), 'Order details retrieved successfully.');
    }

    /**
     * @return Builder<Order>
     */
    private function visibleOrders(Request $request): Builder
    {
        return Order::query()
            ->where('user_id', $request->user()->id)
            ->where(fn (Builder $q) => $q->where('payment_method', '!=', 'stripe')->orWhere('payment_status', 'paid'));
    }
}
