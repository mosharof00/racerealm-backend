<?php

namespace Modules\Ecommerce\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Models\ProductReview;
use Modules\Ecommerce\Services\ReviewService;

class ReviewController extends Controller
{
    public function __construct(private readonly ReviewService $reviewService) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['status', 'shop_item_id']);
        $reviews = $this->reviewService->paginateReviews(15, $filters);

        return Inertia::render('reviews/index', [
            'reviews' => $reviews,
            'filters' => $filters,
        ]);
    }

    public function updateStatus(Request $request, ProductReview $review): RedirectResponse
    {
        $request->validate([
            'status' => ['required', 'string', 'in:approved,rejected,pending'],
        ]);

        $this->reviewService->updateReviewStatus($review, $request->input('status'));

        return back()->with('success', "Review status updated to {$request->input('status')}.");
    }
}
