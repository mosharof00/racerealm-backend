<?php

use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\EventTicket;
use App\Models\Organization;
use App\Models\User;
use App\Services\Payments\StripeGateway;
use Database\Seeders\LocalRaceDemoSeeder;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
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

beforeEach(function (): void {
    config(['auth.demo_password' => Str::random(24)]);
    $this->seed(LocalRaceDemoSeeder::class);

    $this->stripe = new FakeStripeGateway;
    $this->app->instance(StripeGateway::class, $this->stripe);

    $this->event = Event::query()->create([
        'organization_id' => Organization::query()->where('slug', 'local-race-team')->value('id'),
        'slug' => 'paid-city-10k',
        'title' => 'Paid City 10K',
        'type' => 'physical',
        'distance_meters' => 10000,
        'start_date' => now()->addWeek(),
        'end_date' => now()->addWeek()->addDay(),
        'status' => 'publish',
        'visibility' => 'public',
    ]);
    $this->ticket = EventTicket::query()->create([
        'event_id' => $this->event->id,
        'name' => 'Standard entry',
        'price' => '25.00',
        'quantity' => 100,
        'is_free' => false,
        'is_access_open' => true,
    ]);

    $this->participant = User::query()->where('email', 'participant@racerealm.test')->firstOrFail();
    $this->actingAs($this->participant, 'api');
});

function joinPaidEvent(): TestResponse
{
    return test()->postJson('/api/v1/events/paid-city-10k/join', ['ticket_id' => test()->ticket->id]);
}

function confirmPaidEvent(string $paymentIntentId): TestResponse
{
    return test()->postJson('/api/v1/events/paid-city-10k/payment/confirm', ['payment_intent_id' => $paymentIntentId]);
}

function paidAttendee(): EventAttendee
{
    return EventAttendee::query()
        ->where('event_id', test()->event->id)
        ->where('user_id', test()->participant->id)
        ->firstOrFail();
}

test('joining a paid event creates one payment and no web checkout page', function (): void {
    $response = joinPaidEvent()
        ->assertOk()
        ->assertJsonPath('data.payment_required', true)
        ->assertJsonPath('data.publishable_key', 'pk_test_fake')
        ->assertJsonMissingPath('data.checkout_url');

    $paymentIntentId = $response->json('data.payment_intent_id');
    expect($this->stripe->intents[$paymentIntentId]['amount'])->toBe(2500);
    expect(paidAttendee()->race_status)->toBe('pending_payment');
    expect(paidAttendee()->attendee_data['payment_intent_id'])->toBe($paymentIntentId);
});

test('retrying the join reuses the open payment instead of creating a second charge', function (): void {
    $first = joinPaidEvent()->assertOk()->json('data.payment_intent_id');
    $second = joinPaidEvent()->assertOk()->json('data.payment_intent_id');

    expect($second)->toBe($first);
    expect($this->stripe->created)->toBe(1);
});

test('a succeeded payment registers the participant once, however often it is confirmed', function (): void {
    $paymentIntentId = joinPaidEvent()->json('data.payment_intent_id');
    $this->stripe->setStatus($paymentIntentId, 'succeeded');

    confirmPaidEvent($paymentIntentId)
        ->assertOk()
        ->assertJsonPath('data.is_joined', true)
        ->assertJsonPath('data.payment_status', 'paid');
    confirmPaidEvent($paymentIntentId)->assertOk()->assertJsonPath('data.is_joined', true);

    expect(paidAttendee()->race_status)->toBe('registered');
    expect($this->ticket->refresh()->sold_count)->toBe(1);
});

test('a payment that is still settling reports processing without registering', function (): void {
    $paymentIntentId = joinPaidEvent()->json('data.payment_intent_id');
    $this->stripe->setStatus($paymentIntentId, 'processing');

    confirmPaidEvent($paymentIntentId)
        ->assertOk()
        ->assertJsonPath('data.is_joined', false)
        ->assertJsonPath('data.payment_status', 'processing');

    expect(paidAttendee()->race_status)->toBe('pending_payment');
});

test('an unpaid or cancelled payment cannot be confirmed', function (): void {
    $paymentIntentId = joinPaidEvent()->json('data.payment_intent_id');

    confirmPaidEvent($paymentIntentId)->assertStatus(402);

    expect(paidAttendee()->race_status)->toBe('pending_payment');
});

test('a payment from another registration cannot be used to join', function (): void {
    joinPaidEvent();
    $otherPaymentId = $this->stripe->createPaymentIntent([
        'amount' => 2500,
        'metadata' => ['attendee_id' => '999999'],
    ])->id;
    $this->stripe->setStatus($otherPaymentId, 'succeeded');

    confirmPaidEvent($otherPaymentId)->assertStatus(422);

    expect(paidAttendee()->race_status)->toBe('pending_payment');
});

test('a payment for the wrong amount cannot be used to join', function (): void {
    $paymentIntentId = joinPaidEvent()->json('data.payment_intent_id');
    $this->stripe->intents[$paymentIntentId]['amount'] = 50;
    $this->stripe->setStatus($paymentIntentId, 'succeeded');

    confirmPaidEvent($paymentIntentId)->assertStatus(422);

    expect(paidAttendee()->race_status)->toBe('pending_payment');
});

test('joining fails clearly when Stripe is not configured, without registering', function (): void {
    $this->app->instance(StripeGateway::class, new StripeGateway);
    config(['services.stripe.secret' => null]);

    joinPaidEvent()->assertStatus(503);

    expect(paidAttendee()->race_status)->toBe('pending_payment');
});

test('the old demo and web success payment routes no longer exist', function (): void {
    $this->postJson('/api/v1/events/payment/demo', ['attendee_id' => 1])->assertNotFound();
    $this->getJson('/api/v1/events/payment/success?session_id=cs_x&attendee_id=1')->assertNotFound();
});
