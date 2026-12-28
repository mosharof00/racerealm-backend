<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Helpers\Helper;
use App\Models\Challenge;
use App\Models\ChallengeParticipant;
use App\Models\Club;
use App\Models\ClubMember;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class ChallengeService
{
    public const GOAL_TYPES = ['steps', 'distance', 'swimming'];

    /**
     * Resolve the authenticated organizer's own organization, asserting ownership of the club.
     */
    private function assertClubOwner(Club $club): User
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        if ($user->hasRole('admin')) {
            return $user;
        }

        if (! $user->hasRole('organizer')) {
            throw new ApiException('Complete organizer account first.', 403, [], 'roleSelection');
        }

        if (! $club->organization || $club->organization->owner_id !== $user->id) {
            abort(403, 'Unauthorized action.');
        }

        return $user;
    }

    public function list(string $clubSlug, array $filters = []): array
    {
        $club = Club::query()->with('organization')->where('slug', $clubSlug)->firstOrFail();
        $this->assertClubOwner($club);

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 15;
        $now = Carbon::now();

        $query = Challenge::query()
            ->where('club_id', $club->id)
            ->withCount([
                'participants as total_participants',
                'participants as total_completed' => function ($q) {
                    $q->whereNotNull('completed_at');
                },
            ]);

        $statusFilter = strtolower((string) ($filters['status'] ?? $filters['scope'] ?? ''));

        if ($statusFilter === 'active') {
            $query->where('status', 'active')
                ->where('start_date', '<=', $now)
                ->where('end_date', '>=', $now);
        } elseif ($statusFilter === 'inactive') {
            $query->where(function ($q) use ($now) {
                $q->where('status', 'inactive')
                    ->orWhere('end_date', '<', $now)
                    ->orWhere('start_date', '>', $now);
            });
        }

        $paginator = $query->orderByDesc('id')->paginate($perPage);

        $challenges = collect($paginator->items())
            ->map(fn ($challenge) => $this->formatChallengeCard($challenge))
            ->all();

        return [
            'club_slug' => $club->slug,
            'challenges' => $challenges,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    public function participantList(string $clubSlug, array $filters = []): array
    {
        $club = Club::query()->where('slug', $clubSlug)->firstOrFail();

        /** @var User|null $user */
        $user = Auth::user();

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 15;
        $now = Carbon::now();

        $query = Challenge::query()
            ->where('club_id', $club->id)
            ->where('status', 'active')
            ->withCount([
                'participants as total_participants',
                'participants as total_completed' => function ($q) {
                    $q->whereNotNull('completed_at');
                },
            ]);

        $statusFilter = strtolower((string) ($filters['status'] ?? $filters['scope'] ?? ''));

        if ($statusFilter === 'active') {
            $query->where('start_date', '<=', $now)
                ->where('end_date', '>=', $now);
        } elseif ($statusFilter === 'upcoming') {
            $query->where('start_date', '>', $now);
        } elseif ($statusFilter === 'completed') {
            $query->where('end_date', '<', $now);
        }

        $paginator = $query->orderByDesc('id')->paginate($perPage);

        $challengeIds = collect($paginator->items())->pluck('id')->toArray();
        $joinedIds = [];
        if ($user && ! empty($challengeIds)) {
            $joinedIds = ChallengeParticipant::query()
                ->where('user_id', $user->id)
                ->whereIn('challenge_id', $challengeIds)
                ->pluck('challenge_id')
                ->toArray();
        }

        $challenges = collect($paginator->items())
            ->map(function ($challenge) use ($joinedIds) {
                $card = $this->formatChallengeCard($challenge);
                $card['total_participants'] = (int) ($challenge->total_participants ?? 0);
                $card['is_joined'] = in_array($challenge->id, $joinedIds);

                return $card;
            })
            ->all();

        return [
            'club_slug' => $club->slug,
            'challenges' => $challenges,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    public function store(string $clubSlug, array $data): Challenge
    {
        $club = Club::query()->with('organization')->where('slug', $clubSlug)->firstOrFail();
        $this->assertClubOwner($club);

        try {
            return DB::transaction(function () use ($club, $data) {
                $thumbnailUrl = null;
                $thumbFile = $data['thumbnail'] ?? null;
                if ($thumbFile instanceof UploadedFile) {
                    $thumbnailUrl = $thumbFile->store('challenges/thumbnails', 'public');
                } elseif (! empty($data['thumbnail_url'])) {
                    $thumbnailUrl = $data['thumbnail_url'];
                }

                $challenge = Challenge::create([
                    'club_id' => $club->id,
                    'slug' => Helper::makeSlug($data['title'], 'challenges'),
                    'title' => $data['title'],
                    'description' => $data['description'] ?? null,
                    'goal_type' => $data['goal_type'],
                    'goal_value' => $data['goal_value'],
                    'thumbnail_url' => $thumbnailUrl,
                    'start_date' => $data['start_date'],
                    'end_date' => $data['end_date'],
                ]);

                return $challenge->loadCount([
                    'participants as total_participants',
                    'participants as total_completed' => function ($q) {
                        $q->whereNotNull('completed_at');
                    },
                ]);
            });
        } catch (\Exception $e) {
            Log::error('ChallengeService::store error', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    public function show(string $slug): array
    {
        $challenge = Challenge::query()
            ->outsideRemovedClubs()
            ->with(['club'])
            ->where('slug', $slug)
            ->withCount([
                'participants as total_participants',
                'participants as total_completed' => function ($q) {
                    $q->whereNotNull('completed_at');
                },
            ])
            ->firstOrFail();

        $participantRows = ChallengeParticipant::query()
            ->with('user')
            ->where('challenge_id', $challenge->id)
            ->orderByDesc('progress_value')
            ->get();

        $goalValue = (float) $challenge->goal_value;

        $participants = $participantRows
            ->map(function ($row) use ($goalValue) {
                $user = $row->user;
                $progVal = (float) $row->progress_value;
                $pct = $goalValue > 0
                    ? round(min(($progVal / $goalValue) * 100, 100), 2)
                    : 0.0;

                return [
                    'name' => $user?->name,
                    'username' => $user?->username,
                    'avatar' => $user?->avatar,
                    'country' => $user?->country,
                    'progress_value' => (string) $row->progress_value,
                    'progress_percentage' => $pct,
                    'is_completed' => $row->completed_at !== null,
                    'completed_at' => $row->completed_at ? $row->completed_at->toIso8601String() : null,
                ];
            })
            ->all();

        // Collective progress across ALL participants.
        $totalParticipants = (int) ($challenge->total_participants ?? 0);

        $totalProgress = (float) $participantRows->sum(fn ($row) => (float) $row->progress_value);
        $totalGoal = $goalValue * $totalParticipants; // collective target (per-user goal * joined)
        $overallPercentage = $totalGoal > 0
            ? round(min(($totalProgress / $totalGoal) * 100, 100), 2)
            : 0.0;

        $card = $this->formatChallengeCard($challenge);
        $card['club_slug'] = $challenge->club?->slug;
        $card['description'] = $challenge->description;
        $card['total_progress'] = (string) $totalProgress;   // sum of everyone's progress so far
        $card['total_goal'] = (string) $totalGoal;           // per-user goal * number joined
        $card['overall_progress_percentage'] = $overallPercentage;
        $card['participants'] = $participants;

        return $card;
    }

    public function update(string $slug, array $data): Challenge
    {
        $challenge = Challenge::query()->with('club.organization')->where('slug', $slug)->firstOrFail();

        if (! $challenge->club) {
            abort(404, 'Club not found for this challenge.');
        }
        $this->assertClubOwner($challenge->club);

        try {
            return DB::transaction(function () use ($challenge, $data) {
                $updateData = [];

                foreach (['title', 'description', 'goal_type', 'goal_value', 'start_date', 'end_date'] as $field) {
                    if (array_key_exists($field, $data)) {
                        $updateData[$field] = $data[$field];
                    }
                }

                $thumbFile = $data['thumbnail'] ?? null;
                if ($thumbFile instanceof UploadedFile) {
                    $updateData['thumbnail_url'] = $thumbFile->store('challenges/thumbnails', 'public');
                } elseif (array_key_exists('thumbnail_url', $data)) {
                    $updateData['thumbnail_url'] = $data['thumbnail_url'];
                }

                $challenge->update($updateData);

                return $challenge->fresh()->loadCount([
                    'participants as total_participants',
                    'participants as total_completed' => function ($q) {
                        $q->whereNotNull('completed_at');
                    },
                ]);
            });
        } catch (\Exception $e) {
            Log::error('ChallengeService::update error', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    public function delete(string $slug): bool
    {
        $challenge = Challenge::query()->with('club.organization')->where('slug', $slug)->firstOrFail();

        if (! $challenge->club) {
            abort(404, 'Club not found for this challenge.');
        }
        $this->assertClubOwner($challenge->club);

        return (bool) $challenge->delete();
    }

    public function join(string $slug): array
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $challenge = Challenge::query()->outsideRemovedClubs()->with('club.organization')->where('slug', $slug)->firstOrFail();

        $existing = ChallengeParticipant::query()
            ->where('challenge_id', $challenge->id)
            ->where('user_id', $user->id)
            ->first();

        if (! $existing) {
            if ($challenge->status !== 'active' || ($challenge->end_date && $challenge->end_date->isPast())) {
                throw new ApiException('This challenge has ended.', 422);
            }

            $club = $challenge->club;
            $isMember = $club && ($club->organization?->owner_id === $user->id
                || ClubMember::query()
                    ->where('club_id', $club->id)
                    ->where('user_id', $user->id)
                    ->where('status', 'approved')
                    ->exists());
            if (! $isMember) {
                throw new ApiException('Join the club to take part in its challenges.', 403);
            }

            ChallengeParticipant::create([
                'challenge_id' => $challenge->id,
                'user_id' => $user->id,
            ]);
            $this->syncProgressForUser($user->id);
        }

        return [
            'challenge_slug' => $challenge->slug,
            'is_joined' => true,
        ];
    }

    public function leave(string $slug): array
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $challenge = Challenge::query()->where('slug', $slug)->firstOrFail();

        $existing = ChallengeParticipant::query()
            ->where('challenge_id', $challenge->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing) {
            $existing->delete();
        }

        return [
            'challenge_slug' => $challenge->slug,
            'is_joined' => false,
        ];
    }

    public function leaderboard(string $slug, array $filters): array
    {
        $challenge = Challenge::query()->outsideRemovedClubs()->where('slug', $slug)->firstOrFail();

        $query = ChallengeParticipant::query()
            ->with('user')
            ->where('challenge_id', $challenge->id);

        // Participant name / username search.
        $search = $filters['query'] ?? null;
        if (! empty($search)) {
            $query->whereHas('user', function ($q) use ($search) {
                $q->where('first_name', 'like', '%'.$search.'%')
                    ->orWhere('last_name', 'like', '%'.$search.'%')
                    ->orWhere('username', 'like', '%'.$search.'%');
            });
        }

        // Country filter.
        if (! empty($filters['country'])) {
            $query->whereHas('user', function ($q) use ($filters) {
                $q->where('country', $filters['country']);
            });
        }

        // Date range filter on when the participant joined (created_at).
        $dateFrom = $filters['date_from'] ?? null;
        $dateTo = $filters['date_to'] ?? null;
        if (! empty($dateFrom)) {
            $query->whereDate('created_at', '>=', Carbon::parse($dateFrom)->toDateString());
        }
        if (! empty($dateTo)) {
            $query->whereDate('created_at', '<=', Carbon::parse($dateTo)->toDateString());
        }

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 20;
        $paginator = $query->orderByDesc('progress_value')->orderBy('id')->paginate($perPage);

        $goalValue = (float) $challenge->goal_value;
        $offset = ($paginator->currentPage() - 1) * $paginator->perPage();
        $rows = collect($paginator->items())->values()->map(function ($row, $index) use ($offset, $goalValue) {
            $user = $row->user;
            $progVal = (float) $row->progress_value;
            $pct = $goalValue > 0
                ? round(min(($progVal / $goalValue) * 100, 100), 2)
                : 0.0;

            return [
                'rank' => $offset + $index + 1,
                'name' => $user?->name,
                'username' => $user?->username,
                'avatar' => $user?->avatar,
                'country' => $user?->country,
                'progress_value' => (string) $row->progress_value,
                'progress_percentage' => $pct,
                'is_completed' => $row->completed_at !== null,
            ];
        })->all();

        return [
            'challenge' => [
                'slug' => $challenge->slug,
                'title' => $challenge->title,
                'goal_type' => $challenge->goal_type,
                'goal_value' => (string) $challenge->goal_value,
            ],
            'leaderboard' => $rows,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    /**
     * Recompute progress for all of a user's active challenges from activity_logs.
     * Call this from the activity-logging flow (e.g. ActivityService::store) after a new log.
     *
     * NOTE: the activity_logs table is not built yet; this is a no-op until it exists.
     */
    public function syncProgressForUser(int $userId): void
    {
        if (! Schema::hasTable('activity_logs')) {
            return;
        }

        $now = Carbon::now();

        $participations = ChallengeParticipant::query()
            ->with('challenge')
            ->where('user_id', $userId)
            ->get()
            ->filter(function ($row) use ($now) {
                $challenge = $row->challenge;

                return $challenge
                    && $challenge->start_date <= $now
                    && $challenge->end_date >= $now;
            });

        foreach ($participations as $row) {
            $challenge = $row->challenge;

            $base = DB::table('activity_logs')
                ->where('user_id', $userId)
                ->where('start_time', '>=', $challenge->start_date)
                ->where('start_time', '<=', $challenge->end_date);

            $progress = match ($challenge->goal_type) {
                'steps' => (float) (clone $base)->sum('steps'),
                'distance' => (float) (clone $base)->sum('distance_meters'),
                'swimming' => (float) (clone $base)->where('activity_type', 'swim')->sum('distance_meters'),
                default => 0.0,
            };

            $update = ['progress_value' => $progress];
            if ($progress >= (float) $challenge->goal_value && $row->completed_at === null) {
                $update['completed_at'] = $now;
            }

            $row->update($update);
        }
    }

    private function formatChallengeCard(Challenge $challenge): array
    {
        $now = Carbon::now();
        $isActive = $challenge->start_date <= $now && $challenge->end_date >= $now;

        return [
            'slug' => $challenge->slug,
            'title' => $challenge->title,
            'goal_type' => $challenge->goal_type,
            'goal_value' => (string) $challenge->goal_value,
            'thumbnail_url' => $challenge->thumbnail_url,
            'start_date' => $challenge->start_date ? $challenge->start_date->toIso8601String() : null,
            'end_date' => $challenge->end_date ? $challenge->end_date->toIso8601String() : null,
            // 'total_participants' => (int) ($challenge->total_participants ?? 0),
            'total_completed' => (int) ($challenge->total_completed ?? 0),
            'is_active' => $isActive,
            'share_link' => $challenge->generateShareLink('challenge'),
        ];
    }
}
