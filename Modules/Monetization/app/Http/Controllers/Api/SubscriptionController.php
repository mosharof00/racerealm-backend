<?php

namespace Modules\Monetization\Http\Controllers\Api;

use App\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\Monetization\Models\Plan;
use Modules\Monetization\Models\Subscription;
use Modules\Monetization\Services\Api\AppleSubscriptionService;
use Modules\Monetization\Services\Api\GoogleSubscriptionService;
use Modules\Monetization\Services\Api\SubscriptionManagerService;

class SubscriptionController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected AppleSubscriptionService $appleService,
        protected GoogleSubscriptionService $googleService,
        protected SubscriptionManagerService $subscriptionManager
    ) {}

    /**
     * Verify an Apple App Store receipt.
     */
    public function verifyApple(Request $request): JsonResponse
    {
        // Removed plan_slug. The frontend only needs to send the receipt.
        $request->validate([
            'receipt_data' => 'required|string',
        ]);

        try {
            $verifiedData = $this->appleService->verifyReceipt($request->receipt_data);

            if (! $verifiedData) {
                return $this->error('Invalid Apple receipt', 400);
            }

            // Securely resolve the Plan using the Product ID from Apple's servers
            $plan = Plan::where('apple_product_id', $verifiedData->productId)->first();

            if (! $plan) {
                return $this->error('Plan not found for this product', 404);
            }

            $subscription = $this->subscriptionManager->activateSubscription(
                $request->user(),
                $plan,
                'apple',
                $verifiedData
            );

            return $this->success($subscription, 'Apple subscription activated successfully.');
        } catch (Exception $e) {
            Log::error('Apple Verification Error: '.$e->getMessage());

            return $this->error('Server error during Apple verification');
        }
    }

    /**
     * Verify a Google Play purchase token.
     */
    public function verifyGoogle(Request $request): JsonResponse
    {
        // Removed plan_slug.
        $request->validate([
            'item_id' => 'required|string',
            'purchase_token' => 'required|string',
        ]);

        try {
            $verifiedData = $this->googleService->verifyPurchase($request->item_id, $request->purchase_token);

            if (! $verifiedData) {
                return $this->error('Invalid Google purchase token', 400);
            }

            // Securely resolve the Plan using the Product ID from Google's servers
            $plan = Plan::where('google_product_id', $verifiedData->productId)->first();

            if (! $plan) {
                return $this->error('Plan not found for this product', 404);
            }

            $subscription = $this->subscriptionManager->activateSubscription(
                $request->user(),
                $plan,
                'google',
                $verifiedData
            );

            return $this->success($subscription, 'Google subscription activated successfully.');
        } catch (Exception $e) {
            Log::error('Google Verification Error: '.$e->getMessage());

            return $this->error('Server error during Google verification');
        }
    }

    /**
     * Cancel the user's active subscription (local state change).
     */
    public function cancel(Request $request): JsonResponse
    {
        try {
            $subscription = Subscription::where('user_id', $request->user()->id)
                ->where('status', 'active')
                ->first();

            if (! $subscription) {
                return $this->error('No active subscription found', 404);
            }

            $subscription->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
            ]);

            return $this->success($subscription, 'Subscription marked as cancelled.');
        } catch (Exception $e) {
            Log::error('Cancel Subscription Error: '.$e->getMessage());

            return $this->error('An error occurred while cancelling subscription');
        }
    }
}
