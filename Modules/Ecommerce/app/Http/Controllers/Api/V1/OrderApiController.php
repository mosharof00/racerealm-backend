<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Services\OrderService;

class OrderApiController extends Controller
{
    public function __construct(private readonly OrderService $orderService) {}

    /**
     * Get participant's orders list.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = min((int) $request->query('per_page', 15), 50);
        $orders = $this->orderService->paginate($perPage, ['user_id' => $request->user()->id]);

        return $this->success($orders, 'Orders retrieved successfully.');
    }

    /**
     * Get participant's order details by UID.
     */
    public function show(Request $request, string $uid): JsonResponse
    {
        $order = $this->orderService->findByUid($uid, $request->user());

        if (! $order) {
            return $this->error('Order not found.', 404);
        }

        return $this->success($order, 'Order details retrieved successfully.');
    }
}
