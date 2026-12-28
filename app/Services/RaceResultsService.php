<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Jobs\GenerateRaceCertificates;
use App\Jobs\NotifyRaceResultsPublished;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\RaceFinishCapture;
use App\Models\RaceResultEdit;
use App\Models\RaceSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

class RaceResultsService
{
    /** @return array<string, mixed> */
    public function review(Event $event): array
    {
        return DB::transaction(function () use ($event): array {
            Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $session = $this->session($event);
            $captures = $this->pendingCaptures($session)->orderBy('elapsed_ms')->orderBy('id')->get();
            $official = RaceFinishCapture::query()->whereIn('id', $captures->pluck('duplicate_of')->filter())
                ->where('run_key', $session->run_key)->pluck('elapsed_ms', 'id');

            $standings = $session->published_results ?? $this->standings($session);
            $assigned = RaceFinishCapture::query()->where('run_key', $session->run_key)
                ->whereNotNull('attendee_id')->pluck('attendee_id')->flip();
            foreach ($standings as &$standing) {
                $standing['can_assign'] = $standing['race_status'] !== 'finished' && ! $assigned->has($standing['id']);
            }
            unset($standing);

            return [
                'run_key' => $session->run_key,
                'revision' => $session->results_revision,
                'published_at' => $session->results_published_at?->toISOString(),
                'clock_adjustment_ms' => $session->clock_adjustment_ms,
                'categories' => array_column($event->race_categories ?? [], 'name'),
                'exclude_top_overall' => (int) $event->category_exclude_top,
                'standings' => $standings,
                'captures' => $captures->map(fn (RaceFinishCapture $capture): array => [
                    'operation_id' => $capture->operation_id,
                    'elapsed_ms' => $capture->elapsed_ms + $session->clock_adjustment_ms,
                    'duplicate' => $capture->duplicate_of !== null,
                    'original_attendee_id' => $capture->original_attendee_id,
                    'original_elapsed_ms' => isset($official[$capture->duplicate_of])
                        ? $official[$capture->duplicate_of] + $session->clock_adjustment_ms
                        : null,
                ])->all(),
                'history' => RaceResultEdit::query()->where('race_session_id', $session->id)->latest('id')
                    ->with('actor:id,first_name,last_name,username')
                    ->limit(100)->get(['action', 'reason', 'actor_id', 'before', 'after', 'created_at'])
                    ->map(fn (RaceResultEdit $edit): array => [
                        'action' => $edit->action,
                        'reason' => $edit->reason,
                        'actor' => $edit->actor?->name ?? $edit->actor?->username,
                        'before' => $edit->before,
                        'after' => $edit->after,
                        'created_at' => $edit->created_at?->toISOString(),
                    ])->all(),
            ];
        });
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function apply(Event $event, int $actorId, array $data): array
    {
        return DB::transaction(function () use ($event, $actorId, $data): array {
            Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $session = $this->session($event);
            if ($session->run_key !== $data['run_key']) {
                throw new ApiException('The race has changed. Reload results before reviewing.', 409);
            }
            $payload = array_intersect_key($data, array_flip([
                'action', 'reason', 'attendee_id', 'capture_id', 'race_status', 'elapsed_ms', 'adjustment_ms',
            ]));
            $previousEdit = RaceResultEdit::query()->where('race_session_id', $session->id)
                ->where('operation_id', $data['operation_id'])->first();
            if ($previousEdit) {
                if ($previousEdit->payload != $payload || (int) $previousEdit->actor_id !== $actorId) {
                    throw new ApiException('This review operation has already been used for a different change.', 409);
                }

                return $this->receipt($session);
            }
            if ($session->results_published_at !== null || $session->results_revision !== $data['revision']) {
                throw new ApiException('The results changed or were published. Reload results.', 409);
            }

            [$before, $after] = match ($data['action']) {
                'publish' => $this->publish($session),
                'correct' => $this->correct($session, $data),
                'adjust_clock' => $this->adjustClock($session, $data['adjustment_ms']),
                default => $this->reviewCapture($session, $data),
            };
            $session->increment('results_revision');
            RaceResultEdit::query()->create([
                'race_session_id' => $session->id,
                'actor_id' => $actorId,
                'operation_id' => $data['operation_id'],
                'action' => $data['action'],
                'reason' => $data['reason'] ?? null,
                'payload' => $payload,
                'before' => $before,
                'after' => $after,
            ]);

            if ($data['action'] === 'publish') {
                GenerateRaceCertificates::dispatch($session->id)->afterCommit();
                NotifyRaceResultsPublished::dispatch($session->id)->afterCommit();
            }

            return $this->receipt($session);
        });
    }

    /** @return array<string, mixed> */
    private function receipt(RaceSession $session): array
    {
        return [
            'revision' => $session->results_revision,
            'published_at' => $session->results_published_at?->toISOString(),
        ];
    }

    private function session(Event $event): RaceSession
    {
        $session = $event->raceSession()->first();
        if (! $session || $session->results_revision === null || $session->status !== 'completed') {
            throw new ApiException('Results review is available after timing ends for a race using draft results.', 409);
        }

        return $session;
    }

    private function pendingCaptures(RaceSession $session): Builder
    {
        return RaceFinishCapture::query()->where('run_key', $session->run_key)
            ->whereNull('attendee_id')->whereNull('reviewed_at');
    }

    private function athlete(RaceSession $session, int $id): EventAttendee
    {
        $attendee = $session->attendees()->with('user')->whereKey($id)->first();
        if (! $attendee) {
            throw new ApiException('This runner is outside the timed roster.', 422);
        }

        return $attendee;
    }

    /** @param array<string, mixed> $data */
    private function correct(RaceSession $session, array $data): array
    {
        $attendee = $this->athlete($session, $data['attendee_id']);
        $before = $this->row($attendee);
        $this->saveResult($attendee, $data['race_status'], $data['elapsed_ms'] ?? null);

        return [$before, $this->row($attendee)];
    }

    /**
     * The clock was started late or early: move every finish time by the same amount.
     * The phones' original captures stay as they were recorded.
     *
     * @return array{array<string, int>, array<string, int>}
     */
    private function adjustClock(RaceSession $session, int $adjustmentMs): array
    {
        $total = $session->clock_adjustment_ms + $adjustmentMs;
        $finished = $session->attendees()->where('race_status', 'finished')->whereNotNull('recorded_time_ms');
        $fastest = (clone $finished)->min('recorded_time_ms');
        $fastestPending = $this->pendingCaptures($session)->min('elapsed_ms');
        if (($fastest !== null && $fastest + $adjustmentMs <= 0) || ($fastestPending !== null && $fastestPending + $total <= 0)) {
            throw new ApiException('That would put a finish before the start of the race.', 422);
        }

        (clone $finished)->update([
            'recorded_time_ms' => DB::raw("recorded_time_ms + ({$adjustmentMs})"),
            'recorded_time' => DB::raw("(recorded_time_ms + ({$adjustmentMs})) / 1000"),
        ]);
        $before = ['clock_adjustment_ms' => $session->clock_adjustment_ms];
        $session->update(['clock_adjustment_ms' => $total]);

        return [$before, ['clock_adjustment_ms' => $total]];
    }

    /** @param array<string, mixed> $data */
    private function reviewCapture(RaceSession $session, array $data): array
    {
        $capture = $this->pendingCaptures($session)->where('operation_id', $data['capture_id'])->first();
        if (! $capture) {
            throw new ApiException('This finish was already resolved or belongs to another race.', 409);
        }
        $attendee = match ($data['action']) {
            'assign' => $this->athlete($session, $data['attendee_id']),
            'use_capture' => $capture->duplicate_of === null ? null : $this->athlete($session, $capture->original_attendee_id),
            default => null,
        };
        if ($data['action'] === 'assign' && ($capture->duplicate_of !== null || $attendee->race_status === 'finished'
            || RaceFinishCapture::query()->where(['run_key' => $session->run_key, 'attendee_id' => $attendee->id])->exists())) {
            throw new ApiException('Assign a No Bib finish to a runner without an existing capture or finish.', 422);
        }
        if ($data['action'] === 'use_capture' && $attendee === null) {
            throw new ApiException('Choose a duplicate finish to replace the saved result.', 422);
        }

        $before = [
            'capture_id' => $capture->operation_id,
            'capture_elapsed_ms' => $capture->elapsed_ms + $session->clock_adjustment_ms,
            'result' => $attendee ? $this->row($attendee) : null,
        ];
        if ($attendee) {
            $this->saveResult($attendee, 'finished', $capture->elapsed_ms + $session->clock_adjustment_ms);
        }
        if ($data['action'] === 'assign') {
            $capture->attendee_id = $attendee->id;
        }
        $capture->reviewed_at = now();
        $capture->save();

        return [$before, ['result' => $attendee ? $this->row($attendee) : null]];
    }

    private function saveResult(EventAttendee $attendee, string $status, ?int $elapsedMs): void
    {
        $attendee->update([
            'race_status' => $status,
            'recorded_time_ms' => $elapsedMs,
            'recorded_time' => $elapsedMs === null ? null : intdiv($elapsedMs, 1000),
        ]);
    }

    private function publish(RaceSession $session): array
    {
        if ($this->pendingCaptures($session)->exists()) {
            throw new ApiException('Resolve each No Bib and duplicate finish before publishing.', 409);
        }
        $rows = $this->standings($session);
        if ($rows === []) {
            throw new ApiException('The timed roster is empty.', 422);
        }
        $session->update(['published_results' => $rows, 'results_published_at' => now()]);

        return [['published' => false], ['published' => true, 'runner_count' => count($rows)]];
    }

    /** @return list<array<string, mixed>> */
    private function standings(RaceSession $session): array
    {
        $event = $session->event()->firstOrFail();
        $rows = $session->attendees()->with('user')->get()
            ->map(fn (EventAttendee $attendee): array => [...$this->row($attendee), 'category' => RaceCategoryService::categoryFor($attendee, $event)])
            ->all();
        // Compare tuples directly so the order is identical in preview and publication.
        usort($rows, fn (array $a, array $b): int => [
            $a['race_status'] !== 'finished', $a['recorded_time_ms'] ?? PHP_INT_MAX, $a['id'],
        ] <=> [
            $b['race_status'] !== 'finished', $b['recorded_time_ms'] ?? PHP_INT_MAX, $b['id'],
        ]);

        return RaceCategoryService::withPlaces($rows, (int) $event->category_exclude_top);
    }

    /** @return array<string, mixed> */
    private function row(EventAttendee $attendee): array
    {
        $time = $attendee->race_status === 'finished' ? $attendee->resultElapsedMs() : null;
        $data = $attendee->attendee_data ?? [];

        return [
            'id' => $attendee->id,
            'bib_number' => $attendee->bib_number,
            'name' => $attendee->resultName(),
            'username' => $attendee->user?->username,
            'avatar_url' => $attendee->user?->avatar,
            'gender' => RaceCategoryService::genderFor($attendee),
            'category_chosen' => $attendee->race_category !== null,
            'age_group' => self::ageGroup($data['date_of_birth'] ?? $attendee->user?->date_of_birth),
            'race_status' => $attendee->race_status,
            'recorded_time_ms' => $time,
            'recorded_time_seconds' => $time === null ? null : intdiv($time, 1000),
        ];
    }

    public static function ageGroup(mixed $dateOfBirth): ?string
    {
        if (! $dateOfBirth) {
            return null;
        }
        try {
            $age = (int) Date::parse($dateOfBirth)->diffInYears(now());
        } catch (\InvalidArgumentException) {
            return null;
        }

        return match (true) {
            $age < 18 => 'under_18',
            $age <= 29 => '18-29',
            $age <= 39 => '30-39',
            $age <= 49 => '40-49',
            default => '50+',
        };
    }
}
