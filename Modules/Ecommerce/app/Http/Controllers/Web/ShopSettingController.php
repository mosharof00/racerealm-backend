<?php

namespace Modules\Ecommerce\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Http\Requests\StoreRewardTierRequest;
use Modules\Ecommerce\Http\Requests\UpdateDeliveryConfigRequest;
use Modules\Ecommerce\Http\Requests\UpdatePointsConfigRequest;
use Modules\Ecommerce\Http\Requests\UpdateRewardTierRequest;
use Modules\Ecommerce\Models\RewardTier;
use Modules\Ecommerce\Services\RewardTierService;
use Modules\Settings\Services\EnvironmentSettingsService;

class ShopSettingController extends Controller
{
    public function __construct(
        private readonly EnvironmentSettingsService $environmentSettingsService,
        private readonly RewardTierService $rewardTierService
    ) {}

    public function index(): Response
    {
        $tiers = RewardTier::query()
            ->orderBy('min_points')
            ->get()
            ->map(fn (RewardTier $tier) => [
                'id' => $tier->id,
                'name' => $tier->name,
                'slug' => $tier->slug,
                'min_points' => (int) $tier->min_points,
                'color' => $tier->color,
                'status' => $tier->status,
                'is_active' => $tier->status === 'active',
            ])
            ->all();

        return Inertia::render('settings/index', [
            'pointsConfig' => [
                'points_per_dollar' => (float) config('ecommerce.points_per_dollar', 10),
                'points_redemption_enabled' => (bool) config('ecommerce.points_redemption_enabled', true),
                'min_points_redeem' => (int) config('ecommerce.min_points_redeem', 100),
            ],
            'deliveryConfig' => [
                'delivery_charge' => (float) config('ecommerce.delivery_charge', 0.00),
                'free_delivery_threshold' => (float) config('ecommerce.free_delivery_threshold', 0.00),
                'delivery_enabled' => (bool) config('ecommerce.delivery_enabled', true),
            ],
            'tiers' => $tiers,
        ]);
    }

    public function updatePointsConfig(UpdatePointsConfigRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $this->environmentSettingsService->update([
            'POINTS_PER_DOLLAR' => (float) $validated['points_per_dollar'],
            'POINTS_REDEMPTION_ENABLED' => (bool) $validated['points_redemption_enabled'],
            'MIN_POINTS_REDEEM' => (int) $validated['min_points_redeem'],
        ]);

        return back()->with('success', 'Points configuration updated successfully.');
    }

    public function updateDeliveryConfig(UpdateDeliveryConfigRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $this->environmentSettingsService->update([
            'DELIVERY_CHARGE' => (float) $validated['delivery_charge'],
            'FREE_DELIVERY_THRESHOLD' => (float) ($validated['free_delivery_threshold'] ?? 0.00),
            'DELIVERY_ENABLED' => (bool) $validated['delivery_enabled'],
        ]);

        return back()->with('success', 'Delivery configuration updated successfully.');
    }

    public function storeRewardTier(StoreRewardTierRequest $request): RedirectResponse
    {
        $this->rewardTierService->create($request->validated());

        return back()->with('success', 'Reward tier created successfully.');
    }

    public function updateRewardTier(UpdateRewardTierRequest $request, RewardTier $rewardTier): RedirectResponse
    {
        $this->rewardTierService->update($rewardTier, $request->validated());

        return back()->with('success', 'Reward tier updated successfully.');
    }

    public function destroyRewardTier(RewardTier $rewardTier): RedirectResponse
    {
        $this->rewardTierService->delete($rewardTier);

        return back()->with('success', 'Reward tier deleted successfully.');
    }
}
