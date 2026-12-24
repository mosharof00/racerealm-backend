<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Services\CheckoutService;

class CheckoutApiController extends Controller
{
    public function __construct(private readonly CheckoutService $checkoutService) {}

    /**
     * Place an order from the cart, or from an sku list for "Buy now".
     */
    public function store(Request $request): JsonResponse
    {
        $needsAddress = (bool) config('ecommerce.delivery_enabled', true);
        $address = $needsAddress ? 'required' : 'nullable';

        $data = $request->validate([
            'payment_method' => ['required', 'string', 'in:stripe,points,cash'],
            'use_points' => ['nullable', 'boolean'],
            'sku' => ['nullable', 'array', 'max:50'],
            'sku.*.code' => ['required_with:sku', 'string'],
            'sku.*.quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
            'shipping_address' => [$address, 'array'],
            'shipping_address.name' => [$address, 'string', 'max:120'],
            'shipping_address.phone' => [$address, 'string', 'max:40'],
            'shipping_address.address_line' => [$address, 'string', 'max:255'],
            'shipping_address.city' => [$address, 'string', 'max:120'],
            'shipping_address.state' => ['nullable', 'string', 'max:120'],
            'shipping_address.postal_code' => [$address, 'string', 'max:20'],
            'shipping_address.country' => [$address, 'string', 'max:80'],
            'billing_address' => ['nullable', 'array'],
            'note' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'payment_method.in' => 'Choose card or points.',
            'shipping_address.*.required' => 'Fill in your delivery address.',
            'shipping_address.required' => 'Fill in your delivery address.',
        ]);

        $result = $this->checkoutService->checkout($request->user(), $data);

        return $this->success($result, $result['requires_payment'] ? 'Complete the payment to place your order.' : 'Order placed successfully!', 201);
    }

    /**
     * Check a card payment with Stripe after the payment sheet closes.
     */
    public function confirmPayment(Request $request, string $uid): JsonResponse
    {
        $order = $this->checkoutService->confirmPayment($request->user(), $uid);

        return $this->success($order, $order['payment_status'] === 'paid' ? 'Payment received. Your order is placed.' : 'Your payment is still processing.');
    }
}
