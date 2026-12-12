<?php

namespace Modules\Ecommerce\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Http\Requests\Admin\StoreProductRequest;
use Modules\Ecommerce\Http\Requests\Admin\UpdateProductRequest;
use Modules\Ecommerce\Models\ShopItem;
use Modules\Ecommerce\Services\ProductService;
use Modules\Ecommerce\Services\ShopCategoryService;
use Modules\Ecommerce\Services\ShopTagService;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductService $productService,
        private readonly ShopCategoryService $categoryService,
        private readonly ShopTagService $tagService
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['search', 'category_id', 'status', 'type', 'is_featured', 'sort_by', 'sort_dir']);
        $products = $this->productService->paginate(15, $filters);

        return Inertia::render('products/index', [
            'products' => $products,
            'categories' => $this->categoryService->getSelectableParents(),
            'filters' => $filters,
            'lowStockThreshold' => (int) config('ecommerce.low_stock_threshold', 5),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('products/create', [
            'categories' => $this->categoryService->getSelectableParents(),
            'tags' => $this->tagService->all(),
            'pointsPerDollar' => (float) config('ecommerce.points_per_dollar', 10),
            'features' => config('ecommerce.features'),
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        $this->productService->create(
            $request->validated(),
            $request->file('featured_image'),
            $request->file('gallery_images') ?? []
        );

        return redirect()->route('ecommerce.products.index')->with('success', 'Product created successfully.');
    }

    public function edit(ShopItem $product): Response
    {
        $product->load(['category', 'tags', 'seo', 'attributes', 'variations']);

        return Inertia::render('products/edit', [
            'product' => $product,
            'categories' => $this->categoryService->getSelectableParents(),
            'tags' => $this->tagService->all(),
            'pointsPerDollar' => (float) config('ecommerce.points_per_dollar', 10),
            'features' => config('ecommerce.features'),
        ]);
    }

    public function update(UpdateProductRequest $request, ShopItem $product): RedirectResponse
    {
        $this->productService->update(
            $product,
            $request->validated(),
            $request->file('featured_image'),
            $request->file('gallery_images') ?? []
        );

        return back()->with('success', 'Product updated successfully.');
    }

    public function destroy(ShopItem $product): RedirectResponse
    {
        $this->productService->delete($product);

        return back()->with('success', 'Product deleted successfully.');
    }
}
