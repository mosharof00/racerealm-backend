<?php

use App\Models\Event;
use App\Models\EventTicket;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\LocalRaceDemoSeeder;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['auth.demo_password' => Str::random(24)]);
    $this->seed(LocalRaceDemoSeeder::class);

    $this->event = Event::query()->create([
        'organization_id' => Organization::query()->where('slug', 'local-race-team')->value('id'),
        'slug' => 'invite-only-trail',
        'title' => 'Invite-only Trail',
        'type' => 'physical',
        'distance_meters' => 8000,
        'start_date' => now()->addWeek(),
        'end_date' => now()->addWeek()->addDay(),
        'status' => 'publish',
        'visibility' => 'public',
    ]);
    EventTicket::query()->create([
        'event_id' => $this->event->id,
        'name' => 'Club entry',
        'quantity' => 50,
        'is_free' => true,
        'is_access_open' => true,
        'access_code_enabled' => true,
        'access_code' => 'TRAIL-SECRET',
    ]);

    $this->participant = User::query()->where('email', 'participant@racerealm.test')->firstOrFail();
    $this->organizer = User::query()->where('email', 'organizer@racerealm.test')->firstOrFail();
});

test('participants never receive a ticket access code', function (string $path): void {
    $this->actingAs($this->participant, 'api')
        ->getJson($path)
        ->assertOk()
        ->assertJsonPath('data.tickets.0.access_code_enabled', true)
        ->assertDontSee('TRAIL-SECRET');
})->with([
    'event view' => '/api/v1/events/invite-only-trail',
    'participant view' => '/api/v1/events/invite-only-trail/participant',
]);

test('the owning organizer still sees the access code', function (): void {
    $this->actingAs($this->organizer, 'api')
        ->getJson('/api/v1/events/invite-only-trail')
        ->assertOk()
        ->assertJsonPath('data.tickets.0.access_code', 'TRAIL-SECRET');
});

test('joining requires the participant to enter the correct access code', function (): void {
    $this->actingAs($this->participant, 'api');

    $this->postJson('/api/v1/events/invite-only-trail/join')->assertStatus(400);
    $this->postJson('/api/v1/events/invite-only-trail/join', ['access_code' => 'WRONG'])->assertStatus(400);
    $this->postJson('/api/v1/events/invite-only-trail/join', ['access_code' => 'TRAIL-SECRET'])
        ->assertOk()
        ->assertJsonPath('data.is_joined', true);
});
