<?php

namespace App\Services;

use App\Concerns\CalculatesOrganizerRevenue;
use App\Exceptions\ApiException;
use App\Models\Club;
use App\Models\ClubMember;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\Organization;
use App\Models\Post;
use App\Models\User;

class OrganizerService
{
    use CalculatesOrganizerRevenue;

    /**
     * Get organizer summary metrics.
     *
     * @return array<string, mixed>
     */
    public function getDashboardMetrics(User $user): array
    {
        if (! $user->hasRole('organizer') && ! $user->hasRole('admin')) {
            throw new ApiException('Complete organizer account first.', 403, [], 'roleSelection');
        }

        $organization = Organization::query()->where('owner_id', $user->id)->first();
        if (! $organization || empty($organization->name)) {
            throw new ApiException('Complete organizer account first.', 403, [], 'completeOrganizerProfile');
        }

        $eventIds = Event::query()
            ->where('organization_id', $organization->id)
            ->pluck('id')
            ->all();

        $clubIds = Club::query()
            ->where('organization_id', $organization->id)
            ->pluck('id')
            ->all();

        // 1. Events & Participants
        $totalEvents = count($eventIds);
        $totalParticipants = ! empty($eventIds)
            ? (int) EventAttendee::query()
                ->whereIn('event_id', $eventIds)
                ->where('race_status', '!=', 'pending_payment')
                ->count()
            : 0;

        // 2. Revenue & Sells (calculated via Concern)
        $totalRevenue = $this->calculateTotalRevenue($eventIds);
        $totalSell = $this->calculateTotalSell($eventIds);

        // 3. Clubs & Posts
        $totalClubs = count($clubIds);
        $totalPosts = ! empty($clubIds)
            ? (int) Post::query()
                ->whereIn('club_id', $clubIds)
                ->count()
            : 0;

        // 4. Members & Pending Members
        $totalMembers = ! empty($clubIds)
            ? (int) ClubMember::query()
                ->whereIn('club_id', $clubIds)
                ->where('status', 'approved')
                ->count()
            : 0;

        $totalPendingMembers = ! empty($clubIds)
            ? (int) ClubMember::query()
                ->whereIn('club_id', $clubIds)
                ->where('status', 'pending')
                ->count()
            : 0;

        return [
            'total_events' => $totalEvents,
            'total_participants' => $totalParticipants,
            'total_revenue' => $totalRevenue,
            'total_sell' => $totalSell,
            'total_clubs' => $totalClubs,
            'total_posts' => $totalPosts,
            'total_members' => $totalMembers,
            'total_pending_members' => $totalPendingMembers,
        ];
    }
}
