<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Ecommerce\Support\PricingCalculator;

class CartItem extends Model
{
    protected $table = 'cart_items';

    protected $fillable = [
        'cart_id',
        'shop_item_id',
        'variation_id',
        'quantity',
        'price_snapshot',
        'points_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'points_snapshot' => 'integer',
            'price_snapshot' => 'string',
        ];
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class, 'cart_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(ShopItem::class, 'shop_item_id');
    }

    public function variation(): BelongsTo
    {
        return $this->belongsTo(ShopItemVariation::class, 'variation_id');
    }

    public function getTotalTaxAmountAttribute(): string
    {
        return PricingCalculator::calculateItemTax($this);
    }

    public function getShippingFeeAttribute(): string
    {
        return PricingCalculator::calculateItemShipping($this);
    }
}
