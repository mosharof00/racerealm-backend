<?php

use App\Jobs\GenerateRaceCertificates;
use App\Jobs\NotifyRaceResultsPublished;
use App\Models\Event;
use App\Models\RaceFinishCapture;
use App\Models\RaceResultEdit;
use App\Models\User;
use Database\Seeders\LocalRaceDemoSeeder;
use Illuminate\Support\Facades\Queue;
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

test('an organizer reviews and publishes a 125 runner roster with stable exact ranks', function (): void {
    Queue::fake();
    $ticketId = $this->event->tickets()->firstOrFail()->id;
    foreach (range(108, 225) as $bib) {
        $this->event->attendees()->create([
            'user_id' => User::factory()->create()->id,
            'event_ticket_id' => $ticketId,
            'bib_number' => (string) $bib,
            'race_status' => 'registered',
            'registered_at' => now(),
        ]);
    }
    $runners = $this->event->attendees()->orderBy('bib_number')->pluck('id', 'bib_number');
    $device = (string) Str::uuid();
    $plan = $this->postJson($this->race.'/timing-plan', [
        'device_id' => $device, 'device_count' => 1, 'attendee_ids' => $runners->values()->all(),
    ])->assertOk()->json('data');
    $key = ['run_key' => $plan['run_key'], 'device_id' => $device];
    $this->postJson($this->race.'/timing-start', $key + ['started_at_ms' => $plan['server_time_ms']])->assertOk();
    $this->postJson($this->race.'/start')->assertConflict();
    $saved = ['operation_id' => (string) Str::uuid(), 'elapsed_ms' => 10001, 'attendee_id' => $runners[101]];
    $duplicate = ['operation_id' => (string) Str::uuid(), 'elapsed_ms' => 9999, 'attendee_id' => $runners[101]];
    $noBib = ['operation_id' => (string) Str::uuid(), 'elapsed_ms' => 9999];
    $dismiss = ['operation_id' => (string) Str::uuid(), 'elapsed_ms' => 13999];
    $this->postJson($this->race.'/finish-captures', $key + ['captures' => [$saved, $duplicate, $noBib, $dismiss]])->assertOk();
    $captures = [];
    foreach (range(103, 223) as $bib) {
        $captures[] = ['operation_id' => (string) Str::uuid(), 'elapsed_ms' => 10000 + $bib, 'attendee_id' => $runners[$bib]];
    }
    foreach (array_chunk($captures, 100) as $chunk) {
        $this->postJson($this->race.'/finish-captures', $key + ['captures' => $chunk])->assertOk();
    }

    $leaderboard = '/api/v1/events/'.$this->event->slug.'/leaderboard';
    $this->getJson($leaderboard)->assertOk()->assertJsonPath('data.results_status', 'unpublished')
        ->assertJsonPath('data.leaderboard', []);
    $this->getJson($this->race.'/results')->assertConflict();
    $this->postJson($this->race.'/stop', $key)->assertOk()->assertJsonPath('data.results_review_available', true);
    Queue::assertNothingPushed();
    $this->getJson($this->race.'/results')->assertOk()->assertJsonCount(125, 'data.standings')
        ->assertJsonCount(3, 'data.captures')->assertJsonPath('data.standings.0.recorded_time_ms', 10001);
    $actions = $this->race.'/results/actions';
    $action = fn (string $name, int $revision, array $changes = []): array => [
        'action' => $name, 'revision' => $revision, 'run_key' => $key['run_key'], 'operation_id' => (string) Str::uuid(),
        ...$changes,
    ];
    $this->postJson($actions, $action('publish', 0))->assertConflict();
    $this->postJson($actions, $action('assign', 0, [
        'capture_id' => $noBib['operation_id'], 'attendee_id' => $runners[101], 'reason' => 'Already has a finish.',
    ]))->assertUnprocessable();
    $use = $action('use_capture', 0, ['capture_id' => $duplicate['operation_id'], 'reason' => 'Video verified.']);
    $this->postJson($actions, $use)->assertOk()->assertJsonPath('data.revision', 1);
    $this->postJson($actions, $use)->assertOk()->assertJsonPath('data.revision', 1);
    $this->postJson($actions, array_replace($use, ['reason' => 'Conflicting replay.']))->assertConflict();
    $this->postJson($actions, $action('assign', 0, [
        'capture_id' => $noBib['operation_id'], 'attendee_id' => $runners[102], 'reason' => 'Finish sheet verified.',
    ]))->assertConflict();
    $this->postJson($actions, $action('assign', 1, [
        'capture_id' => $noBib['operation_id'], 'attendee_id' => $runners[102], 'reason' => 'Finish sheet verified.',
    ]))->assertOk();
    $this->postJson($actions, $action('dismiss', 2, [
        'capture_id' => $dismiss['operation_id'], 'reason' => 'Accidental tap.',
    ]))->assertOk();
    $this->postJson($actions, $action('correct', 3, [
        'attendee_id' => $runners[225], 'race_status' => 'dns', 'reason' => 'Start list verified.',
    ]))->assertOk();
    $this->getJson($this->race.'/results')->assertOk()->assertJsonPath('data.standings.0.rank', 1)
        ->assertJsonPath('data.standings.1.rank', 1)->assertJsonPath('data.standings.2.rank', 3)
        ->assertJsonPath('data.standings.124.race_status', 'dns')
        ->assertJsonPath('data.history.3.before.result.recorded_time_ms', 10001)
        ->assertJsonPath('data.history.3.after.result.recorded_time_ms', 9999);
    $this->getJson($leaderboard)->assertOk()->assertJsonPath('data.leaderboard', []);

    $publish = $action('publish', 4);
    $participant = User::query()->where('email', 'participant@racerealm.test')->firstOrFail();
    $this->actingAs($participant, 'api');
    $this->postJson('/api/v1/events/'.$this->event->slug.'/leave')->assertConflict();
    $this->postJson($actions, $publish)->assertForbidden();
    $this->actingAs($this->owner, 'api');
    $this->postJson($actions, $publish)->assertOk()->assertJsonPath('data.revision', 5);
    $this->postJson($actions, $publish)->assertOk()->assertJsonPath('data.revision', 5);
    Queue::assertPushed(GenerateRaceCertificates::class, 1);
    Queue::assertPushed(NotifyRaceResultsPublished::class, 1);
    $this->postJson($this->race.'/record', ['attendee_id' => $runners[101], 'recorded_time' => 99])->assertConflict();
    $this->postJson($actions, $action('correct', 5, [
        'attendee_id' => $runners[101], 'race_status' => 'dnf', 'reason' => 'Change after publication.',
    ]))->assertConflict();
    $this->postJson($this->race.'/finish-captures', $key + ['captures' => [$saved]])->assertOk();
    expect(RaceFinishCapture::query()->where('operation_id', $saved['operation_id'])->value('elapsed_ms'))->toBe(10001);
    expect(RaceFinishCapture::query()->where('operation_id', $noBib['operation_id'])->value('elapsed_ms'))->toBe(9999);

    $this->actingAs($participant, 'api');
    $this->getJson($leaderboard.'?search=102')->assertOk()->assertJsonPath('data.results_status', 'published')
        ->assertJsonPath('data.leaderboard.0.rank', 1)->assertJsonPath('data.leaderboard.0.recorded_time_ms', 9999);
    $this->getJson($leaderboard.'?page=2&per_page=100')->assertOk()->assertJsonCount(25, 'data.leaderboard')
        ->assertJsonPath('data.leaderboard.24.rank', null);
    $this->event->update(['visibility' => 'private']);
    $this->getJson($leaderboard)->assertOk();
    $visitor = User::factory()->create();
    $visitor->assignRole(Role::findByName('participant', 'api'));
    $this->actingAs($visitor, 'api');
    $this->getJson($leaderboard)->assertNotFound();
    expect(RaceResultEdit::query()->count())->toBe(5);
});

test('time corrections validate milliseconds and keep original captures in history', function (): void {
    $run = (string) Str::uuid();
    $runner = $this->event->attendees()->where('bib_number', '101')->firstOrFail();
    $this->postJson($this->race.'/start', ['run_key' => $run, 'attendee_ids' => [$runner->id]])->assertOk();
    $capture = ['operation_id' => (string) Str::uuid(), 'elapsed_ms' => 60100, 'attendee_id' => $runner->id];
    $this->postJson($this->race.'/finish-captures', ['run_key' => $run, 'captures' => [$capture]])->assertOk();
    $this->postJson($this->race.'/stop', ['run_key' => $run])->assertOk();
    $path = $this->race.'/results/actions';
    $correction = [
        'run_key' => $run,
        'operation_id' => (string) Str::uuid(),
        'revision' => 0,
        'action' => 'correct',
        'attendee_id' => $runner->id,
        'race_status' => 'finished',
        'reason' => 'Time checked against the finish video.',
    ];
    $this->postJson($path, $correction)->assertUnprocessable();
    $this->postJson($path, $correction + ['elapsed_ms' => 60555])->assertOk();
    $this->getJson($this->race.'/results')->assertOk()
        ->assertJsonPath('data.standings.0.recorded_time_ms', 60555)
        ->assertJsonPath('data.history.0.before.recorded_time_ms', 60100);
    $this->postJson($path, array_replace($correction, [
        'operation_id' => (string) Str::uuid(), 'revision' => 1, 'race_status' => 'dnf', 'elapsed_ms' => 60555,
        'reason' => 'Race official confirmed a DNF.',
    ]))->assertOk();
    $this->getJson($this->race.'/results')->assertOk()
        ->assertJsonPath('data.standings.0.recorded_time_ms', null)
        ->assertJsonPath('data.standings.0.rank', null)
        ->assertJsonPath('data.history.0.after.race_status', 'dnf');
    expect(RaceFinishCapture::query()->where('operation_id', $capture['operation_id'])->value('elapsed_ms'))->toBe(60100);
});
