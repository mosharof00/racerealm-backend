<?php

use App\Jobs\GenerateRaceCertificates;
use App\Jobs\NotifyRaceResultsPublished;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\RaceFinishCapture;
use App\Models\User;
use App\Notifications\SendNotification;
use App\Services\RaceCategoryService;
use Database\Seeders\LocalRaceDemoSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['auth.demo_password' => Str::random(24)]);
    $this->seed(LocalRaceDemoSeeder::class);
    $this->event = Event::query()->where('slug', 'local-android-5k')->firstOrFail();
    $this->race = '/api/v1/events/'.$this->event->slug.'/race';
    $this->owner = User::query()->where('email', 'organizer@racerealm.test')->firstOrFail();
    $this->actingAs($this->owner, 'api');

    $this->categories = [
        ['name' => '17 & Under', 'min_age' => null, 'max_age' => 17],
        ['name' => '18 & Over', 'min_age' => 18, 'max_age' => null],
    ];
    $this->runner = fn (string $bib): EventAttendee => $this->event->attendees()->where('bib_number', $bib)->firstOrFail();
    $this->describe = function (string $bib, ?string $gender, ?int $age): void {
        ($this->runner)($bib)->update(['attendee_data' => array_filter([
            'gender' => $gender,
            'date_of_birth' => $age === null ? null : $this->event->start_date->subYears($age)->subDays(10)->toDateString(),
        ])]);
        ($this->runner)($bib)->user->update(['gender' => null, 'date_of_birth' => null]);
    };
    $this->saveCategories = fn (array $categories, int $top = 0) => $this->putJson($this->race.'/settings', [
        'categories' => $categories, 'exclude_top_overall' => $top,
    ]);
    // Runs the race to the review stage. Times are milliseconds by bib.
    $this->finishRace = function (array $times, int $clock = 0): string {
        $run = (string) Str::uuid();
        $this->postJson($this->race.'/start', ['run_key' => $run, 'clock_adjustment_ms' => $clock])->assertOk();
        $this->postJson($this->race.'/finish-captures', ['run_key' => $run, 'captures' => array_map(
            fn (string|int $bib, int $time): array => [
                'operation_id' => (string) Str::uuid(), 'elapsed_ms' => $time, 'attendee_id' => ($this->runner)((string) $bib)->id,
            ], array_keys($times), $times,
        )])->assertOk();
        $this->postJson($this->race.'/stop', ['run_key' => $run])->assertOk();

        return $run;
    };
    $this->act = fn (string $run, string $action, array $data = []) => $this->postJson($this->race.'/results/actions', [
        'run_key' => $run, 'operation_id' => (string) Str::uuid(), 'action' => $action,
        'revision' => $this->event->raceSession()->first()->results_revision, ...$data,
    ]);
});

test('runners are placed overall, by gender and by gender within their category', function (): void {
    Queue::fake();
    ($this->describe)('101', 'male', 30);
    ($this->describe)('102', 'female', 25);
    ($this->describe)('103', 'Male', 15);
    ($this->describe)('104', 'female', 40);
    ($this->describe)('105', null, 40);
    ($this->saveCategories)($this->categories)->assertOk()
        ->assertJsonPath('data.categories.1.name', '18 & Over')->assertJsonPath('data.locked', false);

    $run = ($this->finishRace)(['101' => 60000, '102' => 61000, '103' => 62000, '104' => 63000, '105' => 64000]);
    $rows = collect($this->getJson($this->race.'/results')->assertOk()
        ->assertJsonPath('data.categories', ['17 & Under', '18 & Over'])->json('data.standings'))->keyBy('bib_number');
    $places = fn (string $bib): array => [$rows[$bib]['rank'], $rows[$bib]['gender_rank'], $rows[$bib]['category_rank'], $rows[$bib]['category']];

    expect($places('101'))->toBe([1, 1, 1, '18 & Over'])
        ->and($places('102'))->toBe([2, 1, 1, '18 & Over'])
        ->and($places('103'))->toBe([3, 2, 1, '17 & Under'])
        ->and($places('104'))->toBe([4, 2, 2, '18 & Over'])
        ->and($places('105'))->toBe([5, null, null, '18 & Over']);

    ($this->act)($run, 'publish')->assertOk();
    Queue::assertPushed(GenerateRaceCertificates::class);
    Queue::assertPushed(NotifyRaceResultsPublished::class);
    $board = '/api/v1/events/'.$this->event->slug.'/leaderboard';
    $this->getJson($board.'?gender=female&category='.urlencode('18 & Over'))->assertOk()
        ->assertJsonPath('data.categories', ['17 & Under', '18 & Over'])
        ->assertJsonCount(2, 'data.leaderboard')
        ->assertJsonPath('data.leaderboard.1.rank', 4)
        ->assertJsonPath('data.leaderboard.1.gender_rank', 2)
        ->assertJsonPath('data.leaderboard.1.category_rank', 2);

    // Published places are final.
    ($this->saveCategories)([])->assertConflict();
    $this->patchJson($this->race.'/runners/'.($this->runner)('105')->id, ['gender' => 'male'])->assertConflict();

    Notification::fake();
    (new NotifyRaceResultsPublished($this->event->raceSession()->first()->id))->handle();
    $runner = ($this->runner)('104')->user;
    Notification::assertSentTo($runner, SendNotification::class, fn (SendNotification $sent): bool => str_contains(
        json_encode($sent->toArray($runner), JSON_UNESCAPED_UNICODE), 'You placed #4 overall and 2nd in Female 18 & Over.',
    ));
});

test('the top finishers of each gender can be left out of category places', function (): void {
    foreach (['101' => 'male', '102' => 'male', '103' => 'female', '104' => 'female'] as $bib => $gender) {
        ($this->describe)((string) $bib, $gender, 30);
    }
    ($this->saveCategories)($this->categories, 1)->assertOk();
    ($this->finishRace)(['101' => 60000, '102' => 61000, '103' => 62000, '104' => 63000]);

    $rows = collect($this->getJson($this->race.'/results')->json('data.standings'))->keyBy('bib_number');
    expect($rows['101']['category_rank'])->toBeNull()->and($rows['101']['category_excluded'])->toBeTrue()
        ->and($rows['102']['category_rank'])->toBe(1)
        ->and($rows['103']['category_rank'])->toBeNull()
        ->and($rows['104']['category_rank'])->toBe(1);
});

test('equal times share gender and category places', function (): void {
    $row = fn (int $time): array => ['race_status' => 'finished', 'recorded_time_ms' => $time, 'gender' => 'male', 'category' => 'Open'];
    $rows = RaceCategoryService::withPlaces([$row(100), $row(100), $row(200)], 0);

    expect(array_column($rows, 'rank'))->toBe([1, 1, 3])
        ->and(array_column($rows, 'gender_rank'))->toBe([1, 1, 3])
        ->and(array_column($rows, 'category_rank'))->toBe([1, 1, 3])
        ->and(RaceCategoryService::placeLabel([...$rows[0], 'category_rank' => 12]))->toBe('12th in Male Open')
        ->and(RaceCategoryService::placeLabel([...$rows[0], 'category_rank' => 22]))->toBe('22nd in Male Open');
});

test('the organizer can choose a category by hand and return to the age category', function (): void {
    ($this->describe)('101', 'male', 30);
    ($this->saveCategories)([...$this->categories, ['name' => 'Elite']])->assertOk();
    $path = $this->race.'/runners/'.($this->runner)('101')->id;

    $this->patchJson($path, ['race_category' => 'Elite'])->assertOk()->assertJsonPath('data.category', 'Elite')
        ->assertJsonPath('data.category_chosen', true);
    $this->patchJson($path, ['race_category' => 'Unknown'])->assertUnprocessable();
    $this->patchJson($path, ['gender' => 'female'])->assertOk()->assertJsonPath('data.category', 'Elite')
        ->assertJsonPath('data.gender', 'female');
    $this->getJson($this->race.'/participants?query=101')->assertJsonPath('data.participants.0.category', 'Elite')
        ->assertJsonPath('data.participants.0.gender', 'female');
    $this->patchJson($path, ['race_category' => null])->assertOk()->assertJsonPath('data.category', '18 & Over');

    // Removing a category returns its runners to their age category.
    $this->patchJson($path, ['race_category' => 'Elite'])->assertOk();
    ($this->saveCategories)($this->categories)->assertOk();
    expect(($this->runner)('101')->race_category)->toBeNull();
});

test('unclear categories are refused', function (array $categories): void {
    ($this->saveCategories)($categories)->assertUnprocessable();
    expect($this->event->refresh()->race_categories)->toBeNull();
})->with([
    'shared ages' => [[['name' => 'A', 'max_age' => 20], ['name' => 'B', 'min_age' => 20]]],
    'same name' => [[['name' => 'Open'], ['name' => 'open']]],
    'ages reversed' => [[['name' => 'A', 'min_age' => 30, 'max_age' => 20]]],
    'no name' => [[['name' => '', 'min_age' => 1]]],
]);

test('only the race owner can change categories', function (): void {
    $participant = User::query()->where('email', 'participant@racerealm.test')->firstOrFail();
    $this->actingAs($participant, 'api');
    ($this->saveCategories)($this->categories)->assertForbidden();
    $this->patchJson($this->race.'/runners/'.($this->runner)('101')->id, ['gender' => 'male'])->assertForbidden();
});

test('a category change during review is recorded and stops an outdated publish', function (): void {
    ($this->saveCategories)($this->categories)->assertOk();
    $run = ($this->finishRace)(['101' => 60000]);
    $stale = $this->event->raceSession()->first()->results_revision;
    $this->patchJson($this->race.'/runners/'.($this->runner)('101')->id, ['race_category' => '17 & Under'])->assertOk();

    ($this->act)($run, 'publish', ['revision' => $stale])->assertConflict();
    $this->getJson($this->race.'/results')->assertJsonPath('data.history.0.action', 'details')
        ->assertJsonPath('data.history.0.after.category', '17 & Under')
        ->assertJsonPath('data.standings.0.category', '17 & Under');
});

test('a disqualified runner loses the place and gets no certificate', function (): void {
    ($this->describe)('101', 'male', 30);
    ($this->describe)('102', 'male', 30);
    ($this->saveCategories)($this->categories)->assertOk();
    $run = ($this->finishRace)(['101' => 60000, '102' => 61000]);
    ($this->act)($run, 'correct', [
        'attendee_id' => ($this->runner)('101')->id, 'race_status' => 'dsq', 'reason' => 'Left the course.',
    ])->assertOk();

    $rows = collect($this->getJson($this->race.'/results')->json('data.standings'))->keyBy('bib_number');
    expect($rows['101']['race_status'])->toBe('dsq')->and($rows['101']['rank'])->toBeNull()
        ->and($rows['102']['rank'])->toBe(1)->and($rows['102']['category_rank'])->toBe(1);
    $this->getJson($this->race.'/participants')->assertJsonPath('data.summary.dsq', 1);

    ($this->act)($run, 'publish')->assertOk();
    $this->assertDatabaseMissing('certificates', ['event_attendee_id' => ($this->runner)('101')->id]);
    $this->assertDatabaseHas('certificates', ['event_attendee_id' => ($this->runner)('102')->id]);
});

test('timing phones receive the number of top finishers left out', function (): void {
    ($this->saveCategories)([['name' => 'Open']], 2)->assertOk();
    $this->postJson($this->race.'/timing-plan', [
        'device_id' => (string) Str::uuid(), 'device_count' => 1, 'attendee_ids' => [($this->runner)('101')->id],
    ])->assertOk()->assertJsonPath('data.exclude_top_overall', 2);

    $this->event->raceSession()->delete();
    $this->postJson($this->race.'/start', ['run_key' => (string) Str::uuid()])
        ->assertOk()->assertJsonPath('data.exclude_top_overall', 2);
});

test('a missed start can be set when the race starts', function (): void {
    $data = $this->postJson($this->race.'/start', ['run_key' => (string) Str::uuid(), 'clock_adjustment_ms' => 90000])
        ->assertOk()->json('data');
    expect($data['elapsed_ms'])->toBeGreaterThanOrEqual(90000)->toBeLessThan(100000);
    $this->postJson($this->race.'/start', ['clock_adjustment_ms' => -1])->assertUnprocessable();
});

test('a prepared race can start before its plan was made, within twelve hours', function (): void {
    $device = (string) Str::uuid();
    $plan = $this->postJson($this->race.'/timing-plan', [
        'device_id' => $device, 'device_count' => 1, 'attendee_ids' => [($this->runner)('101')->id],
    ])->assertOk()->assertJsonStructure(['data' => ['roster' => [['id', 'bib_number', 'name', 'gender', 'category']]]])->json('data');
    $start = fn (int $ms) => $this->postJson($this->race.'/timing-start', [
        'run_key' => $plan['run_key'], 'device_id' => $device, 'started_at_ms' => $ms,
    ]);

    $start($plan['prepared_at_ms'] - 13 * 3600 * 1000)->assertConflict();
    $start($plan['prepared_at_ms'] - 20 * 60 * 1000)->assertOk();
});

test('every finish time can be moved during review without changing the captures', function (): void {
    $run = ($this->finishRace)(['101' => 60400, '102' => 61000]);
    ($this->act)($run, 'adjust_clock', ['adjustment_ms' => 8700, 'reason' => 'Start pressed late.'])->assertOk();

    $this->getJson($this->race.'/results')->assertJsonPath('data.standings.0.recorded_time_ms', 69100)
        ->assertJsonPath('data.standings.0.recorded_time_seconds', 69)
        ->assertJsonPath('data.clock_adjustment_ms', 8700)
        ->assertJsonPath('data.history.0.after.clock_adjustment_ms', 8700);
    expect(($this->runner)('101')->recorded_time)->toBe(69)
        ->and(RaceFinishCapture::query()->orderBy('elapsed_ms')->pluck('elapsed_ms')->all())->toBe([60400, 61000]);

    ($this->act)($run, 'adjust_clock', ['adjustment_ms' => -70000, 'reason' => 'Too far.'])->assertUnprocessable();
    ($this->act)($run, 'adjust_clock', ['adjustment_ms' => 0, 'reason' => 'Nothing.'])->assertUnprocessable();
    ($this->act)($run, 'adjust_clock', ['adjustment_ms' => -8700, 'reason' => 'Start was right.'])->assertOk();
    $this->getJson($this->race.'/results')->assertJsonPath('data.standings.0.recorded_time_ms', 60400);
});

test('a no bib finish assigned after a clock change gets the adjusted time', function (): void {
    $run = (string) Str::uuid();
    $ids = [(string) Str::uuid(), (string) Str::uuid()];
    $this->postJson($this->race.'/start', ['run_key' => $run])->assertOk();
    $this->postJson($this->race.'/finish-captures', ['run_key' => $run, 'captures' => [
        ['operation_id' => $ids[0], 'elapsed_ms' => 50000], ['operation_id' => $ids[1], 'elapsed_ms' => 51000],
    ]])->assertOk();
    $this->postJson($this->race.'/stop', ['run_key' => $run])->assertOk();
    ($this->act)($run, 'adjust_clock', ['adjustment_ms' => 5000, 'reason' => 'Start pressed late.'])->assertOk();
    $this->getJson($this->race.'/results')->assertJsonPath('data.captures.0.elapsed_ms', 55000);

    ($this->act)($run, 'assign', ['capture_id' => $ids[0], 'attendee_id' => ($this->runner)('101')->id, 'reason' => 'Video.'])->assertOk();
    $this->patchJson($this->race.'/finish-captures/'.$ids[1], ['run_key' => $run, 'attendee_id' => ($this->runner)('102')->id])->assertOk();
    expect(($this->runner)('101')->recorded_time_ms)->toBe(55000)
        ->and(($this->runner)('102')->recorded_time_ms)->toBe(56000);
});

test('a copied race keeps its categories', function (): void {
    ($this->saveCategories)($this->categories, 3)->assertOk();
    $slug = $this->postJson('/api/v1/events/'.$this->event->slug.'/duplicate')->assertSuccessful()->json('data.slug');
    $copy = Event::query()->where('slug', $slug)->firstOrFail();
    expect($copy->race_categories)->toBe($this->event->refresh()->race_categories)->and($copy->category_exclude_top)->toBe(3);
});
