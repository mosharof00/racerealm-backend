<?php

namespace Modules\Ecommerce\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Services\OrderService;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orderService) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['search', 'status', 'payment_method']);
        $orders = $this->orderService->paginate(15, $filters);

        return Inertia::render('orders/index', [
            'orders' => $orders,
            'filters' => $filters,
        ]);
    }

    public function show(string $uid): Response
    {
        $order = $this->orderService->findByUid($uid);

        if (! $order) {
            abort(404, 'Order not found');
        }

        return Inertia::render('orders/show', [
            'order' => $order,
        ]);
    }

    public function updateStatus(Request $request, Order $order): RedirectResponse
    {
        $request->validate([
            'status' => ['required', 'string', 'in:pending,processing,shipped,delivered,cancelled,refunded'],
        ]);

        $this->orderService->updateStatus($order, $request->input('status'));

        return back()->with('success', "Order status updated to {$request->input('status')}.");
    }

    public function updatePaymentStatus(Request $request, Order $order): RedirectResponse
    {
        $request->validate([
            'payment_status' => ['required', 'string', 'in:unpaid,pending,paid,refunded,failed'],
        ]);

        $this->orderService->updatePaymentStatus($order, $request->input('payment_status'));

        return back()->with('success', "Payment status updated to {$request->input('payment_status')}.");
    }
}
