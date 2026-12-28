<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\RaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RaceController extends Controller
{
    public function __construct(private readonly RaceService $raceService) {}

    /**
     * Start a race for the event with selected (or all) participants.
     */
    public function start(Request $request, string $slug): JsonResponse
    {
        $validated = $request->validate([
            'attendee_ids' => 'nullable|array',
            'attendee_ids.*' => 'integer|exists:event_attendees,id',
            'run_key' => 'nullable|uuid',
            'clock_adjustment_ms' => 'nullable|integer|min:0|max:'.RaceService::MAX_CLOCK_ADJUSTMENT_MS,
        ]);

        $data = $this->raceService->startRace(
            $slug,
            $validated['attendee_ids'] ?? [],
            isset($validated['run_key']) ? strtolower($validated['run_key']) : null,
            (int) ($validated['clock_adjustment_ms'] ?? 0),
        );

        return $this->success($data, 'Race started successfully.');
    }

    public function prepareTiming(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate([
            'device_id' => 'required|uuid',
            'device_count' => 'required_with:attendee_ids|integer|min:1|max:8',
            'attendee_ids' => 'required_with:device_count|array|list|min:1|max:2000',
            'attendee_ids.*' => 'required|integer|min:1|distinct',
        ]);

        return $this->success($this->raceService->prepareTiming(
            $slug,
            strtolower($data['device_id']),
            isset($data['device_count']) ? (int) $data['device_count'] : null,
            $data['attendee_ids'] ?? [],
        ));
    }

    public function startPrepared(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate([
            'run_key' => 'required|uuid',
            'device_id' => 'required|uuid',
            'started_at_ms' => 'required|integer|min:1',
        ]);

        return $this->success($this->raceService->startPrepared(
            $slug,
            strtolower($data['run_key']),
            strtolower($data['device_id']),
            (int) $data['started_at_ms'],
        ));
    }

    public function markTimingReady(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate([
            'run_key' => 'required|uuid',
            'device_id' => 'required|uuid',
        ]);

        return $this->success($this->raceService->markTimingReady(
            $slug,
            strtolower($data['run_key']),
            strtolower($data['device_id']),
        ));
    }

    /**
     * Stop/End the race for the event.
     */
    public function stop(Request $request, string $slug): JsonResponse
    {
        $validated = $request->validate(['run_key' => 'nullable|uuid', 'device_id' => 'nullable|uuid']);
        $data = $this->raceService->stopRace(
            $slug,
            isset($validated['run_key']) ? strtolower($validated['run_key']) : null,
            isset($validated['device_id']) ? strtolower($validated['device_id']) : null,
        );

        return $this->success($data, 'Race stopped successfully.');
    }

    /**
     * Record or update a participant's race result.
     */
    public function record(Request $request, string $slug): JsonResponse
    {
        $validated = $request->validate([
            'attendee_id' => 'nullable|integer|exists:event_attendees,id',
            'bib_number' => 'nullable|string',
            'racer_name' => 'nullable|string|max:255',
            'race_status' => 'nullable|string|in:registered,in_progress,finished,dnf,dns,dsq',
            'recorded_time' => 'nullable|integer|min:0|max:2147483647',
        ]);

        $data = $this->raceService->recordParticipant($slug, $validated);

        return $this->success($data, 'Participant recorded successfully.');
    }

    public function syncCaptures(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate([
            'run_key' => 'required|uuid',
            'device_id' => 'nullable|uuid',
            'captures' => 'required|array|list|max:100',
            'captures.*' => 'required|array:operation_id,elapsed_ms,attendee_id',
            'captures.*.operation_id' => 'required|uuid|distinct:ignore_case',
            'captures.*.elapsed_ms' => 'required|integer|min:0|max:2147483647999',
            'captures.*.attendee_id' => 'nullable|integer|min:1',
        ]);

        $captures = $this->raceService->syncFinishCaptures(
            $slug,
            strtolower($data['run_key']),
            $data['captures'],
            isset($data['device_id']) ? strtolower($data['device_id']) : null,
        );

        return $this->success(['captures' => $captures]);
    }

    public function assignCapture(Request $request, string $slug, string $operationId): JsonResponse
    {
        $data = $request->validate([
            'run_key' => 'required|uuid',
            'attendee_id' => 'required|integer|min:1',
            'device_id' => 'nullable|uuid',
        ]);

        $capture = $this->raceService->assignFinishCapture(
            $slug,
            strtolower($data['run_key']),
            $operationId,
            (int) $data['attendee_id'],
            isset($data['device_id']) ? strtolower($data['device_id']) : null,
        );

        return $this->success($capture);
    }

    public function results(string $slug): JsonResponse
    {
        return $this->success($this->raceService->reviewResults($slug));
    }

    public function applyResultsAction(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate([
            'run_key' => 'required|uuid',
            'operation_id' => 'required|uuid',
            'revision' => 'required|integer|min:0',
            'action' => 'required|in:assign,dismiss,use_capture,correct,adjust_clock,publish',
            'reason' => 'exclude_if:action,publish|required|string|max:300',
            'capture_id' => 'exclude_unless:action,assign,dismiss,use_capture|required|uuid',
            'attendee_id' => 'exclude_unless:action,assign,correct|required|integer|min:1',
            'race_status' => 'exclude_unless:action,correct|required|in:finished,dnf,dns,dsq',
            'elapsed_ms' => [
                Rule::excludeIf($request->input('action') !== 'correct' || $request->input('race_status') !== 'finished'),
                'required', 'integer', 'min:0', 'max:2147483647999',
            ],
            'adjustment_ms' => 'exclude_unless:action,adjust_clock|required|integer|not_in:0|between:-'.RaceService::MAX_CLOCK_ADJUSTMENT_MS.','.RaceService::MAX_CLOCK_ADJUSTMENT_MS,
        ]);

        foreach (['run_key', 'operation_id', 'capture_id'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = strtolower($data[$field]);
            }
        }
        foreach (['revision', 'attendee_id', 'elapsed_ms', 'adjustment_ms'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = (int) $data[$field];
            }
        }

        return $this->success($this->raceService->applyResultsAction($slug, $data));
    }

    public function settings(string $slug): JsonResponse
    {
        return $this->success($this->raceService->raceSettings($slug));
    }

    public function saveSettings(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate([
            'categories' => 'present|array|list|max:30',
            'categories.*' => 'required|array:name,min_age,max_age',
            'categories.*.name' => 'required|string|max:60',
            'categories.*.min_age' => 'nullable|integer|min:0|max:120',
            'categories.*.max_age' => 'nullable|integer|min:0|max:120',
            'exclude_top_overall' => 'required|integer|min:0|max:10',
        ]);

        return $this->success(
            $this->raceService->saveRaceSettings($slug, $data['categories'], (int) $data['exclude_top_overall']),
            'Race categories saved.',
        );
    }

    public function saveRunner(Request $request, string $slug, int $attendeeId): JsonResponse
    {
        $data = $request->validate([
            'race_category' => 'nullable|string|max:60',
            'gender' => 'sometimes|required|in:male,female,other',
        ]);

        return $this->success($this->raceService->saveRunnerDetails($slug, $attendeeId, $data), 'Runner updated.');
    }

    /**
     * List participants and race overview for the event.
     */
    public function participants(Request $request, string $slug): JsonResponse
    {
        $filters = $request->validate([
            'race_status' => 'nullable|string|in:all,registered,in_progress,finished,dnf,dns,dsq',
            'query' => 'nullable|string',
        ]);

        $data = $this->raceService->getRaceParticipants($slug, $filters);

        return $this->success($data, 'Race participants retrieved successfully.');
    }
}
