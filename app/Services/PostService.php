<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Helpers\Helper;
use App\Models\Club;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PostService
{
    public function __construct(private readonly ModerationService $moderation) {}

    public function store(array $data): Post
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $clubId = null;
        if (! empty($data['club_slug'])) {
            $clubId = Club::query()->where('slug', $data['club_slug'])->value('id');
            if (! $clubId) {
                throw new ApiException('Selected club does not exist.', 404);
            }
        } elseif (! empty($data['club_id'])) {
            $clubId = Club::query()->where('id', $data['club_id'])->value('id');
            if (! $clubId) {
                throw new ApiException('Selected club does not exist.', 404);
            }
        }

        if ($clubId && ! $this->canPostInClub($user, (int) $clubId)) {
            throw new ApiException('Join this club before posting in it.', 403);
        }

        try {
            return DB::transaction(function () use ($data, $user, $clubId) {
                $imagePaths = [];

                if (isset($data['image']) && $data['image'] instanceof UploadedFile) {
                    $imagePaths[] = $data['image']->store('posts/images', 'public');
                }

                $imagesInput = $data['images'] ?? $data['photos'] ?? [];
                if (is_array($imagesInput)) {
                    foreach ($imagesInput as $file) {
                        if ($file instanceof UploadedFile) {
                            $imagePaths[] = $file->store('posts/images', 'public');
                        }
                    }
                }

                $videoPath = null;
                $videoPaths = [];

                if (isset($data['video']) && $data['video'] instanceof UploadedFile) {
                    $videoPath = $data['video']->store('posts/videos', 'public');
                    $videoPaths[] = $videoPath;
                }

                $videosInput = $data['videos'] ?? [];
                if (is_array($videosInput)) {
                    foreach ($videosInput as $file) {
                        if ($file instanceof UploadedFile) {
                            $stored = $file->store('posts/videos', 'public');
                            $videoPaths[] = $stored;
                            if (! $videoPath) {
                                $videoPath = $stored;
                            }
                        }
                    }
                }

                $slugSeed = ! empty($data['caption'])
                    ? Str::limit(trim($data['caption']), 30, '')
                    : 'post-'.Str::random(6);

                $slug = Helper::makeSlug($slugSeed, 'posts');

                $post = Post::create([
                    'slug' => $slug,
                    'club_id' => $clubId,
                    'author_id' => $user->id,
                    'caption' => $data['caption'] ?? null,
                    'images' => ! empty($imagePaths) ? $imagePaths : null,
                    'video' => $videoPath,
                    'videos' => ! empty($videoPaths) ? $videoPaths : null,
                    'external_link' => $data['external_link'] ?? null,
                    'post_date' => now(),
                    'status' => 'active',
                ]);

                return $post->load(['author', 'club']);
            });
        } catch (\Exception $e) {
            Log::error('PostService::store error', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    public function list(array $filters): array
    {
        /** @var User|null $user */
        $user = Auth::user();

        $query = Post::query()
            ->with(['author', 'club'])
            ->where('status', 'active');

        $this->moderation->applyPostVisibility($query, $user?->id);

        $search = $filters['query'] ?? null;
        if (! empty($search)) {
            $query->where('caption', 'like', '%'.$search.'%');
        }

        $filter = strtolower((string) ($filters['scope'] ?? ''));
        $clubSlug = $filters['club_slug'] ?? $filters['club'] ?? null;

        if (! empty($clubSlug)) {
            $query->whereHas('club', function ($q) use ($clubSlug) {
                $q->where('slug', $clubSlug);
            });
        } elseif ($filter === 'my_feed') {
            if ($user) {
                $query->where('author_id', $user->id);
            }
        } elseif ($filter === 'following_only') {
            if ($user) {
                $followingIds = DB::table('follows')
                    ->where('follower_id', $user->id)
                    ->pluck('following_id');

                $query->whereIn('author_id', $followingIds);
            }
        } elseif ($filter === 'club_only') {
            $query->whereNotNull('club_id');
        } else {
            // Default feed: exclude the authenticated user's own posts
            if ($user) {
                $query->where('author_id', '!=', $user->id);
            }
        }

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 15;
        if (! empty($clubSlug)) {
            // Pinned club posts first, most recently pinned on top.
            $query->orderByRaw('pinned_at IS NULL')->orderByDesc('pinned_at');
        }
        $posts = $query->orderBy('id', 'desc')->paginate($perPage);

        $postsData = collect($posts->items())
            ->map(fn ($post) => $this->formatPostRecord($post))
            ->all();

        return [
            'posts' => $postsData,
            'pagination' => [
                'current_page' => $posts->currentPage(),
                'last_page' => $posts->lastPage(),
                'per_page' => $posts->perPage(),
                'total' => $posts->total(),
            ],
        ];
    }

    public function formatPostRecord(Post $post): array
    {
        $creator = $post->author;
        $club = $post->club;
        $authUserId = Auth::id();

        $postCreator = null;
        if ($club) {
            $postCreator = [
                'slug' => $club->slug,
                'name' => $club->name,
                'avatar' => $club->avatar_url,
                'is_club' => true,
                'is_following' => false,
            ];
        } elseif ($creator) {
            $isFollowing = $authUserId && $authUserId !== $creator->id
                ? DB::table('follows')
                    ->where('follower_id', $authUserId)
                    ->where('following_id', $creator->id)
                    ->exists()
                : false;

            $postCreator = [
                'slug' => $creator->username,
                'name' => $creator->name,
                'avatar' => $creator->avatar,
                'is_club' => false,
                'is_following' => $isFollowing,
            ];
        }

        return [
            'slug' => $post->slug,
            'post_creator' => $postCreator,
            'author' => $creator ? [
                'username' => $creator->username,
                'name' => $creator->name,
            ] : null,
            'is_own_post' => $authUserId !== null && $creator !== null && $authUserId === $creator->id,
            'caption' => $post->caption,
            'images' => $post->images ?? [],
            'videos' => $post->videos ?? [],
            'likes_count' => (int) ($post->likes_count ?? 0),
            'comments_count' => (int) ($post->comments_count ?? 0),
            'is_liked' => (bool) $post->is_liked,
            'is_pinned' => $post->pinned_at !== null,
            'can_pin' => $club !== null && $authUserId !== null && $this->ownsClub(Auth::user(), (int) $club->id),
            'share_link' => $post->generateShareLink('post'),
            'created_at' => $post->created_at ? $post->created_at->diffForHumans() : 'just now',
        ];
    }

    public function show(string $slug): Post
    {
        return $this->findVisiblePost($slug)->load(['author', 'club']);
    }

    /**
     * A post the signed-in user may see and interact with. Posts by people
     * on either side of a block, and posts taken down, answer 404 as if
     * they did not exist.
     */
    public function findVisiblePost(string $slug): Post
    {
        /** @var User|null $user */
        $user = Auth::user();

        $post = Post::query()->where('slug', $slug)->first();

        if (! $post || ($user && ! $this->moderation->canSeePost($post, $user))) {
            throw new ApiException('Post not found.', 404);
        }

        return $post;
    }

    public function update(string $slug, array $data): Post
    {
        /** @var Post $post */
        $post = Post::query()->where('slug', $slug)->firstOrFail();

        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $isAdmin = $user->hasRole('admin');

        if (! $isAdmin && $post->author_id !== $user->id) {
            abort(403, 'Unauthorized action.');
        }

        try {
            return DB::transaction(function () use ($post, $data) {
                $updateData = [];

                if (array_key_exists('caption', $data)) {
                    $updateData['caption'] = $data['caption'];
                }

                if (array_key_exists('external_link', $data)) {
                    $updateData['external_link'] = $data['external_link'];
                }

                // if (array_key_exists('club_slug', $data)) {
                //     if (! empty($data['club_slug'])) {
                //         $clubId = Club::query()->where('slug', $data['club_slug'])->value('id');
                //         if (! $clubId) {
                //             throw new ApiException('Selected club does not exist.', 404);
                //         }
                //         $updateData['club_id'] = $clubId;
                //     } else {
                //         $updateData['club_id'] = null;
                //     }
                // }

                if (isset($data['images']) && is_array($data['images'])) {
                    $imagePaths = [];
                    foreach ($data['images'] as $file) {
                        if ($file instanceof UploadedFile) {
                            $imagePaths[] = $file->store('posts/images', 'public');
                        }
                    }
                    if (! empty($imagePaths)) {
                        $updateData['images'] = $imagePaths;
                    }
                }

                if (isset($data['videos']) && is_array($data['videos'])) {
                    $videoPaths = [];
                    $videoPath = null;
                    foreach ($data['videos'] as $file) {
                        if ($file instanceof UploadedFile) {
                            $stored = $file->store('posts/videos', 'public');
                            $videoPaths[] = $stored;
                            if (! $videoPath) {
                                $videoPath = $stored;
                            }
                        }
                    }
                    if (! empty($videoPaths)) {
                        $updateData['videos'] = $videoPaths;
                        $updateData['video'] = $videoPath;
                    }
                }

                $post->update($updateData);

                return $post->fresh(['author', 'club']);
            });
        } catch (\Exception $e) {
            Log::error('PostService::update error', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    public function delete(string $slug): bool
    {
        /** @var Post $post */
        $post = Post::query()->where('slug', $slug)->firstOrFail();

        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $isAdmin = $user->hasRole('admin');
        $ownsClub = $post->club_id !== null && $this->ownsClub($user, (int) $post->club_id);

        if (! $isAdmin && ! $ownsClub && $post->author_id !== $user->id) {
            abort(403, 'Unauthorized action.');
        }

        return (bool) $post->delete();
    }

    public function toggleLike(string $slug): array
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $post = $this->findVisiblePost($slug);

        $existingLike = $post->likes()->where('user_id', $user->id)->first();

        if ($existingLike) {
            $existingLike->delete();
            if ($post->likes_count > 0) {
                $post->decrement('likes_count');
            }
            $isLiked = false;
        } else {
            $post->likes()->create(['user_id' => $user->id]);
            $post->increment('likes_count');
            $isLiked = true;
        }

        return [
            'slug' => $post->slug,
            'is_liked' => $isLiked,
            'likes_count' => (int) $post->fresh()->likes_count,
        ];
    }

    public function storeComment(string $slug, array $data): array
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $post = $this->findVisiblePost($slug);

        $content = $data['comment'] ?? $data['content'] ?? '';
        $parentId = ! empty($data['parent_id']) ? (int) $data['parent_id'] : null;

        if ($parentId) {
            $parentExists = Comment::query()
                ->where('id', $parentId)
                ->where('post_id', $post->id)
                ->whereNotIn('user_id', $this->moderation->blockedUserIds($user->id))
                ->exists();

            if (! $parentExists) {
                throw new ApiException('Parent comment does not exist for this post.', 404);
            }
        }

        $comment = Comment::create([
            'post_id' => $post->id,
            'user_id' => $user->id,
            'parent_id' => $parentId,
            'content' => $content,
        ]);

        $post->increment('comments_count');

        $comment->load('user');

        return $this->formatCommentRecord($comment);
    }

    public function listComments(string $slug, array $filters): array
    {
        $post = $this->findVisiblePost($slug);

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 15;

        $blockedIds = $this->moderation->blockedUserIds(Auth::id());
        $visible = fn ($q) => $q->whereNotIn('user_id', $blockedIds)->orderBy('id');

        $paginator = Comment::query()
            ->with([
                'user',
                'replies' => $visible,
                'replies.user',
                'replies.replies' => $visible,
                'replies.replies.user',
            ])
            ->where('post_id', $post->id)
            ->whereNull('parent_id')
            ->whereNotIn('user_id', $blockedIds)
            ->orderBy('id', 'desc')
            ->paginate($perPage);

        $comments = collect($paginator->items())
            ->map(fn ($comment) => $this->formatCommentRecord($comment))
            ->all();

        return [
            'post_slug' => $post->slug,
            'comments' => $comments,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    public function toggleCommentLike(int $commentId): array
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $comment = $this->findVisibleComment($commentId);

        $existingLike = $comment->likes()->where('user_id', $user->id)->first();

        if ($existingLike) {
            $existingLike->delete();
            $isLiked = false;
        } else {
            $comment->likes()->create(['user_id' => $user->id]);
            $isLiked = true;
        }

        return [
            'comment_id' => $comment->id,
            'is_liked' => $isLiked,
            'likes_count' => $comment->likes()->count(),
        ];
    }

    /**
     * Pins or unpins a club post. Only the club's owner (or an admin) can.
     */
    public function setPinned(string $slug, bool $pinned): array
    {
        /** @var User $user */
        $user = Auth::user();
        $post = $this->findVisiblePost($slug);

        if (! $post->club_id) {
            throw new ApiException('Only club posts can be pinned.', 422);
        }
        if (! $user->hasAnyRole(['admin', 'super-admin']) && ! $this->ownsClub($user, (int) $post->club_id)) {
            throw new ApiException('Only the club owner can pin posts.', 403);
        }

        $post->update([
            'pinned_at' => $pinned ? now() : null,
            'pinned_by' => $pinned ? $user->id : null,
        ]);

        return ['slug' => $post->slug, 'is_pinned' => $pinned];
    }

    /**
     * Deletes a comment and its replies. Allowed for the comment's author,
     * the post's author, the owner of the post's club, and admins.
     */
    public function deleteComment(int $commentId): array
    {
        /** @var User $user */
        $user = Auth::user();

        $comment = Comment::query()->with('post')->find($commentId);
        if (! $comment || ! $comment->post) {
            throw new ApiException('Comment not found.', 404);
        }

        $post = $comment->post;
        $allowed = $comment->user_id === $user->id
            || $post->author_id === $user->id
            || $user->hasAnyRole(['admin', 'super-admin'])
            || ($post->club_id && $this->ownsClub($user, (int) $post->club_id));

        if (! $allowed) {
            throw new ApiException('You cannot delete this comment.', 403);
        }

        $removed = $this->removeCommentTree($comment);

        return [
            'comment_id' => $commentId,
            'comments_count' => (int) $post->fresh()->comments_count,
            'removed' => $removed,
        ];
    }

    /**
     * Soft deletes a comment with its replies and lowers the post's count
     * by as many. Returns how many comments were removed.
     */
    public function removeCommentTree(Comment $comment): int
    {
        return DB::transaction(function () use ($comment): int {
            $ids = collect([$comment->id]);
            $level = collect([$comment->id]);
            while ($level->isNotEmpty()) {
                $level = Comment::query()->whereIn('parent_id', $level)->pluck('id');
                $ids = $ids->merge($level);
            }

            $removed = Comment::query()->whereIn('id', $ids)->delete();

            $post = Post::query()->find($comment->post_id);
            if ($post && $removed > 0) {
                $post->update(['comments_count' => max(0, (int) $post->comments_count - $removed)]);
            }

            return $removed;
        });
    }

    /** @var array<string, bool> */
    private array $clubOwnership = [];

    private function ownsClub(User $user, int $clubId): bool
    {
        return $this->clubOwnership["{$user->id}:{$clubId}"] ??= Club::query()
            ->whereKey($clubId)
            ->whereHas('organization', fn ($q) => $q->where('owner_id', $user->id))
            ->exists();
    }

    private function canPostInClub(User $user, int $clubId): bool
    {
        return $this->ownsClub($user, $clubId)
            || DB::table('club_members')
                ->where('club_id', $clubId)
                ->where('user_id', $user->id)
                ->where('status', 'approved')
                ->exists();
    }

    /**
     * A comment the signed-in user may see: on a post they can see, and not
     * written by someone on either side of a block.
     */
    public function findVisibleComment(int $commentId): Comment
    {
        $comment = Comment::query()->with('post')->find($commentId);
        $userId = Auth::id();

        if (! $comment || ! $comment->post
            || ($userId && $this->moderation->blockedUserIds($userId)->contains($comment->user_id))) {
            throw new ApiException('Comment not found.', 404);
        }

        $this->findVisiblePost($comment->post->slug);

        return $comment;
    }

    protected function formatCommentRecord(Comment $comment): array
    {
        $commenter = $comment->user;

        $replies = [];
        if ($comment->relationLoaded('replies') && $comment->replies) {
            $replies = $comment->replies
                ->map(fn ($reply) => $this->formatCommentRecord($reply))
                ->all();
        }

        return [
            'comment_id' => $comment->id,
            'parent_id' => $comment->parent_id,
            'comment' => $comment->content,
            'commenter' => $commenter ? [
                'username' => $commenter->username,
                'name' => $commenter->name,
                'avatar' => $commenter->avatar,
            ] : null,
            'likes_count' => $comment->likes()->count(),
            'replies_count' => $comment->relationLoaded('replies')
                ? $comment->replies->count()
                : $comment->replies()->count(),
            'is_liked' => (bool) $comment->is_liked,
            'is_own_comment' => Auth::id() === $comment->user_id,
            'created_at' => $comment->created_at ? $comment->created_at->diffForHumans() : 'just now',
            'replies' => $replies,
        ];
    }
}
