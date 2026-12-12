<?php

namespace App\Console\Commands;

use App\Enums\NotificationType;
use App\Models\Event;
use App\Services\NotificationService;
use Illuminate\Console\Command;

class SendEventRemindersCommand extends Command
{
    protected $signature = 'events:send-reminders';

    protected $description = 'Send upcoming event reminder notifications to registered participants';

    public function handle(): int
    {
        $now = now();

        $events = Event::query()
            ->whereNotNull('reminder')
            ->where('reminder', '>', 0)
            ->whereIn('status', ['publish', 'ongoing', 'in_progress'])
            ->where('start_date', '>', $now)
            ->get();

        $remindedCount = 0;

        foreach ($events as $event) {
            $reminderHours = (int) $event->reminder;
            $reminderTime = $event->start_date->subHours($reminderHours);

            // Check if we are currently within the reminder window
            if ($now->greaterThanOrEqualTo($reminderTime)) {
                $attendees = $event->attendees()
                    ->where('race_status', '!=', 'pending_payment')
                    ->with('user')
                    ->get();

                foreach ($attendees as $attendee) {
                    $attendeeData = $attendee->attendee_data ?? [];

                    if (! empty($attendeeData['reminder_sent_at'])) {
                        continue; // Already reminded
                    }

                    $user = $attendee->user;
                    if ($user) {
                        NotificationService::send(
                            user: $user,
                            type: NotificationType::Participant,
                            title: 'Event Reminder',
                            body: "Reminder: '{$event->title}' is starting soon on {$event->start_date->format('M d, Y h:i A')}!",
                            pushTitle: 'Event Reminder',
                            pushBody: "'{$event->title}' starts soon!",
                            data: [
                                'event_slug' => $event->slug,
                                'type' => 'event_reminder',
                            ],
                        );

                        $attendeeData['reminder_sent_at'] = now()->toIso8601String();
                        $attendee->update(['attendee_data' => $attendeeData]);
                        $remindedCount++;
                    }
                }
            }
        }

        $this->info("Sent {$remindedCount} event reminders.");

        return Command::SUCCESS;
    }
}
