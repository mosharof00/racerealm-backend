<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function home(Request $request): JsonResponse
    {
        $filters = $request->all();
        $limit = isset($filters['limit']) ? (int) $filters['limit'] : 10;

        $data = [
            'featured_events' => $this->getFeaturedEvents($limit),
            'upcoming_events' => $this->getUpcomingEvents($limit),
            'shops' => $this->getFeaturedShops($limit),
            'next_adventures' => $this->getNextAdventures($limit),
            'suggested_for_you' => $this->getSuggestedEvents($limit),
        ];

        return $this->success($data, 'Home data retrieved successfully');
    }

    private function getFeaturedEvents(int $limit): array
    {
        $events = Event::query()
            ->with('tickets')
            ->where('is_featured', true)
            ->where('start_date', '>=', now())
            ->orderBy('start_date', 'asc')
            ->limit($limit)
            ->get();

        if ($events->isEmpty()) {
            $events = Event::query()
                ->with('tickets')
                ->where('is_featured', true)
                ->orderBy('created_at', 'desc')
                ->limit($limit)
                ->get();
        }

        return $events->map(function (Event $event) {
            $price = '0.00';
            if ($event->tickets->isNotEmpty()) {
                $nonFree = $event->tickets->where('is_free', false);
                if ($nonFree->isNotEmpty()) {
                    $price = number_format((float) $nonFree->min('price'), 2, '.', '');
                }
            }

            return [
                'slug' => $event->slug,
                'title' => $event->title,
                'cover_url' => $event->cover_url,
                'location_name' => $event->location_name,
                'price' => $price,
            ];
        })->toArray();
    }

    private function getUpcomingEvents(int $limit): array
    {
        $events = Event::query()
            ->with('tickets')
            ->where('start_date', '>=', now())
            ->orderBy('start_date', 'asc')
            ->limit($limit)
            ->get();

        if ($events->isEmpty()) {
            $events = Event::query()
                ->with('tickets')
                ->orderBy('created_at', 'desc')
                ->limit($limit)
                ->get();
        }

        return $events->map(function (Event $event) {
            $price = '0.00';
            if ($event->tickets->isNotEmpty()) {
                $nonFree = $event->tickets->where('is_free', false);
                if ($nonFree->isNotEmpty()) {
                    $price = number_format((float) $nonFree->min('price'), 2, '.', '');
                }
            }

            return [
                'slug' => $event->slug,
                'title' => $event->title,
                'cover_url' => $event->cover_url,
                'start_date' => $event->start_date?->toIso8601String(),
                'points' => 50,
                'location_name' => $event->location_name,
                // 'price' => $price,
            ];
        })->toArray();
    }

    private function getNextAdventures(int $limit): array
    {
        $events = Event::query()
            ->with('tickets')
            ->withCount('attendees')
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get();

        return $events->map(function (Event $event, int $index) {
            $is_popular = $index % 2 === 0;
            $is_new = $event->created_at?->gt(now()->subDays(14));
            $tag = $is_popular ? 'Popular' : ($is_new ? 'New' : null);

            $price = '0.00';
            if ($event->tickets->isNotEmpty()) {
                $nonFree = $event->tickets->where('is_free', false);
                if ($nonFree->isNotEmpty()) {
                    $price = number_format((float) $nonFree->min('price'), 2, '.', '');
                }
            }

            return [
                'slug' => $event->slug,
                'title' => $event->title,
                'cover_url' => $event->cover_url,
                'location_name' => $event->location_name,
                'tag' => $tag,
                // 'price' => $price,
            ];
        })->toArray();
    }

    private function getSuggestedEvents(int $limit): array
    {
        $events = Event::query()
            ->with('tickets')
            ->orderBy('id', 'desc')
            ->limit($limit)
            ->get();

        return $events->map(function (Event $event) {
            $price = '0.00';
            if ($event->tickets->isNotEmpty()) {
                $nonFree = $event->tickets->where('is_free', false);
                if ($nonFree->isNotEmpty()) {
                    $price = number_format((float) $nonFree->min('price'), 2, '.', '');
                }
            }

            return [
                'slug' => $event->slug,
                'title' => $event->title,
                'cover_url' => $event->cover_url,
                'progress_percentage' => 45,
                // 'price' => $price,
            ];
        })->toArray();
    }

    private function getFeaturedShops(int $limit): array
    {
        if (!class_exists(\Modules\Ecommerce\Models\ShopItem::class)) {
            return [];
        }

        $shops = \Modules\Ecommerce\Models\ShopItem::query()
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
                'final_price' => \Modules\Ecommerce\Support\PricingCalculator::calculateFinalPrice($item->regular_price, $item->sale_price, $item->sale_end_date),
                'points_price' => $item->points_price,
                'featured_image_full_url' => $item->featured_image_full_url,
            ];
        })->toArray();
    }
}
