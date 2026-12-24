<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Helpers\Helper;
use App\Models\Event;
use App\Models\Organization;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class PromoCodeService
{
    private function resolveOrganization(): Organization
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        if (! $user->hasRole('organizer') && ! $user->hasRole('admin')) {
            throw new ApiException('Complete organizer account first.', 403, [], 'roleSelection');
        }

        $org = Organization::query()->where('owner_id', $user->id)->first();
        if (! $org) {
            throw new ApiException('Complete organizer account first.', 403, [], 'completeOrganizerProfile');
        }

        return $org;
    }

    public function list(array $filters): array
    {
        $org = $this->resolveOrganization();

        $query = PromoCode::query()
            ->with('events')
            ->where('organization_id', $org->id);

        if (! empty($filters['query'])) {
            $search = $filters['query'];
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', '%'.$search.'%')
                    ->orWhere('name', 'like', '%'.$search.'%');
            });
        }

        if (! empty($filters['status'])) {
            $status = strtolower($filters['status']);
            if ($status === 'expired') {
                $query->where(function ($q) {
                    $q->where(function ($sub) {
                        $sub->whereNotNull('end_date')
                            ->where('end_date', '<', now());
                    })->orWhere(function ($sub) {
                        $sub->whereNotNull('max_uses')
                            ->whereColumn('used_count', '>=', 'max_uses');
                    });
                });
            } elseif ($status === 'active') {
                $query->where('status', 'active')
                    ->where(function ($q) {
                        $q->whereNull('end_date')
                            ->orWhere('end_date', '>=', now());
                    })
                    ->where(function ($q) {
                        $q->whereNull('max_uses')
                            ->orWhereColumn('used_count', '<', 'max_uses');
                    });
            } elseif ($status === 'inactive') {
                $query->where('status', 'inactive')
                    ->where(function ($q) {
                        $q->whereNull('end_date')
                            ->orWhere('end_date', '>=', now());
                    })
                    ->where(function ($q) {
                        $q->whereNull('max_uses')
                            ->orWhereColumn('used_count', '<', 'max_uses');
                    });
            } else {
                $query->where('status', $filters['status']);
            }
        }

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 15;
        $paginator = $query->orderByDesc('id')->paginate($perPage);

        $promoCodes = collect($paginator->items())
            ->map(fn (PromoCode $promo) => $this->formatPromoCode($promo))
            ->all();

        return [
            'promo_codes' => $promoCodes,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    public function store(array $data): PromoCode
    {
        $org = $this->resolveOrganization();

        try {
            return DB::transaction(function () use ($org, $data) {
                $code = strtoupper(trim($data['code']));
                $slug = Helper::makeSlug($code, 'promo_codes');

                $promo = PromoCode::create([
                    'organization_id' => $org->id,
                    'name' => $data['name'],
                    'code' => $code,
                    'slug' => $slug,
                    'discount_type' => $data['discount_type'],
                    'discount_value' => $data['discount_value'],
                    'max_uses' => $data['max_uses'] ?? null,
                    'start_date' => $data['start_date'] ?? null,
                    'end_date' => $data['end_date'] ?? null,
                    'apply_to' => $data['apply_to'],
                    'status' => 'active',
                ]);

                if ($data['apply_to'] !== 'all' && ! empty($data['event_slugs'])) {
                    $promo->events()->attach($this->ownedEventIds($org, $data['event_slugs']));
                }

                return $promo->load('events');
            });
        } catch (\Exception $e) {
            Log::error('PromoCodeService::store error', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    public function show(string $slug): PromoCode
    {
        $org = $this->resolveOrganization();

        return PromoCode::query()
            ->with('events')
            ->where('organization_id', $org->id)
            ->where('slug', $slug)
            ->firstOrFail();
    }

    public function update(string $slug, array $data): PromoCode
    {
        $org = $this->resolveOrganization();

        $promo = PromoCode::query()
            ->where('organization_id', $org->id)
            ->where('slug', $slug)
            ->firstOrFail();

        try {
            return DB::transaction(function () use ($org, $promo, $data) {
                $updateData = [];

                if (isset($data['name'])) {
                    $updateData['name'] = $data['name'];
                }

                if (isset($data['code'])) {
                    $updateData['code'] = strtoupper(trim($data['code']));
                }

                foreach (['discount_type', 'discount_value', 'max_uses', 'start_date', 'end_date', 'apply_to', 'status'] as $field) {
                    if (array_key_exists($field, $data)) {
                        $updateData[$field] = $data[$field];
                    }
                }

                $promo->update($updateData);

                $applyTo = $data['apply_to'] ?? $promo->apply_to;

                if ($applyTo === 'all') {
                    $promo->events()->detach();
                } elseif (isset($data['event_slugs'])) {
                    $promo->events()->sync($this->ownedEventIds($org, $data['event_slugs']));
                }

                return $promo->fresh('events');
            });
        } catch (\Exception $e) {
            Log::error('PromoCodeService::update error', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    public function delete(string $slug): bool
    {
        $org = $this->resolveOrganization();

        $promo = PromoCode::query()
            ->where('organization_id', $org->id)
            ->where('slug', $slug)
            ->firstOrFail();

        return (bool) $promo->delete();
    }

    /**
     * Checks a code for one event and, when a ticket is given, prices it.
     * Nothing is used up here: a use is counted only when a registration
     * completes (free join, or a confirmed payment).
     */
    public function validate(string $code, string $eventSlug, ?int $ticketId = null): array
    {
        $event = Event::query()->where('slug', $eventSlug)->where('status', 'publish')->first();
        if (! $event) {
            throw new ApiException('Event not found.', 404);
        }

        $promo = $this->resolveForEvent($code, $event);

        $ticket = $ticketId
            ? $event->tickets()->where('id', $ticketId)->first()
            : $event->tickets()->first();
        if ($ticketId && ! $ticket) {
            throw new ApiException('Selected ticket is invalid for this event', 400);
        }

        $price = $ticket && ! $ticket->is_free ? (float) $ticket->price : 0.0;
        $discount = $this->discountFor($promo, $price);

        return [
            'code' => $promo->code,
            'discount_type' => $promo->discount_type,
            'discount_value' => (string) $promo->discount_value,
            'is_valid' => true,
            'original_price' => number_format($price, 2, '.', ''),
            'discount_amount' => number_format($discount, 2, '.', ''),
            'final_price' => number_format(max(0.0, $price - $discount), 2, '.', ''),
        ];
    }

    /**
     * The code a participant typed, if it belongs to the event's organizer,
     * is active and covers this event.
     */
    public function resolveForEvent(string $code, Event $event): PromoCode
    {
        $promo = PromoCode::query()
            ->with('events')
            ->where('organization_id', $event->organization_id)
            ->where('code', strtoupper(trim($code)))
            ->first();

        if (! $promo) {
            throw new ApiException('Invalid promo code.', 404);
        }

        if (! $promo->isValid()) {
            throw new ApiException('This promo code is expired or inactive.', 422);
        }

        if ($promo->apply_to !== 'all' && ! $promo->events->contains('id', $event->id)) {
            throw new ApiException('This promo code does not apply to this event.', 422);
        }

        return $promo;
    }

    public function discountFor(PromoCode $promo, float $price): float
    {
        $discount = $promo->discount_type === 'percentage'
            ? $price * ((float) $promo->discount_value / 100)
            : (float) $promo->discount_value;

        return round(min($price, max(0.0, $discount)), 2);
    }

    /**
     * Counts one use, only while uses remain. Returns false when the code
     * ran out, so two last-moment registrations cannot both use it.
     */
    public function claimUse(PromoCode $promo): bool
    {
        return PromoCode::query()
            ->whereKey($promo->id)
            ->where(fn ($q) => $q->whereNull('max_uses')->orWhereColumn('used_count', '<', 'max_uses'))
            ->increment('used_count') > 0;
    }

    /**
     * Event ids for the given slugs, all of which must belong to the
     * organizer's own organization.
     *
     * @param  array<int, string>  $slugs
     * @return array<int, int>
     */
    private function ownedEventIds(Organization $org, array $slugs): array
    {
        $slugs = array_values(array_unique($slugs));
        $ids = Event::query()
            ->where('organization_id', $org->id)
            ->whereIn('slug', $slugs)
            ->pluck('id')
            ->all();

        if (count($ids) !== count($slugs)) {
            throw ValidationException::withMessages([
                'event_slugs' => ['You can only choose your own events.'],
            ]);
        }

        return $ids;
    }

    public function formatPromoCode(PromoCode $promo): array
    {
        return [
            'slug' => $promo->slug,
            'name' => $promo->name,
            'code' => $promo->code,
            'discount_type' => $promo->discount_type,
            'discount_value' => (string) $promo->discount_value,
            'max_uses' => $promo->max_uses,
            'used_count' => (int) $promo->used_count,
            'start_date' => $promo->start_date?->toIso8601String(),
            'end_date' => $promo->end_date?->toIso8601String(),
            'apply_to' => $promo->apply_to,
            'status' => $promo->isExpired() ? 'expired' : $promo->status,
            'is_valid' => $promo->isValid(),
            'events' => $promo->events->map(fn (Event $event) => [
                'slug' => $event->slug,
                'title' => $event->title,
            ])->all(),
            'share_link' => $promo->generateShareLink('promo'),
            'created_at' => $promo->created_at?->diffForHumans(),
        ];
    }
}
