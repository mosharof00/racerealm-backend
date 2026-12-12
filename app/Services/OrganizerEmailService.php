<?php

namespace App\Services;

use App\Enums\NotificationType;
use App\Exceptions\ApiException;
use App\Mail\OrganizerBroadcastMail;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\Organization;
use App\Models\OrganizerEmail;
use App\Models\User;
use App\Notifications\SendNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class OrganizerEmailService
{
    /**
     * Send email broadcast to participants.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function send(User $user, array $data): array
    {
        $org = Organization::query()->where('owner_id', $user->id)->first();
        $audience = trim((string) ($data['audience'] ?? 'all'));
        $subject = trim((string) ($data['subject'] ?? ''));

        // Handle message passed as string or JSON object/array
        $rawMessage = $data['message'] ?? "";
        if (is_array($rawMessage) || is_object($rawMessage)) {
            $messageString = json_encode($rawMessage, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $plainTextBody = $this->extractPlainText($rawMessage);
        } else {
            $messageString = trim((string) $rawMessage);
            $plainTextBody = $messageString;
        }

        if ($subject === '') {
            throw new ApiException('Subject is required.', 422);
        }

        if ($messageString === '') {
            throw new ApiException('Message content is required.', 422);
        }

        $event = null;
        $attendeesQuery = EventAttendee::query()->with('user');

        if (strtolower($audience) === 'all' || strtolower($audience) === 'all_participants') {
            $audienceType = 'all';
            $toTitle = 'All Participants';

            $eventsQuery = Event::query();
            if ($org) {
                $eventsQuery->where('organization_id', $org->id);
            } else {
                $eventsQuery->whereRaw('1 = 0');
            }

            $eventIds = $eventsQuery->pluck('id')->all();
            $attendeesQuery->whereIn('event_id', $eventIds);
        } else {
            // Audience is event slug or event ID
            $event = Event::query()
                ->when($org, fn($q) => $q->where('organization_id', $org->id))
                ->where(function ($q) use ($audience): void {
                    $q->where('slug', $audience)->orWhere('id', $audience);
                })
                ->first();

            if (! $event) {
                throw new ApiException("Event '{$audience}' not found or not owned by your organization.", 404);
            }

            $audienceType = 'event';
            $toTitle = "{$event->title} Participants";
            $attendeesQuery->where('event_id', $event->id);
        }

        $attendees = $attendeesQuery->get();

        // Deduplicate recipient emails
        $recipientsByEmail = [];
        foreach ($attendees as $attendee) {
            $email = $attendee->user?->email;
            if (empty($email) && ! empty($attendee->attendee_data['email'])) {
                $email = $attendee->attendee_data['email'];
            }

            if (empty($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }

            $name = $attendee->user?->name;
            if (empty($name) && ! empty($attendee->attendee_data['first_name'])) {
                $name = trim(($attendee->attendee_data['first_name'] ?? '') . ' ' . ($attendee->attendee_data['last_name'] ?? ''));
            }

            if (empty($name)) {
                $name = 'Participant';
            }

            $lowerEmail = strtolower($email);
            if (! isset($recipientsByEmail[$lowerEmail])) {
                $recipientsByEmail[$lowerEmail] = [
                    'email' => $email,
                    'name' => $name,
                    'user_id' => $attendee->user_id,
                ];
            }
        }

        $recipients = array_values($recipientsByEmail);
        $recipientCount = count($recipients);

        $organizerEmail = OrganizerEmail::create([
            'user_id' => $user->id,
            'organization_id' => $org?->id,
            'event_id' => $event?->id,
            'audience_type' => $audienceType,
            'audience_title' => $toTitle,
            'subject' => $subject,
            'message' => $messageString,
            'recipient_count' => $recipientCount,
            'status' => 'sent',
            'recipients_data' => $recipients,
        ]);

        // Queue Mails to recipients
        $organizerName = $user->name ?: 'Event Organizer';
        $organizationName = $org?->name;

        foreach ($recipients as $recipient) {
            try {
                Mail::to($recipient['email'])->queue(
                    new OrganizerBroadcastMail(
                        subjectLine: $subject,
                        messageContent: $plainTextBody,
                        recipientName: $recipient['name'],
                        organizerName: $organizerName,
                        organizationName: $organizationName,
                        eventTitle: $event?->title,
                    )
                );
            } catch (\Throwable) {
                // Keep processing remaining recipients
            }
        }

        // Send in-app push/database notifications
        $userIds = array_values(array_filter(array_column($recipients, 'user_id')));
        if (! empty($userIds)) {
            $attendeeUsers = User::query()->whereIn('id', $userIds)->get();
            $snippet = Str::limit(strip_tags($plainTextBody), 120);

            foreach ($attendeeUsers as $attendeeUser) {
                try {
                    $attendeeUser->notify(new SendNotification(
                        type: NotificationType::Participant,
                        title: $subject,
                        body: $snippet,
                        pushTitle: $subject,
                        pushBody: $snippet,
                        data: [
                            'type' => 'organizer_broadcast',
                            'email_id' => $organizerEmail->id,
                            'event_id' => $event?->id,
                            'event_title' => $event?->title,
                        ],
                        customChannels: ['database', 'push'],
                        bypassPrefs: true,
                    ));
                } catch (\Throwable) {
                    // Ignore push delivery error
                }
            }
        }

        return $this->formatBroadcast($organizerEmail, true);
    }

    /**
     * Get sent email broadcasts list (All mail).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getBroadcasts(User $user, array $filters = []): array
    {
        $query = OrganizerEmail::query()
            ->where('user_id', $user->id)
            ->with('event')
            ->latest();

        $perPage = (int) ($filters['per_page'] ?? 15);
        $paginated = $query->paginate($perPage);

        $items = collect($paginated->items())
            ->map(fn(OrganizerEmail $email) => $this->formatBroadcast($email))
            ->values()
            ->all();

        return [
            'emails' => $items,
            'pagination' => [
                'total' => $paginated->total(),
                'per_page' => $paginated->perPage(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
            ],
        ];
    }

    /**
     * Get a single broadcast details.
     *
     * @return array<string, mixed>
     */
    public function getBroadcast(User $user, int $id): array
    {
        $email = OrganizerEmail::query()
            ->where('user_id', $user->id)
            ->where('id', $id)
            ->with('event')
            ->first();

        if (! $email) {
            throw new ApiException('Email not found.', 404);
        }

        return $this->formatSingleBroadcast($email, true);
    }

    /**
     * Format broadcast for API response.
     *
     * @return array<string, mixed>
     */
    public function formatSingleBroadcast(OrganizerEmail $email): array
    {
        $createdAt = $email->created_at ? Carbon::parse($email->created_at) : now();
        $message = (string) $email->message;

        $parsedMessage = json_validate($message)
            ? json_decode($message, true)
            : $message;

        $plainSnippet = is_string($parsedMessage)
            ? Str::limit(strip_tags($parsedMessage), 80)
            : Str::limit($this->extractPlainText($parsedMessage), 80);

        $data = [
            'id' => (int) $email->id,
            'audience_type' => (string) $email->audience_type,
            'audience_title' => (string) $email->audience_title,
            'event' => $email->event ? [
                'slug' => (string) $email->event->slug,
                'title' => (string) $email->event->title,
            ] : null,
            'subject' => (string) $email->subject,
            'message' => $parsedMessage,
            'recipient_label' => "{$email->recipient_count} Recipients",
            'status' => (string) $email->status,
            'created_at' => $createdAt->toIso8601String(),
        ];

        return $data;
    }

    /**
     * Format broadcast for API response.
     *
     * @return array<string, mixed>
     */
    public function formatBroadcast(OrganizerEmail $email): array
    {
        $createdAt = $email->created_at ? Carbon::parse($email->created_at) : now();
        $message = (string) $email->message;

        $parsedMessage = json_validate($message)
            ? json_decode($message, true)
            : $message;

        $plainSnippet = is_string($parsedMessage)
            ? Str::limit(strip_tags($parsedMessage), 80)
            : Str::limit($this->extractPlainText($parsedMessage), 80);

        $data = [
            'id' => (int) $email->id,
            'audience_title' => (string) $email->audience_title,
            'event' => $email->event ? [
                'slug' => (string) $email->event->slug,
                'title' => (string) $email->event->title,
            ] : null,
            'subject' => (string) $email->subject,
            'status' => (string) $email->status,
            'created_at' => $createdAt->toIso8601String(),
        ];

        return $data;
    }

    /**
     * Helper to extract plain text string from mixed/JSON structures.
     */
    private function extractPlainText(mixed $data): string
    {
        if (is_string($data)) {
            return $data;
        }

        if (is_array($data)) {
            if (isset($data['text'])) {
                return (string) $data['text'];
            }
            if (isset($data['ops']) && is_array($data['ops'])) {
                $text = '';
                foreach ($data['ops'] as $op) {
                    if (isset($op['insert']) && is_string($op['insert'])) {
                        $text .= $op['insert'];
                    }
                }

                return trim($text);
            }

            return json_encode($data, JSON_UNESCAPED_UNICODE);
        }

        return (string) $data;
    }
}
