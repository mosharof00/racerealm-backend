<?php

namespace App\Services\Api\User;

use App\Exceptions\ApiException;
use App\Helpers\Helper;
use App\Models\ActivityLog;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\OauthAccount;
use App\Models\Organization;
use App\Models\Post;
use App\Models\SavedRoute;
use App\Models\User;
use App\Models\UserDevice;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Ecommerce\Models\Order;

class UserService
{
    /**
     * Update user profile including file uploads.
     */
    public function updateProfile(User $user, array $data, ?UploadedFile $avatar, ?UploadedFile $coverPhoto): User
    {
        // Upload Avatar
        if ($avatar) {
            if (! empty($user->avatar_url)) {
                Helper::deleteFile($user->getRawOriginal('avatar_url'));
            }
            $data['avatar_url'] = Helper::uploadFile($avatar, 'user/avatar', 'avatar');
        }

        // Upload Cover Photo
        if ($coverPhoto) {
            if (! empty($user->cover_photo)) {
                // Delete old cover photo from storage
                Helper::deleteFile($user->getRawOriginal('cover_photo'));
            }
            $data['cover_photo'] = Helper::uploadFile($coverPhoto, 'user/cover_photo', 'cover_photo_');
        }

        // update role if provided
        if (isset($data['role'])) {
            $role = $data['role'] ?? 'participant';
            if (method_exists($user, 'syncRoles')) {
                $user->syncRoles($role);
            }

            unset($data['role']);
            $data['is_profile_selected'] = true;
        }

        $currentPrefs = $user->normalizedNotificationPrefs();

        foreach (['email_notification' => 'email', 'push_notification' => 'push'] as $field => $channel) {
            if (array_key_exists($field, $data)) {
                $currentPrefs = $this->switchChannelForAllTypes(
                    $currentPrefs,
                    $channel,
                    filter_var($data[$field], FILTER_VALIDATE_BOOLEAN),
                );
                unset($data[$field]);
            }
        }

        if ($user->notification_prefs !== $currentPrefs) {
            $data['notification_prefs'] = $currentPrefs;
        }

        if (! empty($data['organization_name'])) {
            $hasOrganizerRole = $user->hasRole('organizer') || (isset($role) && $role === 'organizer');
            if (! $hasOrganizerRole) {
                throw new ApiException('You are not authorized to create an organization.', 403);
            }

            Organization::updateOrCreate(
                ['owner_id' => $user->id],
                [
                    'name' => $data['organization_name'],
                    'slug' => Helper::makeSlug($data['organization_name'], 'organizations'),
                    'email' => $user->email,
                    'status' => 'active',
                ]
            );

            unset($data['organization_name']);
        }

        $user->update($data);

        // FCM tokens are stored per-device on user_devices, not on the users table.
        // Update the current device's fcm_token using the jti claim from the JWT.
        if (array_key_exists('fcm_token', $data)) {
            $jti = Auth::guard('api')->getPayload()->get('jti');

            if ($jti) {
                $device = UserDevice::query()
                    ->where('user_id', $user->id)
                    ->where('id', $jti)
                    ->whereNull('revoked_at')
                    ->first();

                if ($device) {
                    $device->assignFcmToken($data['fcm_token']);
                }
            }

            unset($data['fcm_token']);
        }

        return $user->load('organization');
    }

    /**
     * Get unified combined orders list (both Event registrations and Shop orders) for a user.
     *
     * @return array<string, mixed>
     */
    public function getUserOrders(User $user, ?string $type = 'all', int $perPage = 15, int $page = 1): array
    {
        $allOrders = collect();

        // 1. Fetch Shop Orders
        if ($type === 'all' || $type === 'shop') {
            $shopOrders = Order::query()
                ->where('user_id', $user->id)
                ->with(['items.product'])
                ->latest('created_at')
                ->get();

            foreach ($shopOrders as $order) {
                $placedAt = $order->placed_at ?? $order->created_at;
                $itemsCount = (int) ($order->items->sum('quantity') ?: $order->items->count());
                $firstItem = $order->items->first();
                $featuredImage = $firstItem?->product?->featured_image_full_url
                    ?? $firstItem?->product?->featured_image
                    ?? null;

                $items = $order->items->map(fn ($item) => [
                    'id' => $item->id,
                    'name' => $item->name_snapshot,
                    'type' => 'product',
                    'quantity' => (int) $item->quantity,
                    'unit_price' => (string) number_format((float) ($item->unit_price ?? '0.00'), 2, '.', ''),
                    'line_total' => (string) number_format((float) ($item->line_total ?? '0.00'), 2, '.', ''),
                    'image_url' => $item->product?->featured_image_full_url ?? $item->product?->featured_image ?? null,
                ])->values()->all();

                $allOrders->push([
                    'order_number' => (string) $order->uid,
                    'type' => 'shop',
                    'title' => (string) ($firstItem?->name_snapshot ?? ('Shop Order #'.$order->uid)),
                    'subtitle' => $itemsCount === 1 ? '1 item' : ($itemsCount.' items'),
                    'image_url' => $featuredImage,
                    'status' => (string) $order->status,
                    'payment_status' => (string) $order->payment_status,
                    'payment_method' => (string) $order->payment_method,
                    'currency' => 'USD',
                    'subtotal' => (string) number_format((float) ($order->subtotal ?? '0.00'), 2, '.', ''),
                    'discount_amount' => (string) number_format((float) ($order->discount_amount ?? '0.00'), 2, '.', ''),
                    'shipping_amount' => (string) number_format((float) ($order->shipping_amount ?? '0.00'), 2, '.', ''),
                    'tax_amount' => (string) number_format((float) ($order->tax_amount ?? '0.00'), 2, '.', ''),
                    'total' => (string) number_format((float) ($order->total ?? '0.00'), 2, '.', ''),
                    'items_count' => $itemsCount,
                    'placed_at' => $placedAt ? $placedAt->toIso8601String() : null,
                    'created_at' => $order->created_at ? $order->created_at->toIso8601String() : null,
                    'items' => $items,
                    'event_details' => null,
                    'shipping_address' => $order->shipping_address,
                ]);
            }
        }

        // 2. Fetch Event Attendees
        if ($type === 'all' || $type === 'event') {
            $attendees = EventAttendee::query()
                ->where('user_id', $user->id)
                ->with(['event', 'ticket'])
                ->latest('created_at')
                ->get();

            foreach ($attendees as $attendee) {
                $attendeeData = $attendee->attendee_data ?? [];
                $createdDateStr = $attendee->created_at ? $attendee->created_at->format('Ymd') : date('Ymd');
                $refCode = (string) ($attendeeData['checkout_token'] ?? ('REG-'.$createdDateStr.'-'.str_pad((string) $attendee->id, 4, '0', STR_PAD_LEFT)));
                $subtotal = $attendeeData['subtotal'] ?? ($attendee->ticket?->price ?? '0.00');
                $discount = $attendeeData['discount_amount'] ?? '0.00';
                $total = $attendeeData['total'] ?? max(0, (float) $subtotal - (float) $discount);

                $isPaid = in_array($attendee->race_status, ['registered', 'completed', 'in_progress'], true)
                    || ($attendeeData['payment_status'] ?? '') === 'paid'
                    || ($attendee->ticket?->is_free ?? false);

                $paymentStatus = $isPaid
                    ? 'paid'
                    : ($attendeeData['payment_status'] ?? ($attendee->race_status === 'pending_payment' ? 'pending' : 'unpaid'));

                $paymentMethod = (string) ($attendeeData['payment_method'] ?? (($attendee->ticket?->is_free ?? false) || (float) $total <= 0 ? 'free' : 'stripe'));
                $placedAt = $attendee->registered_at ?? $attendee->created_at;

                $ticketName = (string) ($attendee->ticket?->name ?? 'General Ticket');
                $bibSubtitle = $attendee->bib_number ? (' - Bib #'.$attendee->bib_number) : '';
                $subtitle = $attendee->event?->title.' - '.$ticketName.$bibSubtitle;
                $coverImage = $attendee->event?->cover_url ?? null;

                $items = [
                    [
                        'id' => $attendee->ticket?->id ?? $attendee->id,
                        'name' => ($attendee->event?->title ?? 'Event Ticket').' ('.$ticketName.')',
                        'type' => 'ticket',
                        'quantity' => 1,
                        'unit_price' => (string) number_format((float) $subtotal, 2, '.', ''),
                        'line_total' => (string) number_format((float) $total, 2, '.', ''),
                        'image_url' => $coverImage,
                    ],
                ];

                $allOrders->push([
                    'order_number' => $refCode,
                    'type' => 'event',
                    'title' => $subtitle,
                    'subtitle' => $subtitle,
                    'image_url' => $coverImage,
                    'status' => (string) $attendee->race_status,
                    'payment_status' => (string) $paymentStatus,
                    'payment_method' => $paymentMethod,
                    'currency' => 'USD',
                    'subtotal' => (string) number_format((float) $subtotal, 2, '.', ''),
                    'discount_amount' => (string) number_format((float) $discount, 2, '.', ''),
                    'shipping_amount' => '0.00',
                    'tax_amount' => '0.00',
                    'total' => (string) number_format((float) $total, 2, '.', ''),
                    'items_count' => 1,
                    'placed_at' => $placedAt ? $placedAt->toIso8601String() : null,
                    'created_at' => $attendee->created_at ? $attendee->created_at->toIso8601String() : null,
                    'items' => $items,
                    'event_details' => [
                        'id' => $attendee->event?->id,
                        'title' => (string) ($attendee->event?->title ?? ''),
                        'slug' => (string) ($attendee->event?->slug ?? ''),
                        'start_date' => $attendee->event?->start_date ? $attendee->event->start_date->toIso8601String() : null,
                        'location_name' => $attendee->event?->location_name,
                        'bib_number' => $attendee->bib_number,
                        'ticket_name' => $ticketName,
                    ],
                    'shipping_address' => null,
                ]);
            }
        }

        // Sort descending by placed_at / created_at
        $sortedOrders = $allOrders->sortByDesc(fn ($item) => $item['placed_at'] ?? $item['created_at'])->values();

        $totalItems = $sortedOrders->count();
        $offset = ($page - 1) * $perPage;
        $paginatedItems = $sortedOrders->slice($offset, $perPage)->values();

        $data = $paginatedItems->map(function (array $order): array {
            return [
                'order_number' => $order['order_number'],
                'type' => $order['type'],
                'title' => $order['title'],
                // 'subtitle' => $order['subtitle'],
                // 'image_url' => $order['image_url'],
                // 'status' => $order['status'],
                'payment_status' => $order['payment_status'],
                'payment_method' => $order['payment_method'],
                // 'currency' => $order['currency'] ?? 'USD',
                'subtotal' => $order['subtotal'],
                'discount_amount' => $order['discount_amount'],
                'shipping_amount' => $order['shipping_amount'],
                'tax_amount' => $order['tax_amount'],
                'total' => $order['total'],
                'items_count' => $order['items_count'],
                'placed_at' => $order['placed_at'],
                // 'created_at' => $order['created_at'],
                // 'items' => $order['items'],
                // 'event_details' => $order['event_details'],
                // 'shipping_address' => $order['shipping_address'],
            ];
        })->values()->all();

        return [
            'data' => $data,
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $totalItems,
                'last_page' => (int) ceil($totalItems / max($perPage, 1)),
            ],
        ];
    }

    /**
     * Get detailed invoice data for an order (either Shop order or Event registration).
     *
     * @return array<string, mixed>|null
     */
    public function getInvoiceDetails(User $user, string $orderNumber): ?array
    {
        $details = null;

        // 1. Try finding in Shop Orders
        $shopOrder = Order::query()
            ->where('user_id', $user->id)
            ->where('uid', $orderNumber)
            ->with(['items.product'])
            ->first();

        if ($shopOrder) {
            $placedAt = $shopOrder->placed_at ?? $shopOrder->created_at;
            $itemsCount = (int) ($shopOrder->items->sum('quantity') ?: $shopOrder->items->count());
            $firstItem = $shopOrder->items->first();

            $details = [
                'order_number' => (string) $shopOrder->uid,
                'type' => 'shop',
                'title' => (string) ($firstItem?->name_snapshot ?? ('Shop Order #'.$shopOrder->uid)),
                'status' => (string) $shopOrder->status,
                'payment_status' => (string) $shopOrder->payment_status,
                'payment_method' => (string) $shopOrder->payment_method,
                'subtotal' => (string) number_format((float) ($shopOrder->subtotal ?? '0.00'), 2, '.', ''),
                'discount_amount' => (string) number_format((float) ($shopOrder->discount_amount ?? '0.00'), 2, '.', ''),
                'shipping_amount' => (string) number_format((float) ($shopOrder->shipping_amount ?? '0.00'), 2, '.', ''),
                'tax_amount' => (string) number_format((float) ($shopOrder->tax_amount ?? '0.00'), 2, '.', ''),
                'total' => (string) number_format((float) ($shopOrder->total ?? '0.00'), 2, '.', ''),
                'points_used' => (int) $shopOrder->points_used,
                'promo_code' => null,
                'items_count' => $itemsCount,
                'placed_at' => $placedAt ? $placedAt->toIso8601String() : null,
                'created_at' => $shopOrder->created_at ? $shopOrder->created_at->toIso8601String() : null,
                'customer' => [
                    'name' => $user->name ?? trim(($user->first_name ?? '').' '.($user->last_name ?? '')),
                    'email' => $user->email,
                    'phone_number' => $user->phone_number,
                    'shipping_address' => $shopOrder->shipping_address,
                    'billing_address' => $shopOrder->billing_address,
                ],
                'items' => $shopOrder->items->map(fn ($item) => [
                    'id' => $item->id,
                    'name' => (string) $item->name_snapshot,
                    'type' => 'product',
                    'sku' => $item->sku_snapshot,
                    'unit_price' => (string) number_format((float) ($item->unit_price ?? '0.00'), 2, '.', ''),
                    'quantity' => (int) $item->quantity,
                    'line_total' => (string) number_format((float) ($item->line_total ?? '0.00'), 2, '.', ''),
                    'image_url' => $item->product?->featured_image_full_url ?? $item->product?->featured_image ?? null,
                ])->values()->all(),
            ];
        }

        // 2. Try finding in Event Attendees
        if (! $details) {
            $eventAttendee = EventAttendee::query()
                ->where('user_id', $user->id)
                ->where(function ($query) use ($orderNumber): void {
                    $query->where('attendee_data->checkout_token', $orderNumber);

                    if (is_numeric($orderNumber)) {
                        $query->orWhere('id', (int) $orderNumber);
                    } elseif (str_starts_with($orderNumber, 'REG-')) {
                        $parts = explode('-', $orderNumber);
                        $lastPart = end($parts);
                        if (is_numeric($lastPart)) {
                            $query->orWhere('id', (int) $lastPart);
                        }
                    }
                })
                ->with(['event', 'ticket'])
                ->first();

            if ($eventAttendee) {
                $attendeeData = $eventAttendee->attendee_data ?? [];
                $createdDateStr = $eventAttendee->created_at ? $eventAttendee->created_at->format('Ymd') : date('Ymd');
                $refCode = (string) ($attendeeData['checkout_token'] ?? ('REG-'.$createdDateStr.'-'.str_pad((string) $eventAttendee->id, 4, '0', STR_PAD_LEFT)));
                $subtotal = $attendeeData['subtotal'] ?? ($eventAttendee->ticket?->price ?? '0.00');
                $discount = $attendeeData['discount_amount'] ?? '0.00';
                $total = $attendeeData['total'] ?? max(0, (float) $subtotal - (float) $discount);

                $isPaid = in_array($eventAttendee->race_status, ['registered', 'completed', 'in_progress'], true)
                    || ($attendeeData['payment_status'] ?? '') === 'paid'
                    || ($eventAttendee->ticket?->is_free ?? false);

                $paymentStatus = $isPaid
                    ? 'paid'
                    : ($attendeeData['payment_status'] ?? ($eventAttendee->race_status === 'pending_payment' ? 'pending' : 'unpaid'));

                $paymentMethod = (string) ($attendeeData['payment_method'] ?? (($eventAttendee->ticket?->is_free ?? false) || (float) $total <= 0 ? 'free' : 'stripe'));
                $placedAt = $eventAttendee->registered_at ?? $eventAttendee->created_at;

                $ticketName = (string) ($eventAttendee->ticket?->name ?? 'General Ticket');
                $bibSubtitle = $eventAttendee->bib_number ? (' - Bib #'.$eventAttendee->bib_number) : '';
                $title = ($eventAttendee->event?->title ?? 'Event Registration').' - '.$ticketName.$bibSubtitle;
                $coverImage = $eventAttendee->event?->cover_url ?? null;

                $details = [
                    'order_number' => $refCode,
                    'type' => 'event',
                    'title' => $title,
                    'status' => (string) $eventAttendee->race_status,
                    'payment_status' => (string) $paymentStatus,
                    'payment_method' => $paymentMethod,
                    'subtotal' => (string) number_format((float) $subtotal, 2, '.', ''),
                    'discount_amount' => (string) number_format((float) $discount, 2, '.', ''),
                    'shipping_amount' => '0.00',
                    'tax_amount' => '0.00',
                    'total' => (string) number_format((float) $total, 2, '.', ''),
                    'points_used' => 0,
                    'promo_code' => $attendeeData['promo_code'] ?? null,
                    'items_count' => 1,
                    'placed_at' => $placedAt ? $placedAt->toIso8601String() : null,
                    'created_at' => $eventAttendee->created_at ? $eventAttendee->created_at->toIso8601String() : null,
                    'customer' => [
                        'name' => $attendeeData['full_name'] ?? $attendeeData['name'] ?? $user->name ?? trim(($user->first_name ?? '').' '.($user->last_name ?? '')),
                        'email' => $attendeeData['email'] ?? $user->email,
                        'phone_number' => $attendeeData['phone'] ?? $attendeeData['phone_number'] ?? $user->phone_number,
                        'shipping_address' => null,
                        'billing_address' => null,
                    ],
                    'items' => [
                        [
                            'id' => $eventAttendee->ticket?->id ?? $eventAttendee->id,
                            'name' => ($eventAttendee->event?->title ?? 'Event Ticket').' ('.$ticketName.')',
                            'type' => 'ticket',
                            'sku' => null,
                            'unit_price' => (string) number_format((float) $subtotal, 2, '.', ''),
                            'quantity' => 1,
                            'line_total' => (string) number_format((float) $total, 2, '.', ''),
                            'image_url' => $coverImage,
                        ],
                    ],
                ];
            }
        }

        if (! $details) {
            return null;
        }

        // Common return format for details page (easy to customize / toggle fields)
        return [
            'order_number' => $details['order_number'],
            'type' => $details['type'],
            'title' => $details['title'],
            'status' => $details['status'],
            'status_color' => $this->getStatusColor($details['status']),
            'payment_status' => $details['payment_status'],
            'payment_method' => $details['payment_method'],
            'subtotal' => $details['subtotal'],
            'discount_amount' => $details['discount_amount'],
            'shipping_amount' => $details['shipping_amount'],
            'tax_amount' => $details['tax_amount'],
            'total' => $details['total'],
            'points_used' => $details['points_used'],
            'promo_code' => $details['promo_code'],
            'items_count' => $details['items_count'],
            'placed_at' => $details['placed_at'],
            // 'created_at' => $details['created_at'],
            'customer' => $details['customer'],
            'items' => $details['items'],
        ];
    }

    /**
     * Get hex color code for a given race / order status.
     */
    public function getStatusColor(string $status): string
    {
        return match (strtolower(trim($status))) {
            'registered', 'completed', 'delivered', 'paid' => '#10B981', // Emerald / Green
            'pending', 'pending_payment' => '#F59E0B',                  // Amber / Yellow
            'in_progress', 'processing' => '#3B82F6',                   // Blue / Indigo
            'dns', 'dnf', 'cancelled', 'failed', 'unpaid' => '#EF4444', // Red / Rose
            default => '#6B7280',                                       // Gray / Neutral
        };
    }

    /**
     * Get statistics summary for the user.
     *
     * @return array<string, mixed>
     */
    public function getStatistics(User $user): array
    {
        $totalDistanceMeters = (float) ActivityLog::query()
            ->where('user_id', $user->id)
            ->sum('distance_meters');

        $metersPerMile = 1609.344;
        $totalMiles = $totalDistanceMeters > 0 ? ($totalDistanceMeters / $metersPerMile) : 0.0;

        $totalEvents = EventAttendee::query()
            ->where('user_id', $user->id)
            ->count();

        $totalPosts = Post::query()
            ->where('author_id', $user->id)
            ->count();

        $sweetyPoints = (int) ($user->points_balance ?? 0);

        return [
            'total_miles' => (string) number_format($totalMiles, 1, '.', ''),
            // 'total_miles_formatted' => number_format($totalMiles, 1).' mi',
            'total_events' => $totalEvents,
            // 'total_sweety_points' => $sweetyPoints,
            'total_posts' => $totalPosts,
            'points_balance' => (int) ($user->points_balance ?? 0),
            // 'lifetime_points' => (int) ($user->lifetime_points ?? 0),
        ];
    }

    /**
     * Get activity summary (Daily, Weekly, Monthly) with distance milestones and completion percentages.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function getActivitySummary(User $user, array $params = []): array
    {
        $now = ! empty($params['date']) ? Carbon::parse($params['date']) : Carbon::now();

        $periods = [
            'daily' => [
                'title' => 'Daily Miles',
                'start' => $now->copy()->startOfDay(),
                'end' => $now->copy()->endOfDay(),
                'default_target' => 100.0,
            ],
            'weekly' => [
                'title' => 'Weekly Miles',
                'start' => $now->copy()->startOfWeek()->startOfDay(),
                'end' => $now->copy()->endOfWeek()->endOfDay(),
                'default_target' => 100.0,
            ],
            'monthly' => [
                'title' => 'Monthly Miles',
                'start' => $now->copy()->startOfMonth()->startOfDay(),
                'end' => $now->copy()->endOfMonth()->endOfDay(),
                'default_target' => 100.0,
            ],
        ];

        $metersPerKm = 1000.0;
        $metersPerMile = 1609.344;

        $summaryData = [];
        $summariesList = [];

        foreach ($periods as $key => $config) {
            $startDateStr = $config['start']->toDateTimeString();
            $endDateStr = $config['end']->toDateTimeString();

            $logs = ActivityLog::query()
                ->where('user_id', $user->id)
                ->whereBetween(
                    DB::raw('COALESCE(start_time, created_at)'),
                    [$startDateStr, $endDateStr]
                )
                ->get();

            $totalDistanceMeters = (float) $logs->sum(fn ($log) => (float) $log->distance_meters);
            $totalDurationSeconds = (int) $logs->sum('duration_seconds');
            $totalCalories = (int) $logs->sum('calories_burned');
            $totalSteps = (int) $logs->sum('steps');
            $activitiesCount = $logs->count();

            $distanceKm = $totalDistanceMeters > 0 ? ($totalDistanceMeters / $metersPerKm) : 0.0;
            $targetDistance = (float) ($params["{$key}_target"] ?? $params['target'] ?? $config['default_target']);

            $percentage = $targetDistance > 0 ? (int) min(100, round(($distanceKm / $targetDistance) * 100)) : 0;

            $item = [
                'key' => $key,
                'title' => $config['title'],
                'percentage' => $percentage,
                'current_distance_km' => (string) number_format($distanceKm, 1, '.', ''),
                'target_distance_km' => (string) number_format($targetDistance, 1, '.', ''),
                // 'duration_seconds' => $totalDurationSeconds,
                'duration_formatted' => $this->formatDurationShort($totalDurationSeconds),
                'calories' => $totalCalories,
                'steps' => $totalSteps,
                'activities_count' => $activitiesCount,
                'period' => [
                    'start' => $config['start']->format('Y-m-d'),
                    'end' => $config['end']->format('Y-m-d'),
                ],
            ];

            $summaryData[$key] = $item;
            $summariesList[] = $item;
        }

        return [
            ...$summaryData,
            // 'summaries' => $summariesList,
        ];
    }

    /**
     * Format duration seconds to short string (e.g. 25 min or 1h 20m).
     */
    public function formatDurationShort(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds.'s';
        }

        $minutes = (int) floor($seconds / 60);
        $hours = (int) floor($minutes / 60);
        $remainingMinutes = $minutes % 60;

        if ($hours > 0) {
            return $remainingMinutes > 0 ? "{$hours}h {$remainingMinutes}m" : "{$hours}h";
        }

        return "{$minutes} min";
    }

    /**
     * Get paginated notifications for the user with unread count.
     *
     * @return array<string, mixed>
     */
    public function getUserNotifications(User $user, int $perPage = 15, ?string $filter = 'all'): array
    {
        $query = $user->notifications();

        if ($filter === 'unread') {
            $query->whereNull('read_at');
        } elseif ($filter === 'read') {
            $query->whereNotNull('read_at');
        }

        $paginator = $query->latest()->paginate($perPage);

        $notifications = collect($paginator->items())->map(function ($notification) {
            $data = $notification->data ?? [];

            $notificationIcon = $data['notificationIcon'] ?? '/images/icons/notification-bell.png';

            return [
                'id' => (string) $notification->id,
                'title' => $data['title'] ?? null,
                'body' => $data['body'] ?? null,
                'notification_icon' => Helper::makeFullLink($notificationIcon),
                'data' => $data['data'] ?? [],
                'read_at' => $notification->read_at?->toIso8601String(),
                'is_read' => ! is_null($notification->read_at),
                'created_at' => $notification->created_at?->toIso8601String(),
            ];
        })->values()->all();

        return [
            'notifications' => $notifications,
            'unread_count' => $user->unreadNotifications()->count(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ];
    }

    /**
     * Mark a single notification as read.
     */
    public function markNotificationAsRead(User $user, string $id): bool
    {
        $notification = $user->notifications()->where('id', $id)->first();

        if (! $notification) {
            return false;
        }

        $notification->markAsRead();

        return true;
    }

    /**
     * Mark all unread notifications as read.
     */
    public function markAllNotificationsAsRead(User $user): void
    {
        $user->unreadNotifications->markAsRead();
    }

    /**
     * Delete a single notification.
     */
    public function deleteNotification(User $user, string $id): bool
    {
        $notification = $user->notifications()->where('id', $id)->first();

        if (! $notification) {
            return false;
        }

        $notification->delete();

        return true;
    }

    /**
     * Convert a relative path or URL into a full URL.
     */
    public function makeFullLink(?string $path): ?string
    {
        return Helper::makeFullLink($path);
    }

    /**
     * Turn one channel on or off for every notification type. A type the user
     * switched off entirely stays off when a channel is turned back on.
     *
     * @param  array<string, list<string>>  $prefs
     * @return array<string, list<string>>
     */
    private function switchChannelForAllTypes(array $prefs, string $channel, bool $enabled): array
    {
        foreach ($prefs as $type => $channels) {
            if (! $enabled) {
                $prefs[$type] = array_values(array_diff($channels, [$channel]));
            } elseif ($channels !== [] && ! in_array($channel, $channels, true)) {
                $prefs[$type] = [...$channels, $channel];
            }
        }

        return $prefs;
    }

    /**
     * Delete the account and the personal data on it. The row stays, renamed
     * and emptied, so orders, payments and published race results keep their
     * history; the email and phone number become free to register again.
     */
    public function deleteAccount(User $user): void
    {
        $organizationId = $user->organization?->id;
        if ($organizationId !== null && $this->hasUpcomingEventsWithParticipants($organizationId)) {
            throw new ApiException(
                'You have upcoming events with registered participants. Cancel or finish them before deleting your account.',
                409,
            );
        }

        $files = array_filter([$user->getRawOriginal('avatar_url')]);

        DB::transaction(function () use ($user): void {
            $user->devices()->update([
                'revoked_at' => now(),
                'refresh_token_hash' => null,
                'fcm_token' => null,
            ]);
            $user->notifications()->delete();
            OauthAccount::query()->where('user_id', $user->id)->delete();
            SavedRoute::query()->where('user_id', $user->id)->delete();
            // Totals may back a published result; where they went is theirs.
            ActivityLog::query()->where('user_id', $user->id)
                ->update(['route_geometry' => null, 'start_location' => null, 'end_location' => null]);

            $user->forceFill([
                'first_name' => 'Deleted',
                'last_name' => 'user',
                'username' => null,
                'email' => "deleted-{$user->id}-".Str::lower(Str::random(12)).'@deleted.invalid',
                'email_verified_at' => null,
                'password' => Str::random(64),
                'avatar_url' => null,
                'phone_number' => null,
                'gender' => null,
                'location' => null,
                'country' => null,
                'date_of_birth' => null,
                'latitude' => null,
                'longitude' => null,
                'notification_prefs' => null,
                'remember_token' => null,
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'status' => 'deleted',
            ])->save();
            $user->delete();
        });

        foreach ($files as $file) {
            Helper::deleteFile($file);
        }
    }

    private function hasUpcomingEventsWithParticipants(int $organizationId): bool
    {
        return Event::query()
            ->where('organization_id', $organizationId)
            ->whereIn('status', ['publish', 'ongoing'])
            ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>=', now()))
            ->whereHas('attendees', fn ($query) => $query->where('race_status', '!=', 'pending_payment'))
            ->exists();
    }
}
