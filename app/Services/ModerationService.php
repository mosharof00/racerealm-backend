<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Comment;
use App\Models\CommentReport;
use App\Models\Follow;
use App\Models\Post;
use App\Models\PostHide;
use App\Models\PostReport;
use App\Models\User;
use App\Models\UserBlock;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ModerationService
{
    /**
     * Ids of everyone the user blocked and everyone who blocked the user.
     * Blocking works both ways: neither side sees the other's content.
     *
     * @return Collection<int, int>
     */
    public function blockedUserIds(?int $userId): Collection
    {
        if (! $userId) {
            return collect();
        }

        $blocked = UserBlock::query()->where('blocker_id', $userId)->pluck('blocked_user_id');
        $blockedBy = UserBlock::query()->where('blocked_user_id', $userId)->pluck('blocker_id');

        return $blocked->merge($blockedBy)->unique()->values();
    }

    public function isBlockedBetween(int $userId, int $otherUserId): bool
    {
        return UserBlock::query()
            ->where(function (Builder $q) use ($userId, $otherUserId): void {
                $q->where('blocker_id', $userId)->where('blocked_user_id', $otherUserId);
            })
            ->orWhere(function (Builder $q) use ($userId, $otherUserId): void {
                $q->where('blocker_id', $otherUserId)->where('blocked_user_id', $userId);
            })
            ->exists();
    }

    /**
     * Limit a post query to what the user may see: no posts by blocked
     * users, none the user hid and none from a removed club.
     */
    public function applyPostVisibility(Builder $query, ?int $userId): Builder
    {
        $query->outsideRemovedClubs();

        if (! $userId) {
            return $query;
        }

        $blockedIds = $this->blockedUserIds($userId);
        if ($blockedIds->isNotEmpty()) {
            $query->whereNotIn('author_id', $blockedIds);
        }

        return $query->whereNotIn(
            'id',
            PostHide::query()->select('post_id')->where('user_id', $userId)
        );
    }

    public function canSeePost(Post $post, User $user): bool
    {
        if ($post->author_id === $user->id || $this->isAdmin($user)) {
            return true;
        }

        return $post->status === 'active'
            && ($post->club_id === null || $post->club !== null)
            && ! $this->isBlockedBetween($user->id, (int) $post->author_id);
    }

    /**
     * @return array{reported: bool, hidden: bool}
     */
    public function reportPost(User $reporter, Post $post, string $reason, ?string $details): array
    {
        if ($post->author_id === $reporter->id) {
            throw new ApiException('You cannot report your own post.', 422);
        }

        DB::transaction(function () use ($reporter, $post, $reason, $details): void {
            $report = PostReport::query()
                ->where('post_id', $post->id)
                ->where('reporter_id', $reporter->id)
                ->where('status', 'open')
                ->first();

            if ($report) {
                $report->update(['reason' => $reason, 'details' => $details]);
            } else {
                PostReport::query()->create([
                    'post_id' => $post->id,
                    'reporter_id' => $reporter->id,
                    'reason' => $reason,
                    'details' => $details,
                ]);
            }

            PostHide::query()->firstOrCreate(['user_id' => $reporter->id, 'post_id' => $post->id]);

            $threshold = (int) config('moderation.auto_hide_post_after_reports');
            if ($threshold > 0 && $post->status === 'active') {
                $reporters = PostReport::query()
                    ->where('post_id', $post->id)
                    ->where('status', 'open')
                    ->distinct()
                    ->count('reporter_id');

                if ($reporters >= $threshold) {
                    $post->update(['status' => 'inactive']);
                }
            }
        });

        return ['reported' => true, 'hidden' => true];
    }

    public function reportComment(User $reporter, Comment $comment, string $reason, ?string $details): void
    {
        if ($comment->user_id === $reporter->id) {
            throw new ApiException('You cannot report your own comment.', 422);
        }

        CommentReport::query()->updateOrCreate(
            ['comment_id' => $comment->id, 'reporter_id' => $reporter->id],
            ['reason' => $reason, 'details' => $details, 'status' => 'open'],
        );
    }

    public function hidePost(User $user, Post $post): void
    {
        if ($post->author_id === $user->id) {
            throw new ApiException('You cannot hide your own post.', 422);
        }

        PostHide::query()->firstOrCreate(['user_id' => $user->id, 'post_id' => $post->id]);
    }

    public function unhidePost(User $user, Post $post): void
    {
        PostHide::query()->where('user_id', $user->id)->where('post_id', $post->id)->delete();
    }

    public function block(User $blocker, string $username): User
    {
        $target = $this->findUser($username);

        if ($target->id === $blocker->id) {
            throw new ApiException('You cannot block yourself.', 422);
        }

        DB::transaction(function () use ($blocker, $target): void {
            UserBlock::query()->firstOrCreate([
                'blocker_id' => $blocker->id,
                'blocked_user_id' => $target->id,
            ]);

            Follow::query()
                ->where(function (Builder $q) use ($blocker, $target): void {
                    $q->where('follower_id', $blocker->id)->where('following_id', $target->id);
                })
                ->orWhere(function (Builder $q) use ($blocker, $target): void {
                    $q->where('follower_id', $target->id)->where('following_id', $blocker->id);
                })
                ->delete();
        });

        return $target;
    }

    public function unblock(User $blocker, string $username): User
    {
        $target = $this->findUser($username);

        UserBlock::query()
            ->where('blocker_id', $blocker->id)
            ->where('blocked_user_id', $target->id)
            ->delete();

        return $target;
    }

    /**
     * @return list<array{username: string|null, name: string, avatar: string|null, blocked_at: string|null}>
     */
    public function blockedUsers(User $user): array
    {
        return UserBlock::query()
            ->with('blocked')
            ->where('blocker_id', $user->id)
            ->latest('id')
            ->get()
            ->filter(fn (UserBlock $block): bool => $block->blocked !== null)
            ->map(fn (UserBlock $block): array => [
                'username' => $block->blocked->username,
                'name' => $block->blocked->name,
                'avatar' => $block->blocked->avatar,
                'blocked_at' => $block->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /**
     * Admin queue: reported posts or comments, one row per item, newest
     * report first. "open" lists items waiting for a decision.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function reportQueue(string $type, string $status, int $perPage = 15): LengthAwarePaginator
    {
        $statuses = $status === 'open' ? ['open'] : ['reviewed', 'resolved', 'rejected'];
        $reportClass = $type === 'comments' ? CommentReport::class : PostReport::class;
        $key = $type === 'comments' ? 'comment_id' : 'post_id';

        $paginator = $reportClass::query()
            ->select($key)
            ->selectRaw('COUNT(*) as reports_count')
            ->selectRaw('MAX(created_at) as last_reported_at')
            ->whereIn('status', $statuses)
            ->groupBy($key)
            ->orderByDesc('last_reported_at')
            ->paginate($perPage)
            ->withQueryString();

        $ids = $paginator->getCollection()->pluck($key);
        $reports = $reportClass::query()
            ->with('reporter')
            ->whereIn($key, $ids)
            ->whereIn('status', $statuses)
            ->latest('id')
            ->get()
            ->groupBy($key);

        $items = $type === 'comments'
            ? Comment::withTrashed()->with(['user', 'post'])->whereIn('id', $ids)->get()->keyBy('id')
            : Post::withTrashed()->with(['author', 'club'])->whereIn('id', $ids)->get()->keyBy('id');

        return $paginator->through(function ($row) use ($type, $key, $items, $reports): array {
            $item = $items->get($row->{$key});
            $author = $type === 'comments' ? $item?->user : $item?->author;

            return [
                'id' => $row->{$key},
                'type' => $type === 'comments' ? 'comment' : 'post',
                'text' => $type === 'comments' ? $item?->content : $item?->caption,
                'images' => $type === 'comments' ? [] : ($item?->images ?? []),
                'post_slug' => $type === 'comments' ? $item?->post?->slug : $item?->slug,
                'club' => $type === 'comments' ? null : $item?->club?->name,
                'content_status' => match (true) {
                    $item === null || $item->trashed() => 'deleted',
                    $type === 'posts' && $item->status !== 'active' => 'hidden',
                    default => 'visible',
                },
                'author' => $author ? [
                    'id' => $author->id,
                    'name' => $author->name,
                    'username' => $author->username,
                    'status' => $author->status,
                ] : null,
                'reports_count' => (int) $row->reports_count,
                'last_reported_at' => $row->last_reported_at,
                'reports' => ($reports->get($row->{$key}) ?? collect())->map(fn ($report): array => [
                    'reason' => PostReport::REASONS[$report->reason] ?? $report->reason,
                    'details' => $report->details,
                    'status' => $report->status,
                    'reporter' => $report->reporter?->name,
                    'created_at' => $report->created_at?->toIso8601String(),
                ])->values()->all(),
            ];
        });
    }

    /**
     * @return array{posts: int, comments: int}
     */
    public function openReportCounts(): array
    {
        return [
            'posts' => PostReport::query()->where('status', 'open')->distinct()->count('post_id'),
            'comments' => CommentReport::query()->where('status', 'open')->distinct()->count('comment_id'),
        ];
    }

    /**
     * An admin's decision on a reported post. "remove" takes it down for
     * everyone, "dismiss" keeps it (and restores it if reports had hidden it).
     */
    public function resolvePost(Post $post, string $action, bool $suspendAuthor): void
    {
        DB::transaction(function () use ($post, $action, $suspendAuthor): void {
            $post->reports()->where('status', 'open')->update([
                'status' => $action === 'remove' ? 'resolved' : 'rejected',
            ]);

            if (! $post->trashed()) {
                $post->update(['status' => $action === 'remove' ? 'inactive' : 'active']);
            }

            if ($suspendAuthor) {
                $this->suspend($post->author);
            }
        });
    }

    public function resolveComment(Comment $comment, string $action, bool $suspendAuthor): void
    {
        DB::transaction(function () use ($comment, $action, $suspendAuthor): void {
            $comment->reports()->where('status', 'open')->update([
                'status' => $action === 'remove' ? 'resolved' : 'rejected',
            ]);

            if ($action === 'remove' && ! $comment->trashed()) {
                app(PostService::class)->removeCommentTree($comment);
            }

            if ($suspendAuthor) {
                $this->suspend($comment->user);
            }
        });
    }

    private function suspend(?User $user): void
    {
        if ($user && ! $user->hasAnyRole(['admin', 'super-admin']) && $user->status === 'active') {
            $user->update(['status' => 'inactive']);
        }
    }

    private function findUser(string $username): User
    {
        $user = User::query()->where('username', $username)->first();

        if (! $user) {
            throw new ApiException('User not found.', 404);
        }

        return $user;
    }

    private function isAdmin(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'super-admin']);
    }
}
