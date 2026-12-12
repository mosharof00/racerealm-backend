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
        $result = $this->activityService->list($request->user(), $request->all());

        return $this->success($result, 'Activities retrieved successfully.');
    }

    /**
     * Get live tracking / daily stats for today or a specific date.
     */
    public function currentTracking(Request $request): JsonResponse
    {
        $result = $this->activityService->currentTracking($request->user(), $request->query('date'));

        return $this->success($result, 'Current tracking stats retrieved successfully.');
    }

    /**
     * Store a completed activity session.
     */
    public function store(StoreActivityRequest $request): JsonResponse
    {
        $activity = $this->activityService->store($request->user(), $request->validated());

        return $this->success(
            $this->activityService->formatActivityItem($activity, null, true),
            'Activity logged successfully.',
            201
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
            $this->activityService->formatActivityItem($activity, null, true),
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
