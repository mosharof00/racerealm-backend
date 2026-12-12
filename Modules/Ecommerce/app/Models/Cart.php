<?php

namespace Modules\Ecommerce\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Ecommerce\Support\PricingCalculator;

class Cart extends Model
{
    protected $table = 'carts';

    protected $fillable = [
        'user_id',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class, 'cart_id');
    }

    public function getSubTotalAmountAttribute(): string
    {
        return PricingCalculator::calculateSubtotal($this->items);
    }

    public function getDiscountAmountAttribute(): string
    {
        return PricingCalculator::calculateDiscount($this->items);
    }

    public function getTotalTaxAmountAttribute(): string
    {
        return PricingCalculator::calculateTax($this->items);
    }

    public function getTotalPointDiscountAmountAttribute(): string
    {
        return PricingCalculator::calculatePointDiscount($this->items, $this->user);
    }

    public function getTotalShippingFeeAmountAttribute(): string
    {
        return PricingCalculator::calculateShipping($this->items);
    }

    public function getGrandTotalAmountAttribute(): string
    {
        return PricingCalculator::calculateGrandTotal(
            $this->sub_total_amount,
            $this->discount_amount,
            $this->total_tax_amount,
            $this->total_shipping_fee_amount,
            $this->total_point_discount_amount
        );
    }
}

