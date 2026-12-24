<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Models\Wishlist;
use Modules\Ecommerce\Services\CartService;
use Modules\Ecommerce\Services\CheckoutService;
use Modules\Ecommerce\Services\ProductService;
use Modules\Ecommerce\Support\PricingCalculator;

class ShopItemApiController extends Controller
{
    public function __construct(private readonly ProductService $productService) {}

    /**
     * Get paginated published product catalog for participant shop.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = array_merge(
            $request->only(['search', 'category_id', 'category_slug', 'type', 'is_featured', 'min_price', 'max_price', 'sort_by', 'sort_dir']),
            ['status' => 'published', 'in_stock_only' => true]
        );

        $perPage = min((int) $request->query('per_page', 15), 50);
        $products = $this->productService->paginate($perPage, $filters);

        $user = auth('api')->user();
        $cartItems = collect();
        $wishlistItems = collect();

        if ($user) {
            $cartService = app(CartService::class);
            $cart = $cartService->getCart($user);
            $cartItems = $cart->items;

            $wishlistItems = Wishlist::where('user_id', $user->id)
                ->pluck('shop_item_id');
        }

        $mappedItems = collect($products->items())->map(function ($item) use ($cartItems, $wishlistItems) {
            $isWishlisted = $wishlistItems->contains($item->id);
            $productCartItems = $cartItems->where('shop_item_id', $item->id);
            $isInCart = $productCartItems->isNotEmpty();
            $cartQuantity = $productCartItems->sum('quantity');

            $firstVariantSku = $item->variations->first()?->sku ?? $item->sku;

            if ($isInCart) {
                $topCartItem = $productCartItems->sortByDesc('quantity')->first();
                $firstVariantSku = $topCartItem->variation ? $topCartItem->variation->sku : $item->sku;
            }

            return [
                'name' => $item->name,
                'slug' => $item->slug,
                'type' => $item->type,
                'first_variant_sku' => $firstVariantSku,
                'regular_price' => $item->regular_price,
                'sale_price' => $item->sale_price,
                // 'final_price' => PricingCalculator::calculateFinalPrice($item->regular_price, $item->sale_price, $item->sale_end_date),
                'points_price' => $item->points_price,
                'featured_image_full_url' => $item->featured_image_full_url,
                'is_wishlisted' => $isWishlisted,
                'is_in_cart' => $isInCart,
                'cart_quantity' => $cartQuantity,
            ];
        });

        $returnData = [
            'data' => $mappedItems,
            'total' => $products->total(),
            'has_more_pages' => $products->hasMorePages(),
        ];

        return $this->success($returnData, 'Shop items retrieved successfully.');
    }

    /**
     * Get product details by slug.
     */
    public function show(string $slug): JsonResponse
    {
        $product = $this->productService->findBySlug($slug);

        if (! $product || $product->status !== 'published') {
            return $this->error('Product not found or unavailable.', 404);
        }

        $productArray = $product->toArray();

        // Format attributes
        if (isset($productArray['attributes'])) {
            $productArray['attributes'] = collect($productArray['attributes'])->map(function ($attr) {
                $item = [
                    'name' => $attr['name'],
                    'values' => $attr['values'],
                    'metadata' => new \stdClass, // Default empty object for JSON serialization
                ];

                if (strtolower(trim($attr['name'])) === 'color') {
                    $presetColors = [
                        'red' => '#EF4444',
                        'blue' => '#3B82F6',
                        'green' => '#10B981',
                        'black' => '#18181B',
                        'white' => '#FFFFFF',
                        'yellow' => '#F59E0B',
                        'purple' => '#8B5CF6',
                        'pink' => '#EC4899',
                        'orange' => '#F97316',
                        'teal' => '#14B8A6',
                        'navy' => '#1E3A8A',
                        'gray' => '#6B7280',
                    ];
                    $metadata = [];
                    foreach ($attr['values'] as $val) {
                        $key = strtolower(trim($val));
                        // If it's a hex code, use it, else lookup, else fallback
                        if (preg_match('/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/', $key)) {
                            $metadata[$val] = $val;
                        } else {
                            $metadata[$val] = $presetColors[$key] ?? '#E5E7EB';
                        }
                    }
                    $item['metadata'] = (object) $metadata;
                }

                return $item;
            })->toArray();
        }

        // Format variations (ensure simple products have one variation)
        $formattedVariations = [];
        if ($product->type === 'simple') {
            $simpleAttrValues = [];
            if (! empty($productArray['attributes'])) {
                foreach ($productArray['attributes'] as $attr) {
                    if (! empty($attr['name']) && ! empty($attr['values']) && is_array($attr['values'])) {
                        $simpleAttrValues[$attr['name']] = $attr['values'][0];
                    }
                }
            }

            $basePrice = PricingCalculator::calculateFinalPrice($productArray['regular_price'], $productArray['sale_price'], $productArray['sale_end_date'] ?? null);
            $taxAmount = PricingCalculator::calculateTaxAmount(
                $basePrice,
                $productArray['tax_rate'] ?? null,
                $productArray['tax_status'] ?? 'none',
                $productArray['shipping_fee'] ?? null
            );
            $shippingFee = $productArray['shipping_fee'] ?? '0.00';
            $finalPayablePrice = number_format((float) $basePrice + (float) $taxAmount + (float) $shippingFee, 2, '.', '');

            $formattedVariations[] = [
                'sku' => $productArray['sku'] ?? '',
                'regular_price' => $productArray['regular_price'],
                'sale_price' => $productArray['sale_price'],
                'final_price' => $finalPayablePrice,
                'total_tax_amount' => $taxAmount,
                'shipping_fee' => $shippingFee,
                'points_price' => $productArray['points_price'],
                'attribute_values' => empty($simpleAttrValues) ? new \stdClass : $simpleAttrValues,
            ];
        } elseif (isset($productArray['variations'])) {
            $formattedVariations = collect($productArray['variations'])->map(function ($var) use ($productArray) {
                $basePrice = PricingCalculator::calculateFinalPrice($var['regular_price'], $var['sale_price'], $var['sale_end_date'] ?? null);
                $taxAmount = PricingCalculator::calculateTaxAmount(
                    $basePrice,
                    $productArray['tax_rate'] ?? null,
                    $productArray['tax_status'] ?? 'none',
                    $productArray['shipping_fee'] ?? null
                );
                $shippingFee = $productArray['shipping_fee'] ?? '0.00';
                $finalPayablePrice = number_format((float) $basePrice + (float) $taxAmount + (float) $shippingFee, 2, '.', '');

                return [
                    'sku' => $var['sku'],
                    'regular_price' => $var['regular_price'],
                    'sale_price' => $var['sale_price'],
                    'final_price' => $finalPayablePrice,
                    'total_tax_amount' => $taxAmount,
                    'shipping_fee' => $shippingFee,
                    'points_price' => $var['points_price'],
                    'attribute_values' => empty($var['attribute_values']) ? new \stdClass : $var['attribute_values'],
                ];
            })->toArray();
        }

        $rootFinalPrice = PricingCalculator::calculateFinalPrice($productArray['regular_price'], $productArray['sale_price'], $productArray['sale_end_date'] ?? null);

        // Stock per choice, so the app can grey out what is sold out.
        $checkout = app(CheckoutService::class);
        $formattedVariations = array_map(function (array $row) use ($product, $checkout): array {
            $variation = $product->type === 'simple' ? null : $product->variations->firstWhere('sku', $row['sku']);
            $available = $checkout->availableQuantity($product, $variation);

            return $row + [
                'available_quantity' => $available,
                'in_stock' => $available !== 0,
                'image_url' => $variation?->image_full_url,
            ];
        }, $formattedVariations);

        $user = auth('api')->user();
        $isWishlisted = $user
            ? Wishlist::query()->where('user_id', $user->id)->where('shop_item_id', $product->id)->exists()
            : false;

        $returnData = [
            'item' => [
                'name' => $productArray['name'],
                'slug' => $productArray['slug'],
                'description' => $productArray['description'],
                'featured_image_full_url' => $productArray['featured_image_full_url'] ?? null,
                'regular_price' => $productArray['regular_price'],
                'sale_price' => $productArray['sale_price'],
                'final_price' => $rootFinalPrice,
                'points_price' => $productArray['points_price'],
                'is_wishlisted' => $isWishlisted,
                'in_stock' => collect($formattedVariations)->contains('in_stock', true),
                // 'weight' => $productArray['weight'] ?? null,
                // 'length' => $productArray['length'] ?? null,
                // 'width' => $productArray['width'] ?? null,
                // 'height' => $productArray['height'] ?? null,
                'category' => isset($productArray['category']) ? [
                    'name' => $productArray['category']['name'],
                    'slug' => $productArray['category']['slug'],
                ] : null,
                'tags' => isset($productArray['tags']) ? collect($productArray['tags'])->map(function ($tag) {
                    return [
                        'name' => $tag['name'],
                    ];
                })->toArray() : [],
                'attributes' => $productArray['attributes'] ?? [],
                'variations' => $formattedVariations,
            ],
        ];

        return $this->success($returnData, 'Product details retrieved successfully.');
    }
}
