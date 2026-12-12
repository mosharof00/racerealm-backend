<?php

namespace Modules\Ecommerce\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Models\ShopItem;
use Modules\Ecommerce\Models\ShopItemVariation;
use Modules\Ecommerce\Services\VariationService;

class VariationController extends Controller
{
    public function __construct(private readonly VariationService $variationService) {}

    public function saveAttributes(Request $request, ShopItem $product): RedirectResponse
    {
        $request->validate([
            'attributes' => ['required', 'array'],
            'attributes.*.name' => ['required', 'string', 'max:100'],
            'attributes.*.values' => ['required'],
        ]);

        $this->variationService->saveAttributes($product, $request->input('attributes', []));

        return back()->with('success', 'Product attributes saved successfully.');
    }

    public function generateVariations(Request $request, ShopItem $product): RedirectResponse
    {
        if ($request->has('attributes') && is_array($request->input('attributes'))) {
            $this->variationService->saveAttributes($product, $request->input('attributes', []));
        }

        $variations = $this->variationService->generateVariations($product);

        return back()->with('success', "Generated {$variations->count()} variations successfully.");
    }

    public function storeManualVariation(Request $request, ShopItem $product): RedirectResponse
    {
        $this->variationService->createManualVariation($product, $request->all());

        return back()->with('success', 'Manual variation created successfully.');
    }

    public function updateVariation(Request $request, ShopItemVariation $variation): RedirectResponse
    {
        $request->validate([
            'regular_price' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'sale_price' => ['nullable', 'numeric', 'min:0', 'lt:regular_price', 'max:99999999.99'],
            'sku' => ['nullable', 'string', 'max:100'],
            'weight' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'length' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'width' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'height' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'manage_stock' => ['nullable', 'boolean'],
            'stock_quantity' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'stock_status' => ['nullable', 'string'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:4096'],
            'attribute_values' => ['nullable'],
        ], [
            'regular_price.max' => 'The regular price cannot exceed 99,999,999.99.',
            'sale_price.max' => 'The sale price cannot exceed 99,999,999.99.',
            'sale_price.lt' => 'The sale price must be less than the regular price.',
            'weight.max' => 'The weight cannot exceed 999,999.99 kg.',
            'length.max' => 'The length cannot exceed 999,999.99 cm.',
            'width.max' => 'The width cannot exceed 999,999.99 cm.',
            'height.max' => 'The height cannot exceed 999,999.99 cm.',
        ]);

        $data = $request->all();
        if ($request->has('attribute_values')) {
            $attrValues = $request->input('attribute_values');
            if (is_string($attrValues)) {
                $decoded = json_decode($attrValues, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $data['attribute_values'] = $decoded;
                }
            }
        }

        if (! empty($data['attribute_values']) && is_array($data['attribute_values'])) {
            $duplicate = ShopItemVariation::where('shop_item_id', $variation->shop_item_id)
                ->where('id', '!=', $variation->id)
                ->get()
                ->first(function (ShopItemVariation $other) use ($data) {
                    $otherVals = $other->attribute_values ?? [];
                    if (empty($otherVals)) {
                        return false;
                    }
                    $otherClean = array_filter($otherVals, fn ($v) => $v !== null && $v !== '');
                    $newClean = array_filter($data['attribute_values'], fn ($v) => $v !== null && $v !== '');
                    ksort($otherClean);
                    ksort($newClean);

                    return $otherClean === $newClean;
                });

            if ($duplicate) {
                return back()->with('error', 'A variation with these exact attribute values already exists.');
            }
        }

        $this->variationService->updateVariation(
            $variation,
            $data,
            $request->file('image')
        );

        return back()->with('success', 'Variation updated successfully.');
    }

    public function destroyVariation(ShopItemVariation $variation): RedirectResponse
    {
        $this->variationService->deleteVariation($variation);

        return back()->with('success', 'Variation deleted successfully.');
    }
}
