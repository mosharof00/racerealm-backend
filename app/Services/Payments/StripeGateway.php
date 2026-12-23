<?php

namespace App\Services\Payments;

use App\Exceptions\ApiException;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\ApiErrorException;
use Stripe\PaymentIntent;
use Stripe\StripeClient;

/**
 * Thin wrapper around the Stripe SDK so payment flows have one place to
 * reach Stripe, and tests can replace it without network access.
 */
class StripeGateway
{
    public function isConfigured(): bool
    {
        return filled(config('services.stripe.secret'));
    }

    public function publishableKey(): ?string
    {
        $key = config('services.stripe.key');

        return filled($key) ? (string) $key : null;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function createPaymentIntent(array $params): PaymentIntent
    {
        try {
            return $this->client()->paymentIntents->create($params);
        } catch (ApiErrorException $e) {
            Log::error('Stripe PaymentIntent creation failed: '.$e->getMessage());

            throw $this->unavailable();
        }
    }

    public function retrievePaymentIntent(string $paymentIntentId): PaymentIntent
    {
        try {
            return $this->client()->paymentIntents->retrieve($paymentIntentId);
        } catch (ApiErrorException $e) {
            Log::error('Stripe PaymentIntent retrieval failed: '.$e->getMessage());

            throw $this->unavailable();
        }
    }

    private function client(): StripeClient
    {
        if (! $this->isConfigured()) {
            Log::error('Stripe request refused: STRIPE_SECRET is not configured.');

            throw $this->unavailable();
        }

        return new StripeClient((string) config('services.stripe.secret'));
    }

    private function unavailable(): ApiException
    {
        return new ApiException('Payments are temporarily unavailable. Please try again later.', 503);
    }
}
