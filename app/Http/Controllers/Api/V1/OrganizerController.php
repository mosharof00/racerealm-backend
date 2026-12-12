<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\BadgeService;
use App\Services\OrganizerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrganizerController extends Controller
{
    public function __construct(
        private readonly OrganizerService $organizerService,
        private readonly BadgeService $badgeService
    ) {}

    /**
     * Get organizer overview metrics / statistics.
     */
    public function metrics(Request $request): JsonResponse
    {
        $user = $request->user();
        $metrics = $this->organizerService->getDashboardMetrics($user);

        return $this->success($metrics, 'Organizer metrics retrieved successfully.');
    }

    /**
     * Get organizer badges list.
     */
    public function badges(Request $request): JsonResponse
    {
        $user = $request->user();
        $badges = $this->badgeService->getOrganizerBadges($user);

        return $this->success($badges, 'Badges retrieved successfully.');
    }
}
