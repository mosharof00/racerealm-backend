<?php

namespace Tests\Support;

use App\Services\Payments\StripeGateway;
use Illuminate\Support\Str;
use Stripe\PaymentIntent;

/**
 * In-memory Stripe stand-in: records created PaymentIntents and lets a test
 * set the status Stripe would report for them.
 */
class FakeStripeGateway extends StripeGateway
{
    /** @var array<string, array<string, mixed>> */
    public array $intents = [];

    public int $created = 0;

    public function isConfigured(): bool
    {
        return true;
    }

    public function publishableKey(): ?string
    {
        return 'pk_test_fake';
    }

    public function createPaymentIntent(array $params): PaymentIntent
    {
        $this->created++;
        $id = 'pi_'.Str::random(14);
        $this->intents[$id] = [
            'id' => $id,
            'object' => 'payment_intent',
            'client_secret' => $id.'_secret_'.Str::random(8),
            'amount' => $params['amount'],
            'status' => 'requires_payment_method',
            'metadata' => $params['metadata'],
        ];

        return PaymentIntent::constructFrom($this->intents[$id]);
    }

    public function retrievePaymentIntent(string $paymentIntentId): PaymentIntent
    {
        return PaymentIntent::constructFrom($this->intents[$paymentIntentId]);
    }

    public function setStatus(string $paymentIntentId, string $status): void
    {
        $this->intents[$paymentIntentId]['status'] = $status;
    }
}
