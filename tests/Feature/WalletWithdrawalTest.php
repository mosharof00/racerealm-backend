<?php

use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\User;
use App\Models\Withdrawal;
use Database\Seeders\LocalRaceDemoSeeder;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    config(['auth.demo_password' => Str::random(24), 'withdraw.min_amount' => '10.00']);
    $this->seed(LocalRaceDemoSeeder::class);

    $this->organizer = User::query()->where('email', 'organizer@racerealm.test')->firstOrFail();

    // The organizer earned $100 from one paid registration.
    $event = Event::query()->where('slug', 'local-android-5k')->firstOrFail();
    EventAttendee::query()->where('event_id', $event->id)->update(['attendee_data' => ['total' => '0.00']]);
    EventAttendee::query()->where('event_id', $event->id)->firstOrFail()
        ->update(['race_status' => 'registered', 'attendee_data' => ['total' => '100.00', 'payment_status' => 'paid']]);

    $this->actingAs($this->organizer, 'api');
});

function withdraw(string $amount): TestResponse
{
    return test()->postJson('/api/v1/organizer/wallet/withdraw', [
        'amount' => $amount,
        'payout_method' => 'stripe',
        'stripe_email' => 'organizer@racerealm.test',
    ]);
}

test('withdrawals can never add up to more than the earned balance', function (): void {
    withdraw('60.00')->assertOk();
    withdraw('60.00')->assertStatus(422);
    withdraw('40.00')->assertOk();
    withdraw('10.00')->assertStatus(422);

    expect(Withdrawal::query()->where('user_id', $this->organizer->id)->sum('amount'))->toEqual(100);
});

test('a withdrawal of exactly the remaining balance is allowed despite rounding', function (): void {
    withdraw('33.33')->assertOk();
    withdraw('66.67')->assertOk();
    withdraw('10.00')->assertStatus(422);
});
