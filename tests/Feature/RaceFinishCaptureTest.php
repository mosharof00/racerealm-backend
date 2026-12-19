<?php

use App\Models\Event;
use App\Models\RaceFinishCapture;
use App\Models\User;
use Database\Seeders\LocalRaceDemoSeeder;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config(['auth.demo_password' => Str::random(24)]);
    $this->seed(LocalRaceDemoSeeder::class);
    $this->event = Event::query()->where('slug', 'local-android-5k')->firstOrFail();
    $this->race = '/api/v1/events/'.$this->event->slug.'/race';
    $this->owner = User::query()->where('email', 'organizer@racerealm.test')->firstOrFail();
    $this->actingAs($this->owner, 'api');
});

test('replaying the same finish preserves one result with exact elapsed time', function (): void {
    $run = $this->postJson($this->race.'/start')->assertOk()->json('data.run_key');
    $runner = $this->event->attendees()->where('bib_number', '101')->firstOrFail();
    $capture = [
        'operation_id' => (string) Str::uuid(),
        'elapsed_ms' => 12345,
        'attendee_id' => $runner->id,
    ];
    $payload = ['run_key' => $run, 'captures' => [$capture]];

    $this->postJson($this->race.'/finish-captures', $payload)
        ->assertOk()
        ->assertJsonPath('data.captures.0', $capture);
    $this->postJson($this->race.'/finish-captures', $payload)->assertOk();

    expect(RaceFinishCapture::query()->count())->toBe(1);
    expect($runner->refresh()->recorded_time)->toBe(12);
    expect($runner->recorded_time_ms)->toBe(12345);

    $payload['captures'][0]['elapsed_ms'] = 100;
    $this->postJson($this->race.'/finish-captures', $payload)->assertConflict();

    $this->getJson($this->race.'/participants?query=101')
        ->assertOk()
        ->assertJsonPath('data.run_key', $run)
        ->assertJsonPath('data.participants.0.recorded_time_ms', 12345);
});

test('a no bib finish can be assigned later and assignment is replay safe', function (): void {
    $run = $this->postJson($this->race.'/start')->assertOk()->json('data.run_key');
    $operationId = (string) Str::uuid();
    $payload = [
        'run_key' => $run,
        'captures' => [['operation_id' => $operationId, 'elapsed_ms' => 45678]],
    ];

    $this->postJson($this->race.'/finish-captures', $payload)
        ->assertOk()
        ->assertJsonPath('data.captures.0.attendee_id', null);
    $this->getJson($this->race.'/participants')
        ->assertOk()
        ->assertJsonPath('data.unassigned_finishes.0.operation_id', $operationId);

    $first = $this->event->attendees()->where('bib_number', '101')->firstOrFail();
    $second = $this->event->attendees()->where('bib_number', '102')->firstOrFail();
    $path = $this->race.'/finish-captures/'.$operationId;
    $this->patchJson($path, ['run_key' => $run, 'attendee_id' => $first->id])
        ->assertOk()
        ->assertJsonPath('data.elapsed_ms', 45678);
    $this->patchJson($path, ['run_key' => $run, 'attendee_id' => $first->id])->assertOk();
    $this->patchJson($path, ['run_key' => $run, 'attendee_id' => $second->id])->assertConflict();

    $this->postJson($this->race.'/finish-captures', $payload)
        ->assertOk()
        ->assertJsonPath('data.captures.0.attendee_id', $first->id);
    $this->getJson($this->race.'/participants')
        ->assertOk()
        ->assertJsonPath('data.unassigned_finishes', []);
    expect($first->refresh()->recorded_time_ms)->toBe(45678);
    expect($second->refresh()->recorded_time_ms)->toBeNull();
    expect(RaceFinishCapture::query()->count())->toBe(1);
});

test('restart isolates stale captures and limits finishes to the new start list', function (): void {
    $firstRun = $this->postJson($this->race.'/start')->assertOk()->json('data.run_key');
    $included = $this->event->attendees()->where('bib_number', '101')->firstOrFail();
    $excluded = $this->event->attendees()->where('bib_number', '102')->firstOrFail();

    $secondRun = $this->postJson($this->race.'/start', ['attendee_ids' => [$included->id]])
        ->assertOk()->json('data.run_key');

    expect($secondRun)->not->toBe($firstRun);

    $capture = [
        'operation_id' => (string) Str::uuid(),
        'elapsed_ms' => 500,
        'attendee_id' => $excluded->id,
    ];
    $this->postJson($this->race.'/finish-captures', ['run_key' => $firstRun, 'captures' => [$capture]])
        ->assertConflict();
    $this->postJson($this->race.'/finish-captures', ['run_key' => $secondRun, 'captures' => [$capture]])
        ->assertConflict();
    expect($excluded->refresh()->race_status)->toBe('registered');
    expect(RaceFinishCapture::query()->count())->toBe(0);
});

test('race ownership and organizer role are required for finish sync', function (): void {
    $run = $this->postJson($this->race.'/start')->assertOk()->json('data.run_key');
    $payload = [
        'run_key' => $run,
        'captures' => [['operation_id' => (string) Str::uuid(), 'elapsed_ms' => 1000]],
    ];

    $participant = User::query()->where('email', 'participant@racerealm.test')->firstOrFail();
    $this->actingAs($participant, 'api')->postJson($this->race.'/finish-captures', $payload)
        ->assertForbidden();

    $unrelated = User::factory()->create();
    $unrelated->assignRole(Role::findByName('organizer', 'api'));
    $this->actingAs($unrelated, 'api')->postJson($this->race.'/finish-captures', $payload)
        ->assertForbidden();

    expect(RaceFinishCapture::query()->count())->toBe(0);
});

test('a conflicting batch changes neither the captures nor runner results', function (): void {
    $run = $this->postJson($this->race.'/start')->assertOk()->json('data.run_key');
    $runner = $this->event->attendees()->where('bib_number', '101')->firstOrFail();

    $this->postJson($this->race.'/finish-captures', [
        'run_key' => $run,
        'captures' => [
            ['operation_id' => (string) Str::uuid(), 'elapsed_ms' => 500, 'attendee_id' => $runner->id],
            ['operation_id' => (string) Str::uuid(), 'elapsed_ms' => 800, 'attendee_id' => $runner->id],
        ],
    ])->assertConflict();

    expect($runner->refresh()->race_status)->toBe('in_progress');
    expect($runner->recorded_time_ms)->toBeNull();
    expect(RaceFinishCapture::query()->count())->toBe(0);
});

test('a keyed start retry preserves the race and keyed stop cannot end another run', function (): void {
    $run = (string) Str::uuid();
    $otherRun = (string) Str::uuid();
    $this->postJson($this->race.'/start', ['run_key' => $run])
        ->assertOk()
        ->assertJsonPath('data.run_key', $run)
        ->assertJsonPath('data.event_title', $this->event->title);
    $runner = $this->event->attendees()->where('bib_number', '101')->firstOrFail();
    $this->postJson($this->race.'/finish-captures', [
        'run_key' => $run,
        'captures' => [[
            'operation_id' => (string) Str::uuid(),
            'elapsed_ms' => 12345,
            'attendee_id' => $runner->id,
        ]],
    ])->assertOk();
    $this->postJson($this->race.'/start', ['run_key' => $run])->assertOk();
    $this->postJson($this->race.'/start', ['run_key' => $otherRun])->assertConflict();
    $this->postJson($this->race.'/stop', ['run_key' => $otherRun])->assertConflict();
    $this->getJson($this->race.'/participants')->assertJsonPath('data.session_status', 'in_progress');
    expect($runner->refresh()->recorded_time_ms)->toBe(12345);
    $this->postJson($this->race.'/stop', ['run_key' => $run])->assertOk();
    $this->postJson($this->race.'/stop', ['run_key' => $run])->assertOk();
    $this->getJson($this->race.'/participants')->assertJsonPath('data.session_status', 'completed');
});

test('prepared phones can reconnect out of order and preserve the first official finish', function (): void {
    $lead = (string) Str::uuid();
    $finish = (string) Str::uuid();
    $first = $this->event->attendees()->where('bib_number', '101')->firstOrFail();
    $second = $this->event->attendees()->where('bib_number', '102')->firstOrFail();
    $selected = [$first->id, $second->id];

    $this->postJson($this->race.'/timing-plan', ['device_id' => $finish])->assertConflict();
    $plan = $this->postJson($this->race.'/timing-plan', [
        'device_id' => $lead,
        'device_count' => 2,
        'attendee_ids' => $selected,
    ])->assertOk()->assertJsonPath('data.status', 'prepared')->json('data');

    expect($this->event->refresh()->status)->toBe('publish');
    $run = $plan['run_key'];
    $start = ['run_key' => $run, 'started_at_ms' => $plan['server_time_ms']];
    $this->postJson($this->race.'/timing-start', $start + ['device_id' => $lead])->assertConflict();
    $this->postJson($this->race.'/timing-plan', ['device_id' => $finish])
        ->assertOk()->assertJsonPath('data.run_key', $run)->assertJsonPath('data.joined_devices', 2);
    $this->postJson($this->race.'/timing-plan', ['device_id' => (string) Str::uuid()])->assertConflict();
    $this->postJson($this->race.'/timing-start', $start + ['device_id' => $finish])
        ->assertOk()->assertJsonPath('data.started_at_ms', $start['started_at_ms']);

    $left = ['run_key' => $run, 'device_id' => $lead];
    $right = ['run_key' => $run, 'device_id' => $finish];
    $official = ['operation_id' => (string) Str::uuid(), 'elapsed_ms' => 10230, 'attendee_id' => $first->id];
    $duplicate = ['operation_id' => (string) Str::uuid(), 'elapsed_ms' => 10110, 'attendee_id' => $first->id];
    $different = ['operation_id' => (string) Str::uuid(), 'elapsed_ms' => 11345, 'attendee_id' => $second->id];

    $this->postJson($this->race.'/finish-captures', $right + ['captures' => [$official]])->assertOk();
    $this->postJson($this->race.'/stop', $left)->assertConflict();
    $this->postJson($this->race.'/stop', $right)->assertConflict();
    $this->postJson($this->race.'/timing-ready', $right)
        ->assertOk()->assertJsonPath('data.ready_devices', 1);
    $this->postJson($this->race.'/finish-captures', $right + ['captures' => [$official]])->assertOk();
    $this->postJson($this->race.'/finish-captures', $right + ['captures' => [$different]])->assertConflict();
    $this->postJson($this->race.'/timing-start', $start + ['device_id' => $lead])->assertOk();
    $this->postJson($this->race.'/timing-start', array_replace($start, [
        'started_at_ms' => $start['started_at_ms'] + 1,
        'device_id' => $lead,
    ]))->assertConflict();
    $this->postJson($this->race.'/finish-captures', $left + ['captures' => [$duplicate, $different]])
        ->assertOk()
        ->assertJsonPath('data.captures.0', $duplicate + ['official_elapsed_ms' => 10230])
        ->assertJsonPath('data.captures.1', $different);
    $this->postJson($this->race.'/finish-captures', $left + ['captures' => [$duplicate]])
        ->assertOk()->assertJsonPath('data.captures.0.official_elapsed_ms', 10230);
    $this->getJson($this->race.'/participants')->assertOk()->assertJsonPath('data.unassigned_finishes', []);
    $this->postJson($this->race.'/stop', $left)->assertOk();
    expect($first->refresh()->recorded_time_ms)->toBe(10230);
    expect($second->refresh()->recorded_time_ms)->toBe(11345);
    expect(RaceFinishCapture::query()->where('run_key', $run)->count())->toBe(3);
    expect(RaceFinishCapture::query()->where('run_key', $run)->whereNotNull('attendee_id')->count())->toBe(2);
});

test('an older client cannot change a prepared timing plan', function (): void {
    $id = $this->event->attendees()->firstOrFail()->id;
    $this->postJson($this->race.'/timing-plan', [
        'device_id' => (string) Str::uuid(),
        'device_count' => 1,
        'attendee_ids' => [$id],
    ])->assertOk();

    $this->postJson($this->race.'/start', ['attendee_ids' => [$id]])->assertConflict();
    $this->postJson($this->race.'/stop')->assertConflict();
    $this->postJson($this->race.'/record', ['attendee_id' => $id, 'recorded_time' => 1])->assertConflict();
    $this->getJson($this->race.'/participants')->assertJsonPath('data.session_status', 'prepared');
});
