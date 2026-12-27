<?php

use App\Models\ActivityLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->runner = User::factory()->create(['daily_step_goal' => 5000]);
    $this->actingAs($this->runner, 'api');
    $this->run = fn (array $changes = []): array => [
        'client_uuid' => (string) Str::uuid(), 'activity_type' => 'run', 'distance_meters' => 5000.4,
        'duration_seconds' => 1800, 'calories_burned' => 360, 'steps' => 6200,
        'start_time' => '2026-12-27T10:00:00Z', 'end_time' => '2026-12-27T10:31:00Z',
        'route_geometry' => [[[10.667, -61.518], [10.668, -61.517]], [[10.67, -61.515]]], ...$changes,
    ];
});

afterEach(fn () => Carbon::setTestNow());

it('saves a recording with its route and shows it again', function (): void {
    $run = ($this->run)();
    $id = $this->postJson('/api/v1/activities', $run)->assertCreated()
        ->assertJsonPath('data.distance_meters', 5000.4)
        ->assertJsonPath('data.steps', 6200)->json('data.id');

    $this->getJson("/api/v1/activities/{$id}")->assertOk()
        ->assertJsonPath('data.route_geometry', $run['route_geometry'])
        ->assertJsonPath('data.duration_seconds', 1800);
});

it('does not save the same recording twice', function (): void {
    $run = ($this->run)();
    $first = $this->postJson('/api/v1/activities', $run)->assertCreated()->json('data.id');
    $this->postJson('/api/v1/activities', $run)->assertOk()->assertJsonPath('data.id', $first);

    // Another runner may use the same id without seeing this one.
    $this->actingAs(User::factory()->create(), 'api')->postJson('/api/v1/activities', $run)->assertCreated();
    expect(ActivityLog::query()->count())->toBe(2);
});

it('rejects broken routes and impossible numbers', function (array $changes, string $field): void {
    $this->postJson('/api/v1/activities', ($this->run)($changes))->assertUnprocessable()
        ->assertJsonStructure(['errors' => [$field]]);
})->with([
    'flat list' => [['route_geometry' => [[10.6, -61.5]]], 'route_geometry'],
    'latitude' => [['route_geometry' => [[[95, -61.5]]]], 'route_geometry'],
    'too long' => [['route_geometry' => [array_fill(0, 5001, [10.6, -61.5])]], 'route_geometry'],
    'distance' => [['distance_meters' => 2_000_000], 'distance_meters'],
    'type' => [['activity_type' => 'drive'], 'activity_type'],
]);

it('counts days and weeks on the runner\'s clock', function (): void {
    Carbon::setTestNow('2026-12-28 01:30:00'); // Sunday 9:30 PM in Trinidad.
    $this->postJson('/api/v1/activities', ($this->run)(['start_time' => '2026-12-28T00:15:00Z', 'end_time' => '2026-12-28T00:50:00Z']));

    $this->getJson('/api/v1/activities/current-tracking?tz_offset=-240')->assertOk()
        ->assertJsonPath('data.date_raw', '2026-12-27')->assertJsonPath('data.step_count', 6200);
    $this->getJson('/api/v1/activities/current-tracking?date=2026-12-28&tz_offset=-240')->assertJsonPath('data.step_count', 0);
    $this->getJson('/api/v1/activities?tz_offset=-240')->assertOk()
        ->assertJsonPath('data.history.0.date_group', 'Today')
        ->assertJsonPath('data.weekly_summary.period.end', '2026-12-27')
        ->assertJsonPath('data.weekly_summary.distance_meters', 5000.4);
});

it('stores times in UTC whatever offset the phone sends', function (): void {
    $this->postJson('/api/v1/activities', ($this->run)(['start_time' => '2026-12-27T06:00:00-04:00', 'end_time' => '2026-12-27T06:31:00-04:00']));
    expect(ActivityLog::query()->sole()->start_time->toDateTimeString())->toBe('2026-12-27 10:00:00');
});

it('filters history by type and search', function (): void {
    $this->postJson('/api/v1/activities', ($this->run)(['start_location' => 'Queen\'s Park Savannah']));
    $this->postJson('/api/v1/activities', ($this->run)(['activity_type' => 'walk']));
    $this->getJson('/api/v1/activities?type=walk')->assertJsonCount(1, 'data.history');
    $this->getJson('/api/v1/activities?search=savannah')->assertJsonCount(1, 'data.history');
});

it('keeps activities private to their owner', function (): void {
    $id = $this->postJson('/api/v1/activities', ($this->run)())->json('data.id');
    $this->actingAs(User::factory()->create(), 'api');
    $this->getJson("/api/v1/activities/{$id}")->assertNotFound();
    $this->deleteJson("/api/v1/activities/{$id}")->assertNotFound();

    $this->actingAs($this->runner, 'api')->deleteJson("/api/v1/activities/{$id}")->assertOk();
    expect(ActivityLog::query()->count())->toBe(0);
});
