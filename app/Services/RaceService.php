<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Certificate;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\Organization;
use App\Models\RaceFinishCapture;
use App\Models\RaceSession;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RaceService
{
    /** How far back the clock can be set when the start was missed. */
    public const int MAX_CLOCK_ADJUSTMENT_MS = 12 * 60 * 60 * 1000;

    public function __construct(
        private readonly CertificateService $certificateService,
        private readonly RaceFinishCaptureService $finishCaptureService,
        private readonly RaceResultsService $resultsService,
        private readonly RaceCategoryService $categoryService,
    ) {}

    /**
     * Start a race for an event with selected (or all registered) participants.
     *
     * @param  array<int>  $attendeeIds
     * @return array<string, mixed>
     */
    public function startRace(string $eventSlug, array $attendeeIds = [], ?string $runKey = null, int $clockAdjustmentMs = 0): array
    {
        /** @var User $user */
        $user = Auth::user();
        $event = $this->resolveOrganizerEvent($user, $eventSlug);

        return DB::transaction(function () use ($event, $user, $attendeeIds, $runKey, $clockAdjustmentMs): array {
            Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $active = RaceSession::query()->where('event_id', $event->id)->first();
            if ($active?->results_revision !== null && $active->status === 'completed') {
                throw new ApiException('This race has ended. Open its results to continue.', 409);
            }
            if ($active?->timing_plan !== null && $active->status !== 'completed') {
                throw new ApiException('Open the prepared timing plan to start or resume this race.', 409);
            }
            if ($active?->results_revision !== null && $runKey !== $active->run_key) {
                throw new ApiException('This race is already running. Resume the saved race.', 409);
            }

            if ($runKey !== null) {
                if ($active?->run_key === $runKey) {
                    if ($active->status !== 'in_progress') {
                        throw new ApiException('This race has already ended.', 409);
                    }

                    return $this->startResult($event, $active);
                }
                if ($active?->status === 'in_progress') {
                    throw new ApiException('This race is already running. Resume it on the phone that started it.', 409);
                }
            }

            $attendeeQuery = EventAttendee::query()
                ->where('event_id', $event->id)
                ->where('race_status', '!=', 'pending_payment')
                ->timedByOrganizer();

            if (! empty($attendeeIds)) {
                $attendeeQuery->whereIn('id', $attendeeIds);
            } else {
                $attendeeQuery->whereNotIn('race_status', ['finished', 'dnf', 'dsq']);
            }

            $matchedIds = (clone $attendeeQuery)->pluck('id');

            if ($matchedIds->isEmpty()) {
                throw new ApiException('No valid participants found for this event to start the race.', 422);
            }

            // Single race session per event: update or create
            $raceSession = RaceSession::query()->updateOrCreate(
                ['event_id' => $event->id],
                [
                    'run_key' => $runKey ?? (string) Str::uuid(),
                    'started_by' => $user->id,
                    'status' => 'in_progress',
                    'started_at' => now()->subMilliseconds($clockAdjustmentMs),
                    'ended_at' => null,
                    'clock_adjustment_ms' => 0,
                    'timing_plan' => null,
                    'results_revision' => $runKey === null ? null : 0,
                ]
            );

            $this->activateParticipants($event, $raceSession, $matchedIds->all());

            return $this->startResult($event, $raceSession);
        });
    }

    /**
     * @param  array<int, int>  $attendeeIds
     * @return array<string, mixed>
     */
    public function prepareTiming(string $eventSlug, string $deviceId, ?int $deviceCount, array $attendeeIds): array
    {
        $user = Auth::user();
        $event = $this->resolveOrganizerEvent($user, $eventSlug);

        return DB::transaction(function () use ($event, $user, $deviceId, $deviceCount, $attendeeIds): array {
            Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $session = RaceSession::query()->where('event_id', $event->id)->first();

            if ($session?->results_revision !== null && $session->status === 'completed') {
                throw new ApiException('This race has ended. Open its results to continue.', 409);
            }
            if ($session?->timing_plan !== null && $session->status !== 'completed') {
                $plan = $session->timing_plan;
                if ($deviceCount !== null) {
                    $selected = array_map('intval', $attendeeIds);
                    $saved = array_column($plan['roster'], 'id');
                    sort($selected);
                    sort($saved);
                    if ($deviceId !== $plan['lead_device_id'] || $deviceCount !== $plan['device_count'] || $selected !== $saved) {
                        throw new ApiException('This race already has a different timing plan. Download the existing plan.', 409);
                    }
                }

                if (! $session->hasTimingDevice($deviceId)) {
                    if ($session->status !== 'prepared' || count($plan['devices']) >= $plan['device_count']) {
                        throw new ApiException('There is no open timing-phone slot for this race.', 409);
                    }
                    $plan['devices'][$deviceId] = false;
                    $session->update(['timing_plan' => $plan]);
                }

                return $this->timingPlanResult($event, $session, $plan);
            }

            if ($deviceCount === null) {
                throw new ApiException('The lead phone must prepare this race first.', 409);
            }
            if ($session?->status === 'in_progress') {
                throw new ApiException('This race is already running.', 409);
            }

            $roster = $this->timingRoster($event, array_map('intval', $attendeeIds));
            $plan = [
                'lead_device_id' => $deviceId,
                'device_count' => $deviceCount,
                'devices' => [$deviceId => false],
                'roster' => $roster,
                'started_at_ms' => null,
                'prepared_at_ms' => now()->getTimestampMs(),
            ];
            $session = RaceSession::query()->updateOrCreate(['event_id' => $event->id], [
                'run_key' => (string) Str::uuid(),
                'started_by' => $user->id,
                'status' => 'prepared',
                'started_at' => now(),
                'ended_at' => null,
                'clock_adjustment_ms' => 0,
                'timing_plan' => $plan,
                'results_revision' => 0,
            ]);

            return $this->timingPlanResult($event, $session, $plan);
        });
    }

    /** @return array<string, mixed> */
    public function startPrepared(string $eventSlug, string $runKey, string $deviceId, int $startedAtMs): array
    {
        $event = $this->resolveOrganizerEvent(Auth::user(), $eventSlug);

        return DB::transaction(function () use ($event, $runKey, $deviceId, $startedAtMs): array {
            Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $session = $this->timingSession($event, $runKey, $deviceId);
            $plan = $session->timing_plan;
            if ($session->status === 'prepared') {
                // The lead phone can set its clock back when the start was missed.
                if ($startedAtMs < $plan['prepared_at_ms'] - self::MAX_CLOCK_ADJUSTMENT_MS - 5000 || $startedAtMs > now()->getTimestampMs() + 5000) {
                    throw new ApiException('The start time is outside the saved plan. Check the timing phones’ clocks.', 409);
                }
                if (count($plan['devices']) !== $plan['device_count']) {
                    throw new ApiException('All timing phones must download the plan before the race can sync.', 409);
                }

                $ids = array_column($plan['roster'], 'id');
                $roster = $this->timingRoster($event, $ids);
                if (array_column($roster, 'bib_number', 'id') !== array_column($plan['roster'], 'bib_number', 'id')) {
                    throw new ApiException('The start list has changed. Review the roster before syncing.', 409);
                }

                $plan['started_at_ms'] = $startedAtMs;
                $session->update([
                    'started_at' => Carbon::createFromTimestampMs($startedAtMs),
                    'status' => 'in_progress',
                    'timing_plan' => $plan,
                ]);
                $this->activateParticipants($event, $session, $ids);
            } elseif ($plan['started_at_ms'] !== $startedAtMs) {
                throw new ApiException('This race has a different official start time.', 409);
            }

            return $this->timingProgressResult($session, $plan);
        });
    }

    /** @return array<string, mixed> */
    public function markTimingReady(string $eventSlug, string $runKey, string $deviceId): array
    {
        $event = $this->resolveOrganizerEvent(Auth::user(), $eventSlug);

        return DB::transaction(function () use ($event, $runKey, $deviceId): array {
            Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $session = $this->timingSession($event, $runKey, $deviceId);
            $plan = $session->timing_plan;
            if ($deviceId === $plan['lead_device_id'] || $session->status === 'prepared') {
                throw new ApiException('Only a second timing phone can mark itself ready after the race starts.', 409);
            }
            $plan['devices'][$deviceId] = true;
            $session->update(['timing_plan' => $plan]);

            return $this->timingProgressResult($session, $plan);
        });
    }

    private function timingSession(Event $event, string $runKey, string $deviceId): RaceSession
    {
        $session = RaceSession::query()->where(['event_id' => $event->id, 'run_key' => $runKey])->first();
        if (! $session?->hasTimingDevice($deviceId)) {
            throw new ApiException('This phone is not registered for the current timing plan.', 409);
        }

        return $session;
    }

    /**
     * @param  array<int, int>  $attendeeIds
     * @return list<array{id: int, bib_number: string|null, name: string, gender: string|null, category: string|null}>
     */
    private function timingRoster(Event $event, array $attendeeIds): array
    {
        $selected = array_fill_keys($attendeeIds, true);
        $roster = array_values(array_filter(
            $this->buildParticipantList($event),
            fn (array $runner): bool => isset($selected[$runner['id']]),
        ));
        if ($roster === [] || count($roster) !== count($attendeeIds)) {
            throw new ApiException('The start list contains an unavailable runner.', 422);
        }

        return array_map(fn (array $runner): array => [
            'id' => $runner['id'],
            'bib_number' => $runner['bib_number'],
            'name' => $runner['name'],
            'gender' => $runner['gender'],
            'category' => $runner['category'],
        ], $roster);
    }

    /** @param  array<string, mixed>  $plan
     * @return array<string, mixed>
     */
    private function timingPlanResult(Event $event, RaceSession $session, array $plan): array
    {
        return [
            ...$this->timingProgressResult($session, $plan),
            'event_slug' => $event->slug,
            'event_title' => $event->title,
            'server_time_ms' => now()->getTimestampMs(),
            'prepared_at_ms' => $plan['prepared_at_ms'],
            'lead_device_id' => $plan['lead_device_id'],
            'device_count' => $plan['device_count'],
            'exclude_top_overall' => (int) $event->category_exclude_top,
            'roster' => $plan['roster'],
        ];
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>
     */
    private function timingProgressResult(RaceSession $session, array $plan): array
    {
        return [
            'run_key' => $session->run_key,
            'status' => $session->status,
            'started_at_ms' => $plan['started_at_ms'],
            'joined_devices' => count($plan['devices']),
            'ready_devices' => count(array_filter($plan['devices'])),
        ];
    }

    /** @param array<int, int> $attendeeIds */
    private function activateParticipants(Event $event, RaceSession $session, array $attendeeIds): void
    {
        $event->update(['status' => 'in_progress']);
        $previous = EventAttendee::query()->where('race_session_id', $session->id)->whereNotIn('id', $attendeeIds);
        (clone $previous)->where('race_status', 'in_progress')->update(['race_status' => 'registered']);
        $previous->update(['race_session_id' => null]);

        EventAttendee::query()->where('event_id', $event->id)->whereIn('id', $attendeeIds)->update([
            'race_session_id' => $session->id,
            'race_status' => 'in_progress',
            'recorded_time' => null,
            'recorded_time_ms' => null,
        ]);
    }

    /** @return array<string, mixed> */
    private function startResult(Event $event, RaceSession $session): array
    {
        $participants = $this->buildParticipantList($event);

        return [
            'run_key' => $session->run_key,
            'event_title' => $event->title,
            'elapsed_ms' => max(0, (int) $session->started_at->diffInMilliseconds(now())),
            'exclude_top_overall' => (int) $event->category_exclude_top,
            'participants_count' => count($participants),
            'participants' => $participants,
        ];
    }

    /**
     * Stop/End a race session for an event and generate certificates for participants.
     *
     * @return array<string, mixed>
     */
    public function stopRace(string $eventSlug, ?string $runKey = null, ?string $deviceId = null): array
    {
        /** @var User $user */
        $user = Auth::user();
        $event = $this->resolveOrganizerEvent($user, $eventSlug);

        return DB::transaction(function () use ($event, $runKey, $deviceId): array {
            Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $raceSession = RaceSession::query()
                ->where('event_id', $event->id)
                ->first();

            if (($runKey !== null || $raceSession?->results_revision !== null) && $raceSession?->run_key !== $runKey) {
                throw new ApiException('The race start has changed. Review outstanding finishes before ending the race.', 409);
            }
            if ($raceSession?->timing_plan !== null) {
                $plan = $raceSession->timing_plan;
                if ($runKey === null || $deviceId !== $plan['lead_device_id'] || $raceSession->status === 'prepared') {
                    throw new ApiException('Only the lead timing phone can end a shared race after it starts.', 409);
                }
                if (count(array_filter($plan['devices'])) !== $plan['device_count'] - 1) {
                    throw new ApiException('Wait for every other timing phone to sync and finish timing.', 409);
                }
            }
            if ($runKey !== null && $raceSession?->status === 'completed') {
                return $this->stopResult($event, Certificate::query()->where('event_id', $event->id)->count(), $raceSession->results_revision !== null);
            }

            if ($raceSession) {
                $raceSession->update([
                    'status' => 'completed',
                    'ended_at' => now(),
                ]);
            }

            // Update event status to completed
            $event->update(['status' => 'completed']);

            // Any racers still in_progress when race is stopped did not finish -> mark as dnf
            EventAttendee::query()
                ->where('event_id', $event->id)
                ->where('race_status', 'in_progress')
                ->update(['race_status' => 'dnf']);

            $certificates = $raceSession?->results_revision === null
                ? $this->certificateService->generateCertificatesForEvent($event)
                : 0;

            return $this->stopResult($event, $certificates, $raceSession?->results_revision !== null);
        });
    }

    /** @return array<string, mixed> */
    private function stopResult(Event $event, int $certificatesCount, bool $reviewAvailable): array
    {
        $allInEvent = EventAttendee::query()
            ->where('event_id', $event->id)
            ->where('race_status', '!=', 'pending_payment')
            ->get();

        return [
            'results_review_available' => $reviewAvailable,
            'summary' => [
                'total' => $allInEvent->count(),
                'finished' => $allInEvent->where('race_status', 'finished')->count(),
                'dnf' => $allInEvent->where('race_status', 'dnf')->count(),
                'dns' => $allInEvent->where('race_status', 'dns')->count(),
                'dsq' => $allInEvent->where('race_status', 'dsq')->count(),
                'in_progress' => $allInEvent->where('race_status', 'in_progress')->count(),
                'registered' => $allInEvent->where('race_status', 'registered')->count(),
                'certificates_created' => $certificatesCount,
            ],
        ];
    }

    /**
     * Record or update a participant's race result.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function recordParticipant(string $eventSlug, array $data): array
    {
        /** @var User $user */
        $user = Auth::user();
        $event = $this->resolveOrganizerEvent($user, $eventSlug);

        return DB::transaction(function () use ($event, $data): array {
            Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

            $session = RaceSession::query()->where('event_id', $event->id)->first();
            if ($session?->results_revision !== null || ($session?->timing_plan !== null && $session->status !== 'completed')) {
                throw new ApiException('Use finish captures during timing and results review after ending the race.', 409);
            }

            return $this->updateParticipant($event, $data);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function updateParticipant(Event $event, array $data): array
    {
        $query = EventAttendee::query()->where('event_id', $event->id);

        if (! empty($data['attendee_id'])) {
            $query->where('id', $data['attendee_id']);
        } elseif (! empty($data['bib_number'])) {
            $query->where('bib_number', $data['bib_number']);
        } else {
            throw new ApiException('Either attendee_id or bib_number is required.', 422);
        }

        /** @var EventAttendee|null $attendee */
        $attendee = $query->first();

        if (! $attendee) {
            throw new ApiException('Participant not found for this event.', 404);
        }

        $updateData = [];

        // Support editing racer name specifically for this event
        $newName = trim((string) ($data['name'] ?? $data['racer_name'] ?? ''));
        $newFirstName = trim((string) ($data['first_name'] ?? ''));
        $newLastName = trim((string) ($data['last_name'] ?? ''));

        if ($newName !== '') {
            $parts = explode(' ', $newName, 2);
            $newFirstName = $parts[0];
            $newLastName = $parts[1] ?? '';
        }

        if ($newFirstName !== '' || $newLastName !== '') {
            $attendeeData = $attendee->attendee_data ?? [];
            if ($newFirstName !== '') {
                $attendeeData['first_name'] = $newFirstName;
            }
            if ($newLastName !== '') {
                $attendeeData['last_name'] = $newLastName;
            }
            $attendeeData['name'] = trim($newFirstName.' '.$newLastName);
            $updateData['attendee_data'] = $attendeeData;
        }

        if (! empty($data['bib_number'])) {
            $newBib = (string) $data['bib_number'];
            $bibExists = EventAttendee::query()
                ->where('event_id', $event->id)
                ->where('bib_number', $newBib)
                ->where('id', '!=', $attendee->id)
                ->exists();

            if ($bibExists) {
                throw new ApiException('Bib number is already assigned to another participant in this event.', 422);
            }

            $updateData['bib_number'] = $newBib;
        }

        if (! empty($data['race_status'])) {
            $updateData['race_status'] = $data['race_status'];
        }

        if (array_key_exists('recorded_time', $data)) {
            $updateData['recorded_time'] = $data['recorded_time'];
            $updateData['recorded_time_ms'] = $data['recorded_time'] === null ? null : (int) $data['recorded_time'] * 1000;
        }

        if (! empty($updateData)) {
            $attendee->update($updateData);
            $attendee->refresh();
        }

        return [
            'id' => (int) $attendee->id,
            'bib_number' => $attendee->bib_number,
            'name' => $attendee->resultName(),
            'race_status' => (string) $attendee->race_status,
            'recorded_time' => $attendee->recorded_time,
            'recorded_time_ms' => $attendee->recorded_time_ms,
        ];
    }

    /**
     * List participants and race overview for the event.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getRaceParticipants(string $eventSlug, array $filters = []): array
    {
        /** @var User $user */
        $user = Auth::user();
        $event = $this->resolveOrganizerEvent($user, $eventSlug);

        $raceSession = RaceSession::query()
            ->where('event_id', $event->id)
            ->first();

        $query = EventAttendee::query()
            ->where('event_id', $event->id)
            ->where('race_status', '!=', 'pending_payment')
            ->with('user');

        if (! empty($filters['race_status']) && $filters['race_status'] !== 'all') {
            $query->where('race_status', $filters['race_status']);
        }

        if (! empty($filters['query'])) {
            $search = $filters['query'];
            $query->where(function ($q) use ($search): void {
                $q->where('bib_number', 'like', '%'.$search.'%')
                    ->orWhere('attendee_data->name', 'like', '%'.$search.'%')
                    ->orWhere('attendee_data->first_name', 'like', '%'.$search.'%')
                    ->orWhere('attendee_data->last_name', 'like', '%'.$search.'%')
                    ->orWhereHas('user', function ($uq) use ($search): void {
                        $uq->where('first_name', 'like', '%'.$search.'%')
                            ->orWhere('last_name', 'like', '%'.$search.'%')
                            ->orWhere('username', 'like', '%'.$search.'%');
                    });
            });
        }

        $attendees = $query->orderBy('bib_number', 'asc')->get();

        $participants = $attendees->map(function (EventAttendee $attendee) use ($event): array {
            return [
                'id' => (int) $attendee->id,
                'bib_number' => $attendee->bib_number,
                'name' => $attendee->resultName(),
                'avatar_url' => $attendee->user?->avatar,
                'gender' => RaceCategoryService::genderFor($attendee),
                'category' => RaceCategoryService::categoryFor($attendee, $event),
                'category_chosen' => $attendee->race_category !== null,
                'race_status' => (string) $attendee->race_status,
                'recorded_time' => $attendee->recorded_time,
                'recorded_time_ms' => $attendee->recorded_time_ms,
            ];
        })->all();

        $allInEvent = EventAttendee::query()
            ->where('event_id', $event->id)
            ->where('race_status', '!=', 'pending_payment')
            ->get();

        return [
            'run_key' => $raceSession?->run_key,
            'started_at' => $raceSession?->status === 'prepared' ? null : $raceSession?->started_at?->toISOString(),
            'session_status' => $raceSession?->status,
            'categories' => array_column($event->race_categories ?? [], 'name'),
            'results_review_available' => $raceSession?->results_revision !== null && $raceSession->status === 'completed',
            'unassigned_finishes' => $raceSession?->run_key === null ? [] : RaceFinishCapture::query()
                ->where('run_key', $raceSession->run_key)
                ->whereNull('attendee_id')
                ->whereNull('duplicate_of')
                ->whereNull('reviewed_at')
                ->orderBy('elapsed_ms')
                ->orderBy('id')
                ->get(['operation_id', 'elapsed_ms'])
                ->all(),
            'summary' => [
                'total' => $allInEvent->count(),
                'finished' => $allInEvent->where('race_status', 'finished')->count(),
                'dnf' => $allInEvent->where('race_status', 'dnf')->count(),
                'dns' => $allInEvent->where('race_status', 'dns')->count(),
                'dsq' => $allInEvent->where('race_status', 'dsq')->count(),
                'in_progress' => $allInEvent->where('race_status', 'in_progress')->count(),
                'registered' => $allInEvent->where('race_status', 'registered')->count(),
            ],
            'participants' => $participants,
        ];
    }

    /**
     * @param  list<array{operation_id: string, elapsed_ms: int, attendee_id?: int|null}>  $captures
     * @return list<array{operation_id: string, elapsed_ms: int, attendee_id: int|null, official_elapsed_ms?: int}>
     */
    public function syncFinishCaptures(string $eventSlug, string $runKey, array $captures, ?string $deviceId = null): array
    {
        $event = $this->resolveOrganizerEvent(Auth::user(), $eventSlug);

        return $this->finishCaptureService->sync($event, $runKey, $captures, $deviceId);
    }

    /** @return array{operation_id: string, elapsed_ms: int, attendee_id: int|null, official_elapsed_ms?: int} */
    public function assignFinishCapture(string $eventSlug, string $runKey, string $operationId, int $attendeeId, ?string $deviceId = null): array
    {
        $event = $this->resolveOrganizerEvent(Auth::user(), $eventSlug);

        return $this->finishCaptureService->assign($event, $runKey, $operationId, $attendeeId, $deviceId);
    }

    /** @return array<string, mixed> */
    public function reviewResults(string $slug): array
    {
        return $this->resultsService->review($this->resolveOrganizerEvent(Auth::user(), $slug));
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function applyResultsAction(string $slug, array $data): array
    {
        return $this->resultsService->apply($this->resolveOrganizerEvent(Auth::user(), $slug), (int) Auth::id(), $data);
    }

    /** @return array<string, mixed> */
    public function raceSettings(string $slug): array
    {
        return $this->categoryService->settings($this->resolveOrganizerEvent(Auth::user(), $slug));
    }

    /**
     * @param  list<array{name: string, min_age?: int|null, max_age?: int|null}>  $categories
     * @return array<string, mixed>
     */
    public function saveRaceSettings(string $slug, array $categories, int $excludeTop): array
    {
        return $this->categoryService->saveSettings($this->resolveOrganizerEvent(Auth::user(), $slug), $categories, $excludeTop);
    }

    /**
     * @param  array{race_category?: string|null, gender?: string}  $data
     * @return array<string, mixed>
     */
    public function saveRunnerDetails(string $slug, int $attendeeId, array $data): array
    {
        return $this->categoryService->saveRunner($this->resolveOrganizerEvent(Auth::user(), $slug), $attendeeId, $data);
    }

    /**
     * Resolve and validate the organizer owns the event.
     */
    private function resolveOrganizerEvent(User $user, string $eventSlug): Event
    {
        $org = Organization::query()->where('owner_id', $user->id)->first();

        if (! $org) {
            throw new ApiException('Organization not found.', 403);
        }

        /** @var Event|null $event */
        $event = Event::query()
            ->where('slug', $eventSlug)
            ->where('organization_id', $org->id)
            ->first();

        if (! $event) {
            throw new ApiException('Event not found.', 404);
        }

        return $event;
    }

    /**
     * Build participant list for the event.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildParticipantList(Event $event): array
    {
        return EventAttendee::query()
            ->where('event_id', $event->id)
            ->where('race_status', '!=', 'pending_payment')
            ->timedByOrganizer()
            ->with('user')
            ->orderBy('bib_number', 'asc')
            ->orderBy('id')
            ->get()
            ->map(function (EventAttendee $attendee) use ($event): array {
                return [
                    'id' => (int) $attendee->id,
                    'bib_number' => $attendee->bib_number,
                    'name' => $attendee->resultName(),
                    'avatar_url' => $attendee->user?->avatar,
                    'gender' => RaceCategoryService::genderFor($attendee),
                    'category' => RaceCategoryService::categoryFor($attendee, $event),
                    'race_status' => (string) $attendee->race_status,
                    'recorded_time' => $attendee->recorded_time,
                    'recorded_time_ms' => $attendee->recorded_time_ms,
                ];
            })->all();
    }
}
