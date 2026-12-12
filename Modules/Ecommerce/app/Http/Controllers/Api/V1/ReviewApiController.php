<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Services\ProductService;
use Modules\Ecommerce\Services\ReviewService;

class ReviewApiController extends Controller
{
    public function __construct(
        private readonly ReviewService $reviewService,
        private readonly ProductService $productService
    ) {}

    /**
     * Get approved reviews for a product by slug.
     */
    public function index(Request $request, string $slug): JsonResponse
    {
        $product = $this->productService->findBySlug($slug);

        if (! $product) {
            return $this->error('Product not found.', 404);
        }

        $perPage = min((int) $request->query('per_page', 15), 50);
        $reviews = $this->reviewService->paginateReviews($perPage, [
            'shop_item_id' => $product->id,
            'status' => 'approved',
        ]);

        return $this->success($reviews, 'Product reviews retrieved successfully.');
    }

    /**
     * Submit a review for a product.
     */
    public function store(Request $request, string $slug): JsonResponse
    {
        $product = $this->productService->findBySlug($slug);

        if (! $product) {
            return $this->error('Product not found.', 404);
        }

        $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:150'],
            'body' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $review = $this->reviewService->submitReview(
                $request->user(),
                $product,
                $request->all()
            );

            return $this->success($review, 'Review submitted successfully and is pending approval.', 201);
        } catch (Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }
}
