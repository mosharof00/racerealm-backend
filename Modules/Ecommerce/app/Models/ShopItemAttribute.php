<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShopItemAttribute extends Model
{
    protected $table = 'shop_item_attributes';

    protected $fillable = [
        'shop_item_id',
        'name',
        'values',
        'is_visible',
        'used_for_variations',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'values' => 'array',
            'is_visible' => 'boolean',
            'used_for_variations' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(ShopItem::class, 'shop_item_id');
    }
}
