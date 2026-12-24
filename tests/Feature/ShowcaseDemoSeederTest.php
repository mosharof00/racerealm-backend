<?php

use App\Jobs\GenerateRaceCertificates;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\User;
use App\Services\CertificateService;
use Database\Seeders\ShowcaseDemoSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Storage::fake('public');
    Queue::fake([GenerateRaceCertificates::class]);

    $this->accounts = collect(['participant', 'organizer', 'admin'])->mapWithKeys(fn (string $name): array => [
        $name => ['email' => "demo-{$name}@racerealm.test", 'password' => Str::random(20)],
    ])->all();
    config(['demo.accounts' => $this->accounts]);
});

it('builds a demo the client can sign in to', function (): void {
    $this->seed(ShowcaseDemoSeeder::class);

    foreach (['participant', 'organizer'] as $name) {
        $this->postJson('/api/auth/login', $this->accounts[$name])->assertOk();
    }
    expect(User::query()->where('email', $this->accounts['admin']['email'])->firstOrFail()->hasRole('admin'))->toBeTrue();

    $runner = User::query()->where('email', $this->accounts['participant']['email'])->firstOrFail();
    $home = $this->actingAs($runner, 'api')->getJson('/api/v1/home')->assertOk()->json('data');
    expect($home['featured_events'])->toHaveCount(3)
        ->and($home['shops'])->not->toBeEmpty()
        ->and(collect($home['upcoming_events'])->pluck('slug'))->not->toContain('carnival-friday-fun-run');

    foreach (['/api/v1/posts', '/api/v1/clubs/browse', '/api/v1/shop/items', '/api/user/notifications'] as $url) {
        $this->getJson($url)->assertOk();
    }
    $this->getJson('/api/privacy-policy')->assertOk()->assertSee('Placeholder text');
    Storage::disk('public')->assertExists('demo/start-line.jpg');
});

it('publishes results that filter by real age groups', function (): void {
    $this->seed(ShowcaseDemoSeeder::class);
    $runner = User::query()->where('email', $this->accounts['participant']['email'])->firstOrFail();

    $groups = collect($this->actingAs($runner, 'api')
        ->getJson('/api/v1/events/savannah-sunset-5k/leaderboard?per_page=50')->assertOk()
        ->assertJsonPath('data.results_status', 'published')->json('data.leaderboard'))->pluck('age_group')->unique();

    expect($groups)->toContain('under_18', '18-29', '30-39', '40-49', '50+');
});

it('gives certificates to finishers only', function (): void {
    $this->seed(ShowcaseDemoSeeder::class);
    $event = Event::query()->where('slug', 'savannah-sunset-5k')->firstOrFail();

    $created = app(CertificateService::class)->generateCertificatesForEvent($event, $event->raceSession->published_results);

    expect($created)->toBe($event->attendees()->where('race_status', 'finished')->count())
        ->and($event->attendees()->whereIn('race_status', ['dnf', 'dns'])->count())->toBe(2);
});

it('keeps tester data when it runs again', function (): void {
    $this->seed(ShowcaseDemoSeeder::class);
    $counts = [User::query()->count(), Event::query()->count(), EventAttendee::query()->count()];

    config(['demo.accounts.participant.password' => 'a-brand-new-password']);
    $this->seed(ShowcaseDemoSeeder::class);

    expect([User::query()->count(), Event::query()->count(), EventAttendee::query()->count()])->toBe($counts);
    $this->postJson('/api/auth/login', [...$this->accounts['participant'], 'password' => 'a-brand-new-password'])->assertOk();
});

it('refuses to run without accounts or in production', function (): void {
    config(['demo.accounts.admin.password' => 'short']);
    expect(fn () => $this->seed(ShowcaseDemoSeeder::class))->toThrow(LogicException::class, 'DEMO_ADMIN_PASSWORD');

    config(['demo.accounts' => $this->accounts]);
    $this->app['env'] = 'production';
    expect(fn () => (new ShowcaseDemoSeeder)->run())->toThrow(LogicException::class, 'production');
});
