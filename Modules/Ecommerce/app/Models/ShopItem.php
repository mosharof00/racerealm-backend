<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class ShopItem extends Model
{
    use SoftDeletes;

    protected $table = 'shop_items';

    protected $fillable = [
        'category_id',
        'name',
        'slug',
        'type',
        'short_description',
        'description',
        'featured_image',
        'images',
        'status',
        'is_featured',
        'regular_price',
        'sale_price',
        'sale_end_date',
        'points_price',
        'sku',
        'manage_stock',
        'stock_quantity',
        'stock_status',
        'weight',
        'length',
        'width',
        'height',
        'tax_status',
        'tax_rate',
        'shipping_fee',
        'downloadable',
        'virtual',
        'ratings_avg',
        'ratings_count',
        'published_at',
    ];

    protected $appends = [
        'featured_image_full_url',
        'images_full_urls',
        'is_on_sale',
        'final_price',
        'is_in_stock',
    ];

    protected function casts(): array
    {
        return [
            'images' => 'array',
            'is_featured' => 'boolean',
            'manage_stock' => 'boolean',
            'downloadable' => 'boolean',
            'virtual' => 'boolean',
            'regular_price' => 'string',
            'sale_price' => 'string',
            'weight' => 'string',
            'length' => 'string',
            'width' => 'string',
            'height' => 'string',
            'tax_rate' => 'string',
            'shipping_fee' => 'string',
            'ratings_avg' => 'string',
            'stock_quantity' => 'integer',
            'points_price' => 'integer',
            'ratings_count' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ShopCategory::class, 'category_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(ShopTag::class, 'shop_item_tag', 'shop_item_id', 'shop_tag_id');
    }

    public function seo(): HasOne
    {
        return $this->hasOne(ShopItemSeo::class, 'shop_item_id');
    }

    public function attributes(): HasMany
    {
        return $this->hasMany(ShopItemAttribute::class, 'shop_item_id')->orderBy('sort_order');
    }

    public function variations(): HasMany
    {
        return $this->hasMany(ShopItemVariation::class, 'shop_item_id');
    }

    public function downloads(): HasMany
    {
        return $this->hasMany(ShopItemDownload::class, 'shop_item_id');
    }

    public function getFeaturedImageFullUrlAttribute(): ?string
    {
        if (! $this->featured_image) {
            return null;
        }

        if (str_starts_with($this->featured_image, 'http://') || str_starts_with($this->featured_image, 'https://')) {
            return $this->featured_image;
        }

        return Storage::disk('public')->url($this->featured_image);
    }

    public function getImagesFullUrlsAttribute(): array
    {
        if (! is_array($this->images)) {
            return [];
        }

        return array_map(function ($path) {
            if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
                return $path;
            }

            return Storage::disk('public')->url($path);
        }, $this->images);
    }

    public function getIsOnSaleAttribute(): bool
    {
        return ! empty($this->sale_price) && (float) $this->sale_price > 0 && (float) $this->sale_price < (float) $this->regular_price;
    }

    public function getFinalPriceAttribute(): string
    {
        return $this->is_on_sale ? (string) $this->sale_price : (string) $this->regular_price;
    }

    public function getIsInStockAttribute(): bool
    {
        if (! $this->manage_stock) {
            return $this->stock_status === 'in_stock';
        }

        return $this->stock_quantity > 0;
    }
}
