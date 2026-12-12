<?php

namespace Modules\Ecommerce\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Models\ShopPromoCode;
use Modules\Ecommerce\Services\PromoCodeService;

class PromoCodeController extends Controller
{
    public function __construct(private readonly PromoCodeService $promoCodeService) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['search', 'status']);
        $promoCodes = $this->promoCodeService->paginate(15, $filters);

        return Inertia::render('promo-codes/index', [
            'promoCodes' => $promoCodes,
            'filters' => $filters,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:shop_promo_codes,code'],
            'discount_type' => ['required', 'string', 'in:percentage,fixed'],
            'discount_value' => ['required', 'numeric', 'min:0'],
            'min_purchase' => ['nullable', 'numeric', 'min:0'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'status' => ['required', 'string', 'in:active,inactive'],
        ]);

        $this->promoCodeService->create($request->all());

        return back()->with('success', 'Promo code created successfully.');
    }

    public function update(Request $request, ShopPromoCode $promoCode): RedirectResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:shop_promo_codes,code,'.$promoCode->id],
            'discount_type' => ['required', 'string', 'in:percentage,fixed'],
            'discount_value' => ['required', 'numeric', 'min:0'],
            'min_purchase' => ['nullable', 'numeric', 'min:0'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'status' => ['required', 'string', 'in:active,inactive'],
        ]);

        $this->promoCodeService->update($promoCode, $request->all());

        return back()->with('success', 'Promo code updated successfully.');
    }

    public function destroy(ShopPromoCode $promoCode): RedirectResponse
    {
        $this->promoCodeService->delete($promoCode);

        return back()->with('success', 'Promo code deleted successfully.');
    }
}
