<?php

use App\Models\User;
use App\Models\UserDevice;
use App\Services\Api\Auth\TokenService;
use Database\Seeders\LocalRaceDemoSeeder;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->password = Str::random(24);
    config(['auth.demo_password' => $this->password]);
    $this->seed(LocalRaceDemoSeeder::class);
    $this->user = User::query()->where('email', 'participant@racerealm.test')->firstOrFail();
    $tokens = app(TokenService::class);
    $this->phone = $tokens->generateTokens($this->user, 'phone-a', 'Pixel 10a');
    $this->tablet = $tokens->generateTokens($this->user, 'tablet-b', 'iPad Air');
    $this->phoneDevice = UserDevice::query()->where('device_id', 'phone-a')->firstOrFail();
    $this->tabletDevice = UserDevice::query()->where('device_id', 'tablet-b')->firstOrFail();
});

test('lists the signed-in devices and marks this one', function (): void {
    $this->tabletDevice->revoke();
    $tokens = app(TokenService::class);
    $tokens->generateTokens($this->user, 'laptop-c', 'Chrome on Mac');

    $this->withToken($this->phone['access_token'])
        ->getJson('/api/user/devices')
        ->assertOk()
        ->assertJsonCount(2, 'data.devices')
        ->assertJsonFragment(['name' => 'Pixel 10a', 'is_current' => true])
        ->assertJsonFragment(['name' => 'Chrome on Mac', 'is_current' => false])
        ->assertJsonMissing(['name' => 'iPad Air']);
});

test('signing out another device ends its session immediately', function (): void {
    $this->withToken($this->phone['access_token'])
        ->deleteJson("/api/user/devices/{$this->tabletDevice->id}")
        ->assertOk();

    expect($this->tabletDevice->refresh()->revoked_at)->not->toBeNull()
        ->and($this->phoneDevice->refresh()->revoked_at)->toBeNull();
});

test('a device of another account cannot be signed out', function (): void {
    $other = User::query()->where('email', 'runner102@racerealm.test')->firstOrFail();
    app(TokenService::class)->generateTokens($other, 'other-phone');
    $otherDevice = UserDevice::query()->where('device_id', 'other-phone')->firstOrFail();

    $this->withToken($this->phone['access_token'])
        ->deleteJson("/api/user/devices/{$otherDevice->id}")
        ->assertNotFound();

    expect($otherDevice->refresh()->revoked_at)->toBeNull();
});

test('signing out of all devices revokes every session, this one included', function (): void {
    $this->withToken($this->phone['access_token'])
        ->postJson('/api/user/devices/sign-out-all')
        ->assertOk();

    expect($this->phoneDevice->refresh()->revoked_at)->not->toBeNull()
        ->and($this->tabletDevice->refresh()->revoked_at)->not->toBeNull();
});

test('an access token from a signed-out device is refused before it expires', function (): void {
    $this->tabletDevice->revoke();

    $this->withToken($this->tablet['access_token'])
        ->getJson('/api/user/devices')
        ->assertUnauthorized()
        ->assertJsonPath('message', 'You were signed out on this device. Please sign in again.');
});

test('changing the password signs out the other devices only', function (): void {
    $this->withToken($this->phone['access_token'])
        ->postJson('/api/user/update-password', [
            'current_password' => $this->password,
            'new_password' => 'a-brand-new-password',
            'new_password_confirmation' => 'a-brand-new-password',
        ])
        ->assertOk();

    expect($this->tabletDevice->refresh()->revoked_at)->not->toBeNull()
        ->and($this->phoneDevice->refresh()->revoked_at)->toBeNull();
});
