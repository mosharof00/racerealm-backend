<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Ecommerce\Services\ShopCategoryService;

class ShopCategoryApiController extends Controller
{
    public function __construct(private readonly ShopCategoryService $categoryService) {}

    /**
     * Get published category tree for shop.
     */
    public function index(): JsonResponse
    {
        $categories = $this->categoryService->getTree();

        return $this->success($categories, 'Shop categories retrieved successfully.');
    }
}
