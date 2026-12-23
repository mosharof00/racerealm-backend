<?php

use App\Models\Event;
use App\Models\OauthAccount;
use App\Models\User;
use App\Models\UserDevice;
use App\Notifications\SendNotification;
use Database\Seeders\LocalRaceDemoSeeder;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['auth.demo_password' => Str::random(24)]);
    $this->seed(LocalRaceDemoSeeder::class);
    $this->participant = User::query()->where('email', 'participant@racerealm.test')->firstOrFail();
    $this->organizer = User::query()->where('email', 'organizer@racerealm.test')->firstOrFail();
});

test('deleting an account removes personal data and every sign-in', function (): void {
    $this->participant->update(['phone_number' => '+15550001111', 'location' => 'Austin']);
    $device = UserDevice::query()->create([
        'user_id' => $this->participant->id,
        'device_id' => 'phone-a',
        'fcm_token' => 'push-token',
        'refresh_token_hash' => hash('sha256', 'refresh'),
        'expires_at' => now()->addDays(30),
    ]);
    OauthAccount::query()->create(['user_id' => $this->participant->id, 'provider' => 'google', 'provider_id' => 'g-1']);
    $this->participant->notify(new SendNotification(title: 'Hi', body: 'There', customChannels: ['database']));

    $this->actingAs($this->participant, 'api')
        ->deleteJson('/api/user/delete-account')
        ->assertOk();

    $deleted = User::withTrashed()->findOrFail($this->participant->id);
    expect($deleted->trashed())->toBeTrue()
        ->and($deleted->email)->not->toContain('participant@racerealm.test')
        ->and($deleted->first_name)->toBe('Deleted')
        ->and($deleted->username)->toBeNull()
        ->and($deleted->phone_number)->toBeNull()
        ->and($deleted->location)->toBeNull()
        ->and($deleted->status)->toBe('deleted')
        ->and($device->refresh()->revoked_at)->not->toBeNull()
        ->and($device->fcm_token)->toBeNull()
        ->and($device->refresh_token_hash)->toBeNull()
        ->and(OauthAccount::query()->where('user_id', $deleted->id)->exists())->toBeFalse()
        ->and($deleted->notifications()->count())->toBe(0);

    // Published results and registrations keep their history.
    expect(Event::query()->where('slug', 'local-android-5k')->firstOrFail()
        ->attendees()->where('user_id', $deleted->id)->exists())->toBeTrue();
});

test('the email and phone of a deleted account can register again', function (): void {
    $this->participant->update(['phone_number' => '+15550001111']);
    $this->actingAs($this->participant, 'api')->deleteJson('/api/user/delete-account')->assertOk();

    $this->postJson('/api/auth/register', [
        'first_name' => 'Again',
        'email' => 'participant@racerealm.test',
        'password' => 'a-long-password',
        'password_confirmation' => 'a-long-password',
        'phone' => '+15550001111',
    ])->assertOk();
});

test('registering with a phone number already in use is refused, not a server error', function (): void {
    $this->participant->update(['phone_number' => '+15550002222']);

    $this->postJson('/api/auth/register', [
        'first_name' => 'Copy',
        'email' => 'someone-new@racerealm.test',
        'password' => 'a-long-password',
        'password_confirmation' => 'a-long-password',
        'phone' => '+15550002222',
    ])->assertUnprocessable()
        ->assertJsonPath('message', 'This phone number is already associated with an account.');
});

test('an organizer with upcoming events that have participants cannot delete the account', function (): void {
    $this->actingAs($this->organizer, 'api')
        ->deleteJson('/api/user/delete-account')
        ->assertStatus(409);

    expect($this->organizer->refresh()->trashed())->toBeFalse();

    Event::query()->update(['end_date' => now()->subDay()]);

    $this->actingAs($this->organizer, 'api')
        ->deleteJson('/api/user/delete-account')
        ->assertOk();
});
