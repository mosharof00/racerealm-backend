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

    $this->participant = User::query()->where('email', 'participant@racerealm.test')->firstOrFail();
    $this->organizer = User::query()->where('email', 'organizer@racerealm.test')->firstOrFail();
});

function ruleEvent(array $event = [], array $ticket = []): Event
{
    $model = Event::query()->create([
        'organization_id' => Organization::query()->where('slug', 'local-race-team')->value('id'),
        'slug' => 'rules-'.Str::random(6),
        'title' => 'Rules Run',
        'type' => 'physical',
        'start_date' => now()->addDay(),
        'end_date' => now()->addDays(2),
        'status' => 'publish',
        'visibility' => 'public',
        ...$event,
    ]);
    EventTicket::query()->create([
        'event_id' => $model->id,
        'name' => 'Entry',
        'quantity' => 50,
        'is_free' => true,
        'is_access_open' => true,
        ...$ticket,
    ]);

    return $model;
}

test('a draft or completed event cannot be joined', function (string $status): void {
    $event = ruleEvent(['status' => $status]);

    $this->actingAs($this->participant, 'api')
        ->postJson("/api/v1/events/{$event->slug}/join")
        ->assertStatus(422)
        ->assertJsonPath('message', "This event isn't open for registration.");
})->with(['draft', 'completed']);

test('an event that has ended cannot be joined', function (): void {
    $event = ruleEvent(['start_date' => now()->subDays(3), 'end_date' => now()->subDay()]);

    $this->actingAs($this->participant, 'api')
        ->postJson("/api/v1/events/{$event->slug}/join")
        ->assertStatus(422)
        ->assertJsonPath('message', 'This event has ended.');
});

test('an event can still be joined on its last day', function (): void {
    $event = ruleEvent(['start_date' => now()->startOfDay(), 'end_date' => now()->startOfDay()]);

    $this->actingAs($this->participant, 'api')
        ->postJson("/api/v1/events/{$event->slug}/join")
        ->assertOk()
        ->assertJsonPath('data.is_joined', true);
});

test('a ticket the organizer closed cannot be joined', function (): void {
    $event = ruleEvent(ticket: ['is_access_open' => false]);

    $this->actingAs($this->participant, 'api')
        ->postJson("/api/v1/events/{$event->slug}/join")
        ->assertStatus(422)
        ->assertJsonPath('message', 'Registration for this ticket is closed.');
});

test('event categories list only event categories in order', function (): void {
    $this->getJson('/api/v1/events/categories')
        ->assertOk()
        ->assertJsonPath('data.*.slug', ['running', 'walking', 'cycling', 'swimming', 'hiking']);
});

test('an organizer must give the access code they switch on', function (): void {
    $this->actingAs($this->organizer, 'api')
        ->postJson('/api/v1/events', [
            'event_title' => 'Invite Run',
            'ticket_name' => 'Entry',
            'is_free' => 'true',
            'has_access_code' => 'true',
        ])
        ->assertStatus(422)
        ->assertJsonFragment(['Enter the access code participants will use to join.'])
        ->assertJsonFragment(['Enter how many tickets are available.']);
});

test('a new event keeps its real location, distance and access code', function (): void {
    $this->actingAs($this->organizer, 'api')
        ->postJson('/api/v1/events', [
            'event_title' => 'Harbor 10K',
            'event_category_slug' => 'running',
            'location' => 'Visalia, CA',
            'latitude' => '36.3302',
            'longitude' => '-119.2921',
            'distance_meters' => 10000,
            'ticket_name' => 'Entry',
            'ticket_total_quantity' => 200,
            'is_free' => 'true',
            'has_access_code' => 'true',
            'access_code' => 'HARBOR10',
            'event_status' => 'publish',
            'event_start_date' => now()->addWeek()->toDateString(),
            'event_end_date' => now()->addWeek()->toDateString(),
        ])
        ->assertSuccessful();

    $event = Event::query()->where('title', 'Harbor 10K')->firstOrFail();
    expect((float) $event->latitude)->toBe(36.3302)
        ->and((float) $event->longitude)->toBe(-119.2921)
        ->and((int) $event->distance_meters)->toBe(10000)
        ->and($event->tickets()->first()->access_code)->toBe('HARBOR10');
});

test('automatic bibs count up from 101 and skip custom bibs', function (): void {
    $event = ruleEvent(['auto_assign_race_bib' => true]);
    $other = User::query()->where('email', 'runner104@racerealm.test')->firstOrFail();
    $event->attendees()->create([
        'user_id' => $other->id,
        'event_ticket_id' => $event->tickets()->value('id'),
        'bib_number' => 'VIP-7',
        'registered_at' => now(),
    ]);

    $this->actingAs($this->participant, 'api')
        ->postJson("/api/v1/events/{$event->slug}/join")
        ->assertOk()
        ->assertJsonPath('data.bib_number', '101');

    $runner = User::query()->where('email', 'runner105@racerealm.test')->firstOrFail();
    $this->actingAs($runner, 'api')
        ->postJson("/api/v1/events/{$event->slug}/join")
        ->assertOk()
        ->assertJsonPath('data.bib_number', '102');
});
