<?php

use App\Models\ActivityLog;
use App\Models\SavedRoute;
use App\Models\User;
use App\Services\Api\User\UserService;
use App\Services\RoutePathFinder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Cache::flush();
    $this->runner = User::factory()->create();
    $this->actingAs($this->runner, 'api');
    // About 1.1 km north from the Savannah.
    $this->route = fn (array $changes = []): array => [
        'name' => 'Savannah loop', 'activity_type' => 'run',
        'geometry' => [[[10.6667, -61.5167], [10.6717, -61.5167], [10.6767, -61.5167]]], ...$changes,
    ];
    $this->save = fn (array $changes = []): int => $this->postJson('/api/v1/routes', ($this->route)($changes))
        ->assertCreated()->json('data.id');
});

test('a route is saved with its own measured distance, renamed and deleted', function (): void {
    $id = ($this->save)(['distance_meters' => 99999]);

    $route = $this->getJson("/api/v1/routes/{$id}")->assertOk()
        ->assertJsonPath('data.name', 'Savannah loop')
        ->assertJsonPath('data.start', [10.6667, -61.5167])
        ->assertJsonCount(3, 'data.geometry.0')->json('data');
    expect($route['distance_meters'])->toBeGreaterThan(1110)->toBeLessThan(1115);

    $this->patchJson("/api/v1/routes/{$id}", ['name' => 'Morning loop', 'activity_type' => 'walk'])
        ->assertOk()->assertJsonPath('data.name', 'Morning loop')->assertJsonPath('data.activity_type', 'walk');
    $this->deleteJson("/api/v1/routes/{$id}")->assertOk();
    $this->getJson("/api/v1/routes/{$id}")->assertNotFound();
});

test('nobody else can see or change a route', function (): void {
    $id = ($this->save)();
    $this->actingAs(User::factory()->create(), 'api');

    $this->getJson('/api/v1/routes')->assertOk()->assertJsonCount(0, 'data.routes');
    $this->getJson("/api/v1/routes/{$id}")->assertNotFound();
    $this->patchJson("/api/v1/routes/{$id}", ['name' => 'Mine'])->assertNotFound();
    $this->deleteJson("/api/v1/routes/{$id}")->assertNotFound();
    expect(SavedRoute::query()->value('name'))->toBe('Savannah loop');
});

test('the list is newest first and leaves out the lines', function (): void {
    ($this->save)();
    ($this->save)(['name' => 'Tobago hills', 'activity_type' => 'hike']);

    $this->getJson('/api/v1/routes')->assertOk()
        ->assertJsonPath('data.routes.0.name', 'Tobago hills')
        ->assertJsonPath('data.routes.1.name', 'Savannah loop')
        ->assertJsonMissingPath('data.routes.0.geometry');
});

test('routes that are not routes are refused', function (array $changes): void {
    $this->postJson('/api/v1/routes', ($this->route)($changes))->assertUnprocessable();
})->with([
    'no name' => [['name' => ' ']],
    'one point' => [['geometry' => [[[10.66, -61.51]]]]],
    'no distance' => [['geometry' => [[[10.66, -61.51], [10.66, -61.51]]]]],
    'too long' => [['geometry' => [[[10.66, -61.51], [40.7, -74.0]]]]],
    'not a place' => [['geometry' => [[[95, -61.51], [96, -61.51]]]]],
    'type' => [['activity_type' => 'drive']],
]);

test('reads Google\'s packed line', function (): void {
    expect(RoutePathFinder::decode('_p~iF~ps|U_ulLnnqC_mqNvxq`@'))
        ->toBe([[38.5, -120.2], [40.7, -120.95], [43.252, -126.453]]);
});

test('follows roads and asks Google once for the same two points', function (): void {
    config(['services.google_maps.key' => 'map-key']);
    Http::fake(['maps.googleapis.com/*' => fn ($request) => Http::response(
        str_contains($request->url(), 'bicycling')
            ? ['status' => 'ZERO_RESULTS', 'routes' => []]
            : ['status' => 'OK', 'routes' => [['legs' => [['steps' => [['polyline' => ['points' => '_p~iF~ps|U_ulLnnqC']]]]]]]],
    )]);
    $ask = ['from' => [10.6667, -61.5167], 'to' => [10.66, -61.5], 'activity_type' => 'run'];

    $this->postJson('/api/v1/routes/path', $ask)->assertOk()->assertJsonPath('data.points', [[38.5, -120.2], [40.7, -120.95]]);
    $this->postJson('/api/v1/routes/path', $ask)->assertOk();
    Http::assertSentCount(1);
    // No cycling directions here, so it walks.
    $this->postJson('/api/v1/routes/path', ['activity_type' => 'ride'] + $ask)->assertOk();
    Http::assertSentCount(3);

    $this->postJson('/api/v1/routes/path', ['to' => [12, -61.5]] + $ask)->assertUnprocessable();
});

test('following roads stops at the daily limit and when it is not set up', function (): void {
    $ask = ['from' => [10.6667, -61.5167], 'to' => [10.66, -61.5], 'activity_type' => 'run'];
    config(['services.google_maps.key' => null]);
    $this->postJson('/api/v1/routes/path', $ask)->assertStatus(503);

    config(['services.google_maps.key' => 'map-key', 'services.google_maps.daily_limit' => 1]);
    Http::fake(['*' => Http::response(['status' => 'ZERO_RESULTS', 'routes' => []])]);
    $this->postJson('/api/v1/routes/path', $ask)->assertUnprocessable();
    $this->postJson('/api/v1/routes/path', ['to' => [10.67, -61.5]] + $ask)->assertStatus(503);
    Http::assertSentCount(1);
});

test('deleting an account removes where the person went', function (): void {
    ($this->save)();
    ActivityLog::query()->create([
        'user_id' => $this->runner->id, 'activity_type' => 'run', 'start_time' => now(), 'distance_meters' => 5000,
        'start_location' => 'Home', 'route_geometry' => [[[10.66, -61.51], [10.67, -61.51]]],
    ]);

    app(UserService::class)->deleteAccount($this->runner);

    $log = ActivityLog::query()->sole();
    expect(SavedRoute::query()->exists())->toBeFalse()
        ->and($log->route_geometry)->toBeNull()
        ->and($log->start_location)->toBeNull()
        ->and((float) $log->distance_meters)->toBe(5000.0);
});
