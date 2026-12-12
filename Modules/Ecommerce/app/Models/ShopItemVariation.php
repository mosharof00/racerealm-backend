<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class ShopItemVariation extends Model
{
    use SoftDeletes;

    protected $table = 'shop_item_variations';

    protected $fillable = [
        'shop_item_id',
        'sku',
        'regular_price',
        'sale_price',
        'sale_end_date',
        'points_price',
        'image_url',
        'weight',
        'length',
        'width',
        'height',
        'manage_stock',
        'stock_quantity',
        'stock_status',
        'attribute_values',
    ];

    protected $appends = [
        'image_full_url',
        'is_on_sale',
        'final_price',
    ];

    protected function casts(): array
    {
        return [
            'attribute_values' => 'array',
            'manage_stock' => 'boolean',
            'regular_price' => 'string',
            'sale_price' => 'string',
            'weight' => 'string',
            'length' => 'string',
            'width' => 'string',
            'height' => 'string',
            'stock_quantity' => 'integer',
            'points_price' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(ShopItem::class, 'shop_item_id');
    }

    public function getImageFullUrlAttribute(): ?string
    {
        if (! $this->image_url) {
            return null;
        }

        if (str_starts_with($this->image_url, 'http://') || str_starts_with($this->image_url, 'https://')) {
            return $this->image_url;
        }

        return Storage::disk('public')->url($this->image_url);
    }

    public function getIsOnSaleAttribute(): bool
    {
        return ! empty($this->sale_price) && (float) $this->sale_price > 0 && (float) $this->sale_price < (float) $this->regular_price;
    }

    public function getFinalPriceAttribute(): string
    {
        return $this->is_on_sale ? (string) $this->sale_price : (string) $this->regular_price;
    }
}
