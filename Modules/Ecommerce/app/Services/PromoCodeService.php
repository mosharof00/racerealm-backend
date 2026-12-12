<?php

namespace Modules\Ecommerce\Services;

use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Ecommerce\Models\ShopPromoCode;

class PromoCodeService
{
    /**
     * Paginate promo codes for admin dashboard.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(int $perPage = 15, array $filters = []): LengthAwarePaginator
    {
        return ShopPromoCode::query()
            ->when(! empty($filters['status']), function ($q) use ($filters) {
                $status = strtolower($filters['status']);
                if ($status === 'expired') {
                    $q->where(function ($sub) {
                        $sub->where(function ($s) {
                            $s->whereNotNull('expires_at')
                                ->where('expires_at', '<', now());
                        })->orWhere(function ($s) {
                            $s->whereNotNull('max_uses')
                                ->whereColumn('used_count', '>=', 'max_uses');
                        });
                    });
                } elseif ($status === 'active') {
                    $q->where('status', 'active')
                        ->where(function ($sub) {
                            $sub->whereNull('expires_at')
                                ->orWhere('expires_at', '>=', now());
                        })
                        ->where(function ($sub) {
                            $sub->whereNull('max_uses')
                                ->orWhereColumn('used_count', '<', 'max_uses');
                        });
                } else {
                    $q->where('status', $filters['status']);
                }
            })
            ->orderBy('created_at', 'desc')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Create a promo code.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): ShopPromoCode
    {
        $data['code'] = strtoupper(trim((string) $data['code']));
        $data['discount_value'] = (string) $data['discount_value'];
        $data['min_purchase'] = ! empty($data['min_purchase']) ? (string) $data['min_purchase'] : '0.00';

        return ShopPromoCode::create($data);
    }

    /**
     * Update promo code.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(ShopPromoCode $promoCode, array $data): ShopPromoCode
    {
        if (! empty($data['code'])) {
            $data['code'] = strtoupper(trim((string) $data['code']));
        }
        if (array_key_exists('discount_value', $data)) {
            $data['discount_value'] = (string) $data['discount_value'];
        }
        if (array_key_exists('min_purchase', $data)) {
            $data['min_purchase'] = (string) $data['min_purchase'];
        }

        $promoCode->update($data);

        return $promoCode->fresh();
    }

    /**
     * Delete promo code.
     */
    public function delete(ShopPromoCode $promoCode): void
    {
        $promoCode->delete();
    }

    /**
     * Validate promo code against cart subtotal.
     *
     * @return array{valid: bool, discount_amount: string, promo: ShopPromoCode}
     */
    public function validatePromoCode(string $code, float $cartSubtotal): array
    {
        if (! ecommerce_feature('promo_codes', true)) {
            throw new Exception('Promo codes are currently disabled.');
        }

        $promo = ShopPromoCode::where('code', strtoupper(trim($code)))
            ->where('status', 'active')
            ->first();

        if (! $promo) {
            throw new Exception('Invalid or expired promo code.');
        }

        if ($promo->starts_at && now()->lt($promo->starts_at)) {
            throw new Exception('This promo code is not active yet.');
        }

        if ($promo->expires_at && now()->gt($promo->expires_at)) {
            throw new Exception('This promo code has expired.');
        }

        if ($promo->max_uses && $promo->used_count >= $promo->max_uses) {
            throw new Exception('This promo code has reached its usage limit.');
        }

        if ((float) $promo->min_purchase > 0 && $cartSubtotal < (float) $promo->min_purchase) {
            throw new Exception("Minimum cart subtotal of ${$promo->min_purchase} required to use this promo code.");
        }

        $discount = 0.00;
        if ($promo->discount_type === 'percentage') {
            $discount = ($cartSubtotal * (float) $promo->discount_value) / 100;
        } else {
            $discount = min((float) $promo->discount_value, $cartSubtotal);
        }

        return [
            'valid' => true,
            'discount_amount' => (string) round($discount, 2),
            'promo' => $promo,
        ];
    }
}
