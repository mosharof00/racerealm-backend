<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Ecommerce\Models\RewardTier;
use Modules\Ecommerce\Services\RewardTierService;

class RewardTierApiController extends Controller
{
    public function __construct(private readonly RewardTierService $rewardTierService) {}

    /**
     * Get active reward tiers list & current participant tier.
     */
    public function index(): JsonResponse
    {
        $tiers = RewardTier::query()
            ->where('status', 'active')
            ->orderBy('min_points')
            ->get(['name', 'slug', 'min_points', 'color'])
            ->map(fn (RewardTier $tier) => [
                'name' => $tier->name,
                'slug' => $tier->slug,
                'min_points' => (int) $tier->min_points,
                'color' => $tier->color,
            ]);

        /** @var User|null $participant */
        $participant = Auth::guard('api')->user() ?? Auth::user() ?? request()->user('api') ?? request()->user();

        $myTier = null;
        $myPoints = 0;

        if ($participant) {
            $myPoints = (int) ($participant->points_balance ?? 0);
            $lifetimePoints = (int) ($participant->lifetime_points ?? $myPoints);
            $tierModel = $this->rewardTierService->forPoints($lifetimePoints);

            if ($tierModel) {
                $myTier = [
                    'name' => $tierModel->name,
                    'slug' => $tierModel->slug,
                    'min_points' => (int) $tierModel->min_points,
                    'color' => $tierModel->color,
                ];
            }
        }

        $returnData = [
            'tiers' => $tiers,
            'my_tier' => $myTier,
            'my_points' => $myPoints,
        ];

        return $this->success($returnData, 'Reward tiers retrieved successfully.');
    }
    public function fakeUpdatePoints(Request $request): JsonResponse
    {
        $request->validate([
            'points' => 'required|integer|min:0',
        ]);

        /** @var User|null $participant */
        $participant = Auth::guard('api')->user() ?? Auth::user() ?? request()->user('api') ?? request()->user();

        if ($participant) {
            $participant->points_balance = $request->points;
            $participant->lifetime_points = $request->points;
            $participant->save();

            return $this->success(null, 'Points updated successfully.');
        }

        return $this->error('User not authenticated.', 401);
    }
}
