<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\BadgeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BadgeController extends Controller
{
    public function __construct(private readonly BadgeService $badgeService) {}

    /**
     * Get list of badges with user progress, completion status, and next milestone.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $result = $this->badgeService->getUserBadges($user);

        return $this->success($result, 'Badges retrieved successfully.');
    }
}
