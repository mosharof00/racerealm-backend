<?php

use App\Models\Challenge;
use App\Models\Club;
use App\Models\ClubMember;
use App\Models\Organization;
use App\Models\Post;
use App\Models\User;
use App\Services\Api\Auth\TokenService;
use Database\Seeders\LocalRaceDemoSeeder;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['auth.demo_password' => Str::random(24)]);
    $this->seed(LocalRaceDemoSeeder::class);

    $this->runner = User::query()->where('email', 'participant@racerealm.test')->firstOrFail();
    $this->organizer = User::query()->where('email', 'organizer@racerealm.test')->firstOrFail();
    $this->club = Club::query()->create([
        'organization_id' => Organization::query()->where('owner_id', $this->organizer->id)->value('id'),
        'name' => 'Harbor Runners',
        'slug' => 'harbor-runners',
        'location' => 'Lisbon',
    ]);
    $this->challenge = Challenge::query()->create([
        'club_id' => $this->club->id,
        'slug' => 'december-100k',
        'title' => 'December 100k',
        'goal_type' => 'distance',
        'goal_value' => 100,
        'start_date' => now()->subDays(5),
        'end_date' => now()->addDays(5),
        'status' => 'active',
    ]);
    $this->runnerToken = app(TokenService::class)->generateTokens($this->runner, 'runner-phone')['access_token'];
});

function approve(object $test): void
{
    ClubMember::query()->updateOrCreate(
        ['club_id' => $test->club->id, 'user_id' => $test->runner->id],
        ['status' => 'approved'],
    );
}

test('asking to join shows as pending and tells the club owner', function (): void {
    $this->withToken($this->runnerToken)
        ->postJson('/api/v1/clubs/harbor-runners/join')
        ->assertOk()
        ->assertJsonPath('data.is_pending', true);

    $this->withToken($this->runnerToken)
        ->getJson('/api/v1/clubs/browse/harbor-runners')
        ->assertOk()
        ->assertJsonPath('data.is_pending', true)
        ->assertJsonPath('data.is_joined', false)
        ->assertJsonPath('data.is_owner', false)
        ->assertJsonPath('data.location', 'Lisbon');

    $this->withToken($this->runnerToken)
        ->getJson('/api/v1/clubs/browse')
        ->assertOk()
        ->assertJsonFragment(['slug' => 'harbor-runners', 'is_joined' => false, 'is_pending' => true]);

    expect($this->organizer->notifications()->latest()->first()?->data['data']['type'] ?? null)
        ->toBe('club_join_request');
});

test('the runner hears when the owner approves', function (): void {
    ClubMember::query()->create(['club_id' => $this->club->id, 'user_id' => $this->runner->id, 'status' => 'pending']);
    $ownerToken = app(TokenService::class)->generateTokens($this->organizer, 'owner-phone')['access_token'];

    $this->withToken($ownerToken)
        ->postJson("/api/v1/clubs/harbor-runners/join-requests/{$this->runner->username}/accept")
        ->assertOk();

    expect($this->runner->notifications()->latest()->first()?->data['data']['type'] ?? null)
        ->toBe('club_join_approved');
});

test('only club members can join its challenges', function (): void {
    $this->withToken($this->runnerToken)
        ->postJson('/api/v1/challenges/december-100k/join')
        ->assertForbidden();

    approve($this);

    $this->withToken($this->runnerToken)
        ->postJson('/api/v1/challenges/december-100k/join')
        ->assertOk()
        ->assertJsonPath('data.is_joined', true);
});

test('an ended challenge cannot be joined', function (): void {
    approve($this);
    $this->challenge->update(['end_date' => now()->subDay()]);

    $this->withToken($this->runnerToken)
        ->postJson('/api/v1/challenges/december-100k/join')
        ->assertUnprocessable();
});

function clubPost(object $test, string $caption): Post
{
    return Post::query()->create([
        'slug' => Str::slug($caption).'-'.Str::random(4),
        'club_id' => $test->club->id,
        'author_id' => $test->organizer->id,
        'caption' => $caption,
        'post_date' => now(),
        'status' => 'active',
    ]);
}

test('members cannot pin club posts', function (): void {
    approve($this);
    $post = clubPost($this, 'Club rules');

    $this->withToken($this->runnerToken)
        ->postJson("/api/v1/posts/{$post->slug}/pin")
        ->assertForbidden();
});

test('the club owner pins a post to the top of the club feed', function (): void {
    $older = clubPost($this, 'Club rules');
    clubPost($this, 'Saturday long run');
    $ownerToken = app(TokenService::class)->generateTokens($this->organizer, 'owner-phone')['access_token'];

    $this->withToken($ownerToken)
        ->postJson("/api/v1/posts/{$older->slug}/pin")
        ->assertOk();

    $this->withToken($ownerToken)
        ->getJson('/api/v1/posts?club_slug=harbor-runners')
        ->assertOk()
        ->assertJsonPath('data.posts.0.caption', 'Club rules')
        ->assertJsonPath('data.posts.0.is_pinned', true)
        ->assertJsonPath('data.posts.0.can_pin', true)
        ->assertJsonPath('data.posts.1.is_pinned', false);
});
