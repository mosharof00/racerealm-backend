<?php

namespace Modules\Ecommerce\Services;

use App\Models\User;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Ecommerce\Models\ProductReview;
use Modules\Ecommerce\Models\ShopItem;

class ReviewService
{
    /**
     * Submit a product review.
     *
     * @param  array<string, mixed>  $data
     */
    public function submitReview(User $user, ShopItem $product, array $data): ProductReview
    {
        if (! ecommerce_feature('reviews', true)) {
            throw new Exception('Product reviews are currently disabled.');
        }

        $existing = ProductReview::where('shop_item_id', $product->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing) {
            throw new Exception('You have already submitted a review for this product.');
        }

        $review = ProductReview::create([
            'shop_item_id' => $product->id,
            'user_id' => $user->id,
            'rating' => max(1, min(5, (int) $data['rating'])),
            'title' => $data['title'] ?? null,
            'body' => $data['body'] ?? null,
            'status' => 'pending',
        ]);

        return $review;
    }

    /**
     * Update review status (Approve/Reject) and recalculate product ratings.
     */
    public function updateReviewStatus(ProductReview $review, string $status): ProductReview
    {
        $review->update(['status' => $status]);
        $this->recalculateProductRating($review->product);

        return $review->fresh(['user', 'product']);
    }

    /**
     * Recalculate product rating average and count.
     */
    public function recalculateProductRating(ShopItem $product): void
    {
        $approvedReviews = ProductReview::where('shop_item_id', $product->id)
            ->where('status', 'approved');

        $count = $approvedReviews->count();
        $avg = $count > 0 ? (string) round($approvedReviews->avg('rating'), 2) : '0.00';

        $product->update([
            'ratings_count' => $count,
            'ratings_avg' => $avg,
        ]);
    }

    /**
     * Paginate product reviews for admin or shop listing.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginateReviews(int $perPage = 15, array $filters = []): LengthAwarePaginator
    {
        return ProductReview::query()
            ->with(['user:id,first_name,last_name,email', 'product:id,name,slug'])
            ->when(! empty($filters['shop_item_id']), fn ($q) => $q->where('shop_item_id', $filters['shop_item_id']))
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->orderBy('created_at', 'desc')
            ->paginate($perPage)
            ->withQueryString();
    }
}
