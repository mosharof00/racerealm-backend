<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Services\PromoCodeService;

class ShopPromoCodeApiController extends Controller
{
    public function __construct(private readonly PromoCodeService $promoCodeService) {}

    /**
     * Validate a promo code against cart subtotal.
     */
    public function validatePromo(Request $request): JsonResponse
    {
        $request->validate([
            'code' => ['required', 'string'],
            'cart_subtotal' => ['required', 'numeric', 'min:0'],
        ]);

        try {
            $result = $this->promoCodeService->validatePromoCode(
                $request->input('code'),
                (float) $request->input('cart_subtotal')
            );

            return $this->success($result, 'Promo code applied successfully.');
        } catch (Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }
}
