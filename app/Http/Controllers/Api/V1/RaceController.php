<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\RaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
        ]);

        $data = $this->raceService->startRace(
            $slug,
            $validated['attendee_ids'] ?? [],
            isset($validated['run_key']) ? strtolower($validated['run_key']) : null,
        );

        return $this->success($data, 'Race started successfully.');
    }

    /**
     * Stop/End the race for the event.
     */
    public function stop(Request $request, string $slug): JsonResponse
    {
        $validated = $request->validate(['run_key' => 'nullable|uuid']);
        $data = $this->raceService->stopRace(
            $slug,
            isset($validated['run_key']) ? strtolower($validated['run_key']) : null,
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
            'race_status' => 'nullable|string|in:registered,in_progress,finished,dnf,dns',
            'recorded_time' => 'nullable|integer|min:0|max:2147483647',
        ]);

        $data = $this->raceService->recordParticipant($slug, $validated);

        return $this->success($data, 'Participant recorded successfully.');
    }

    public function syncCaptures(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate([
            'run_key' => 'required|uuid',
            'captures' => 'required|array|list|max:100',
            'captures.*' => 'required|array:operation_id,elapsed_ms,attendee_id',
            'captures.*.operation_id' => 'required|uuid|distinct:ignore_case',
            'captures.*.elapsed_ms' => 'required|integer|min:0|max:2147483647999',
            'captures.*.attendee_id' => 'nullable|integer|min:1',
        ]);

        $captures = $this->raceService->syncFinishCaptures($slug, strtolower($data['run_key']), $data['captures']);

        return $this->success(['captures' => $captures]);
    }

    public function assignCapture(Request $request, string $slug, string $operationId): JsonResponse
    {
        $data = $request->validate([
            'run_key' => 'required|uuid',
            'attendee_id' => 'required|integer|min:1',
        ]);

        $capture = $this->raceService->assignFinishCapture(
            $slug,
            strtolower($data['run_key']),
            $operationId,
            (int) $data['attendee_id'],
        );

        return $this->success($capture);
    }

    /**
     * List participants and race overview for the event.
     */
    public function participants(Request $request, string $slug): JsonResponse
    {
        $filters = $request->validate([
            'race_status' => 'nullable|string|in:all,registered,in_progress,finished,dnf,dns',
            'query' => 'nullable|string',
        ]);

        $data = $this->raceService->getRaceParticipants($slug, $filters);

        return $this->success($data, 'Race participants retrieved successfully.');
    }
}
