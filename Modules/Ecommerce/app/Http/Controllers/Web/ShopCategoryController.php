<?php

namespace Modules\Ecommerce\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Http\Requests\Admin\StoreShopCategoryRequest;
use Modules\Ecommerce\Http\Requests\Admin\UpdateShopCategoryRequest;
use Modules\Ecommerce\Models\ShopCategory;
use Modules\Ecommerce\Services\ShopCategoryService;

class ShopCategoryController extends Controller
{
    public function __construct(private readonly ShopCategoryService $categoryService) {}

    public function index(Request $request): Response
    {
        $search = $request->query('search');
        $categories = $this->categoryService->paginate(15, is_string($search) ? $search : null);
        $selectableParents = $this->categoryService->getSelectableParents();

        return Inertia::render('categories/index', [
            'categories' => $categories,
            'selectableParents' => $selectableParents,
            'filters' => [
                'search' => $search ?? '',
            ],
        ]);
    }

    public function store(StoreShopCategoryRequest $request): RedirectResponse
    {
        $this->categoryService->create(
            $request->validated(),
            $request->file('icon')
        );

        return back()->with('success', 'Category created successfully.');
    }

    public function update(UpdateShopCategoryRequest $request, ShopCategory $category): RedirectResponse
    {
        $this->categoryService->update(
            $category,
            $request->validated(),
            $request->file('icon')
        );

        return back()->with('success', 'Category updated successfully.');
    }

    public function destroy(ShopCategory $category): RedirectResponse
    {
        $this->categoryService->delete($category);

        return back()->with('success', 'Category deleted successfully.');
    }
}
