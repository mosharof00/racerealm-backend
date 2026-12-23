<?php

namespace App\Jobs;

use App\Enums\NotificationType;
use App\Models\EventAttendee;
use App\Models\RaceSession;
use App\Services\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class NotifyRaceResultsPublished implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $sessionId) {}

    public function handle(): void
    {
        $session = RaceSession::query()->with('event')->find($this->sessionId);
        $event = $session?->event;

        if ($session?->results_published_at === null || $event === null) {
            return;
        }

        $ranks = collect($session->published_results ?? [])->pluck('rank', 'id');

        $session->attendees()->with('user')->whereNotNull('user_id')->get()
            ->each(function (EventAttendee $attendee) use ($event, $ranks): void {
                $rank = $ranks->get($attendee->id);
                $body = $rank === null
                    ? "Official results for '{$event->title}' are now available."
                    : "Official results for '{$event->title}' are in. You placed #{$rank}.";

                NotificationService::send(
                    user: $attendee->user,
                    type: NotificationType::EventCompletionUpdate,
                    title: 'Race Results Published',
                    body: $body,
                    pushTitle: 'Race Results Published',
                    pushBody: $body,
                    data: [
                        'type' => 'race_results',
                        'event_slug' => $event->slug,
                        'event_title' => $event->title,
                        'rank' => $rank,
                    ],
                );
            });
    }
}
