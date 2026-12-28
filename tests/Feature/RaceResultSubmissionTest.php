<?php

use App\Jobs\GenerateSubmittedResultCertificate;
use App\Models\ActivityLog;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\Organization;
use App\Models\RaceResultSubmission;
use App\Models\RaceSession;
use App\Models\User;
use Database\Seeders\LocalRaceDemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Storage::fake('public');
    config(['auth.demo_password' => Str::random(24)]);
    $this->seed(LocalRaceDemoSeeder::class);
    Carbon::setTestNow('2026-12-28 15:00:00');

    $this->runner = User::query()->where('email', 'participant@racerealm.test')->firstOrFail();
    $this->organizer = User::query()->where('email', 'organizer@racerealm.test')->firstOrFail();
    $this->race = Event::query()->create([
        'organization_id' => Organization::query()->where('slug', 'local-race-team')->value('id'),
        'slug' => 'virtual-5k', 'title' => 'Virtual 5K', 'type' => 'online', 'distance_meters' => 5000,
        'start_date' => '2026-12-26 05:30:00', 'end_date' => '2026-12-29 20:00:00',
        'status' => 'publish', 'visibility' => 'public',
    ]);
    $this->attendee = EventAttendee::query()->create([
        'event_id' => $this->race->id, 'user_id' => $this->runner->id, 'bib_number' => '7',
        'race_status' => 'registered', 'registered_at' => now()->subDays(5),
    ]);
    $this->activity = fn (array $changes = []): ActivityLog => ActivityLog::query()->create([
        'user_id' => $this->runner->id, 'activity_type' => 'run', 'distance_meters' => 5010,
        'duration_seconds' => 1500, 'start_time' => '2026-12-27 10:00:00', 'end_time' => '2026-12-27 10:25:00', ...$changes,
    ]);
    $this->manual = fn (array $changes = []): array => [
        'activity_type' => 'run', 'distance_meters' => 5000, 'duration_seconds' => 1620,
        'performed_on' => '2026-12-27', 'photo' => UploadedFile::fake()->image('watch.jpg'), ...$changes,
    ];
    $this->url = '/api/v1/events/virtual-5k/my-result';
    $this->send = fn (array $data) => $this->actingAs($this->runner, 'api')->postJson($this->url, $data);
    $this->review = fn (array $data) => $this->actingAs($this->organizer, 'api')
        ->postJson('/api/v1/events/virtual-5k/submitted-results/'.RaceResultSubmission::query()->value('id').'/review', $data);
});

afterEach(fn () => Carbon::setTestNow());

it('takes a recorded activity to the leaderboard and a certificate', function (): void {
    $activity = ($this->activity)();
    ($this->activity)(['distance_meters' => 3000]);
    ($this->activity)(['start_time' => '2026-12-20 10:00:00']);

    $this->actingAs($this->runner, 'api')->getJson($this->url)->assertOk()
        ->assertJsonPath('data.can_submit', true)->assertJsonCount(1, 'data.activities')
        ->assertJsonPath('data.activities.0.id', $activity->id)
        ->assertJsonPath('data.submit_until', '2027-01-05');
    ($this->send)(['activity_id' => $activity->id])->assertCreated()->assertJsonPath('data.status', 'pending');
    expect($this->organizer->notifications()->sole()->data['title'])->toBe('New result to review')
        ->and($this->attendee->refresh()->race_status)->toBe('registered');

    // Deleting the activity later doesn't take the result away.
    $activity->delete();
    $this->actingAs($this->organizer, 'api')->getJson('/api/v1/events/virtual-5k/submitted-results?status=pending')->assertOk()
        ->assertJsonPath('data.counts.pending', 1)->assertJsonPath('data.submissions.0.runner.bib_number', '7')
        ->assertJsonPath('data.submissions.0.duration_seconds', 1500);
    ($this->review)(['action' => 'approve'])->assertOk()->assertJsonPath('data.status', 'approved');

    expect($this->attendee->refresh()->only('race_status', 'recorded_time', 'recorded_time_ms'))
        ->toBe(['race_status' => 'finished', 'recorded_time' => 1500, 'recorded_time_ms' => 1500000]);
    $this->actingAs($this->runner, 'api')->getJson('/api/v1/events/virtual-5k/leaderboard')->assertOk()
        ->assertJsonPath('data.leaderboard.0.recorded_time_seconds', 1500);
    $this->getJson('/api/v1/certificates')->assertOk()->assertSee('Virtual 5K');
    expect($this->runner->notifications()->get()->pluck('data.title'))->toContain('Result approved', 'Certificate Issued!');
    ($this->send)(($this->manual)())->assertUnprocessable()->assertJsonPath('message', 'Your result is already approved.');
    ($this->review)(['action' => 'reject', 'note' => 'Changed my mind'])->assertConflict();
});

it('lets a runner correct a typed result and send it again after a rejection', function (): void {
    ($this->send)(($this->manual)())->assertCreated();
    $first = RaceResultSubmission::query()->value('photo_path');
    Storage::disk('public')->assertExists($first);

    ($this->send)(($this->manual)(['duration_seconds' => 1700]))->assertCreated();
    Storage::disk('public')->assertMissing($first);
    expect($this->organizer->notifications()->count())->toBe(1);

    ($this->review)(['action' => 'reject'])->assertUnprocessable();
    ($this->review)(['action' => 'reject', 'note' => 'The photo is blurry.'])->assertOk();
    expect($this->attendee->refresh()->race_status)->toBe('registered')
        ->and($this->runner->notifications()->sole()->data['body'])->toContain('The photo is blurry. You can send it again.');
    $this->actingAs($this->runner, 'api')->getJson($this->url)->assertJsonPath('data.submission.review_note', 'The photo is blurry.');

    ($this->send)(($this->manual)())->assertCreated()->assertJsonPath('data.review_note', null);
    expect(RaceResultSubmission::query()->count())->toBe(1)->and($this->organizer->notifications()->count())->toBe(2);
});

it('refuses results that break the rules', function (Closure $data, string $message): void {
    ($this->send)($data->call($this))->assertUnprocessable()->assertJsonPath('message', $message);
    expect(RaceResultSubmission::query()->count())->toBe(0)->and(Storage::disk('public')->allFiles('results'))->toBe([]);
})->with([
    'too short' => [fn () => ($this->manual)(['distance_meters' => 4000]), 'This is shorter than the race distance.'],
    'no photo' => [fn () => ($this->manual)(['photo' => null]), 'Add a photo of your result, such as your watch or treadmill screen.'],
    'before the race' => [fn () => ($this->manual)(['performed_on' => '2026-12-25']), "This date isn't one of the race dates."],
    'not yet run' => [fn () => tap(($this->manual)(['performed_on' => '2026-12-29']), fn () => Carbon::setTestNow('2026-12-28 09:00:00')), 'Choose a date that has already passed.'],
    'old activity' => [fn () => ['activity_id' => ($this->activity)(['start_time' => '2026-12-20 10:00:00'])->id], "This activity isn't from the race dates."],
]);

it('only accepts results while the race is open to them', function (array $event, array $attendee, string $message): void {
    $this->race->update($event);
    $this->attendee->update($attendee);
    ($this->send)(($this->manual)())->assertUnprocessable()->assertJsonPath('message', $message);
    $this->getJson($this->url)->assertJsonPath('data.can_submit', false)->assertJsonPath('data.reason', $message);
})->with([
    'in person' => [['type' => 'physical'], [], 'The organizer times this race, so there is nothing to send.'],
    'not started' => [['start_date' => '2027-01-08', 'end_date' => '2027-01-08'], [], 'You can send your result once the race starts.'],
    'long over' => [['start_date' => '2026-12-01', 'end_date' => '2026-12-02'], [], 'The time to send results for this race has passed.'],
    'unpaid' => [[], ['race_status' => 'pending_payment'], 'Join this race before sending a result.'],
    'already timed' => [[], ['race_status' => 'finished'], 'You already have a result for this race.'],
]);

it('keeps other people out', function (): void {
    $activity = ($this->activity)();
    $activity->update(['user_id' => $this->organizer->id]);
    ($this->send)(['activity_id' => $activity->id])->assertNotFound();
    ($this->send)(($this->manual)())->assertCreated();

    $id = RaceResultSubmission::query()->value('id');
    $this->getJson('/api/v1/events/virtual-5k/submitted-results')->assertForbidden();
    $this->postJson("/api/v1/events/virtual-5k/submitted-results/{$id}/review", ['action' => 'approve'])->assertForbidden();

    $other = User::factory()->create();
    $other->assignRole('organizer');
    $this->actingAs($other, 'api')->getJson('/api/v1/events/virtual-5k/submitted-results')->assertNotFound();
    $this->postJson("/api/v1/events/virtual-5k/submitted-results/{$id}/review", ['action' => 'approve'])->assertNotFound();
});

it('keeps approved virtual runners out of the race timer and lists them after the timed runners', function (): void {
    Queue::fake([GenerateSubmittedResultCertificate::class]);
    $this->race->update(['type' => 'hybrid']);
    ($this->send)(($this->manual)())->assertCreated();
    ($this->review)(['action' => 'approve'])->assertOk();
    Queue::assertPushed(GenerateSubmittedResultCertificate::class);

    $this->postJson('/api/v1/events/virtual-5k/race/start', ['attendee_ids' => [$this->attendee->id]])->assertUnprocessable();
    expect($this->attendee->refresh()->race_status)->toBe('finished');

    $session = RaceSession::query()->create([
        'event_id' => $this->race->id, 'run_key' => (string) Str::uuid(), 'started_by' => $this->organizer->id, 'status' => 'completed',
        'started_at' => now(), 'ended_at' => now(), 'results_revision' => 1,
        'published_results' => [['id' => 999, 'rank' => 1, 'bib_number' => '1', 'name' => 'Timed Runner', 'username' => 'timed', 'avatar_url' => null, 'gender' => null, 'age_group' => null, 'race_status' => 'finished', 'recorded_time_ms' => 1900000, 'recorded_time_seconds' => 1900]],
    ]);
    $this->getJson('/api/v1/events/virtual-5k/leaderboard')->assertJsonCount(1, 'data.leaderboard');
    $session->update(['results_published_at' => now()]);
    $this->getJson('/api/v1/events/virtual-5k/leaderboard')->assertOk()
        ->assertJsonPath('data.leaderboard.0.rank', 1)
        ->assertJsonPath('data.leaderboard.1.rank', null)->assertJsonPath('data.leaderboard.1.recorded_time_seconds', 1620);
});
