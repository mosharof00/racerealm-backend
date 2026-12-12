<?php

namespace App\Services\Web;

use App\Models\Certificate;
use App\Models\Club;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\User;
use App\Models\UserBadge;
use App\Models\Withdrawal;

class DashboardService
{
    /**
     * @return array<string, mixed>
     */
    public function getDashboardData(): array
    {
        $totalUsers = User::query()
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['admin', 'super-admin']))
            ->count();

        $newUsersThisMonth = User::query()
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['admin', 'super-admin']))
            ->where('created_at', '>=', now()->startOfMonth())
            ->count();

        $totalEvents = Event::count();
        $activeEvents = Event::where('status', 'in_progress')->count();
        $upcomingEvents = Event::where('status', 'draft')->orWhere('start_date', '>', now())->count();
        $completedEvents = Event::where('status', 'completed')->count();

        $totalRegistrations = EventAttendee::where('race_status', '!=', 'pending_payment')->count();
        $totalFinishedRacers = EventAttendee::where('race_status', 'finished')->count();

        $totalCertificates = Certificate::count();
        $totalBadgesEarned = UserBadge::count();
        $totalClubs = Club::count();
        $pendingWithdrawals = Withdrawal::where('status', 'pending')->count();

        $recentEvents = Event::query()
            ->withCount(['attendees as participants_count' => fn ($q) => $q->where('race_status', '!=', 'pending_payment')])
            ->latest('id')
            ->take(5)
            ->get()
            ->map(fn (Event $event) => [
                'id' => $event->id,
                'title' => $event->title,
                'slug' => $event->slug,
                'distance_meters' => $event->distance_meters,
                'status' => $event->status,
                'start_date' => $event->start_date,
                'participants_count' => $event->participants_count,
                'cover_url' => $event->cover_url,
            ]);

        $recentRegistrations = EventAttendee::query()
            ->where('race_status', '!=', 'pending_payment')
            ->with([
                'user:id,first_name,last_name,username,email,avatar_url',
                'event:id,title,slug,distance_meters',
            ])
            ->latest('id')
            ->take(6)
            ->get()
            ->map(fn (EventAttendee $attendee) => [
                'id' => $attendee->id,
                'user_name' => $attendee->user?->name ?: $attendee->user?->username ?: 'Participant',
                'user_username' => $attendee->user?->username,
                'user_avatar' => $attendee->user?->avatar,
                'event_title' => $attendee->event?->title,
                'event_slug' => $attendee->event?->slug,
                'bib_number' => $attendee->bib_number,
                'race_status' => $attendee->race_status,
                'registered_at' => $attendee->registered_at?->toIso8601String() ?? $attendee->created_at?->toIso8601String(),
            ]);

        $topRacers = User::query()
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['admin', 'super-admin']))
            ->withCount(['eventAttendees as finished_races' => fn ($q) => $q->where('race_status', 'finished')])
            ->orderByDesc('points_balance')
            ->take(5)
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'avatar' => $user->avatar,
                'points_balance' => $user->points_balance ?? 0,
                'finished_races' => $user->finished_races,
            ]);

        return [
            'metrics' => [
                'total_users' => $totalUsers,
                'new_users_this_month' => $newUsersThisMonth,
                'total_events' => $totalEvents,
                'active_events' => $activeEvents,
                'upcoming_events' => $upcomingEvents,
                'completed_events' => $completedEvents,
                'total_registrations' => $totalRegistrations,
                'total_finished_racers' => $totalFinishedRacers,
                'total_certificates' => $totalCertificates,
                'total_badges_earned' => $totalBadgesEarned,
                'total_clubs' => $totalClubs,
                'pending_withdrawals' => $pendingWithdrawals,
            ],
            'recent_events' => $recentEvents,
            'recent_registrations' => $recentRegistrations,
            'top_racers' => $topRacers,
        ];
    }
}
