<?php

use App\Models\Event;
use App\Models\Organization;
use App\Models\User;

beforeEach(function (): void {
    $this->runner = User::factory()->create();
    $this->organization = Organization::query()->create([
        'owner_id' => User::factory()->create()->id, 'name' => 'Home Team', 'slug' => 'home-team',
        'email' => 'home@racerealm.test', 'status' => 'active',
    ]);
    $this->makeEvent = function (string $slug, array $changes = [], int $capacity = 20): Event {
        $event = Event::query()->create([
            'organization_id' => $this->organization->id, 'title' => $slug, 'slug' => $slug, 'type' => 'physical',
            'start_date' => now()->addWeek(), 'end_date' => now()->addWeek()->addHours(3),
            'status' => 'publish', 'visibility' => 'public', ...$changes,
        ]);
        $event->tickets()->create(['name' => 'Entry', 'quantity' => $capacity, 'is_free' => true, 'is_access_open' => true]);

        return $event;
    };
    $this->home = fn (): array => $this->actingAs($this->runner, 'api')->getJson('/api/v1/home')->assertOk()->json('data');
});

it('hides drafts, private events and past events', function (): void {
    ($this->makeEvent)('open');
    ($this->makeEvent)('draft', ['status' => 'draft']);
    ($this->makeEvent)('private', ['visibility' => 'private']);
    ($this->makeEvent)('past', ['start_date' => now()->subWeek(), 'end_date' => now()->subWeek()]);

    $home = ($this->home)();
    foreach (['upcoming_events', 'next_adventures', 'suggested_for_you'] as $section) {
        expect(collect($home[$section])->pluck('slug')->all())->toBe(['open']);
    }
});

it('shows real popularity, points and spots taken', function (): void {
    $busy = ($this->makeEvent)('busy');
    foreach (User::factory()->count(10)->create() as $user) {
        $busy->attendees()->create(['user_id' => $user->id, 'race_status' => 'registered']);
    }
    $busy->tickets()->update(['points_awarded' => 30]);
    ($this->makeEvent)('quiet');

    $home = ($this->home)();
    expect(collect($home['next_adventures'])->pluck('tag', 'slug')->all())->toBe(['busy' => 'Popular', 'quiet' => 'New'])
        ->and(collect($home['upcoming_events'])->pluck('points', 'slug')->all())->toMatchArray(['busy' => 30, 'quiet' => 0])
        ->and(collect($home['suggested_for_you'])->pluck('progress_percentage', 'slug')->all())->toMatchArray(['busy' => 50, 'quiet' => 0]);
});

it('does not suggest an event the runner already joined', function (): void {
    ($this->makeEvent)('joined')->attendees()->create(['user_id' => $this->runner->id, 'race_status' => 'registered']);

    expect(($this->home)()['suggested_for_you'])->toBe([]);
});
