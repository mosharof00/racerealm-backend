<?php

use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\Organization;
use App\Models\PromoCode;
use App\Models\User;
use App\Services\Payments\StripeGateway;
use Database\Seeders\LocalRaceDemoSeeder;
use Illuminate\Support\Str;
use Tests\Support\FakeStripeGateway;

beforeEach(function (): void {
    config(['auth.demo_password' => Str::random(24)]);
    $this->seed(LocalRaceDemoSeeder::class);

    $this->stripe = new FakeStripeGateway;
    $this->app->instance(StripeGateway::class, $this->stripe);

    $this->organizer = User::query()->where('email', 'organizer@racerealm.test')->firstOrFail();
    $this->participant = User::query()->where('email', 'participant@racerealm.test')->firstOrFail();
    $this->event = Event::query()->where('slug', 'local-winter-half')->firstOrFail();
    $this->ticket = $this->event->tickets()->firstOrFail();
});

function otherOrganizationEvent(): Event
{
    $owner = User::factory()->create();
    $organization = Organization::query()->create([
        'owner_id' => $owner->id,
        'name' => 'Other Race Team',
        'slug' => 'other-race-team',
        'email' => 'other-team@racerealm.test',
        'status' => 'active',
    ]);

    return Event::query()->create([
        'organization_id' => $organization->id,
        'slug' => 'other-team-5k',
        'title' => 'Other Team 5K',
        'type' => 'physical',
        'distance_meters' => 5000,
        'start_date' => now()->addWeek(),
        'end_date' => now()->addWeek(),
        'status' => 'publish',
        'visibility' => 'public',
    ]);
}

function promoPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Spring sale',
        'code' => 'spring25',
        'discount_type' => 'percentage',
        'discount_value' => 25,
        'max_uses' => 10,
        'apply_to' => 'single',
        'event_slugs' => ['local-winter-half'],
    ], $overrides);
}

test('an organizer creates a code for their own event and it is stored in capitals', function (): void {
    $this->actingAs($this->organizer, 'api')
        ->postJson('/api/v1/promo-codes', promoPayload())
        ->assertCreated()
        ->assertJsonPath('data.code', 'SPRING25')
        ->assertJsonPath('data.events.0.slug', 'local-winter-half');

    $this->postJson('/api/v1/promo-codes', promoPayload(['code' => ' Spring25 ']))
        ->assertUnprocessable()
        ->assertSee('This promo code already exists.');
});

test('an organizer cannot attach another organizer\'s event or give more than 100% off', function (): void {
    $other = otherOrganizationEvent();
    $this->actingAs($this->organizer, 'api');

    $this->postJson('/api/v1/promo-codes', promoPayload(['event_slugs' => [$other->slug]]))
        ->assertUnprocessable();
    $this->postJson('/api/v1/promo-codes', promoPayload(['discount_value' => 150]))
        ->assertUnprocessable();

    $this->putJson('/api/v1/promo-codes/local10', ['apply_to' => 'multiple', 'event_slugs' => ['local-winter-half', $other->slug]])
        ->assertUnprocessable();

    expect(PromoCode::query()->where('code', 'SPRING25')->exists())->toBeFalse();
    expect(PromoCode::query()->where('code', 'LOCAL10')->value('apply_to'))->toBe('all');
});

test('checking a code prices the chosen ticket without using the code up', function (): void {
    $this->actingAs($this->participant, 'api');

    $this->postJson('/api/v1/promo-codes/validate', ['code' => 'local10', 'event_slug' => 'local-winter-half', 'ticket_id' => $this->ticket->id])
        ->assertOk()
        ->assertJsonPath('data.code', 'LOCAL10')
        ->assertJsonPath('data.original_price', '30.00')
        ->assertJsonPath('data.discount_amount', '3.00')
        ->assertJsonPath('data.final_price', '27.00');

    $this->postJson('/api/v1/promo-codes/apply', ['code' => 'RUNFREE', 'event_slug' => 'local-winter-half'])
        ->assertOk()
        ->assertJsonPath('data.final_price', '0.00');

    expect(PromoCode::query()->where('code', 'RUNFREE')->value('used_count'))->toBe(0);
});

test('a code only works on events of the organizer who made it', function (): void {
    $other = otherOrganizationEvent();
    $this->actingAs($this->participant, 'api');

    $this->postJson('/api/v1/promo-codes/validate', ['code' => 'LOCAL10', 'event_slug' => $other->slug])
        ->assertNotFound()
        ->assertJsonPath('message', 'Invalid promo code.');
    $this->postJson("/api/v1/events/{$other->slug}/join", ['promo_code' => 'LOCAL10'])
        ->assertNotFound();

    $this->postJson('/api/v1/promo-codes/validate', ['code' => 'RUNFREE', 'event_slug' => 'local-android-5k'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'This promo code does not apply to this event.');
});

test('a 100% code registers the runner for free and counts one use', function (): void {
    $this->actingAs($this->participant, 'api')
        ->postJson('/api/v1/events/local-winter-half/join', ['ticket_id' => $this->ticket->id, 'promo_code' => 'runfree'])
        ->assertOk()
        ->assertJsonPath('data.is_joined', true)
        ->assertJsonPath('data.payment_required', false)
        ->assertJsonPath('data.final_price', '0.00');

    $attendee = EventAttendee::query()->where('event_id', $this->event->id)->where('user_id', $this->participant->id)->firstOrFail();
    expect($attendee->race_status)->toBe('registered');
    expect($attendee->attendee_data['promo_code'])->toBe('RUNFREE');
    expect(PromoCode::query()->where('code', 'RUNFREE')->value('used_count'))->toBe(1);
    expect($this->stripe->created)->toBe(0);
});

test('a code that has run out cannot be used to register', function (): void {
    PromoCode::query()->where('code', 'RUNFREE')->update(['max_uses' => 1, 'used_count' => 1]);

    $this->actingAs($this->participant, 'api')
        ->postJson('/api/v1/events/local-winter-half/join', ['ticket_id' => $this->ticket->id, 'promo_code' => 'RUNFREE'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'This promo code is expired or inactive.');

    expect(EventAttendee::query()->where('event_id', $this->event->id)->exists())->toBeFalse();
});

test('a discount on a paid ticket charges the lower price and counts the use once paid', function (): void {
    $this->actingAs($this->participant, 'api');

    $paymentIntentId = $this->postJson('/api/v1/events/local-winter-half/join', ['ticket_id' => $this->ticket->id, 'promo_code' => 'LOCAL10'])
        ->assertOk()
        ->assertJsonPath('data.payment_required', true)
        ->json('data.payment_intent_id');

    expect($this->stripe->intents[$paymentIntentId]['amount'])->toBe(2700);
    expect(PromoCode::query()->where('code', 'LOCAL10')->value('used_count'))->toBe(0);

    $this->stripe->setStatus($paymentIntentId, 'succeeded');
    $this->postJson('/api/v1/events/local-winter-half/payment/confirm', ['payment_intent_id' => $paymentIntentId])
        ->assertOk()
        ->assertJsonPath('data.is_joined', true);
    $this->postJson('/api/v1/events/local-winter-half/payment/confirm', ['payment_intent_id' => $paymentIntentId])
        ->assertOk();

    expect(PromoCode::query()->where('code', 'LOCAL10')->value('used_count'))->toBe(1);
});
