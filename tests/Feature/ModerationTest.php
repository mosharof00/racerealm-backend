<?php

use App\Models\Club;
use App\Models\Comment;
use App\Models\Follow;
use App\Models\Organization;
use App\Models\Post;
use App\Models\PostReport;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\Api\Auth\TokenService;
use Database\Seeders\LocalRaceDemoSeeder;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->password = Str::random(24);
    config(['auth.demo_password' => $this->password]);
    $this->seed(LocalRaceDemoSeeder::class);

    $this->me = User::query()->where('email', 'participant@racerealm.test')->firstOrFail();
    $this->other = User::query()->where('email', 'runner102@racerealm.test')->firstOrFail();
    $this->third = User::query()->where('email', 'runner103@racerealm.test')->firstOrFail();
    $this->token = app(TokenService::class)->generateTokens($this->me, 'phone-a')['access_token'];

    $this->makePost = fn (User $author, string $caption = 'Morning run'): Post => Post::query()->create([
        'slug' => Str::slug($caption).'-'.Str::random(6),
        'author_id' => $author->id,
        'caption' => $caption,
        'post_date' => now(),
        'status' => 'active',
    ]);
});

function feedSlugs(object $test): array
{
    return collect(
        $test->withToken($test->token)->getJson('/api/v1/posts')->assertOk()->json('data.posts')
    )->pluck('slug')->all();
}

test('lists the report reasons', function (): void {
    $this->withToken($this->token)
        ->getJson('/api/v1/posts/report-reasons')
        ->assertOk()
        ->assertJsonFragment(['key' => 'spam', 'label' => 'Spam']);
});

test('reporting a post records it once and hides it from the reporter', function (): void {
    $post = ($this->makePost)($this->other);

    foreach (['spam', 'harassment'] as $reason) {
        $this->withToken($this->token)
            ->postJson("/api/v1/posts/{$post->slug}/report", ['reason' => $reason])
            ->assertOk()
            ->assertJsonPath('data.hidden', true);
    }

    expect(PostReport::query()->where('post_id', $post->id)->count())->toBe(1)
        ->and(PostReport::query()->where('post_id', $post->id)->value('reason'))->toBe('harassment')
        ->and(feedSlugs($this))->not->toContain($post->slug)
        ->and($post->refresh()->status)->toBe('active');
});

test('a report needs a listed reason, and details for "other"', function (): void {
    $post = ($this->makePost)($this->other);

    $this->withToken($this->token)
        ->postJson("/api/v1/posts/{$post->slug}/report", ['reason' => 'boring'])
        ->assertUnprocessable();

    $this->withToken($this->token)
        ->postJson("/api/v1/posts/{$post->slug}/report", ['reason' => 'other'])
        ->assertUnprocessable();
});

test('you cannot report your own post', function (): void {
    $post = ($this->makePost)($this->me);

    $this->withToken($this->token)
        ->postJson("/api/v1/posts/{$post->slug}/report", ['reason' => 'spam'])
        ->assertUnprocessable();
});

test('a post reported by enough different people leaves every feed until review', function (): void {
    config(['moderation.auto_hide_post_after_reports' => 3]);
    $post = ($this->makePost)($this->other);
    foreach (['runner103', 'runner104'] as $name) {
        PostReport::query()->create([
            'post_id' => $post->id,
            'reporter_id' => User::query()->where('email', "{$name}@racerealm.test")->value('id'),
            'reason' => 'spam',
        ]);
    }

    $this->withToken($this->token)
        ->postJson("/api/v1/posts/{$post->slug}/report", ['reason' => 'spam'])
        ->assertOk();

    expect($post->refresh()->status)->toBe('inactive');
});

test('hiding and unhiding a post', function (): void {
    $post = ($this->makePost)($this->other);

    $this->withToken($this->token)->postJson("/api/v1/posts/{$post->slug}/hide")->assertOk();
    expect(feedSlugs($this))->not->toContain($post->slug);

    $this->withToken($this->token)->deleteJson("/api/v1/posts/{$post->slug}/hide")->assertOk();
    expect(feedSlugs($this))->toContain($post->slug);
});

test('blocking removes their posts and comments and both follows', function (): void {
    $theirPost = ($this->makePost)($this->other, 'Their run');
    $thirdPost = ($this->makePost)($this->third, 'Third run');
    $theirComment = Comment::query()->create(['post_id' => $thirdPost->id, 'user_id' => $this->other->id, 'content' => 'Nice']);
    Comment::query()->create(['post_id' => $thirdPost->id, 'user_id' => $this->third->id, 'parent_id' => $theirComment->id, 'content' => 'Thanks']);
    $kept = Comment::query()->create(['post_id' => $thirdPost->id, 'user_id' => $this->third->id, 'content' => 'Kept']);
    Comment::query()->create(['post_id' => $thirdPost->id, 'user_id' => $this->other->id, 'parent_id' => $kept->id, 'content' => 'Hidden reply']);
    Follow::query()->create(['follower_id' => $this->me->id, 'following_id' => $this->other->id]);
    Follow::query()->create(['follower_id' => $this->other->id, 'following_id' => $this->me->id]);

    $this->withToken($this->token)
        ->postJson("/api/v1/users/{$this->other->username}/block")
        ->assertOk()
        ->assertJsonPath('data.is_blocked', true);

    expect(feedSlugs($this))->not->toContain($theirPost->slug)->toContain($thirdPost->slug)
        ->and(Follow::query()->whereIn('follower_id', [$this->me->id, $this->other->id])
            ->whereIn('following_id', [$this->me->id, $this->other->id])->exists())->toBeFalse();

    $comments = $this->withToken($this->token)
        ->getJson("/api/v1/posts/{$thirdPost->slug}/comments")
        ->assertOk()
        ->json('data.comments');

    expect($comments)->toHaveCount(1)
        ->and($comments[0]['comment'])->toBe('Kept')
        ->and($comments[0]['replies'])->toBe([])
        ->and($comments[0]['replies_count'])->toBe(0);

    $this->withToken($this->token)->getJson("/api/v1/posts/{$theirPost->slug}")->assertNotFound();
    $this->withToken($this->token)->postJson("/api/v1/posts/{$theirPost->slug}/like")->assertNotFound();
    $this->withToken($this->token)->postJson("/api/v1/posts/comments/{$theirComment->id}/like")->assertNotFound();
    $this->withToken($this->token)->postJson("/api/v1/users/{$this->other->username}/follow")->assertForbidden();
});

test('someone who blocked you disappears from your feed too', function (): void {
    $theirPost = ($this->makePost)($this->other);
    UserBlock::query()->create(['blocker_id' => $this->other->id, 'blocked_user_id' => $this->me->id]);

    expect(feedSlugs($this))->not->toContain($theirPost->slug);

    $this->withToken($this->token)
        ->postJson("/api/v1/posts/{$theirPost->slug}/comments", ['comment' => 'Hi'])
        ->assertNotFound();
});

test('blocked users list and unblocking', function (): void {
    $theirPost = ($this->makePost)($this->other);

    $this->withToken($this->token)->postJson("/api/v1/users/{$this->other->username}/block")->assertOk();

    $this->withToken($this->token)
        ->getJson('/api/user/blocked-users')
        ->assertOk()
        ->assertJsonCount(1, 'data.users')
        ->assertJsonPath('data.users.0.username', $this->other->username);

    $this->withToken($this->token)->deleteJson("/api/v1/users/{$this->other->username}/block")->assertOk();

    expect(feedSlugs($this))->toContain($theirPost->slug);
    $this->withToken($this->token)->getJson('/api/user/blocked-users')->assertJsonCount(0, 'data.users');
});

test('you cannot block yourself', function (): void {
    $this->withToken($this->token)
        ->postJson("/api/v1/users/{$this->me->username}/block")
        ->assertUnprocessable();
});

test('reporting a comment', function (): void {
    $post = ($this->makePost)($this->third);
    $comment = Comment::query()->create(['post_id' => $post->id, 'user_id' => $this->other->id, 'content' => 'Rude']);

    $this->withToken($this->token)
        ->postJson("/api/v1/posts/comments/{$comment->id}/report", ['reason' => 'harassment'])
        ->assertOk();
    $this->withToken($this->token)
        ->postJson("/api/v1/posts/comments/{$comment->id}/report", ['reason' => 'hate'])
        ->assertOk();

    $this->assertDatabaseCount('comment_reports', 1);
    $this->assertDatabaseHas('comment_reports', ['comment_id' => $comment->id, 'reason' => 'hate', 'status' => 'open']);
});

test('posts show their author and whether they are mine', function (): void {
    $mine = ($this->makePost)($this->me);

    $this->withToken($this->token)
        ->getJson("/api/v1/posts/{$mine->slug}")
        ->assertOk()
        ->assertJsonPath('data.author.username', $this->me->username)
        ->assertJsonPath('data.is_own_post', true);
});

test('a club owner can remove a member post from their club, others cannot', function (): void {
    $organizer = User::query()->where('email', 'organizer@racerealm.test')->firstOrFail();
    $club = Club::query()->create([
        'organization_id' => Organization::query()->where('owner_id', $organizer->id)->value('id'),
        'name' => 'Local Club',
        'slug' => 'local-club-'.Str::random(4),
    ]);
    $memberPost = ($this->makePost)($this->other);
    $memberPost->update(['club_id' => $club->id]);
    $outsidePost = ($this->makePost)($this->other, 'Outside');

    $token = app(TokenService::class)->generateTokens($organizer, 'org-phone')['access_token'];

    $this->withToken($token)->deleteJson("/api/v1/posts/{$memberPost->slug}")->assertOk();
    $this->withToken($token)->deleteJson("/api/v1/posts/{$outsidePost->slug}")->assertForbidden();

    expect(Post::query()->find($memberPost->id))->toBeNull()
        ->and(Post::query()->find($outsidePost->id))->not->toBeNull();
});
