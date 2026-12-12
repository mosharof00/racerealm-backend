<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Badge;
use App\Models\Event;
use App\Models\Organization;
use App\Models\User;
use App\Models\UserBadge;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class BadgeService
{
    /**
     * Get badges list for the user with status, progress, counts and next milestone.
     *
     * @return array<string, mixed>
     */
    public function getUserBadges(User $user): array
    {
        $badges = Badge::query()
            ->where('status', 'active')
            ->orderBy('sort_number', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $userBadges = UserBadge::query()
            ->where('user_id', $user->id)
            ->get()
            ->keyBy('badge_id');

        $totalRuns = (int) ActivityLog::query()
            ->where('user_id', $user->id)
            ->count();

        $completedBadges = $badges->filter(function (Badge $badge) use ($userBadges): bool {
            $userBadge = $userBadges->get($badge->id);

            return $userBadge && $userBadge->status === 'completed';
        })->map(function (Badge $badge) use ($userBadges): array {
            $userBadge = $userBadges->get($badge->id);

            return [
                // 'id' => (int) $badge->id,
                'title' => (string) $badge->title,
                'icon' => $badge->icon,
                'description' => (string) ($badge->description ?? ''),
                // 'trigger_rule' => (string) ($badge->trigger_rule ?? ''),
                // 'status' => $isUnlocked ? 'completed' : ($userBadge?->status ?? 'locked'),
                // 'is_unlocked' => $isUnlocked,
                // 'progress' => $isUnlocked ? 100 : $progress,
                'completed_at' => $userBadge?->completed_at?->toIso8601String(),
            ];
        })->values()->all();

        $certificatesCount = (int) $user->certificates()->count();

        // Calculate next milestone (e.g. Centurion Runner or first incomplete milestone)
        $nextMilestone = $this->calculateNextMilestone($user, $badges, $userBadges, $totalRuns);

        return [
            'badges' => $completedBadges,
            'badges_count' => count($completedBadges),
            'certificates_count' => $certificatesCount,
            'next_milestone' => $nextMilestone,
        ];
    }

    /**
     * Get completed badges for organizer (without participant milestone or certificates count).
     *
     * @return array<string, mixed>
     */
    public function getOrganizerBadges(User $user): array
    {
        $badges = Badge::query()
            ->where('status', 'active')
            ->orderBy('sort_number', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $userBadges = UserBadge::query()
            ->where('user_id', $user->id)
            ->get()
            ->keyBy('badge_id');

        $completedBadges = $badges->filter(function (Badge $badge) use ($userBadges): bool {
            $userBadge = $userBadges->get($badge->id);

            return $userBadge && $userBadge->status === 'completed';
        })->map(function (Badge $badge) use ($userBadges): array {
            $userBadge = $userBadges->get($badge->id);

            return [
                'title' => (string) $badge->title,
                'icon' => $badge->icon,
                'description' => (string) ($badge->description ?? ''),
                'completed_at' => $userBadge?->completed_at?->toIso8601String(),
            ];
        })->values()->all();

        return [
            'badges' => $completedBadges,
        ];
    }

    /**
     * Award a badge to a user by its trigger rule.
     */
    public function awardBadge(User $user, string $triggerRule, int $progress = 100, string $status = 'completed'): ?UserBadge
    {
        $badge = Badge::query()
            ->where('trigger_rule', $triggerRule)
            ->where('status', 'active')
            ->first();

        if (! $badge) {
            return null;
        }

        $userBadge = UserBadge::firstOrNew([
            'user_id' => $user->id,
            'badge_id' => $badge->id,
        ]);

        if ($userBadge->status === 'completed') {
            return $userBadge;
        }

        $userBadge->status = $status;
        $userBadge->progress = $progress;
        if ($status === 'completed' && is_null($userBadge->completed_at)) {
            $userBadge->completed_at = Carbon::now();
        }
        $userBadge->save();

        return $userBadge;
    }

    /**
     * Check and award the first race / event badge if user just joined an event.
     */
    public function checkAndAwardFirstEventBadge(User $user): ?UserBadge
    {
        return $this->awardBadge($user, 'first_event', 100, 'completed');
    }

    /**
     * Check and award the 5+ events badge if organizer has created 5 or more events.
     */
    public function checkAndAwardOrganizerEventsBadge(User $user): ?UserBadge
    {
        $organization = Organization::query()->where('owner_id', $user->id)->first();
        if (! $organization) {
            return null;
        }

        $totalEvents = Event::query()->where('organization_id', $organization->id)->count();

        if ($totalEvents >= 5) {
            return $this->awardBadge($user, '5plus_events', 100, 'completed');
        }

        return null;
    }

    /**
     * Calculate next milestone progress for user.
     *
     * @param  Collection<int, Badge>  $badges
     * @param  Collection<int, UserBadge>  $userBadges
     * @return array<string, mixed>|null
     */
    private function calculateNextMilestone(User $user, Collection $badges, Collection $userBadges, int $totalRuns): ?array
    {
        $milestoneBadge = $badges->firstWhere('trigger_rule', 'runs_100')
            ?? $badges->firstWhere('sort_number', 5);

        if (! $milestoneBadge) {
            return null;
        }

        $targetRuns = (int) ($milestoneBadge->condition['target_runs'] ?? 100);
        $currentRuns = min($totalRuns, $targetRuns);
        $percentage = $targetRuns > 0 ? (int) min(100, round(($currentRuns / $targetRuns) * 100)) : 0;

        return [
            // 'id' => (int) $milestoneBadge->id,
            'title' => (string) $milestoneBadge->title,
            'description' => (string) ($milestoneBadge->description ?? "Complete {$targetRuns} runs"),
            'current_runs' => $currentRuns,
            'target_runs' => $targetRuns,
            'current_percentage' => $percentage,
            // 'progress_text' => "{$currentRuns}/{$targetRuns}",
            'icon' => $milestoneBadge->icon,
            // 'is_completed' => $currentRuns >= $targetRuns,
        ];
    }
}
