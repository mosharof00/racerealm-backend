<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\RaceFinishCapture;
use App\Models\RaceResultEdit;
use App\Models\RaceSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RaceFinishCaptureService
{
    /**
     * @param  list<array{operation_id: string, elapsed_ms: int, attendee_id?: int|null}>  $captures
     * @return list<array{operation_id: string, elapsed_ms: int, attendee_id: int|null, official_elapsed_ms?: int}>
     */
    public function sync(Event $event, string $runKey, array $captures, ?string $deviceId = null): array
    {
        return DB::transaction(function () use ($event, $runKey, $captures, $deviceId): array {
            $session = $this->lockSession($event, $runKey, $deviceId);
            $results = [];

            foreach ($captures as $input) {
                $operationId = strtolower($input['operation_id']);
                $elapsed = (int) $input['elapsed_ms'];
                $attendeeId = isset($input['attendee_id']) ? (int) $input['attendee_id'] : null;
                $capture = RaceFinishCapture::query()->where([
                    'run_key' => $runKey,
                    'operation_id' => $operationId,
                ])->first();

                if ($capture) {
                    if ($capture->elapsed_ms !== $elapsed || $capture->original_attendee_id !== $attendeeId || $capture->device_id !== $deviceId) {
                        throw new ApiException('The capture ID was already used with different timing data.', 409);
                    }
                } else {
                    if ($session->status !== 'in_progress') {
                        throw new ApiException('This race is closed to new captures.', 409);
                    }

                    if ($deviceId !== null && $session->timingDeviceIsReady($deviceId)) {
                        throw new ApiException('This timing phone has finished recording.', 409);
                    }

                    $official = $session->timing_plan !== null && $attendeeId !== null
                        ? RaceFinishCapture::query()->where(['run_key' => $runKey, 'attendee_id' => $attendeeId])->first()
                        : null;
                    $attendee = $attendeeId === null || $official !== null
                        ? null
                        : $this->availableAttendee($session, $attendeeId);
                    $capture = RaceFinishCapture::query()->create([
                        'race_session_id' => $session->id,
                        'run_key' => $runKey,
                        'operation_id' => $operationId,
                        'elapsed_ms' => $elapsed,
                        'original_attendee_id' => $attendeeId,
                        'attendee_id' => $attendee?->id,
                        'device_id' => $deviceId,
                        'duplicate_of' => $official?->id,
                    ]);

                    if ($attendee !== null) {
                        $this->updateResult($attendee, $capture);
                    }
                }

                $results[] = $this->result($capture);
            }

            return $results;
        });
    }

    /** @return array{operation_id: string, elapsed_ms: int, attendee_id: int|null, official_elapsed_ms?: int} */
    public function assign(Event $event, string $runKey, string $operationId, int $attendeeId, ?string $deviceId = null): array
    {
        return DB::transaction(function () use ($event, $runKey, $operationId, $attendeeId, $deviceId): array {
            $session = $this->lockSession($event, $runKey, $deviceId);
            $capture = RaceFinishCapture::query()->where([
                'run_key' => $runKey,
                'operation_id' => strtolower($operationId),
            ])->first();

            if (! $capture || $capture->duplicate_of !== null) {
                throw new ApiException('Finish capture not found for this race.', 404);
            }

            if ($capture->attendee_id === $attendeeId) {
                return $this->result($capture);
            }

            if ($capture->attendee_id !== null) {
                throw new ApiException('This finish is already assigned to another runner.', 409);
            }

            if ($capture->reviewed_at !== null || $session->results_published_at !== null) {
                throw new ApiException('This finish has already been reviewed or the results are published.', 409);
            }
            $attendee = $this->availableAttendee($session, $attendeeId);
            $previousStatus = $attendee->race_status;
            $capture->update(['attendee_id' => $attendeeId]);
            $this->updateResult($attendee, $capture, $session->clock_adjustment_ms);
            if ($session->results_revision !== null) {
                $session->increment('results_revision');
                RaceResultEdit::query()->create([
                    'race_session_id' => $session->id,
                    'actor_id' => Auth::id(),
                    'operation_id' => (string) Str::uuid(),
                    'action' => 'assign',
                    'reason' => 'Assigned from Race Control.',
                    'payload' => ['capture_id' => $capture->operation_id, 'attendee_id' => $attendeeId],
                    'before' => ['capture_id' => $capture->operation_id, 'result' => ['race_status' => $previousStatus]],
                    'after' => ['result' => [
                        'id' => $attendeeId,
                        'name' => $attendee->resultName(),
                        'bib_number' => $attendee->bib_number,
                        'recorded_time_ms' => $capture->elapsed_ms + $session->clock_adjustment_ms,
                        'race_status' => 'finished',
                    ]],
                ]);
            }

            return $this->result($capture);
        });
    }

    private function lockSession(Event $event, string $runKey, ?string $deviceId): RaceSession
    {
        Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

        $session = RaceSession::query()->where([
            'event_id' => $event->id,
            'run_key' => $runKey,
        ])->first();

        if (! $session) {
            throw new ApiException('The race start has changed. Review outstanding finishes before syncing.', 409);
        }

        if ($session->timing_plan !== null && ! $session->hasTimingDevice($deviceId)) {
            throw new ApiException('This phone is not registered for the timing plan.', 409);
        }

        return $session;
    }

    private function availableAttendee(RaceSession $session, int $attendeeId): EventAttendee
    {
        $attendee = EventAttendee::query()->where([
            'event_id' => $session->event_id,
            'race_session_id' => $session->id,
        ])->whereKey($attendeeId)->first();

        if (! $attendee || ! in_array($attendee->race_status, ['in_progress', 'dnf'], true)) {
            throw new ApiException('This runner is unavailable for a new finish in this race.', 409);
        }

        if (RaceFinishCapture::query()->where([
            'run_key' => $session->run_key,
            'attendee_id' => $attendeeId,
        ])->exists()) {
            throw new ApiException('This runner already has a captured finish.', 409);
        }

        return $attendee;
    }

    private function updateResult(EventAttendee $attendee, RaceFinishCapture $capture, int $adjustmentMs = 0): void
    {
        $elapsedMs = $capture->elapsed_ms + $adjustmentMs;
        $attendee->update([
            'race_status' => 'finished',
            'recorded_time' => intdiv($elapsedMs, 1000),
            'recorded_time_ms' => $elapsedMs,
        ]);
    }

    /** @return array{operation_id: string, elapsed_ms: int, attendee_id: int|null, official_elapsed_ms?: int} */
    private function result(RaceFinishCapture $capture): array
    {
        $result = [
            'operation_id' => $capture->operation_id,
            'elapsed_ms' => $capture->elapsed_ms,
            'attendee_id' => $capture->attendee_id,
        ];
        if ($capture->duplicate_of !== null) {
            $official = RaceFinishCapture::query()->findOrFail($capture->duplicate_of);
            $result['attendee_id'] = $capture->original_attendee_id;
            $result['official_elapsed_ms'] = $official->elapsed_ms;
        }

        return $result;
    }
}
