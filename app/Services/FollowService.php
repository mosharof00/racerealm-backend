<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Follow;
use App\Models\User;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Support\Facades\Auth;

class FollowService
{
    /**
     * Toggle follow/unfollow for a given user.
     *
     * @return array{is_following: bool, followers_count: int, following_count: int}
     */
    public function toggleFollow(string $username): array
    {
        /** @var User $authUser */
        $authUser = Auth::user();

        $targetUser = User::query()
            ->where('username', $username)
            ->first();

        if (! $targetUser) {
            throw new ApiException('User not found.', 404);
        }

        if ($targetUser->id === $authUser->id) {
            throw new ApiException('You cannot follow yourself.', 422);
        }

        $existing = Follow::query()
            ->where('follower_id', $authUser->id)
            ->where('following_id', $targetUser->id)
            ->first();

        if ($existing) {
            $existing->delete();
            $isFollowing = false;
        } elseif (app(ModerationService::class)->isBlockedBetween($authUser->id, $targetUser->id)) {
            throw new ApiException('You cannot follow this user.', 403);
        } else {
            Follow::query()->create([
                'follower_id' => $authUser->id,
                'following_id' => $targetUser->id,
            ]);
            $isFollowing = true;
        }

        return [
            'is_following' => $isFollowing,
            'followers_count' => (int) $targetUser->followers()->count(),
            'following_count' => (int) $targetUser->following()->count(),
        ];
    }

    /**
     * Check if the authenticated user is following a given user.
     *
     * @return array{is_following: bool, followers_count: int, following_count: int}
     */
    public function checkFollowStatus(string $username): array
    {
        /** @var User $authUser */
        $authUser = Auth::user();

        $targetUser = User::query()
            ->where('username', $username)
            ->first();

        if (! $targetUser) {
            throw new ApiException('User not found.', 404);
        }

        $isFollowing = Follow::query()
            ->where('follower_id', $authUser->id)
            ->where('following_id', $targetUser->id)
            ->exists();

        return [
            'is_following' => $isFollowing,
            'followers_count' => (int) $targetUser->followers()->count(),
            'following_count' => (int) $targetUser->following()->count(),
        ];
    }

    /**
     * Get paginated followers of a user.
     */
    public function getFollowers(string $username, int $perPage = 20): CursorPaginator
    {
        $targetUser = User::query()
            ->where('username', $username)
            ->first();

        if (! $targetUser) {
            throw new ApiException('User not found.', 404);
        }

        /** @var User $authUser */
        $authUser = Auth::user();

        return $targetUser->followers()
            ->select(['users.id', 'users.first_name', 'users.last_name', 'users.username', 'users.avatar_url'])
            ->addSelect([
                'is_following' => Follow::query()
                    ->selectRaw('1')
                    ->whereColumn('follows.following_id', 'users.id')
                    ->where('follows.follower_id', $authUser->id)
                    ->limit(1),
            ])
            ->orderByPivot('created_at', 'desc')
            ->cursorPaginate($perPage);
    }

    /**
     * Get paginated users that a user is following.
     */
    public function getFollowing(string $username, int $perPage = 20): CursorPaginator
    {
        $targetUser = User::query()
            ->where('username', $username)
            ->first();

        if (! $targetUser) {
            throw new ApiException('User not found.', 404);
        }

        /** @var User $authUser */
        $authUser = Auth::user();

        return $targetUser->following()
            ->select(['users.id', 'users.first_name', 'users.last_name', 'users.username', 'users.avatar_url'])
            ->addSelect([
                'is_following' => Follow::query()
                    ->selectRaw('1')
                    ->whereColumn('follows.following_id', 'users.id')
                    ->where('follows.follower_id', $authUser->id)
                    ->limit(1),
            ])
            ->orderByPivot('created_at', 'desc')
            ->cursorPaginate($perPage);
    }
}
