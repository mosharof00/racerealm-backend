<?php

use App\Models\Category;
use App\Models\Event;
use App\Models\EventAttendee;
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
    $this->organization = Organization::query()->where('slug', 'local-race-team')->firstOrFail();
});

function managedEvent(object $test, array $event = [], array $ticket = []): Event
{
    $model = Event::query()->create([
        'organization_id' => $test->organization->id,
        'slug' => 'managed-'.Str::random(6),
        'title' => 'Managed Run',
        'type' => 'physical',
        'start_date' => now()->addDays(3),
        'end_date' => now()->addDays(3),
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

test('race search finds only public, published events that have not ended', function (): void {
    $running = Category::query()->where('slug', 'running')->value('id');
    managedEvent($this, ['title' => 'Harbor Night Run', 'category_id' => $running, 'location_name' => 'Lisbon']);
    managedEvent($this, ['title' => 'Harbor Draft', 'status' => 'draft']);
    managedEvent($this, ['title' => 'Harbor Private', 'visibility' => 'private']);
    managedEvent($this, ['title' => 'Harbor Past', 'start_date' => now()->subDays(5), 'end_date' => now()->subDays(4)]);
    managedEvent($this, ['title' => 'Harbor Online', 'type' => 'online']);

    $titles = fn (string $query): array => $this->actingAs($this->participant, 'api')
        ->getJson('/api/v1/events?scope=discover&'.$query)
        ->assertOk()
        ->json('data.events.*.title');

    expect($titles('query=HARBOR'))->toEqualCanonicalizing(['Harbor Night Run', 'Harbor Online'])
        ->and($titles('query=lisbon'))->toBe(['Harbor Night Run'])
        ->and($titles('query=harbor&type=online'))->toBe(['Harbor Online'])
        ->and($titles('query=harbor&category=running'))->toBe(['Harbor Night Run']);

    $this->actingAs($this->participant, 'api')
        ->getJson('/api/v1/events?scope=discover&query=harbor&per_page=1')
        ->assertJsonPath('data.pagination.total', 2)
        ->assertJsonPath('data.pagination.last_page', 2)
        ->assertJsonPath('data.events.0.category', 'Running');
});

test('a runner can leave a free event but not a paid one', function (): void {
    $free = managedEvent($this);
    $this->actingAs($this->participant, 'api')->postJson("/api/v1/events/{$free->slug}/join")->assertOk();
    expect($free->tickets()->value('sold_count'))->toBe(1);
    $this->postJson("/api/v1/events/{$free->slug}/leave")->assertOk();
    expect($free->tickets()->value('sold_count'))->toBe(0);

    $paid = managedEvent($this, ticket: ['is_free' => false, 'price' => 25, 'sold_count' => 1]);
    EventAttendee::query()->create([
        'event_id' => $paid->id,
        'user_id' => $this->participant->id,
        'event_ticket_id' => $paid->tickets()->value('id'),
        'race_status' => 'registered',
        'registered_at' => now(),
        'attendee_data' => ['payment_method' => 'stripe', 'payment_status' => 'paid', 'total' => '25.00'],
    ]);

    $this->postJson("/api/v1/events/{$paid->slug}/leave")
        ->assertStatus(422)
        ->assertJsonPath('message', "Paid registrations can't be cancelled in the app. Contact the organizer about a refund.");
    expect($paid->attendees()->count())->toBe(1);
});

test('leaving an unpaid checkout does not change tickets sold', function (): void {
    $event = managedEvent($this, ticket: ['is_free' => false, 'price' => 25, 'sold_count' => 3]);
    EventAttendee::query()->create([
        'event_id' => $event->id,
        'user_id' => $this->participant->id,
        'event_ticket_id' => $event->tickets()->value('id'),
        'race_status' => 'pending_payment',
        'attendee_data' => ['payment_method' => 'stripe', 'payment_status' => 'pending', 'total' => '25.00'],
    ]);

    $this->actingAs($this->participant, 'api')->postJson("/api/v1/events/{$event->slug}/leave")->assertOk();
    expect($event->tickets()->value('sold_count'))->toBe(3);
});

test('only the organizer sees an event\'s runners', function (): void {
    $event = managedEvent($this);
    $this->actingAs($this->participant, 'api')->postJson("/api/v1/events/{$event->slug}/join")->assertOk();

    $this->actingAs($this->participant, 'api')
        ->getJson("/api/v1/events/organizer/participants?event_slug={$event->slug}")
        ->assertForbidden();
});

test('a user without an organization sees no runners at all', function (): void {
    $this->actingAs($this->participant, 'api')
        ->getJson('/api/v1/events/organizer/participants')
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 0);
});

test('the organizer still sees their runners', function (): void {
    $this->actingAs($this->organizer, 'api')
        ->getJson('/api/v1/events/organizer/participants?event_slug=local-android-5k')
        ->assertOk()
        ->assertJsonPath('data.pagination.total', 7);
});

test('duplicating makes a draft copy with fresh tickets', function (): void {
    $event = managedEvent($this, ['title' => 'Harbor 10K', 'distance_meters' => 10000, 'latitude' => '36.33'], [
        'name' => 'Early bird', 'sold_count' => 12, 'access_code_enabled' => true, 'access_code' => 'HARBOR10',
    ]);
    EventAttendee::query()->create([
        'event_id' => $event->id,
        'user_id' => $this->participant->id,
        'event_ticket_id' => $event->tickets()->value('id'),
        'race_status' => 'registered',
        'registered_at' => now(),
    ]);

    $slug = $this->actingAs($this->organizer, 'api')
        ->postJson("/api/v1/events/{$event->slug}/duplicate")
        ->assertCreated()
        ->assertJsonPath('data.title', 'Copy of Harbor 10K')
        ->assertJsonPath('data.status', 'draft')
        ->json('data.slug');

    $copy = Event::query()->where('slug', $slug)->firstOrFail();
    $ticket = $copy->tickets()->firstOrFail();
    expect($copy->distance_meters)->toBe('10000')
        ->and((float) $copy->latitude)->toBe(36.33)
        ->and($copy->attendees()->count())->toBe(0)
        ->and($ticket->name)->toBe('Early bird')
        ->and($ticket->sold_count)->toBe(0)
        ->and($ticket->access_code)->toBe('HARBOR10');
});

test('only the organizer can duplicate or export an event', function (string $method, string $path): void {
    $event = managedEvent($this);

    $this->actingAs($this->participant, 'api')
        ->json($method, sprintf($path, $event->slug))
        ->assertForbidden();
})->with([
    'duplicate' => ['POST', '/api/v1/events/%s/duplicate'],
    'export' => ['GET', '/api/v1/events/%s/participants/export'],
]);

test('the export lists registered runners with their answers, safely', function (): void {
    $event = managedEvent($this);
    $ticketId = $event->tickets()->value('id');
    EventAttendee::query()->create([
        'event_id' => $event->id,
        'user_id' => $this->participant->id,
        'event_ticket_id' => $ticketId,
        'bib_number' => '101',
        'race_status' => 'registered',
        'registered_at' => now(),
        'attendee_data' => [
            'first_name' => '=HYPERLINK("http://x")',
            'email' => 'participant@racerealm.test',
            'phone_number' => '5595550101',
            'emergency_contact' => 'Sam',
            'checkout_token' => 'EVT-SECRET',
        ],
    ]);
    $runner = User::query()->where('email', 'runner102@racerealm.test')->firstOrFail();
    EventAttendee::query()->create([
        'event_id' => $event->id,
        'user_id' => $runner->id,
        'event_ticket_id' => $ticketId,
        'race_status' => 'pending_payment',
    ]);

    $response = $this->actingAs($this->organizer, 'api')
        ->get("/api/v1/events/{$event->slug}/participants/export")
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    $rows = array_map('str_getcsv', array_filter(explode("\n", $response->getContent())));
    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toContain('Bib', 'Phone', 'emergency_contact')
        ->and($rows[0])->not->toContain('checkout_token')
        ->and($rows[1][0])->toBe('101')
        ->and($rows[1][1])->toBe('\'=HYPERLINK("http://x")')
        ->and($rows[1][4])->toBe('5595550101')
        ->and(end($rows[1]))->toBe('Sam');
});

test('an organizer creates an event with several tickets', function (): void {
    $this->actingAs($this->organizer, 'api')
        ->postJson('/api/v1/events', [
            'event_title' => 'Two Ticket Run',
            'event_status' => 'publish',
            'tickets' => [
                ['name' => 'Early bird', 'is_free' => 'false', 'price' => '15', 'quantity' => 50],
                ['name' => 'Club members', 'is_free' => 'true', 'quantity' => 20, 'access_code_enabled' => 'true', 'access_code' => 'CLUB2027'],
            ],
        ])
        ->assertSuccessful();

    $tickets = Event::query()->where('title', 'Two Ticket Run')->firstOrFail()->tickets()->orderBy('id')->get();
    expect($tickets->pluck('name')->all())->toBe(['Early bird', 'Club members'])
        ->and((float) $tickets[0]->price)->toBe(15.0)
        ->and($tickets[0]->is_free)->toBeFalse()
        ->and($tickets[1]->is_free)->toBeTrue()
        ->and($tickets[1]->access_code)->toBe('CLUB2027');
});

test('each ticket must be complete', function (): void {
    $this->actingAs($this->organizer, 'api')
        ->postJson('/api/v1/events', [
            'event_title' => 'Broken Tickets',
            'tickets' => [
                ['name' => 'Paid', 'is_free' => 'false', 'quantity' => 10],
                ['name' => 'Coded', 'is_free' => 'true', 'quantity' => 10, 'access_code_enabled' => 'true'],
            ],
        ])
        ->assertStatus(422)
        ->assertJsonFragment(['Enter a price for each paid ticket.'])
        ->assertJsonFragment(['Enter the access code for each ticket that needs one.']);
});

test('editing tickets updates, adds and removes them, but keeps sold ones', function (): void {
    $event = managedEvent($this, ticket: ['name' => 'General']);
    $general = $event->tickets()->firstOrFail();
    $spare = $event->tickets()->create(['name' => 'Spare', 'quantity' => 5, 'is_free' => true, 'is_access_open' => true]);

    $this->actingAs($this->organizer, 'api')
        ->putJson("/api/v1/events/{$event->slug}", [
            'tickets' => [
                ['id' => $general->id, 'name' => 'General entry', 'is_free' => 'true', 'quantity' => 80],
                ['name' => 'VIP', 'is_free' => 'false', 'price' => '40', 'quantity' => 10],
            ],
        ])
        ->assertOk();

    expect($event->tickets()->orderBy('id')->pluck('name')->all())->toBe(['General entry', 'VIP'])
        ->and($general->fresh()->quantity)->toBe(80)
        ->and($spare->fresh())->toBeNull();

    $this->actingAs($this->participant, 'api')
        ->postJson("/api/v1/events/{$event->slug}/join", ['ticket_id' => $general->id])
        ->assertOk();

    $this->actingAs($this->organizer, 'api')
        ->putJson("/api/v1/events/{$event->slug}", [
            'tickets' => [['name' => 'Only VIP', 'is_free' => 'false', 'price' => '40', 'quantity' => 10]],
        ])
        ->assertStatus(422)
        ->assertJsonPath('message', '"General entry" already has runners, so it can\'t be removed. Close it instead.');
    expect($event->tickets()->count())->toBe(2);
});

test('a shared event link opens a preview page, but not for drafts', function (): void {
    $event = managedEvent($this, ['title' => 'Harbor Sunset 5K', 'location_name' => 'Lisbon']);
    $draft = managedEvent($this, ['title' => 'Secret Draft', 'status' => 'draft']);

    $link = $this->actingAs($this->participant, 'api')
        ->getJson("/api/v1/events/{$event->slug}")
        ->assertOk()
        ->json('data.share_link');
    expect($link)->toContain("/app/event/share/{$event->slug}");

    $this->get("/app/event/share/{$event->slug}")->assertOk()->assertSee('Harbor Sunset 5K')->assertSee('Lisbon');
    $this->get("/app/event/share/{$draft->slug}")->assertOk()->assertDontSee('Secret Draft');
});
