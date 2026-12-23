<?php

use App\Models\Club;
use App\Models\Comment;
use App\Models\Organization;
use App\Models\Post;
use App\Models\User;
use App\Services\Api\Auth\TokenService;
use Database\Seeders\LocalRaceDemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config(['auth.demo_password' => Str::random(24)]);
    $this->seed(LocalRaceDemoSeeder::class);

    $this->me = User::query()->where('email', 'participant@racerealm.test')->firstOrFail();
    $this->other = User::query()->where('email', 'runner102@racerealm.test')->firstOrFail();
    $this->token = app(TokenService::class)->generateTokens($this->me, 'phone-a')['access_token'];

    $this->makePost = fn (User $author, string $caption = 'Morning run'): Post => Post::query()->create([
        'slug' => Str::slug($caption).'-'.Str::random(6),
        'author_id' => $author->id,
        'caption' => $caption,
        'post_date' => now(),
        'status' => 'active',
    ]);
});

test('a post needs text or media', function (): void {
    $this->withToken($this->token)
        ->postJson('/api/v1/posts', ['caption' => ''])
        ->assertUnprocessable()
        ->assertJsonFragment(['Write something or add a photo or video.']);

    $this->withToken($this->token)
        ->postJson('/api/v1/posts', ['caption' => "Long run\nFelt great"])
        ->assertCreated()
        ->assertJsonPath('data.caption', "Long run\nFelt great")
        ->assertJsonPath('data.is_own_post', true);
});

test('my feed lists only my posts', function (): void {
    $mine = ($this->makePost)($this->me, 'Mine');
    ($this->makePost)($this->other, 'Theirs');

    $slugs = collect(
        $this->withToken($this->token)->getJson('/api/v1/posts?scope=my_feed')->assertOk()->json('data.posts')
    )->pluck('slug');

    expect($slugs->all())->toBe([$mine->slug]);
});

test('posting in a club needs membership', function (): void {
    $organizer = User::query()->where('email', 'organizer@racerealm.test')->firstOrFail();
    $club = Club::query()->create([
        'organization_id' => Organization::query()->where('owner_id', $organizer->id)->value('id'),
        'name' => 'Local Club',
        'slug' => 'local-club',
    ]);

    $this->withToken($this->token)
        ->postJson('/api/v1/posts', ['caption' => 'Hi club', 'club_slug' => 'local-club'])
        ->assertForbidden();

    DB::table('club_members')->insert(['club_id' => $club->id, 'user_id' => $this->me->id, 'status' => 'approved']);

    $this->withToken($this->token)
        ->postJson('/api/v1/posts', ['caption' => 'Hi club', 'club_slug' => 'local-club'])
        ->assertCreated();
});

test('the post author can delete a comment and its replies on their post', function (): void {
    $post = ($this->makePost)($this->me);
    $comment = Comment::query()->create(['post_id' => $post->id, 'user_id' => $this->other->id, 'content' => 'Nice']);
    Comment::query()->create(['post_id' => $post->id, 'user_id' => $this->me->id, 'parent_id' => $comment->id, 'content' => 'Thanks']);
    $post->update(['comments_count' => 2]);

    $this->withToken($this->token)
        ->deleteJson("/api/v1/posts/comments/{$comment->id}")
        ->assertOk()
        ->assertJsonPath('data.comments_count', 0)
        ->assertJsonPath('data.removed', 2);

    expect(Comment::query()->where('post_id', $post->id)->count())->toBe(0);
});

test('nobody else can delete someone\'s comment', function (): void {
    $post = ($this->makePost)($this->other);
    $comment = Comment::query()->create(['post_id' => $post->id, 'user_id' => $this->other->id, 'content' => 'Mine']);

    $this->withToken($this->token)
        ->deleteJson("/api/v1/posts/comments/{$comment->id}")
        ->assertForbidden();
});

test('a shared post link opens a preview page', function (): void {
    $post = ($this->makePost)($this->other, 'Sunrise 10k along the harbor');

    $this->get("/app/post/share/{$post->slug}")
        ->assertOk()
        ->assertSee('Sunrise 10k along the harbor')
        ->assertSee('<meta property="og:title" content="Runner102 Local">', false);

    $post->update(['status' => 'inactive']);
    $this->get("/app/post/share/{$post->slug}")->assertOk()->assertSee('This is no longer available');
});
