<?php

use App\Exceptions\ApiException;
use App\Models\Comment;
use App\Models\CommentReport;
use App\Models\Post;
use App\Models\PostReport;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Api\Auth\TokenService;
use Database\Seeders\LocalRaceDemoSeeder;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    config(['auth.demo_password' => Str::random(24)]);
    $this->seed(LocalRaceDemoSeeder::class);

    $this->admin = User::query()->where('email', 'admin@racerealm.test')->firstOrFail();
    $this->author = User::query()->where('email', 'runner102@racerealm.test')->firstOrFail();
    $this->reporter = User::query()->where('email', 'participant@racerealm.test')->firstOrFail();

    $this->post = Post::query()->create([
        'slug' => 'reported-'.Str::random(6),
        'author_id' => $this->author->id,
        'caption' => 'Reported caption',
        'post_date' => now(),
        'status' => 'active',
    ]);
    PostReport::query()->create([
        'post_id' => $this->post->id,
        'reporter_id' => $this->reporter->id,
        'reason' => 'spam',
        'details' => 'Selling things',
    ]);
});

test('admins see the open report queue', function (): void {
    $this->actingAs($this->admin)
        ->get('/moderation')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('moderation/index', false)
            ->where('counts.posts', 1)
            ->where('items.data.0.text', 'Reported caption')
            ->where('items.data.0.reports.0.reason', 'Spam')
            ->where('items.data.0.reports.0.details', 'Selling things'));
});

test('people who are not admins cannot open the queue', function (): void {
    $this->actingAs($this->reporter)->get('/moderation')->assertForbidden();
});

test('removing a post takes it down and resolves its reports', function (): void {
    $this->actingAs($this->admin)
        ->post("/moderation/posts/{$this->post->id}", ['action' => 'remove'])
        ->assertRedirect();

    expect($this->post->refresh()->status)->toBe('inactive')
        ->and(PostReport::query()->value('status'))->toBe('resolved')
        ->and($this->author->refresh()->status)->toBe('active');
});

test('dismissing reports restores a post the reports had hidden', function (): void {
    $this->post->update(['status' => 'inactive']);

    $this->actingAs($this->admin)
        ->post("/moderation/posts/{$this->post->id}", ['action' => 'dismiss'])
        ->assertRedirect();

    expect($this->post->refresh()->status)->toBe('active')
        ->and(PostReport::query()->value('status'))->toBe('rejected');
});

test('suspending the author signs them out and stops them signing in again', function (): void {
    app(TokenService::class)->generateTokens($this->author, 'author-phone');

    $this->actingAs($this->admin)
        ->post("/moderation/posts/{$this->post->id}", ['action' => 'remove', 'suspend_author' => true])
        ->assertRedirect();

    expect($this->author->refresh()->status)->toBe('inactive')
        ->and(UserDevice::query()->where('user_id', $this->author->id)->whereNull('revoked_at')->exists())->toBeFalse();

    app(TokenService::class)->generateTokens($this->author, 'author-phone');
})->throws(ApiException::class, 'This account is suspended.');

test('removing a comment deletes it and lowers the comment count', function (): void {
    $comment = Comment::query()->create(['post_id' => $this->post->id, 'user_id' => $this->author->id, 'content' => 'Rude']);
    $this->post->update(['comments_count' => 1]);
    CommentReport::query()->create(['comment_id' => $comment->id, 'reporter_id' => $this->reporter->id, 'reason' => 'harassment']);

    $this->actingAs($this->admin)
        ->post("/moderation/comments/{$comment->id}", ['action' => 'remove'])
        ->assertRedirect();

    expect(Comment::query()->find($comment->id))->toBeNull()
        ->and($this->post->refresh()->comments_count)->toBe(0)
        ->and(CommentReport::query()->value('status'))->toBe('resolved');
});
