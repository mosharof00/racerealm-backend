<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Activity\StoreActivityRequest;
use App\Http\Requests\Api\V1\Activity\UpdateActivityRequest;
use App\Services\ActivityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityController extends Controller
{
    public function __construct(private readonly ActivityService $activityService) {}

    /**
     * Get activity history list and weekly summary.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'type' => 'nullable|string|max:20',
            'search' => 'nullable|string|max:100',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
            'tz_offset' => 'nullable|integer|between:-840,840',
        ]);
        $result = $this->activityService->list($request->user(), $filters);

        return $this->success($result, 'Activities retrieved successfully.');
    }

    /**
     * Get live tracking / daily stats for today or a specific date.
     */
    public function currentTracking(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'date' => 'nullable|date_format:Y-m-d',
            'tz_offset' => 'nullable|integer|between:-840,840',
        ]);
        $result = $this->activityService->currentTracking(
            $request->user(), $filters['date'] ?? null, (int) ($filters['tz_offset'] ?? 0)
        );

        return $this->success($result, 'Current tracking stats retrieved successfully.');
    }

    /**
     * Store a completed activity session.
     */
    public function store(StoreActivityRequest $request): JsonResponse
    {
        $activity = $this->activityService->store($request->user(), $request->validated());

        return $this->success(
            $this->activityService->formatActivityItem($activity, true),
            'Activity logged successfully.',
            $activity->wasRecentlyCreated ? 201 : 200
        );
    }

    /**
     * Get single activity log details.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $result = $this->activityService->show($request->user(), $id);

        return $this->success($result, 'Activity details retrieved successfully.');
    }

    /**
     * Update an activity log.
     */
    public function update(UpdateActivityRequest $request, int $id): JsonResponse
    {
        $activity = $this->activityService->update($request->user(), $id, $request->validated());

        return $this->success(
            $this->activityService->formatActivityItem($activity, true),
            'Activity updated successfully.'
        );
    }

    /**
     * Delete an activity log.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->activityService->delete($request->user(), $id);

        return $this->success([], 'Activity deleted successfully.');
    }
}
