<?php

namespace App\Services;

use App\Enums\NotificationType;
use App\Exceptions\ApiException;
use App\Helpers\Helper;
use App\Models\Category;
use App\Models\Club;
use App\Models\ClubMember;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ClubService
{
    public function create(array $data): Club
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        if (! $user->hasRole('organizer')) {
            throw new ApiException('Complete organizer account first.', 403, [], 'roleSelection');
        }

        $org = Organization::query()->where('owner_id', $user->id)->first();
        if (! $org || $org->name === null || $org->name === '') {
            throw new ApiException('Complete organizer account first.', 403, [], 'completeOrganizerProfile');
        }

        $organizationId = $org->id;

        try {
            return DB::transaction(function () use ($data, $organizationId) {

                $categoryId = null;
                if (! empty($data['topic_slug'])) {
                    $categoryId = Category::query()->where('slug', $data['topic_slug'])->value('id');
                }

                $avatarUrl = null;
                $avatarFile = $data['avatar_photo'] ?? null;
                if ($avatarFile instanceof UploadedFile) {
                    $avatarUrl = $avatarFile->store('clubs/avatars', 'public');
                }

                $coverUrl = null;
                if (isset($data['cover_photo']) && $data['cover_photo'] instanceof UploadedFile) {
                    $coverUrl = $data['cover_photo']->store('clubs/covers', 'public');
                }

                $club = Club::create([
                    'organization_id' => $organizationId,
                    'name' => $data['name'],
                    'slug' => Helper::makeSlug($data['name'], 'clubs'),
                    'category_id' => $categoryId,
                    'location' => $data['location'] ?? null,
                    'description' => $data['description'] ?? null,
                    'avatar_url' => $avatarUrl,
                    'cover_url' => $coverUrl,
                    'social_links' => $data['social_links'] ?? null,
                ]);

                return $club->load('category');
            });
        } catch (\Exception $e) {
            Log::error('ClubService::create error', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    public function list(array $filters): array
    {
        $query = Club::query()->with('category');

        $filterScope = $filters['scope'] ?? null;
        $isOrganizerSelf = $filterScope === 'organizerself';

        if ($isOrganizerSelf) {
            $user = Auth::user();
            if ($user) {
                $organizationId = Organization::query()->where('owner_id', $user->id)->value('id');
                if ($organizationId) {
                    $query->where('organization_id', $organizationId);
                } else {
                    $query->whereNull('id');
                }
            } else {
                $query->whereNull('id');
            }
        }

        if (! empty($filters['query'])) {
            $query->where('name', 'like', '%'.$filters['query'].'%');
        }

        $clubs = $query->latest()->paginate($filters['per_page'] ?? 15);

        $clubs->getCollection()->transform(function ($club) {
            return [
                'slug' => $club->slug,
                'name' => $club->name,
                'topic' => $club->category ? [
                    'slug' => $club->category->slug,
                    'name' => $club->category->name,
                ] : null,
                'location' => $club->location,
                'total_members' => $club->members->count(),
                'total_challenges' => $club->challenges->count(),
                'avatar_url' => $club->avatar_url,
            ];
        });

        return [
            'clubs' => $clubs->items(),
        ];
    }

    public function show(string $slug): Club
    {
        return Club::query()
            ->with(['category', 'organization'])
            ->where('slug', $slug)
            ->firstOrFail();
    }

    public function participantList(array $filters): array
    {
        /** @var User|null $user */
        $user = Auth::user();

        $query = Club::query()
            ->with('category')
            ->withCount('members');

        if (! empty($filters['query'])) {
            $query->where('name', 'like', '%'.$filters['query'].'%');
        }

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 15;
        $clubs = $query->latest()->paginate($perPage);

        $joinedClubIds = [];
        $pendingClubIds = [];
        if ($user) {
            $statuses = ClubMember::query()
                ->where('user_id', $user->id)
                ->whereIn('club_id', $clubs->pluck('id'))
                ->pluck('status', 'club_id');
            $joinedClubIds = $statuses->filter(fn ($status) => $status === 'approved')->keys()->all();
            $pendingClubIds = $statuses->filter(fn ($status) => $status === 'pending')->keys()->all();
        }

        $clubsData = collect($clubs->items())->map(function ($club) use ($joinedClubIds, $pendingClubIds) {
            return [
                'slug' => $club->slug,
                'name' => $club->name,
                'description' => $club->description,
                'avatar_url' => $club->avatar_url,
                'location' => $club->location,
                'total_members' => (int) $club->members_count,
                'topic' => $club->category ? [
                    'slug' => $club->category->slug,
                    'name' => $club->category->name,
                ] : null,
                'is_joined' => in_array($club->id, $joinedClubIds),
                'is_pending' => in_array($club->id, $pendingClubIds),
            ];
        })->all();

        return [
            'clubs' => $clubsData,
            'pagination' => [
                'current_page' => $clubs->currentPage(),
                'last_page' => $clubs->lastPage(),
                'per_page' => $clubs->perPage(),
                'total' => $clubs->total(),
            ],
        ];
    }

    public function participantShow(string $slug): array
    {
        $club = Club::query()
            ->with('category')
            ->withCount(['members', 'challenges', 'posts' => fn ($q) => $q->where('status', 'active')])
            ->where('slug', $slug)
            ->firstOrFail();

        /** @var User|null $user */
        $user = Auth::user();

        $membership = $user
            ? ClubMember::query()->where('club_id', $club->id)->where('user_id', $user->id)->value('status')
            : null;
        $isJoined = $membership === 'approved';

        return [
            'slug' => $club->slug,
            'name' => $club->name,
            'description' => $club->description,
            'avatar_url' => $club->avatar_url,
            'cover_url' => $club->cover_url,
            'location' => $club->location,
            'total_members' => (int) $club->members_count,
            'total_challenges' => (int) $club->challenges_count,
            'total_posts' => (int) $club->posts_count,
            'topic' => $club->category ? [
                'slug' => $club->category->slug,
                'name' => $club->category->name,
            ] : null,
            'social_links' => $club->social_links,
            'share_link' => $club->generateShareLink('club'),
            'is_joined' => $isJoined,
            'is_pending' => $membership === 'pending',
            'is_owner' => $user !== null && $club->organization?->owner_id === $user->id,
        ];
    }

    public function update(string $slug, array $data): Club
    {
        $club = Club::query()->where('slug', $slug)->firstOrFail();

        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $isAdmin = $user->hasRole('admin');

        if (! $isAdmin) {
            if (! $club->organization || $club->organization->owner_id !== $user->id) {
                abort(403, 'Unauthorized action.');
            }
        }

        try {
            return DB::transaction(function () use ($club, $data) {
                $updateData = [];

                if (isset($data['name'])) {
                    $updateData['name'] = $data['name'];
                }

                if (! empty($data['topic_slug'])) {
                    $updateData['category_id'] = Category::query()->where('slug', $data['topic_slug'])->value('id');
                }

                if (isset($data['location'])) {
                    $updateData['location'] = $data['location'];
                }

                if (isset($data['description'])) {
                    $updateData['description'] = $data['description'];
                }

                $avatarFile = $data['avatar_photo'] ?? $data['avatar'] ?? null;
                if ($avatarFile instanceof UploadedFile) {
                    $updateData['avatar_url'] = $avatarFile->store('clubs/avatars', 'public');
                } elseif (isset($data['avatar_url'])) {
                    $updateData['avatar_url'] = $data['avatar_url'];
                }

                if (isset($data['cover_photo']) && $data['cover_photo'] instanceof UploadedFile) {
                    $updateData['cover_url'] = $data['cover_photo']->store('clubs/covers', 'public');
                } elseif (isset($data['cover_url'])) {
                    $updateData['cover_url'] = $data['cover_url'];
                }

                if (isset($data['social_links'])) {
                    $updateData['social_links'] = $data['social_links'];
                }

                $club->update($updateData);

                return $club->load('category');
            });
        } catch (\Exception $e) {
            Log::error('ClubService::update error', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    public function delete(string $slug): bool
    {
        /** @var Club $club */
        $club = Club::query()->where('slug', $slug)->firstOrFail();

        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $isAdmin = $user->hasRole('admin');

        if (! $isAdmin) {
            if (! $club->organization || $club->organization->owner_id !== $user->id) {
                abort(403, 'Unauthorized action.');
            }
        }

        return (bool) $club->delete();
    }

    public function join(string $slug): array
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $club = Club::query()->where('slug', $slug)->firstOrFail();

        $existing = ClubMember::query()
            ->where('club_id', $club->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing && $existing->status === 'approved') {
            $existing->delete();

            return [
                'club_slug' => $club->slug,
                'is_joined' => false,
                'is_pending' => false,
                'message' => 'Left club successfully.',
            ];
        }

        if ($existing && $existing->status === 'pending') {
            $existing->delete();

            return [
                'club_slug' => $club->slug,
                'is_joined' => false,
                'is_pending' => false,
                'message' => 'Join request cancelled successfully.',
            ];
        }

        if ($existing && $existing->status === 'rejected') {
            $existing->update(['status' => 'pending']);
            $this->notifyOwnerOfRequest($club, $user);

            return [
                'club_slug' => $club->slug,
                'is_joined' => false,
                'is_pending' => true,
                'message' => 'Join request sent successfully.',
            ];
        }

        ClubMember::create([
            'club_id' => $club->id,
            'user_id' => $user->id,
            'status' => 'pending',
        ]);
        $this->notifyOwnerOfRequest($club, $user);

        return [
            'club_slug' => $club->slug,
            'is_joined' => false,
            'is_pending' => true,
            'message' => 'Join request sent successfully.',
        ];
    }

    public function members(string $slug, string $scope = 'pending'): array
    {
        $club = Club::query()->where('slug', $slug)->firstOrFail();

        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        if (! $user->hasRole('admin')) {
            if (! $club->organization || $club->organization->owner_id !== $user->id) {
                abort(403, 'Unauthorized action.');
            }
        }

        $query = ClubMember::with('user')->where('club_id', $club->id);

        if ($scope === 'pending') {
            $query->where('status', 'pending');
        } elseif ($scope === 'member' || $scope === 'approved') {
            $query->where('status', 'approved');
        } elseif ($scope === 'rejected') {
            $query->where('status', 'rejected');
        }
        // If $scope === 'all', we don't add a status filter

        $requests = $query->orderBy('created_at', 'desc')->get();

        return $requests->map(function (ClubMember $member) {
            return [
                'username' => $member->user->username,
                'first_name' => $member->user->first_name,
                'avatar' => $member->user->avatar,
                'location' => $member->user->location ?? null,
                'status' => $member->status,
                'requested_at' => $member->created_at->toIso8601String(),
            ];
        })->toArray();
    }

    public function acceptRequest(string $slug, string $username): array
    {
        $club = Club::query()->where('slug', $slug)->firstOrFail();
        $targetUser = User::where('username', $username)->firstOrFail();

        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        if (! $user->hasRole('admin')) {
            if (! $club->organization || $club->organization->owner_id !== $user->id) {
                abort(403, 'Unauthorized action.');
            }
        }

        $member = ClubMember::where('club_id', $club->id)
            ->where('user_id', $targetUser->id)
            ->where('status', 'pending')
            ->firstOrFail();

        $this->decideRequest($club, $member, true);

        return [
            'message' => 'Member approved successfully.',
        ];
    }

    public function rejectRequest(string $slug, string $username): array
    {
        $club = Club::query()->where('slug', $slug)->firstOrFail();
        $targetUser = User::where('username', $username)->firstOrFail();

        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        if (! $user->hasRole('admin')) {
            if (! $club->organization || $club->organization->owner_id !== $user->id) {
                abort(403, 'Unauthorized action.');
            }
        }

        $member = ClubMember::where('club_id', $club->id)
            ->where('user_id', $targetUser->id)
            ->where('status', 'pending')
            ->firstOrFail();

        $this->decideRequest($club, $member, false);

        return [
            'message' => 'Request rejected successfully.',
        ];
    }

    public function removeMember(string $slug, string $username): array
    {
        $club = Club::query()->where('slug', $slug)->firstOrFail();
        $targetUser = User::where('username', $username)->firstOrFail();

        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        if (! $user->hasRole('admin')) {
            if (! $club->organization || $club->organization->owner_id !== $user->id) {
                abort(403, 'Unauthorized action.');
            }
        }

        $member = ClubMember::where('club_id', $club->id)
            ->where('user_id', $targetUser->id)
            ->where('status', 'approved')
            ->firstOrFail();

        $member->delete();

        return [
            'message' => 'Member removed successfully.',
        ];
    }

    /** Approve or decline a waiting join request and tell the person. */
    public function decideRequest(Club $club, ClubMember $member, bool $approve): void
    {
        $member->update(['status' => $approve ? 'approved' : 'rejected']);

        if ($member->user) {
            $this->notifyMember(
                $member->user,
                $club,
                $approve ? "You're in {$club->name}" : 'Club request declined',
                "Your request to join {$club->name} was ".($approve ? 'approved.' : 'declined.'),
                $approve ? 'club_join_approved' : 'club_join_declined',
            );
        }
    }

    private function notifyOwnerOfRequest(Club $club, User $requester): void
    {
        $owner = $club->organization?->owner;
        if (! $owner) {
            return;
        }

        $this->notifyMember(
            $owner,
            $club,
            'New join request',
            "{$requester->name} wants to join {$club->name}.",
            'club_join_request',
        );
    }

    public function notifyMember(User $user, Club $club, string $title, string $body, string $kind): void
    {
        NotificationService::send(
            user: $user,
            type: NotificationType::CommunityActivity,
            title: $title,
            body: $body,
            pushTitle: $title,
            pushBody: $body,
            data: ['type' => $kind, 'club_slug' => $club->slug],
        );
    }
}
