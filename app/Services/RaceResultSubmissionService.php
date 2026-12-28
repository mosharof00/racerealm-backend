<?php

namespace App\Services;

use App\Enums\NotificationType;
use App\Exceptions\ApiException;
use App\Jobs\GenerateSubmittedResultCertificate;
use App\Models\ActivityLog;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\RaceResultSubmission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Results that runners of virtual and hybrid races send in, and the organizer's
 * review of them. In-person races are timed by the organizer instead.
 */
class RaceResultSubmissionService
{
    /** Days after the race in which results are still accepted. */
    public const GRACE_DAYS = 7;

    /** GPS can read slightly short of the real distance. */
    private const DISTANCE_TOLERANCE = 0.97;

    /** Race days are calendar days, wherever in the world the runner is. */
    private const TIME_ZONE_HOURS = 14;

    /** @return array<string, mixed> */
    public function mine(User $user, string $slug): array
    {
        $event = Event::query()->where('slug', $slug)->firstOrFail();
        $attendee = $this->attendee($event, $user);
        $submission = $attendee ? RaceResultSubmission::query()->where('event_attendee_id', $attendee->id)->first() : null;
        $problem = $this->problem($event, $attendee, $submission);
        [$from, $until] = $this->activityWindow($event);

        return [
            'accepts_results' => $this->accepts($event),
            'can_submit' => $problem === null,
            'reason' => $problem,
            'minimum_distance_meters' => $this->minimumDistance($event),
            'first_day' => $event->start_date?->toDateString(),
            'last_day' => $this->lastDay($event)?->toDateString(),
            'submit_until' => $this->lastDay($event)?->addDays(self::GRACE_DAYS)->toDateString(),
            'submission' => $submission ? $this->format($submission) : null,
            'activities' => $problem !== null ? [] : ActivityLog::query()
                ->where('user_id', $user->id)
                ->whereBetween('start_time', [$from, $until])
                ->where('distance_meters', '>=', $this->minimumDistance($event))
                ->where('duration_seconds', '>=', 10)
                ->latest('start_time')->limit(50)
                ->get(['id', 'activity_type', 'distance_meters', 'duration_seconds', 'start_time'])
                ->map(fn (ActivityLog $activity): array => [
                    'id' => $activity->id,
                    'activity_type' => $activity->activity_type,
                    'distance_meters' => (float) $activity->distance_meters,
                    'duration_seconds' => $activity->duration_seconds,
                    'start_time' => $activity->start_time?->toIso8601String(),
                ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function submit(User $user, string $slug, array $data, ?UploadedFile $photo): array
    {
        $event = Event::query()->where('slug', $slug)->firstOrFail();
        $photoPath = null;
        $oldPhoto = null;

        try {
            $submission = DB::transaction(function () use ($event, $user, $data, $photo, &$photoPath, &$oldPhoto): RaceResultSubmission {
                $attendee = $this->attendee($event, $user, lock: true);
                $existing = $attendee
                    ? RaceResultSubmission::query()->where('event_attendee_id', $attendee->id)->first()
                    : null;
                if ($problem = $this->problem($event, $attendee, $existing)) {
                    throw new ApiException($problem, 422);
                }

                $result = empty($data['activity_id'])
                    ? $this->typedResult($event, $data)
                    : $this->recordedResult($event, $user, (int) $data['activity_id']);
                if ($result['distance_meters'] < $this->minimumDistance($event)) {
                    throw new ApiException('This is shorter than the race distance.', 422);
                }

                $photoPath = $photo?->store('results/photos', 'public') ?: null;
                $oldPhoto = $existing?->photo_path;

                return RaceResultSubmission::query()->updateOrCreate(['event_attendee_id' => $attendee->id], [
                    ...$result,
                    'event_id' => $event->id,
                    'photo_path' => $photoPath,
                    'status' => 'pending',
                    'review_note' => null,
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                ]);
            });
        } catch (\Throwable $error) {
            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }
            throw $error;
        }

        if ($oldPhoto) {
            Storage::disk('public')->delete($oldPhoto);
        }
        // Correcting a result that is still waiting doesn't alert the organizer again.
        if ($submission->wasRecentlyCreated || $submission->wasChanged('status')) {
            $this->notifyOrganizer($event, $submission);
        }

        return $this->format($submission);
    }

    /** @return array<string, mixed> */
    public function forOrganizer(User $user, string $slug, ?string $status): array
    {
        $event = $this->organizerEvent($user, $slug);
        $counts = RaceResultSubmission::query()->where('event_id', $event->id)
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $page = RaceResultSubmission::query()->where('event_id', $event->id)
            ->when($status, fn ($query) => $query->where('status', $status))
            ->with('attendee.user')->oldest('id')->paginate(20);

        return [
            'event' => [
                'slug' => $event->slug,
                'title' => $event->title,
                'distance_meters' => $event->distance_meters,
                'accepts_results' => $this->accepts($event),
            ],
            'counts' => [
                'pending' => (int) ($counts['pending'] ?? 0),
                'approved' => (int) ($counts['approved'] ?? 0),
                'rejected' => (int) ($counts['rejected'] ?? 0),
            ],
            'submissions' => collect($page->items())->map(fn (RaceResultSubmission $submission): array => [
                ...$this->format($submission),
                'runner' => [
                    'name' => $submission->attendee?->resultName() ?? 'Participant',
                    'avatar_url' => $submission->attendee?->user?->avatar,
                    'bib_number' => $submission->attendee?->bib_number,
                ],
            ])->all(),
            'pagination' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function review(User $user, string $slug, int $id, bool $approve, ?string $note): array
    {
        $event = $this->organizerEvent($user, $slug);

        $submission = DB::transaction(function () use ($event, $user, $id, $approve, $note): RaceResultSubmission {
            $attendeeId = RaceResultSubmission::query()->where('event_id', $event->id)->findOrFail($id)->event_attendee_id;
            // Runner first, then the result: the same order as sending one.
            $attendee = EventAttendee::query()->whereKey($attendeeId)->lockForUpdate()->firstOrFail();
            $submission = RaceResultSubmission::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            if ($submission->status !== 'pending') {
                throw new ApiException('This result was already reviewed.', 409);
            }
            if ($approve) {
                if ($attendee->race_status === 'finished' || $attendee->race_session_id !== null) {
                    throw new ApiException('This runner already has a timed result.', 409);
                }
                $attendee->update([
                    'race_status' => 'finished',
                    'recorded_time' => $submission->duration_seconds,
                    'recorded_time_ms' => $submission->duration_seconds * 1000,
                ]);
            }
            $submission->update([
                'status' => $approve ? 'approved' : 'rejected',
                'review_note' => $note,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
            ]);

            return $submission;
        });

        if ($approve) {
            GenerateSubmittedResultCertificate::dispatch($submission->event_attendee_id);
        }
        $this->notifyRunner($event, $submission);

        return $this->format($submission);
    }

    /** Why this runner can't send a result now, or null when they can. */
    private function problem(Event $event, ?EventAttendee $attendee, ?RaceResultSubmission $submission): ?string
    {
        $lastDay = $this->lastDay($event);

        return match (true) {
            ! $this->accepts($event) => 'The organizer times this race, so there is nothing to send.',
            $attendee === null => 'Join this race before sending a result.',
            $submission?->status === 'approved' => 'Your result is already approved.',
            $attendee->race_status !== 'registered' || $attendee->race_session_id !== null => 'You already have a result for this race.',
            $lastDay === null => "This race doesn't have a date yet.",
            now()->lt($this->activityWindow($event)[0]) => 'You can send your result once the race starts.',
            now()->gt($lastDay->addDays(self::GRACE_DAYS)->endOfDay()->addHours(self::TIME_ZONE_HOURS)) => 'The time to send results for this race has passed.',
            default => null,
        };
    }

    private function accepts(Event $event): bool
    {
        return in_array($event->type, ['online', 'hybrid'], true)
            && in_array($event->status, ['publish', 'in_progress', 'completed'], true);
    }

    private function attendee(Event $event, User $user, bool $lock = false): ?EventAttendee
    {
        return EventAttendee::query()->where('event_id', $event->id)->where('user_id', $user->id)
            ->where('race_status', '!=', 'pending_payment')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first();
    }

    private function organizerEvent(User $user, string $slug): Event
    {
        return Event::query()->where('slug', $slug)
            ->whereRelation('organization', 'owner_id', $user->id)
            ->first() ?? throw new ApiException('Event not found.', 404);
    }

    private function lastDay(Event $event): ?CarbonImmutable
    {
        $day = $event->end_date ?? $event->start_date;

        return $day ? CarbonImmutable::parse($day)->startOfDay() : null;
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function activityWindow(Event $event): array
    {
        $first = CarbonImmutable::parse($event->start_date ?? now())->startOfDay();

        return [
            $first->subHours(self::TIME_ZONE_HOURS),
            ($this->lastDay($event) ?? $first)->endOfDay()->addHours(self::TIME_ZONE_HOURS),
        ];
    }

    private function minimumDistance(Event $event): float
    {
        return round((float) $event->distance_meters * self::DISTANCE_TOLERANCE, 2);
    }

    /** @return array<string, mixed> */
    private function recordedResult(Event $event, User $user, int $activityId): array
    {
        $activity = ActivityLog::query()->where('user_id', $user->id)->find($activityId)
            ?? throw new ApiException('Activity not found.', 404);
        if ($activity->start_time === null || ! $activity->start_time->between(...$this->activityWindow($event))) {
            throw new ApiException("This activity isn't from the race dates.", 422);
        }
        if ((int) $activity->duration_seconds < 10) {
            throw new ApiException('This activity has no finish time.', 422);
        }

        return [
            'activity_log_id' => $activity->id,
            'source' => 'activity',
            'activity_type' => $activity->activity_type,
            'distance_meters' => (float) $activity->distance_meters,
            'duration_seconds' => (int) $activity->duration_seconds,
            'performed_at' => $activity->start_time,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function typedResult(Event $event, array $data): array
    {
        $day = CarbonImmutable::parse($data['performed_on'])->startOfDay();
        if ($day->lt(CarbonImmutable::parse($event->start_date)->startOfDay()) || $day->gt($this->lastDay($event))) {
            throw new ApiException("This date isn't one of the race dates.", 422);
        }
        if ($day->gt(now()->addHours(self::TIME_ZONE_HOURS))) {
            throw new ApiException('Choose a date that has already passed.', 422);
        }

        return [
            'activity_log_id' => null,
            'source' => 'manual',
            'activity_type' => $data['activity_type'],
            'distance_meters' => (float) $data['distance_meters'],
            'duration_seconds' => (int) $data['duration_seconds'],
            'performed_at' => $day->setTime(12, 0),
        ];
    }

    /** @return array<string, mixed> */
    private function format(RaceResultSubmission $submission): array
    {
        return [
            'id' => $submission->id,
            'source' => $submission->source,
            'activity_type' => $submission->activity_type,
            'distance_meters' => $submission->distance_meters,
            'duration_seconds' => $submission->duration_seconds,
            'performed_at' => $submission->performed_at?->toIso8601String(),
            'photo_url' => $submission->photoUrl(),
            'status' => $submission->status,
            'review_note' => $submission->review_note,
            'submitted_at' => $submission->updated_at?->toIso8601String(),
        ];
    }

    private function notifyOrganizer(Event $event, RaceResultSubmission $submission): void
    {
        $owner = $event->organization?->owner;
        if ($owner === null) {
            return;
        }
        $name = $submission->attendee?->resultName() ?? 'A runner';
        $this->notify($owner, 'New result to review', "{$name} sent a result for '{$event->title}'.", $event, 'result_submitted');
    }

    private function notifyRunner(Event $event, RaceResultSubmission $submission): void
    {
        $runner = $submission->attendee?->user;
        if ($runner === null) {
            return;
        }
        $approved = $submission->status === 'approved';
        $this->notify(
            $runner,
            $approved ? 'Result approved' : 'Result not accepted',
            $approved
                ? "Your result for '{$event->title}' is now on the leaderboard."
                : "Your result for '{$event->title}' wasn't accepted: ".rtrim((string) $submission->review_note, ' .').'. You can send it again.',
            $event,
            'race_results',
        );
    }

    private function notify(User $user, string $title, string $body, Event $event, string $kind): void
    {
        NotificationService::send(
            user: $user,
            type: NotificationType::EventCompletionUpdate,
            title: $title,
            body: $body,
            pushTitle: $title,
            pushBody: $body,
            data: ['type' => $kind, 'event_slug' => $event->slug, 'event_title' => $event->title],
        );
    }
}
