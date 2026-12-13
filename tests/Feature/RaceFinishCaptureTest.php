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
