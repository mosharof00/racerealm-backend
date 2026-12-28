<?php

use App\Models\Challenge;
use App\Models\Club;
use App\Models\ClubMember;
use App\Models\Post;
use App\Models\User;
use App\Notifications\SendNotification;
use App\Services\Api\Auth\TokenService;
use Database\Seeders\LocalRaceDemoSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    config(['auth.demo_password' => Str::random(24)]);
    $this->seed(LocalRaceDemoSeeder::class);
    Notification::fake();

    $this->admin = User::query()->where('email', 'admin@racerealm.test')->firstOrFail();
    $this->runner = User::query()->where('email', 'participant@racerealm.test')->firstOrFail();
    $this->club = Club::query()->where('slug', 'local-run-club')->firstOrFail();
    $this->owner = $this->club->organization->owner;
    $this->post = $this->club->posts()->firstOrFail();
    $this->member = fn (string $status): ClubMember => ClubMember::query()->updateOrCreate(
        ['club_id' => $this->club->id, 'user_id' => $this->runner->id],
        ['status' => $status],
    );
    // The app signs in with a token, apart from the admin's browser session.
    $this->api = function (string $path) {
        auth()->forgetGuards();

        return $this->withToken(app(TokenService::class)->generateTokens($this->runner, 'phone-a')['access_token'])->getJson('/api/v1'.$path);
    };
    $this->actingAs($this->admin, 'web');
});

test('only admins can open or change clubs', function (): void {
    foreach ([$this->runner, $this->owner] as $user) {
        $this->actingAs($user, 'web');
        $this->get('/clubs')->assertForbidden();
        $this->get("/clubs/{$this->club->id}")->assertForbidden();
        $this->delete("/clubs/{$this->club->id}", ['reason' => 'x'])->assertForbidden();
    }
});

test('the list can be searched and filtered', function (): void {
    ($this->member)('pending');

    foreach (['search=LOCAL run', 'search='.$this->owner->email, 'topic='.$this->club->category?->slug, ''] as $query) {
        $this->get("/clubs?{$query}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('clubs/index')
            ->has('clubs.data', 1)
            ->where('clubs.data.0.name', 'Local Run Club')
            ->where('clubs.data.0.requests', 1)
            ->where('counts', ['active' => 1, 'removed' => 0]));
    }
    foreach (['search=nothing', 'topic=nothing', 'status=removed'] as $query) {
        $this->get("/clubs?{$query}")->assertInertia(fn (Assert $page) => $page->has('clubs.data', 0));
    }
});

test('each tab lists its own rows', function (): void {
    ($this->member)('pending');
    $rows = fn (string $tab) => $this->get("/clubs/{$this->club->id}?tab={$tab}")->assertOk()->inertiaProps('rows.data');

    expect($rows('requests'))->toHaveCount(1)
        ->and($rows('requests')[0]['user']['email'])->toBe($this->runner->email)
        ->and(array_column(array_column($rows('members'), 'user'), 'email'))->not->toContain($this->runner->email)
        ->and($rows('posts')[0]['text'])->toBe($this->post->caption)
        ->and($rows('challenges'))->toHaveCount($this->club->challenges()->count())
        ->and($rows('unknown'))->toEqual($rows('members'));
});

test('club details can be corrected and unsuitable photos removed', function (): void {
    $this->club->update(['avatar_url' => 'clubs/a.jpg', 'cover_url' => 'clubs/c.jpg', 'social_links' => ['website' => 'https://example.com']]);

    $this->patch("/clubs/{$this->club->id}", [
        'name' => 'Better name', 'topic' => 'community', 'location' => 'Arima', 'description' => '', 'remove_avatar' => true, 'remove_links' => true,
    ])->assertSessionHasNoErrors();

    $club = $this->club->fresh();
    expect($club->only(['name', 'location', 'description', 'avatar_url', 'social_links']))
        ->toBe(['name' => 'Better name', 'location' => 'Arima', 'description' => null, 'avatar_url' => null, 'social_links' => []])
        ->and($club->category->slug)->toBe('community')
        ->and($club->cover_url)->toContain('clubs/c.jpg');

    $this->patch("/clubs/{$this->club->id}", ['name' => '', 'topic' => 'running', 'location' => ''])
        ->assertSessionHasErrors(['name', 'topic', 'location']);
});

test('removing a club takes its posts and challenges out of the app until it is restored', function (): void {
    $challenge = Challenge::query()->create([
        'club_id' => $this->club->id, 'slug' => 'club-week', 'title' => 'Club week', 'goal_type' => 'distance',
        'goal_value' => 10, 'start_date' => now()->subDay(), 'end_date' => now()->addWeek(),
    ]);
    $loose = Post::query()->create([
        'slug' => 'no-club', 'author_id' => $this->owner->id, 'caption' => 'No club', 'post_date' => now(), 'status' => 'active',
    ]);
    $feed = fn (): array => array_column(($this->api)('/posts?per_page=50')->assertOk()->json('data.posts'), 'slug');
    expect($feed())->toContain($this->post->slug, $loose->slug);
    ($this->api)("/challenges/{$challenge->slug}")->assertOk();

    $this->actingAs($this->admin, 'web')->delete("/clubs/{$this->club->id}")->assertSessionHasErrors('reason');
    $this->delete("/clubs/{$this->club->id}", ['reason' => 'Selling fake race entries'])->assertSessionHasNoErrors();
    $this->assertSoftDeleted($this->club);
    Notification::assertSentTo($this->owner, SendNotification::class, fn ($note) => str_contains(json_encode($note->toArray($this->owner)), 'Selling fake race entries'));

    expect($feed())->not->toContain($this->post->slug)->toContain($loose->slug);
    ($this->api)("/challenges/{$challenge->slug}")->assertNotFound();
    ($this->api)("/posts/{$this->post->slug}")->assertNotFound();
    $this->get("/app/post/share/{$this->post->slug}")->assertDontSee($this->post->caption);

    $this->actingAs($this->admin, 'web')->get("/clubs/{$this->club->id}")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->whereNot('club.removed_at', null));
    $this->patch("/clubs/{$this->club->id}", ['name' => 'x'])->assertNotFound();
    $this->post("/clubs/{$this->club->id}/restore")->assertRedirect();
    expect($feed())->toContain($this->post->slug);
    ($this->api)("/challenges/{$challenge->slug}")->assertOk();
});

test('a join request is answered once and the runner is told', function (bool $approve, string $status, string $text): void {
    $member = ($this->member)('pending');
    $url = "/clubs/{$this->club->id}/requests/{$member->id}";

    $this->post($url, ['approve' => $approve])->assertSessionHas('success');
    expect($member->fresh()->status)->toBe($status);
    Notification::assertSentTo($this->runner, SendNotification::class, fn ($note) => str_contains(json_encode($note->toArray($this->runner)), $text));

    $this->post($url, ['approve' => ! $approve])->assertSessionHas('error');
    expect($member->fresh()->status)->toBe($status);
})->with([[true, 'approved', 'was approved'], [false, 'rejected', 'was declined']]);

test('a member can be removed, but only through their own club', function (): void {
    $member = ($this->member)('approved');
    $other = Club::query()->create(['organization_id' => $this->club->organization_id, 'name' => 'Other', 'slug' => 'other']);

    $this->delete("/clubs/{$other->id}/members/{$member->id}");
    $this->assertModelExists($member);
    $this->patch("/clubs/{$other->id}/posts/{$this->post->id}/pin", ['pinned' => true])->assertNotFound();
    $this->delete("/clubs/{$this->club->id}/members/{$member->id}")->assertSessionHas('success');
    $this->assertModelMissing($member);
});

test('a post can be pinned, hidden and shown again', function (): void {
    $this->patch("/clubs/{$this->club->id}/posts/{$this->post->id}/pin", ['pinned' => true])->assertSessionHas('success');
    expect($this->post->fresh()->pinned_at)->not->toBeNull()->and($this->post->fresh()->pinned_by)->toBe($this->admin->id);
    $this->patch("/clubs/{$this->club->id}/posts/{$this->post->id}/pin", ['pinned' => false]);
    expect($this->post->fresh()->pinned_at)->toBeNull();

    $hidden = fn () => $this->get("/clubs/{$this->club->id}?tab=posts")->inertiaProps('rows.data.0.hidden');
    $this->post("/moderation/posts/{$this->post->id}", ['action' => 'remove']);
    expect($hidden())->toBeTrue();
    $this->post("/moderation/posts/{$this->post->id}", ['action' => 'dismiss']);
    expect($hidden())->toBeFalse();
});
