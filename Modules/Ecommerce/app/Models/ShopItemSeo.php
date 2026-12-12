<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShopItemSeo extends Model
{
    protected $table = 'shop_item_seo';

    protected $fillable = [
        'shop_item_id',
        'focus_keyword',
        'seo_title',
        'meta_description',
        'og_title',
        'og_description',
        'og_image',
        'canonical_url',
        'noindex',
    ];

    protected function casts(): array
    {
        return [
            'noindex' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(ShopItem::class, 'shop_item_id');
    }
}
