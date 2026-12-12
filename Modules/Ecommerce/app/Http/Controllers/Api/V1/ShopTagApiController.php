<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Ecommerce\Services\ShopTagService;

class ShopTagApiController extends Controller
{
    public function __construct(private readonly ShopTagService $tagService) {}

    /**
     * Get all shop tags.
     */
    public function index(): JsonResponse
    {
        $tags = $this->tagService->all();

        return $this->success($tags, 'Shop tags retrieved successfully.');
    }
}
