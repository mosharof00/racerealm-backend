<?php

namespace App\Listeners;

use App\Enums\NotificationType;
use App\Events\EventJoined;
use App\Services\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class SendEventJoinedNotification implements ShouldQueue
{
    use InteractsWithQueue;

    public function handle(EventJoined $eventJoined): void
    {
        $attendee = $eventJoined->attendee->loadMissing(['event.organization.owner', 'user']);
        $participant = $attendee->user;
        $event = $attendee->event;

        if (! $participant || ! $event) {
            return;
        }

        $bibText = $attendee->bib_number ? " Your Bib Number is #{$attendee->bib_number}." : '';

        // 1. Notify the Participant
        NotificationService::send(
            user: $participant,
            type: NotificationType::Participant,
            title: 'Event Registration Confirmed',
            body: "You have successfully registered for '{$event->title}'.{$bibText}",
            pushTitle: 'Event Registration Confirmed',
            pushBody: "You have successfully registered for '{$event->title}'.{$bibText}",
            data: [
                'event_slug' => $event->slug,
                'event_title' => $event->title,
                'bib_number' => $attendee->bib_number,
                'type' => 'event_registration',
            ],
        );

        // 2. Notify the Organizer
        $organizer = $event->organization?->owner;
        if ($organizer && $organizer->id !== $participant->id) {
            $participantName = $participant->name ?? $participant->username;

            NotificationService::send(
                user: $organizer,
                type: NotificationType::NewParticipantRegistrations,
                title: 'New Event Registration',
                body: "{$participantName} just registered for your event '{$event->title}'.",
                pushTitle: 'New Event Registration',
                pushBody: "{$participantName} registered for '{$event->title}'.",
                data: [
                    'event_slug' => $event->slug,
                    'event_title' => $event->title,
                    'attendee_id' => $attendee->id,
                    'type' => 'new_registration',
                ],
            );
        }
    }
}
