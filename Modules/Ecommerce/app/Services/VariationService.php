<?php

namespace Modules\Ecommerce\Services;

use App\Helpers\Helper;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Models\ShopItem;
use Modules\Ecommerce\Models\ShopItemAttribute;
use Modules\Ecommerce\Models\ShopItemVariation;

class VariationService
{
    /**
     * Save/overwrite attributes for a product.
     *
     * @param  array<int, array<string, mixed>>  $attributesData
     * @return Collection<int, ShopItemAttribute>
     */
    public function saveAttributes(ShopItem $product, array $attributesData): Collection
    {
        return DB::transaction(function () use ($product, $attributesData) {
            $product->attributes()->delete();

            $created = [];
            foreach ($attributesData as $index => $attr) {
                if (empty($attr['name'])) {
                    continue;
                }

                $values = is_array($attr['values'])
                    ? $attr['values']
                    : array_map('trim', explode('|', (string) $attr['values']));

                $values = array_values(array_filter($values));

                if (empty($values)) {
                    continue;
                }

                $created[] = ShopItemAttribute::create([
                    'shop_item_id' => $product->id,
                    'name' => trim((string) $attr['name']),
                    'values' => $values,
                    'is_visible' => (bool) ($attr['is_visible'] ?? true),
                    'used_for_variations' => (bool) ($attr['used_for_variations'] ?? true),
                    'sort_order' => $index,
                ]);
            }

            return $product->attributes()->get();
        });
    }

    /**
     * Cartesian product generator to create variation rows from attributes used for variations.
     *
     * @return Collection<int, ShopItemVariation>
     */
    public function generateVariations(ShopItem $product, array $customVariations = []): Collection
    {
        return DB::transaction(function () use ($product, $customVariations) {
            $attributes = $product->attributes()
                ->where('used_for_variations', true)
                ->get();

            if ($attributes->isEmpty()) {
                return new Collection;
            }

            $matrix = [];
            foreach ($attributes as $attr) {
                $matrix[$attr->name] = $attr->values;
            }

            $combinations = $this->cartesianProduct($matrix);

            $existing = $product->variations()->get()->keyBy(function (ShopItemVariation $var) {
                return json_encode($var->attribute_values);
            });

            $customMap = collect($customVariations)->keyBy(function ($v) {
                $vals = is_array($v['attribute_values'] ?? null)
                    ? $v['attribute_values']
                    : json_decode($v['attribute_values'] ?? '{}', true);

                return json_encode($vals);
            });

            $product->variations()->delete();

            $pointsPerDollar = (int) ecommerce_config('points_per_dollar', 10);

            $createdVariations = [];
            $counter = 1;

            foreach ($combinations as $combo) {
                $key = json_encode($combo);
                $old = $existing->get($key);
                $custom = $customMap->get($key);

                $sku = ! empty($custom['sku']) ? $custom['sku'] : ($old?->sku ?? ($product->sku ? "{$product->sku}-{$counter}" : "{$product->slug}-{$counter}"));
                $regPrice = isset($custom['regular_price']) && $custom['regular_price'] !== '' ? (string) $custom['regular_price'] : ($old?->regular_price ?? $product->regular_price);
                $salePrice = isset($custom['sale_price']) && $custom['sale_price'] !== '' ? (string) $custom['sale_price'] : ($old?->sale_price ?? $product->sale_price);

                $imageUrl = $old?->image_url ?? null;
                if (isset($custom['image']) && $custom['image'] instanceof UploadedFile) {
                    $imageUrl = Helper::uploadFile($custom['image'], 'ecommerce/variations', 'var_img');
                }

                $createdVariations[] = ShopItemVariation::create([
                    'shop_item_id' => $product->id,
                    'sku' => $sku,
                    'regular_price' => $regPrice,
                    'sale_price' => $salePrice,
                    'points_price' => (int) round((float) $regPrice * $pointsPerDollar),
                    'image_url' => $imageUrl,
                    'weight' => isset($custom['weight']) && $custom['weight'] !== '' ? (string) $custom['weight'] : ($old?->weight ?? $product->weight),
                    'length' => isset($custom['length']) && $custom['length'] !== '' ? (string) $custom['length'] : ($old?->length ?? $product->length),
                    'width' => isset($custom['width']) && $custom['width'] !== '' ? (string) $custom['width'] : ($old?->width ?? $product->width),
                    'height' => isset($custom['height']) && $custom['height'] !== '' ? (string) $custom['height'] : ($old?->height ?? $product->height),
                    'manage_stock' => (bool) ($custom['manage_stock'] ?? ($old?->manage_stock ?? $product->manage_stock)),
                    'stock_quantity' => (int) ($custom['stock_quantity'] ?? ($old?->stock_quantity ?? $product->stock_quantity)),
                    'stock_status' => $custom['stock_status'] ?? ($old?->stock_status ?? $product->stock_status),
                    'attribute_values' => $combo,
                ]);

                $counter++;
            }

            return $product->variations()->get();
        });
    }

    /**
     * Create a single manual variation row.
     *
     * @param  array<string, mixed>  $data
     */
    public function createManualVariation(ShopItem $product, array $data = []): ShopItemVariation
    {
        $count = $product->variations()->count() + 1;
        $sku = ! empty($data['sku']) ? (string) $data['sku'] : ($product->sku ? "{$product->sku}-{$count}" : "{$product->slug}-{$count}");
        $pointsPerDollar = (int) ecommerce_config('points_per_dollar', 10);
        $regPrice = isset($data['regular_price']) && $data['regular_price'] !== '' ? (string) $data['regular_price'] : (string) ($product->regular_price ?? '0.00');

        return ShopItemVariation::create([
            'shop_item_id' => $product->id,
            'sku' => $sku,
            'regular_price' => $regPrice,
            'sale_price' => isset($data['sale_price']) && $data['sale_price'] !== '' ? (string) $data['sale_price'] : ($product->sale_price ? (string) $product->sale_price : null),
            'points_price' => (int) round((float) $regPrice * $pointsPerDollar),
            'weight' => isset($data['weight']) && $data['weight'] !== '' ? (string) $data['weight'] : ($product->weight ? (string) $product->weight : null),
            'length' => isset($data['length']) && $data['length'] !== '' ? (string) $data['length'] : ($product->length ? (string) $product->length : null),
            'width' => isset($data['width']) && $data['width'] !== '' ? (string) $data['width'] : ($product->width ? (string) $product->width : null),
            'height' => isset($data['height']) && $data['height'] !== '' ? (string) $data['height'] : ($product->height ? (string) $product->height : null),
            'manage_stock' => (bool) ($data['manage_stock'] ?? ($product->manage_stock ?? true)),
            'stock_quantity' => (int) ($data['stock_quantity'] ?? ($product->stock_quantity ?? 0)),
            'stock_status' => $data['stock_status'] ?? ($product->stock_status ?? 'in_stock'),
            'attribute_values' => $data['attribute_values'] ?? [],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateVariation(ShopItemVariation $variation, array $data, ?UploadedFile $image = null): ShopItemVariation
    {
        $update = [];

        if ($image) {
            if ($variation->image_url) {
                Helper::deleteFile($variation->image_url);
            }
            $update['image_url'] = Helper::uploadFile($image, 'ecommerce/variations', 'var_img');
        }

        if (array_key_exists('regular_price', $data)) {
            $update['regular_price'] = (string) $data['regular_price'];
            $pointsPerDollar = (int) ecommerce_config('points_per_dollar', 10);
            $update['points_price'] = isset($data['points_price']) && $data['points_price'] !== ''
                ? (int) $data['points_price']
                : (int) round((float) $data['regular_price'] * $pointsPerDollar);
        }

        foreach (['sku', 'sale_price', 'manage_stock', 'stock_quantity', 'stock_status', 'weight', 'length', 'width', 'height', 'attribute_values'] as $field) {
            if (array_key_exists($field, $data)) {
                $update[$field] = $data[$field];
            }
        }

        $variation->update($update);

        return $variation->fresh();
    }

    public function deleteVariation(ShopItemVariation $variation): bool
    {
        if ($variation->image_url) {
            Helper::deleteFile($variation->image_url);
        }

        return (bool) $variation->delete();
    }

    /**
     * Generate Cartesian Product of multidimensional array.
     *
     * @param  array<string, array<int, string>>  $input
     * @return array<int, array<string, string>>
     */
    private function cartesianProduct(array $input): array
    {
        $result = [[]];

        foreach ($input as $key => $values) {
            $append = [];
            foreach ($result as $product) {
                foreach ($values as $item) {
                    $append[] = array_merge($product, [$key => $item]);
                }
            }
            $result = $append;
        }

        return $result;
    }
}
