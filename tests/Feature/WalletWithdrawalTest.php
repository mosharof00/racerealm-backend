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
    EventAttendee::query()->update(['attendee_data' => json_encode(['total' => '0.00'])]);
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

test('the wallet overview shows real totals, limits, guidelines and saved payout details', function (): void {
    withdraw('30.00')->assertOk();

    $this->postJson('/api/v1/organizer/wallet/withdraw', [
        'amount' => '20.00',
        'payout_method' => 'bank_transfer',
        'account_holder_name' => 'Race Team LLC',
        'bank_name' => 'Chase Bank',
        'account_number' => '1234 5678 9012',
        'routing_number' => '110000123',
    ])->assertOk()->assertJsonPath('data.destination', 'Chase Bank ••••9012');

    Withdrawal::query()->where('amount', '30.00')->update(['status' => 'completed']);

    $this->getJson('/api/v1/organizer/wallet')
        ->assertOk()
        ->assertJsonPath('data.available_balance', '50.00')
        ->assertJsonPath('data.total_earned', '100.00')
        ->assertJsonPath('data.pending_withdrawals', '20.00')
        ->assertJsonPath('data.withdrawn_total', '30.00')
        ->assertJsonPath('data.currency', 'USD')
        ->assertJsonPath('data.min_withdraw_amount', '10.00')
        ->assertJsonPath('data.withdraw_guidelines.0', 'Minimum withdraw amount is $10.00.')
        ->assertJsonPath('data.saved_payout_details.bank_transfer.bank_name', 'Chase Bank')
        ->assertJsonPath('data.saved_payout_details.stripe.stripe_email', 'organizer@racerealm.test');
});

test('transactions are paged and counted by status for the signed-in organizer only', function (): void {
    withdraw('10.00')->assertOk();
    withdraw('15.00')->assertOk();
    Withdrawal::query()->where('amount', '15.00')->update(['status' => 'rejected', 'admin_notes' => 'Wrong email']);

    $this->getJson('/api/v1/organizer/wallet/transactions?status=rejected')
        ->assertOk()
        ->assertJsonPath('data.counts.all', 2)
        ->assertJsonPath('data.counts.rejected', 1)
        ->assertJsonCount(1, 'data.transactions')
        ->assertJsonPath('data.transactions.0.note', 'Wrong email')
        ->assertJsonPath('data.transactions.0.status_badge', 'Rejected');

    $this->actingAs(User::query()->where('email', 'participant@racerealm.test')->firstOrFail(), 'api')
        ->getJson('/api/v1/organizer/wallet/transactions')
        ->assertForbidden();
});

test('a completed payout is final and a rejected one reopens only when the balance covers it', function (): void {
    $admin = User::query()->where('email', 'admin@racerealm.test')->firstOrFail();

    withdraw('80.00')->assertOk();
    $first = Withdrawal::query()->latest('id')->firstOrFail();

    $this->actingAs($admin)->patch("/withdrawals/{$first->id}/status", ['status' => 'rejected'])
        ->assertSessionHas('success');

    // The rejected $80 went back to the balance, and the organizer spent $50 of it.
    $this->actingAs($this->organizer, 'api');
    withdraw('50.00')->assertOk();
    $second = Withdrawal::query()->latest('id')->firstOrFail();

    $this->actingAs($admin)->patch("/withdrawals/{$first->id}/status", ['status' => 'pending'])
        ->assertSessionHas('error');
    expect($first->fresh()->status)->toBe('rejected');

    $this->actingAs($admin)->patch("/withdrawals/{$second->id}/status", ['status' => 'completed'])
        ->assertSessionHas('success');
    $this->actingAs($admin)->patch("/withdrawals/{$second->id}/status", ['status' => 'rejected'])
        ->assertSessionHas('error');
    expect($second->fresh()->status)->toBe('completed');
});

test('the demo seeder gives the organizer a paid race to withdraw from', function (): void {
    // Let the seeder create the paid runners again, untouched by beforeEach.
    EventAttendee::query()->whereHas('event', fn ($q) => $q->where('slug', 'local-fall-10k'))->delete();
    $this->seed(LocalRaceDemoSeeder::class);

    $this->getJson('/api/v1/organizer/wallet')->assertOk()->assertJsonPath('data.available_balance', '220.00');
});

test('an organizer can cancel their own pending request and the money returns', function (): void {
    $id = withdraw('70.00')->assertOk()->json('data.id');
    $this->getJson('/api/v1/organizer/wallet')->assertJsonPath('data.available_balance', '30.00');

    $other = User::query()->where('email', 'runner102@racerealm.test')->firstOrFail();
    $otherWithdrawal = Withdrawal::create([
        'user_id' => $other->id, 'amount' => '5.00', 'currency' => 'USD',
        'payout_method' => 'Stripe', 'status' => 'pending', 'payout_details' => [],
    ]);
    $this->postJson("/api/v1/organizer/wallet/withdrawals/{$otherWithdrawal->id}/cancel")->assertNotFound();

    $this->postJson("/api/v1/organizer/wallet/withdrawals/{$id}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.status_badge', 'Cancelled');
    $this->postJson("/api/v1/organizer/wallet/withdrawals/{$id}/cancel")
        ->assertStatus(422)
        ->assertJsonFragment(['message' => 'Only pending requests can be cancelled.']);

    $this->getJson('/api/v1/organizer/wallet')->assertJsonPath('data.available_balance', '100.00');
    $this->getJson('/api/v1/organizer/wallet/transactions')->assertJsonPath('data.counts.cancelled', 1);

    $admin = User::query()->where('email', 'admin@racerealm.test')->firstOrFail();
    $this->actingAs($admin)->patch("/withdrawals/{$id}/status", ['status' => 'completed'])
        ->assertSessionHas('error');
    expect(Withdrawal::find($id)->status)->toBe('cancelled');
});
