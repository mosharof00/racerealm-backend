<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Services\CheckoutService;

class CheckoutApiController extends Controller
{
    public function __construct(private readonly CheckoutService $checkoutService) {}

    /**
     * Process checkout for active shopping cart.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'payment_method' => ['required', 'string'],
            'sku' => ['nullable', 'array'],
            'sku.*.code' => ['required_with:sku', 'string'],
            'sku.*.quantity' => ['nullable', 'integer', 'min:1'],
            'shipping_address' => ['nullable', 'array'],
            'billing_address' => ['nullable', 'array'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $paymentMethod = $request->input('payment_method');

            if ($paymentMethod === 'stripe') {
                $stripeData = $this->checkoutService->initiateStripeCheckout(
                    $request->user(),
                    $request->all()
                );

                return $this->success($stripeData, 'Stripe checkout session initialized successfully.');
            }

            $order = $this->checkoutService->processCheckout(
                $request->user(),
                $request->all()
            );

            $returnData = [
                'uid' => $order->uid,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'payment_method' => $order->payment_method,
                'subtotal' => $order->subtotal,
                'discount_amount' => $order->discount_amount,
                'tax_amount' => $order->tax_amount,
                'shipping_amount' => $order->shipping_amount,
                'total' => $order->total,
                'shipping_address' => $order->shipping_address,
                'billing_address' => $order->billing_address,
                'note' => $order->note,
                'placed_at' => $order->placed_at?->toIso8601String() ?? $order->created_at->toIso8601String(),
                'items' => $order->items->map(function ($item) {
                    return [
                        'name' => $item->name_snapshot,
                        'sku' => $item->sku_snapshot,
                        'unit_price' => $item->unit_price,
                        'points_price' => $item->points_price,
                        'quantity' => $item->quantity,
                        'line_total' => $item->line_total,
                        'featured_image_full_url' => $item->product?->featured_image_full_url,
                    ];
                })->values(),
            ];

            return $this->success($returnData, 'Order placed successfully!');
        } catch (Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }
}
