<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Models\ShopItem;
use Modules\Ecommerce\Support\PricingCalculator;

class HomeController extends Controller
{
    /** Registered runners needed before an event is called popular. */
    private const POPULAR_FROM = 10;

    public function home(Request $request): JsonResponse
    {
        $filters = $request->all();
        $limit = isset($filters['limit']) ? (int) $filters['limit'] : 10;

        $data = [
            'featured_events' => $this->getFeaturedEvents($limit),
            'upcoming_events' => $this->getUpcomingEvents($limit),
            'shops' => $this->getFeaturedShops($limit),
            'next_adventures' => $this->getNextAdventures($limit),
            'suggested_for_you' => $this->getSuggestedEvents($limit, $request->user()?->id),
        ];

        return $this->success($data, 'Home data retrieved successfully');
    }

    /**
     * What any participant may see: published, public and not over yet.
     *
     * @return Builder<Event>
     */
    private function openEvents(): Builder
    {
        return Event::query()
            ->with('tickets')
            ->withCount(['attendees' => fn ($query) => $query->where('race_status', '!=', 'pending_payment')])
            ->where('status', 'publish')
            ->where('visibility', 'public')
            ->where('start_date', '>=', now());
    }

    private function getFeaturedEvents(int $limit): array
    {
        return $this->openEvents()
            ->where('is_featured', true)
            ->orderBy('start_date')
            ->limit($limit)
            ->get()
            ->map(fn (Event $event): array => [
                'slug' => $event->slug,
                'title' => $event->title,
                'cover_url' => $event->cover_url,
                'location_name' => $event->location_name,
                'price' => number_format((float) $event->tickets->where('is_free', false)->min('price'), 2, '.', ''),
            ])->all();
    }

    private function getUpcomingEvents(int $limit): array
    {
        return $this->openEvents()
            ->orderBy('start_date')
            ->limit($limit)
            ->get()
            ->map(fn (Event $event): array => [
                'slug' => $event->slug,
                'title' => $event->title,
                'cover_url' => $event->cover_url,
                'start_date' => $event->start_date?->toIso8601String(),
                'points' => (int) $event->tickets->max('points_awarded'),
                'location_name' => $event->location_name,
            ])->all();
    }

    private function getNextAdventures(int $limit): array
    {
        return $this->openEvents()
            ->orderByDesc('attendees_count')
            ->orderBy('start_date')
            ->limit($limit)
            ->get()
            ->map(fn (Event $event): array => [
                'slug' => $event->slug,
                'title' => $event->title,
                'cover_url' => $event->cover_url,
                'location_name' => $event->location_name,
                'tag' => match (true) {
                    $event->attendees_count >= self::POPULAR_FROM => 'Popular',
                    (bool) $event->created_at?->gt(now()->subDays(14)) => 'New',
                    default => null,
                },
            ])->all();
    }

    /** Open events the participant has not joined, with how full each one is. */
    private function getSuggestedEvents(int $limit, ?int $userId): array
    {
        return $this->openEvents()
            ->whereDoesntHave('attendees', fn ($query) => $query
                ->where('user_id', $userId)
                ->where('race_status', '!=', 'pending_payment'))
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(function (Event $event): array {
                $capacity = (int) $event->tickets->sum('quantity');

                return [
                    'slug' => $event->slug,
                    'title' => $event->title,
                    'cover_url' => $event->cover_url,
                    'progress_percentage' => $capacity > 0
                        ? min(100, (int) round($event->attendees_count / $capacity * 100))
                        : 0,
                ];
            })->all();
    }

    private function getFeaturedShops(int $limit): array
    {
        if (! class_exists(ShopItem::class)) {
            return [];
        }

        $shops = ShopItem::query()
            ->with('variations')
            ->where('is_featured', true)
            ->where('status', 'published')
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get();

        return $shops->map(function ($item) {
            return [
                'name' => $item->name,
                'slug' => $item->slug,
                'first_variant_sku' => $item->variations->first()?->sku ?? $item->sku,
                'regular_price' => $item->regular_price,
                'sale_price' => $item->sale_price,
                'final_price' => PricingCalculator::calculateFinalPrice($item->regular_price, $item->sale_price, $item->sale_end_date),
                'points_price' => $item->points_price,
                'featured_image_full_url' => $item->featured_image_full_url,
            ];
        })->toArray();
    }
}
