<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    protected $table = 'order_items';

    protected $fillable = [
        'order_id',
        'shop_item_id',
        'variation_id',
        'name_snapshot',
        'sku_snapshot',
        'unit_price',
        'points_price',
        'quantity',
        'line_total',
        'download_urls',
    ];

    protected function casts(): array
    {
        return [
            'download_urls' => 'array',
            'unit_price' => 'string',
            'line_total' => 'string',
            'points_price' => 'integer',
            'quantity' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(ShopItem::class, 'shop_item_id')->withTrashed();
    }

    public function variation(): BelongsTo
    {
        return $this->belongsTo(ShopItemVariation::class, 'variation_id')->withTrashed();
    }
}
