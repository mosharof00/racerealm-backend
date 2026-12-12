<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PromoCode\StorePromoCodeRequest;
use App\Http\Requests\Api\PromoCode\UpdatePromoCodeRequest;
use App\Services\PromoCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PromoCodeController extends Controller
{
    public function __construct(private readonly PromoCodeService $promoCodeService) {}

    public function list(Request $request): JsonResponse
    {
        $result = $this->promoCodeService->list($request->all());

        return $this->success($result, 'Promo codes retrieved successfully.');
    }

    public function store(StorePromoCodeRequest $request): JsonResponse
    {
        $promo = $this->promoCodeService->store($request->validated());

        return $this->success(
            $this->promoCodeService->formatPromoCode($promo->load('events')),
            'Promo code created successfully.',
            201
        );
    }

    public function show(string $slug): JsonResponse
    {
        $promo = $this->promoCodeService->show($slug);

        return $this->success(
            $this->promoCodeService->formatPromoCode($promo),
            'Promo code retrieved successfully.'
        );
    }

    public function update(UpdatePromoCodeRequest $request, string $slug): JsonResponse
    {
        $promo = $this->promoCodeService->update($slug, $request->validated());

        return $this->success(
            $this->promoCodeService->formatPromoCode($promo),
            'Promo code updated successfully.'
        );
    }

    public function delete(string $slug): JsonResponse
    {
        $this->promoCodeService->delete($slug);

        return $this->success([], 'Promo code deleted successfully.');
    }

    public function validate(Request $request): JsonResponse
    {
        $request->validate([
            'code' => 'required|string|max:50',
            'event_slug' => 'nullable|string',
        ]);

        $result = $this->promoCodeService->validate(
            $request->input('code'),
            $request->input('event_slug')
        );

        return $this->success($result, 'Promo code is valid.');
    }

    public function apply(Request $request): JsonResponse
    {
        $request->validate([
            'code' => 'required|string|max:50',
            'event_slug' => 'nullable|string',
        ]);

        $result = $this->promoCodeService->apply(
            $request->input('code'),
            $request->input('event_slug')
        );

        return $this->success($result, 'Promo code applied successfully.');
    }
}
