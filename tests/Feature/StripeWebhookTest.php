<?php

use App\Models\Event;
use Database\Seeders\LocalRaceDemoSeeder;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Ecommerce\Models\Order;

const STRIPE_TEST_WEBHOOK_SECRET = 'whsec_test_race_realm';

beforeEach(function (): void {
    config([
        'auth.demo_password' => Str::random(24),
        'services.stripe.webhook_secret' => STRIPE_TEST_WEBHOOK_SECRET,
    ]);
    $this->seed(LocalRaceDemoSeeder::class);

    $event = Event::query()->where('slug', 'local-android-5k')->firstOrFail();
    $this->attendee = $event->attendees()->firstOrFail();
    $this->attendee->update(['race_status' => 'pending_payment', 'bib_number' => null]);
});

function stripePaymentEvent(int $attendeeId, string $type = 'payment_intent.succeeded', array $object = []): string
{
    return json_encode([
        'id' => 'evt_'.Str::random(16),
        'object' => 'event',
        'type' => $type,
        'data' => ['object' => array_merge([
            'id' => 'pi_'.Str::random(16),
            'object' => 'payment_intent',
            'metadata' => ['attendee_id' => (string) $attendeeId],
        ], $object)],
    ]);
}

function stripeSignature(string $payload, string $secret = STRIPE_TEST_WEBHOOK_SECRET): string
{
    $timestamp = time();

    return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
}

function postStripeWebhook(string $payload, ?string $signature): TestResponse
{
    $headers = ['CONTENT_TYPE' => 'application/json'];
    if ($signature !== null) {
        $headers['HTTP_STRIPE_SIGNATURE'] = $signature;
    }

    return test()->call('POST', '/api/v1/stripe/webhook', [], [], [], $headers, $payload);
}

test('an unsigned webhook cannot mark an attendee as paid', function (): void {
    postStripeWebhook(stripePaymentEvent($this->attendee->id), null)->assertStatus(400);

    expect($this->attendee->refresh()->race_status)->toBe('pending_payment');
});

test('an unsigned webhook cannot create a paid shop order', function (): void {
    $payload = stripePaymentEvent($this->attendee->id, object: [
        'metadata' => ['type' => 'shop_order', 'order_uid' => 'ORD-FORGED'],
    ]);

    postStripeWebhook($payload, null)->assertStatus(400);

    expect(Order::query()->count())->toBe(0);
});

test('a webhook signed with the wrong secret is rejected, even in debug mode', function (): void {
    config(['app.debug' => true]);
    $payload = stripePaymentEvent($this->attendee->id);

    postStripeWebhook($payload, stripeSignature($payload, 'whsec_attacker'))->assertStatus(400);

    expect($this->attendee->refresh()->race_status)->toBe('pending_payment');
});

test('a tampered payload with a reused signature is rejected', function (): void {
    $signature = stripeSignature(stripePaymentEvent(999999));

    postStripeWebhook(stripePaymentEvent($this->attendee->id), $signature)->assertStatus(400);

    expect($this->attendee->refresh()->race_status)->toBe('pending_payment');
});

test('webhooks are refused when no signing secret is configured', function (): void {
    config(['services.stripe.webhook_secret' => null]);
    $payload = stripePaymentEvent($this->attendee->id);

    postStripeWebhook($payload, stripeSignature($payload))->assertStatus(503);

    expect($this->attendee->refresh()->race_status)->toBe('pending_payment');
});

test('a correctly signed payment registers the attendee once', function (): void {
    $payload = stripePaymentEvent($this->attendee->id);

    postStripeWebhook($payload, stripeSignature($payload))->assertOk();
    postStripeWebhook($payload, stripeSignature($payload))->assertOk();

    $attendee = $this->attendee->refresh();
    expect($attendee->race_status)->toBe('registered');
    expect($attendee->attendee_data['payment_status'])->toBe('paid');
});

test('a completed checkout session that is not yet paid does not register the attendee', function (): void {
    $payload = stripePaymentEvent($this->attendee->id, 'checkout.session.completed', [
        'object' => 'checkout.session',
        'payment_status' => 'unpaid',
    ]);

    postStripeWebhook($payload, stripeSignature($payload))
        ->assertOk()
        ->assertJsonPath('data.handled', false);

    expect($this->attendee->refresh()->race_status)->toBe('pending_payment');
});

test('a paid checkout session registers the attendee', function (): void {
    $payload = stripePaymentEvent($this->attendee->id, 'checkout.session.completed', [
        'object' => 'checkout.session',
        'payment_status' => 'paid',
    ]);

    postStripeWebhook($payload, stripeSignature($payload))->assertOk();

    expect($this->attendee->refresh()->race_status)->toBe('registered');
});
