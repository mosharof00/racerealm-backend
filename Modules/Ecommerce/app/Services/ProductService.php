<?php

namespace Modules\Ecommerce\Services;

use App\Helpers\Helper;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Ecommerce\Models\ShopItem;
use Modules\Ecommerce\Models\ShopItemSeo;
use Modules\Ecommerce\Models\ShopItemVariation;

class ProductService
{
    /**
     * Get paginated products with filters.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(int $perPage = 15, array $filters = []): LengthAwarePaginator
    {
        return ShopItem::query()
            ->with(['category:id,name', 'tags:id,name', 'seo', 'variations:id,shop_item_id,sku'])
            ->when(! empty($filters['search']), function ($q) use ($filters) {
                $search = $filters['search'];
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%")
                        ->orWhere('short_description', 'like', "%{$search}%");
                });
            })
            ->when(! empty($filters['category_id']), function ($q) use ($filters) {
                $q->whereHas('category', fn ($c) => $c->where('shop_categories.id', $filters['category_id']));
            })
            ->when(! empty($filters['category_slug']), function ($q) use ($filters) {
                $q->whereHas('category', fn ($c) => $c->where('shop_categories.slug', $filters['category_slug']));
            })
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(! empty($filters['type']), fn ($q) => $q->where('type', $filters['type']))
            ->when(isset($filters['is_featured']), fn ($q) => $q->where('is_featured', (bool) $filters['is_featured']))
            ->when(! empty($filters['min_price']), fn ($q) => $q->where('regular_price', '>=', $filters['min_price']))
            ->when(! empty($filters['max_price']), fn ($q) => $q->where('regular_price', '<=', $filters['max_price']))
            ->when(! empty($filters['in_stock_only']), function ($q) {
                $q->where(function ($sub) {
                    $sub->where('manage_stock', false)->where('stock_status', 'in_stock')
                        ->orWhere(function ($s) {
                            $s->where('manage_stock', true)->where('stock_quantity', '>', 0);
                        });
                });
            })
            ->orderBy($filters['sort_by'] ?? 'created_at', $filters['sort_dir'] ?? 'desc')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Find published product by slug with full relations.
     */
    public function findBySlug(string $slug): ?ShopItem
    {
        return ShopItem::query()
            ->where('slug', $slug)
            ->with(['category:id,name,slug', 'tags:id,name,slug', 'seo', 'attributes', 'variations'])
            ->first();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $galleryFiles
     */
    public function create(array $data, ?UploadedFile $featuredImage = null, array $galleryFiles = []): ShopItem
    {
        return DB::transaction(function () use ($data, $featuredImage, $galleryFiles) {
            $featuredImagePath = null;
            if ($featuredImage && ecommerce_feature('featured_image')) {
                $featuredImagePath = Helper::uploadFile($featuredImage, 'ecommerce/products', 'product_img');
            }

            $galleryPaths = [];
            if (ecommerce_feature('gallery')) {
                foreach ($galleryFiles as $gFile) {
                    if ($gFile instanceof UploadedFile) {
                        $galleryPaths[] = Helper::uploadFile($gFile, 'ecommerce/products/gallery', 'product_gal');
                    }
                }
            }

            $slug = isset($data['slug']) && ! empty($data['slug'])
                ? Str::slug($data['slug'])
                : Helper::makeSlug($data['name'], 'shop_items');

            $regularPrice = (string) ($data['regular_price'] ?? 0);
            $pointsPerDollar = (int) ecommerce_config('points_per_dollar', 10);
            $pointsPrice = isset($data['points_price']) && $data['points_price'] !== ''
                ? (int) $data['points_price']
                : (int) round((float) $regularPrice * $pointsPerDollar);

            $manageStock = (bool) ($data['manage_stock'] ?? false);
            $stockQty = (int) ($data['stock_quantity'] ?? 0);
            $stockStatus = $manageStock
                ? ($stockQty > 0 ? 'in_stock' : 'out_of_stock')
                : ($data['stock_status'] ?? 'in_stock');

            $sku = ! empty($data['sku'])
                ? strtoupper(trim($data['sku']))
                : $this->generateUniqueSku($data['name']);

            $product = ShopItem::create([
                'category_id' => ! empty($data['category_id']) ? (int) $data['category_id'] : null,
                'name' => $data['name'],
                'slug' => $slug,
                'type' => $data['type'] ?? 'simple',
                'short_description' => $data['short_description'] ?? null,
                'description' => $data['description'] ?? null,
                'featured_image' => $featuredImagePath,
                'images' => $galleryPaths,
                'status' => $data['status'] ?? 'published',
                'is_featured' => (bool) ($data['is_featured'] ?? false),
                'regular_price' => $regularPrice,
                'sale_price' => ! empty($data['sale_price']) ? (string) $data['sale_price'] : null,
                'sale_end_date' => ! empty($data['sale_end_date']) ? $data['sale_end_date'] : null,
                'points_price' => $pointsPrice,
                'sku' => $sku,
                'manage_stock' => $manageStock,
                'stock_quantity' => $stockQty,
                'stock_status' => $stockStatus,
                'weight' => ! empty($data['weight']) ? (string) $data['weight'] : null,
                'length' => ! empty($data['length']) ? (string) $data['length'] : null,
                'width' => ! empty($data['width']) ? (string) $data['width'] : null,
                'height' => ! empty($data['height']) ? (string) $data['height'] : null,
                'tax_status' => $data['tax_status'] ?? 'none',
                'tax_rate' => isset($data['tax_rate']) && $data['tax_rate'] !== '' ? (string) $data['tax_rate'] : '0.00',
                'shipping_fee' => isset($data['shipping_fee']) && $data['shipping_fee'] !== '' ? (string) $data['shipping_fee'] : '0.00',
                'downloadable' => (bool) ($data['downloadable'] ?? false),
                'virtual' => (bool) ($data['virtual'] ?? false),
                'published_at' => ($data['status'] ?? 'published') === 'published' ? now() : null,
            ]);

            // Sync Tags
            if (! empty($data['tag_ids']) && is_array($data['tag_ids'])) {
                $product->tags()->sync($data['tag_ids']);
            }

            // Save SEO row (feature-gated)
            if (ecommerce_feature('seo') && isset($data['seo']) && is_array($data['seo'])) {
                $seo = $data['seo'];
                ShopItemSeo::updateOrCreate(
                    ['shop_item_id' => $product->id],
                    [
                        'focus_keyword' => $seo['focus_keyword'] ?? null,
                        'seo_title' => $seo['seo_title'] ?? null,
                        'meta_description' => $seo['meta_description'] ?? null,
                        'og_title' => $seo['og_title'] ?? null,
                        'og_description' => $seo['og_description'] ?? null,
                        'canonical_url' => $seo['canonical_url'] ?? null,
                        'noindex' => (bool) ($seo['noindex'] ?? false),
                    ]
                );
            }

            // Save Attributes (feature-gated)
            if (ecommerce_feature('attributes') && ! empty($data['attributes']) && is_array($data['attributes'])) {
                app(VariationService::class)->saveAttributes($product, $data['attributes']);
            }

            // Generate Variations when variable — independent of attributes presence
            if (ecommerce_feature('variable_products') && ($data['type'] ?? 'simple') === 'variable') {
                app(VariationService::class)->generateVariations($product, $data['variations'] ?? []);
            }

            return $product->fresh(['category', 'tags', 'seo', 'attributes', 'variations']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $galleryFiles
     */
    public function update(ShopItem $product, array $data, ?UploadedFile $featuredImage = null, array $galleryFiles = []): ShopItem
    {
        return DB::transaction(function () use ($product, $data, $featuredImage, $galleryFiles) {
            $update = [];

            if (array_key_exists('name', $data)) {
                $update['name'] = $data['name'];
                if (! empty($data['slug']) && $data['slug'] !== $product->slug) {
                    $update['slug'] = Str::slug($data['slug']);
                } elseif ($data['name'] !== $product->name) {
                    $update['slug'] = Helper::makeSlug($data['name'], 'shop_items');
                }
            }

            if ($featuredImage && ecommerce_feature('featured_image')) {
                if ($product->featured_image) {
                    Helper::deleteFile($product->featured_image);
                }
                $update['featured_image'] = Helper::uploadFile($featuredImage, 'ecommerce/products', 'product_img');
            }

            if (! empty($galleryFiles) && ecommerce_feature('gallery')) {
                $currentGallery = is_array($product->images) ? $product->images : [];
                foreach ($galleryFiles as $gFile) {
                    if ($gFile instanceof UploadedFile) {
                        $currentGallery[] = Helper::uploadFile($gFile, 'ecommerce/products/gallery', 'product_gal');
                    }
                }
                $update['images'] = $currentGallery;
            }

            if (array_key_exists('regular_price', $data)) {
                $update['regular_price'] = (string) $data['regular_price'];
                $pointsPerDollar = (int) ecommerce_config('points_per_dollar', 10);
                $update['points_price'] = isset($data['points_price']) && $data['points_price'] !== ''
                    ? (int) $data['points_price']
                    : (int) round((float) $data['regular_price'] * $pointsPerDollar);
            }

            if (array_key_exists('manage_stock', $data) || array_key_exists('stock_quantity', $data)) {
                $manageStock = (bool) ($data['manage_stock'] ?? $product->manage_stock);
                $stockQty = (int) ($data['stock_quantity'] ?? $product->stock_quantity);
                $update['manage_stock'] = $manageStock;
                $update['stock_quantity'] = $stockQty;
                $update['stock_status'] = $manageStock
                    ? ($stockQty > 0 ? 'in_stock' : 'out_of_stock')
                    : ($data['stock_status'] ?? $product->stock_status);
            }

            if (array_key_exists('category_id', $data)) {
                $update['category_id'] = ! empty($data['category_id']) ? (int) $data['category_id'] : null;
            }

            if (array_key_exists('sale_price', $data)) {
                $update['sale_price'] = isset($data['sale_price']) && $data['sale_price'] !== '' ? (string) $data['sale_price'] : null;
            }

            if (array_key_exists('sale_end_date', $data)) {
                $update['sale_end_date'] = ! empty($data['sale_end_date']) ? $data['sale_end_date'] : null;
            }

            if (array_key_exists('weight', $data)) {
                $update['weight'] = isset($data['weight']) && $data['weight'] !== '' ? (string) $data['weight'] : null;
            }

            if (array_key_exists('length', $data)) {
                $update['length'] = isset($data['length']) && $data['length'] !== '' ? (string) $data['length'] : null;
            }

            if (array_key_exists('width', $data)) {
                $update['width'] = isset($data['width']) && $data['width'] !== '' ? (string) $data['width'] : null;
            }

            if (array_key_exists('height', $data)) {
                $update['height'] = isset($data['height']) && $data['height'] !== '' ? (string) $data['height'] : null;
            }

            if (array_key_exists('tax_rate', $data)) {
                $update['tax_rate'] = isset($data['tax_rate']) && $data['tax_rate'] !== '' ? (string) $data['tax_rate'] : '0.00';
            }

            if (array_key_exists('shipping_fee', $data)) {
                $update['shipping_fee'] = isset($data['shipping_fee']) && $data['shipping_fee'] !== '' ? (string) $data['shipping_fee'] : '0.00';
            }

            foreach (['type', 'short_description', 'description', 'status', 'is_featured', 'sku', 'tax_status', 'downloadable', 'virtual'] as $field) {
                if (array_key_exists($field, $data)) {
                    $update[$field] = $data[$field];
                }
            }

            $product->update($update);

            if (array_key_exists('tag_ids', $data) && is_array($data['tag_ids'])) {
                $product->tags()->sync($data['tag_ids']);
            }

            if (ecommerce_feature('seo', true) && isset($data['seo']) && is_array($data['seo'])) {
                $seo = $data['seo'];
                ShopItemSeo::updateOrCreate(
                    ['shop_item_id' => $product->id],
                    [
                        'focus_keyword' => $seo['focus_keyword'] ?? null,
                        'seo_title' => $seo['seo_title'] ?? null,
                        'meta_description' => $seo['meta_description'] ?? null,
                        'og_title' => $seo['og_title'] ?? null,
                        'og_description' => $seo['og_description'] ?? null,
                        'canonical_url' => $seo['canonical_url'] ?? null,
                        'noindex' => (bool) ($seo['noindex'] ?? false),
                    ]
                );
            }

            if (ecommerce_feature('attributes') && array_key_exists('attributes', $data) && is_array($data['attributes'])) {
                app(VariationService::class)->saveAttributes($product, $data['attributes']);
            }

            if (ecommerce_feature('variable_products') && ($data['type'] ?? $product->type) === 'variable' && ! empty($data['variations']) && is_array($data['variations'])) {
                app(VariationService::class)->generateVariations($product, $data['variations']);
            }

            return $product->fresh(['category', 'tags', 'seo', 'attributes', 'variations']);
        });
    }

    public function delete(ShopItem $product): bool
    {
        if ($product->featured_image) {
            Helper::deleteFile($product->featured_image);
        }
        if (is_array($product->images)) {
            foreach ($product->images as $path) {
                Helper::deleteFile($path);
            }
        }

        return (bool) $product->delete();
    }

    public function generateUniqueSku(string $prefix, ?int $ignoreId = null): string
    {
        $base = strtoupper(Str::slug($prefix));
        if (empty($base)) {
            $base = 'SKU';
        }

        $sku = $base;
        $counter = 1;

        while (
            ShopItem::where('sku', $sku)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists() ||
            ShopItemVariation::where('sku', $sku)->exists()
        ) {
            $sku = $base.'-'.str_pad((string) $counter, 3, '0', STR_PAD_LEFT);
            $counter++;
        }

        return $sku;
    }
}
