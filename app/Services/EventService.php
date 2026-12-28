<?php

namespace App\Services;

use App\Events\EventJoined;
use App\Exceptions\ApiException;
use App\Helpers\Helper;
use App\Models\Category;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\Organization;
use App\Models\PromoCode;
use App\Models\User;
use App\Services\Payments\StripeGateway;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Models\Order;
use Modules\Ecommerce\Services\CheckoutService;
use Stripe\Exception\SignatureVerificationException;
use Stripe\PaymentIntent;
use Stripe\Webhook;

class EventService
{
    public function __construct(
        private readonly BadgeService $badgeService,
        private readonly StripeGateway $stripe,
        private readonly PromoCodeService $promoCodes,
    ) {}

    public function create(array $data)
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        if (! $user->hasRole('organizer')) {
            throw new ApiException('Complete organizer account first.', 403, [], 'roleSelection');
        }

        $org = Organization::query()->where('owner_id', $user->id)->first();
        if (! $org || $org->name === null || $org->name === '') {
            throw new ApiException('Complete organizer account first.', 403, [], 'completeOrganizerProfile');
        }

        $organizationId = $org->id;

        try {
            return DB::transaction(function () use ($data, $organizationId, $user) {

                $requiredAttendeeInfo = [];
                $questions = [
                    'question_first_name' => ['key' => 'first_name', 'label' => 'First Name', 'type' => 'text'],
                    'question_last_name' => ['key' => 'last_name', 'label' => 'Last Name', 'type' => 'text'],
                    'question_email' => ['key' => 'email', 'label' => 'Email', 'type' => 'email'],
                    'question_phone_number' => ['key' => 'phone_number', 'label' => 'Phone Number', 'type' => 'phone'],
                    'question_gender' => ['key' => 'gender', 'label' => 'Gender', 'type' => 'select', 'options' => ['Male', 'Female']],
                    'question_age' => ['key' => 'age', 'label' => 'Age', 'type' => 'number'],
                    'question_date_of_birth' => ['key' => 'date_of_birth', 'label' => 'Date of Birth', 'type' => 'date'],
                ];

                foreach ($questions as $inputKey => $field) {
                    if (isset($data[$inputKey]) && filter_var($data[$inputKey], FILTER_VALIDATE_BOOLEAN)) {
                        $requiredAttendeeInfo[] = $field;
                    }
                }

                if (! empty($data['question_custome']) && is_array($data['question_custome'])) {
                    foreach ($data['question_custome'] as $index => $customQ) {
                        $requiredAttendeeInfo[] = [
                            'key' => 'custom_'.($index + 1),
                            'label' => $customQ,
                            'type' => 'text',
                        ];
                    }
                }

                $coverUrl = null;
                if (isset($data['cover_photo']) && $data['cover_photo'] instanceof UploadedFile) {
                    $coverUrl = $data['cover_photo']->store('events/covers', 'public');
                }

                $categoryId = null;
                if (! empty($data['event_category_slug'])) {
                    $categoryId = Category::query()->where('slug', $data['event_category_slug'])->value('id');
                } elseif (! empty($data['event_category_id'])) {
                    $categoryId = $data['event_category_id'];
                }

                $sectionsData = [];
                if (! empty($data['sections']) && is_array($data['sections'])) {
                    foreach ($data['sections'] as $section) {
                        $sectionImageUrl = null;
                        if (isset($section['image']) && $section['image'] instanceof UploadedFile) {
                            $sectionImageUrl = $section['image']->store('events/sections', 'public');
                        }

                        $sectionsData[] = [
                            'title' => $section['title'] ?? null,
                            'description' => $section['description'] ?? null,
                            'image_url' => $sectionImageUrl,
                        ];
                    }
                }

                $event = Event::create([
                    'organization_id' => $organizationId,
                    'title' => $data['event_title'],
                    'slug' => Helper::makeSlug($data['event_title'], 'events'),
                    'type' => $data['event_type'] ?? 'physical',
                    'category_id' => $categoryId,
                    'location_name' => $data['location'] ?? null,
                    'description' => $data['description'] ?? null,
                    'auto_assign_race_bib' => isset($data['auto_assign_race_bib']) ? filter_var($data['auto_assign_race_bib'], FILTER_VALIDATE_BOOLEAN) : false,
                    'visibility' => $data['event_visibility'] ?? 'public',
                    'status' => $data['event_status'] ?? 'draft',
                    'start_date' => $data['event_start_date'] ?? now(),
                    'end_date' => $data['event_end_date'] ?? now(),
                    'required_attendee_info' => $requiredAttendeeInfo,
                    'reminder' => isset($data['event_remainder']) ? (int) $data['event_remainder'] : null,
                    'has_recurrence' => ! empty($data['event_repeat_on']),
                    'cover_url' => $coverUrl,
                    'latitude' => $data['latitude'] ?? null,
                    'longitude' => $data['longitude'] ?? null,
                    'distance_meters' => $data['distance_meters'] ?? null,
                    'sections' => $sectionsData,
                ]);

                if (! empty($data['tickets'])) {
                    $this->syncTickets($event, $data['tickets']);
                } elseif (! empty($data['ticket_name']) || isset($data['ticket_price']) || isset($data['is_free']) || isset($data['ticket_total_quantity'])) {
                    $event->tickets()->create([
                        'name' => ! empty($data['ticket_name']) ? $data['ticket_name'] : 'General Ticket',
                        'price' => $data['ticket_price'] ?? 0,
                        'quantity' => $data['ticket_total_quantity'] ?? null,
                        'is_free' => isset($data['is_free']) ? filter_var($data['is_free'], FILTER_VALIDATE_BOOLEAN) : false,
                        'is_access_open' => isset($data['ticket_accessibility_open']) ? filter_var($data['ticket_accessibility_open'], FILTER_VALIDATE_BOOLEAN) : true,
                        'access_code_enabled' => isset($data['has_access_code']) ? filter_var($data['has_access_code'], FILTER_VALIDATE_BOOLEAN) : false,
                        'access_code' => $data['access_code'] ?? null,
                        'min_per_user' => $data['min_per_user'] ?? 1,
                        'max_per_user' => $data['max_per_user'] ?? 10,
                    ]);
                }

                $createdEvent = $event->load('tickets');

                // Check and award 5+ events badge if applicable
                $this->badgeService->checkAndAwardOrganizerEventsBadge($user);

                return $createdEvent;
            });
        } catch (\Exception $e) {
            Log::error('EventService::create error', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    public function list(array $filters = []): array
    {
        $query = Event::query()
            ->with('tickets')
            ->withCount([
                'attendees',
                'attendees as finished_attendees_count' => fn ($q) => $q->where('race_status', 'finished'),
            ]);

        $filterScope = $filters['scope'] ?? null;
        $isOrganizerSelf = $filterScope === 'organizerself';
        $isJoined = in_array($filterScope, ['joined', 'only_me_joined', 'my_events', 'me'], true);
        $isDiscover = $filterScope === 'discover';

        if ($isOrganizerSelf) {
            $user = Auth::user();
            if ($user) {
                $organizationId = Organization::query()->where('owner_id', $user->id)->value('id');
                if ($organizationId) {
                    $query->where('organization_id', $organizationId);
                } else {
                    $query->whereNull('id');
                }
            } else {
                $query->whereNull('id');
            }
        } elseif ($isJoined) {
            $user = Auth::user();
            if ($user) {
                $query->whereHas('attendees', function ($q) use ($user): void {
                    $q->where('user_id', $user->id)
                        ->where('race_status', '!=', 'pending_payment');
                });
            } else {
                $query->whereNull('id');
            }
        }

        if ($isDiscover) {
            // What any participant may find: public, published, not over.
            $query->where('status', 'publish')
                ->where('visibility', 'public')
                ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', now()->startOfDay()));

            if (! empty($filters['type'])) {
                $query->where('type', $filters['type']);
            }

            if (! empty($filters['category'])) {
                $query->whereHas('category', fn ($q) => $q->where('slug', $filters['category']));
            }
        }

        if (! empty($filters['query'])) {
            // Case-insensitive on every database (Postgres LIKE is not).
            $term = '%'.mb_strtolower(trim((string) $filters['query'])).'%';
            $query->where(function ($q) use ($term, $isDiscover): void {
                $q->whereRaw('LOWER(title) LIKE ?', [$term]);
                if ($isDiscover) {
                    $q->orWhereRaw('LOWER(location_name) LIKE ?', [$term]);
                }
            });
        }

        if (! empty($filters['status']) && $filters['status'] !== 'all') {
            if ($filters['status'] === 'ongoing') {
                $query->whereIn('status', ['ongoing', 'in_progress', 'publish']);
            } else {
                $query->where('status', $filters['status']);
            }
        }

        if ($isDiscover) {
            $query->with('category')->orderBy('start_date')->orderBy('id');
        } else {
            $query->latest();
        }

        $events = $query->paginate(min((int) ($filters['per_page'] ?? 15), 50));

        $events->getCollection()->transform(function ($event) {
            $totalAttendees = (int) ($event->attendees_count ?? 0);
            $finishedCount = (int) ($event->finished_attendees_count ?? 0);
            $percentage = $totalAttendees > 0 ? (int) round(($finishedCount / $totalAttendees) * 100) : 0;

            return [
                'slug' => $event->slug,
                'title' => $event->title,
                'location' => $event->location_name,
                'cover_url' => $event->cover_url,
                'ticket_price' => $event->tickets->first()->price ?? 0,
                'status' => $event->status,
                'start_date' => $event->start_date,
                'end_date' => $event->end_date,
                'total_participant' => $totalAttendees,
                'complete_parcentage' => $percentage,
                'type' => $event->type,
                'category' => $event->relationLoaded('category') ? $event->category?->name : null,
                'distance_meters' => $event->distance_meters,
                'is_free' => (bool) ($event->tickets->first()->is_free ?? true),
            ];
        });

        $returnData = [
            'events' => $events->items(),
            'pagination' => [
                'total' => $events->total(),
                'per_page' => $events->perPage(),
                'current_page' => $events->currentPage(),
                'last_page' => $events->lastPage(),
            ],
        ];

        return $returnData;
    }

    public function leaderboardEvents(array $filters = []): array
    {
        $query = Event::query()
            ->withCount(['attendees' => fn ($attendeeQuery) => $attendeeQuery->where('race_status', '!=', 'pending_payment')])
            ->whereHas('attendees', fn ($attendeeQuery) => $attendeeQuery->where('race_status', '!=', 'pending_payment'));

        if (! empty($filters['search'])) {
            $query->where('title', 'like', '%'.$filters['search'].'%');
        }

        $events = $query->latest()->paginate((int) ($filters['per_page'] ?? 15));

        return [
            'events' => collect($events->items())->map(fn (Event $event): array => [
                'slug' => $event->slug,
                'title' => $event->title,
                'total_participants' => $event->attendees_count,
            ])->values()->all(),
            'pagination' => $this->paginationData($events),
        ];
    }

    public function leaderboard(string $slug, array $filters = []): array
    {
        if (! empty($filters['age_group']) && in_array(trim((string) $filters['age_group']), ['50', '50 ', '50 plus', '50_plus', '50-plus'], true)) {
            $filters['age_group'] = '50+';
        }

        $event = Event::query()->where('slug', $slug)->with('raceSession')->firstOrFail();
        if ($event->raceSession?->results_revision !== null) {
            return $this->publishedLeaderboard($event, $filters);
        }

        $query = EventAttendee::query()
            ->with('user:id,username,first_name,last_name,avatar_url,gender,date_of_birth')
            ->where('event_id', $event->id)
            ->where('race_status', '!=', 'pending_payment');

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->whereHas('user', function ($userQuery) use ($search): void {
                $userQuery->where('first_name', 'like', '%'.$search.'%')
                    ->orWhere('last_name', 'like', '%'.$search.'%')
                    ->orWhere('username', 'like', '%'.$search.'%');
            });
        }

        $statusPriority = [
            'finished' => 1,
            'in_progress' => 2,
            'registered' => 3,
            'dnf' => 4,
            'dns' => 5,
            'dsq' => 6,
        ];
        $places = app(RaceCategoryService::class)->placesFor($event);

        $attendees = $query->get()->filter(function (EventAttendee $attendee) use ($filters, $event): bool {
            $user = $attendee->user;
            $data = $attendee->attendee_data ?? [];
            $gender = RaceCategoryService::genderFor($attendee);

            if (! empty($filters['gender']) && $filters['gender'] !== 'all' && $gender !== $filters['gender']) {
                return false;
            }
            if (! empty($filters['category']) && RaceCategoryService::categoryFor($attendee, $event) !== $filters['category']) {
                return false;
            }

            return empty($filters['age_group']) || $filters['age_group'] === 'all'
                || RaceResultsService::ageGroup($user?->date_of_birth ?? ($data['date_of_birth'] ?? null)) === $filters['age_group'];
        })->sort(function (EventAttendee $left, EventAttendee $right) use ($statusPriority): int {
            $leftPriority = $statusPriority[$left->race_status] ?? 99;
            $rightPriority = $statusPriority[$right->race_status] ?? 99;

            return [
                $leftPriority,
                $left->recorded_time === null,
                $left->recorded_time ?? PHP_INT_MAX,
                $left->id,
            ] <=> [
                $rightPriority,
                $right->recorded_time === null,
                $right->recorded_time ?? PHP_INT_MAX,
                $right->id,
            ];
        })->values();

        $perPage = (int) ($filters['per_page'] ?? 20);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $paginator = new LengthAwarePaginator(
            $attendees->forPage($page, $perPage)->values(),
            $attendees->count(),
            $perPage,
            $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath()]
        );
        $offset = ($paginator->currentPage() - 1) * $paginator->perPage();

        return [
            'event' => [
                'slug' => $event->slug,
                'title' => $event->title,
                'total_participants' => $attendees->count(),
            ],
            'categories' => array_column($event->race_categories ?? [], 'name'),
            'leaderboard' => collect($paginator->items())->values()->map(
                fn (EventAttendee $attendee, int $index): array => [
                    ...$this->formatLeaderboardAttendee($attendee, $event, $offset + $index + 1),
                    'category' => RaceCategoryService::categoryFor($attendee, $event),
                    'gender_rank' => $places[$attendee->id]['gender_rank'] ?? null,
                    'category_rank' => $places[$attendee->id]['category_rank'] ?? null,
                ]
            )->all(),
            'pagination' => $this->paginationData($paginator),
        ];
    }

    /** @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private function publishedLeaderboard(Event $event, array $filters): array
    {
        $user = Auth::user();
        if ($event->visibility === 'private'
            && ($user === null || (int) $event->organization?->owner_id !== (int) $user->id)
            && ! $event->attendees()->where('user_id', $user?->id)->where('race_status', '!=', 'pending_payment')->exists()) {
            throw new ApiException('Event not found.', 404);
        }
        $session = $event->raceSession;
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));
        $virtual = $session->results_published_at === null ? [] : $this->virtualFinishers($event);
        $rows = collect($session->published_results ?? [])->concat($virtual)->filter(function (array $row) use ($filters, $search): bool {
            $gender = $filters['gender'] ?? 'all';
            $age = $filters['age_group'] ?? 'all';
            $category = $filters['category'] ?? '';

            return ($gender === 'all' || mb_strtolower((string) $row['gender']) === $gender)
                && ($age === 'all' || $row['age_group'] === $age)
                && ($category === '' || ($row['category'] ?? null) === $category)
                && ($search === '' || collect([$row['bib_number'], $row['name'], $row['username']])
                    ->contains(fn ($value): bool => str_contains(mb_strtolower((string) $value), $search)));
        })->values();

        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = (int) ($filters['per_page'] ?? 20);
        $paginator = new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath()]
        );

        return [
            'event' => ['slug' => $event->slug, 'title' => $event->title, 'total_participants' => $rows->count()],
            'results_status' => $session->results_published_at === null ? 'unpublished' : 'published',
            'categories' => array_column($event->race_categories ?? [], 'name'),
            'leaderboard' => collect($paginator->items())->map(function (array $row) use ($event): array {
                unset($row['id']);

                return [...$row, 'event_distance_meters' => $event->distance_meters];
            })->all(),
            'pagination' => $this->paginationData($paginator),
        ];
    }

    /**
     * Approved virtual results of a hybrid race. They follow the timed runners
     * without a place, because the two groups didn't run the same course.
     *
     * @return list<array<string, mixed>>
     */
    private function virtualFinishers(Event $event): array
    {
        return EventAttendee::query()->where('event_id', $event->id)->where('race_status', 'finished')
            ->whereNull('race_session_id')
            ->whereRelation('resultSubmission', 'status', 'approved')
            ->with('user')->orderBy('recorded_time_ms')->orderBy('id')->get()
            ->map(fn (EventAttendee $attendee): array => [
                'rank' => null,
                'id' => $attendee->id,
                'bib_number' => $attendee->bib_number,
                'name' => $attendee->resultName(),
                'username' => $attendee->user?->username,
                'avatar_url' => $attendee->user?->avatar,
                'gender' => RaceCategoryService::genderFor($attendee),
                'category' => RaceCategoryService::categoryFor($attendee, $event),
                'gender_rank' => null,
                'category_rank' => null,
                'age_group' => RaceResultsService::ageGroup($attendee->attendee_data['date_of_birth'] ?? $attendee->user?->date_of_birth),
                'race_status' => $attendee->race_status,
                'recorded_time_ms' => $attendee->resultElapsedMs(),
                'recorded_time_seconds' => $attendee->recorded_time,
            ])->all();
    }

    private function formatLeaderboardAttendee(EventAttendee $attendee, Event $event, int $rank): array
    {
        $user = $attendee->user;
        $data = $attendee->attendee_data ?? [];
        $distanceMiles = $data['distance_miles'] ?? $data['distance'] ?? null;
        $recordedTime = $attendee->recorded_time;

        $name = '';
        if (! empty($data['name'])) {
            $name = trim((string) $data['name']);
        } elseif (! empty($data['first_name'])) {
            $name = trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? ''));
        }

        if ($name === '') {
            $name = $user?->name ?? $user?->username ?? 'Participant';
        }

        return [
            'rank' => $rank,
            'name' => $name,
            'username' => $user?->username,
            'avatar_url' => $user?->avatar,
            // 'distance_miles' => $distanceMiles !== null ? (string) $distanceMiles : null,
            'recorded_time_seconds' => $recordedTime,
            // 'recorded_time' => $this->formatDuration($recordedTime),
            // 'pace' => $data['pace'] ?? null,
            // 'energy' => $data['energy'] ?? $data['calories'] ?? null,
            'gender' => $data['gender'] ?? $user?->gender,
            'age_group' => RaceResultsService::ageGroup($user?->date_of_birth ?? ($data['date_of_birth'] ?? null)),
            'race_status' => $attendee->race_status,
            'event_distance_meters' => $event->distance_meters,
        ];
    }

    private function formatDuration(?int $seconds): ?string
    {
        if ($seconds === null) {
            return null;
        }

        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    private function paginationData(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ];
    }

    public function show(string $slug): Event
    {
        return Event::query()
            ->with(['tickets', 'category', 'organization'])
            ->withCount('attendees')
            ->where('slug', $slug)
            ->firstOrFail();
    }

    public function participantShow(string $slug): array
    {
        $event = Event::query()
            ->with(['tickets', 'category', 'organization'])
            ->withCount(['attendees' => function ($q) {
                $q->where('race_status', '!=', 'pending_payment');
            }])
            ->where('slug', $slug)
            ->firstOrFail();

        $user = Auth::user();

        $isJoined = false;
        if ($user) {
            $isJoined = EventAttendee::query()
                ->where('event_id', $event->id)
                ->where('user_id', $user->id)
                ->where('race_status', '!=', 'pending_payment')
                ->exists();
        }

        $attendees = EventAttendee::query()
            ->with('user:id,username,first_name,avatar_url')
            ->where('event_id', $event->id)
            ->where('race_status', '!=', 'pending_payment')
            ->limit(5)
            ->get()
            ->map(fn ($attendee) => [
                'username' => $attendee->user->username,
                'first_name' => $attendee->user->first_name,
                'avatar_url' => $attendee->user->avatar,
            ]);

        return [
            'slug' => $event->slug,
            'title' => $event->title,
            'description' => $event->description,
            'type' => $event->type,
            'category' => $event->category ? [
                'slug' => $event->category->slug,
                'name' => $event->category->name,
            ] : null,
            'distance_meters' => $event->distance_meters,
            'start_date' => $event->start_date?->toIso8601String(),
            'end_date' => $event->end_date?->toIso8601String(),
            'location_name' => $event->location_name,
            'share_link' => $event->generateShareLink('event'),
            'latitude' => $event->latitude,
            'longitude' => $event->longitude,
            'cover_url' => $event->cover_url,
            // 'auto_assign_race_bib' => $event->auto_assign_race_bib,
            // 'status' => $event->status,
            // 'visibility' => $event->visibility,
            'required_attendee_info' => $event->required_attendee_info,
            // 'reminder' => $event->reminder,
            // 'has_recurrence' => $event->has_recurrence,
            'organization' => $event->organization ? [
                'slug' => $event->organization->slug,
                'name' => $event->organization->name,
                'email' => $event->organization->email,
            ] : null,
            'tickets' => $event->tickets->map(fn ($ticket) => [
                'id' => $ticket->id,
                'name' => $ticket->name,
                'price' => $ticket->price,
                'quantity' => $ticket->quantity,
                'is_free' => $ticket->is_free,
                'is_access_open' => $ticket->is_access_open,
                'access_code_enabled' => $ticket->access_code_enabled,
                'min_per_user' => $ticket->min_per_user,
                'max_per_user' => $ticket->max_per_user,
                'sold_count' => $ticket->sold_count,
            ]),
            'total_participant' => $event->attendees_count,
            'complete_parcentage' => 0,
            'sections' => $event->sections,
            'is_joined' => $isJoined,
            'joined_users' => $attendees,
        ];
    }

    public function organizerParticipants(array $filters): array
    {
        $user = Auth::user();

        $query = EventAttendee::query()
            ->with(['user', 'ticket', 'event'])
            ->where('race_status', '!=', 'pending_payment');

        $eventSlug = $filters['event_slug'] ?? null;
        $event = null;

        // Runner details are personal data: only the event's organizer (or an
        // admin) may see them.
        $isAdmin = $user?->hasAnyRole(['admin', 'super-admin']) ?? false;
        $organizationId = $user ? Organization::query()->where('owner_id', $user->id)->value('id') : null;

        if ($eventSlug) {
            $event = Event::query()->where('slug', $eventSlug)->firstOrFail();
            if (! $isAdmin && (! $organizationId || (int) $event->organization_id !== (int) $organizationId)) {
                throw new ApiException('Unauthorized to view participants for this event', 403);
            }
            $query->where('event_id', $event->id);
        } elseif ($organizationId) {
            $query->whereHas('event', function ($eq) use ($organizationId) {
                $eq->where('organization_id', $organizationId);
            });
        } elseif (! $isAdmin) {
            $query->whereNull('event_attendees.id');
        }

        $search = $filters['query'] ?? null;
        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('bib_number', 'like', '%'.$search.'%')
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('first_name', 'like', '%'.$search.'%')
                            ->orWhere('last_name', 'like', '%'.$search.'%')
                            ->orWhere('username', 'like', '%'.$search.'%')
                            ->orWhere('email', 'like', '%'.$search.'%');
                    });
            });
        }

        if (! empty($filters['race_status'])) {
            $query->where('race_status', $filters['race_status']);
        }

        if (! empty($filters['ticket_id'])) {
            $query->where('event_ticket_id', $filters['ticket_id']);
        }

        $perPage = (int) ($filters['per_page'] ?? 15);
        $paginated = $query->orderBy('id', 'asc')->paginate($perPage);

        $participants = collect($paginated->items())->map(function ($attendee) {
            $u = $attendee->user;
            $name = '';
            if (! empty($attendee->attendee_data['name'])) {
                $name = trim((string) $attendee->attendee_data['name']);
            } elseif (! empty($attendee->attendee_data['first_name'])) {
                $name = trim(($attendee->attendee_data['first_name'] ?? '').' '.($attendee->attendee_data['last_name'] ?? ''));
            }

            if ($name === '') {
                $name = $u ? trim(($u->first_name ?? '').' '.($u->last_name ?? '')) : '';
            }

            if ($name === '' && $u) {
                $name = $u->username;
            }

            return [
                'id' => $attendee->id,
                'bib_number' => $attendee->bib_number,
                'first_name' => $name ?: 'Participant',
                'username' => $u?->username,
                'email' => $u?->email,
                'avatar_url' => $u?->avatar,
                'race_status' => $attendee->race_status,
                // 'recorded_time' => $attendee->recorded_time,
                'registered_at' => $attendee->registered_at?->toIso8601String(),
                'attendee_data' => $attendee->attendee_data,
            ];
        });

        $currentEvent = null;
        if ($event) {
            $currentEvent = [
                'slug' => $event->slug,
                'title' => $event->title,
                'distance_meters' => $event->distance_meters,
                'total_participants' => $event->attendees()->where('race_status', '!=', 'pending_payment')->count(),
            ];
        }

        return [
            'event' => $currentEvent,
            'participants' => $participants,
            'pagination' => [
                'total' => $paginated->total(),
                'per_page' => $paginated->perPage(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
            ],
        ];
    }

    /**
     * The event, when the signed-in user organizes it or is an admin.
     */
    private function managedEvent(string $slug): Event
    {
        $event = Event::query()->where('slug', $slug)->firstOrFail();
        $user = Auth::user();
        $isAdmin = $user?->hasAnyRole(['admin', 'super-admin']) ?? false;
        $organizationId = $user ? Organization::query()->where('owner_id', $user->id)->value('id') : null;

        if (! $isAdmin && (! $organizationId || (int) $event->organization_id !== (int) $organizationId)) {
            throw new ApiException('Unauthorized to manage this event', 403);
        }

        return $event;
    }

    /**
     * A draft copy of the event with its tickets, ready to edit and publish.
     * Runners, results and sales are not copied.
     *
     * @return array<string, mixed>
     */
    public function duplicate(string $slug): array
    {
        $source = $this->managedEvent($slug)->load('tickets');

        return DB::transaction(function () use ($source): array {
            $title = Str::limit('Copy of '.$source->title, 250, '');
            $copy = Event::query()->create([
                ...$source->only([
                    'organization_id', 'description', 'type', 'category_id', 'distance_meters',
                    'start_date', 'end_date', 'location_name', 'latitude', 'longitude', 'cover_url',
                    'auto_assign_race_bib', 'visibility', 'required_attendee_info', 'reminder',
                    'has_recurrence', 'sections', 'race_categories', 'category_exclude_top',
                ]),
                'title' => $title,
                'slug' => Helper::makeSlug($title, 'events'),
                'status' => 'draft',
                'is_featured' => false,
            ]);

            foreach ($source->tickets as $ticket) {
                $copy->tickets()->create([
                    ...$ticket->only([
                        'name', 'price', 'quantity', 'is_free', 'is_access_open',
                        'access_code_enabled', 'access_code', 'min_per_user', 'max_per_user', 'points_awarded',
                    ]),
                    'sold_count' => 0,
                ]);
            }

            return ['slug' => $copy->slug, 'title' => $copy->title, 'status' => $copy->status];
        });
    }

    /**
     * The event's registered runners as CSV, for the organizer's records.
     */
    public function participantsCsv(string $slug): string
    {
        $event = $this->managedEvent($slug);
        $attendees = $event->attendees()
            ->with(['user', 'ticket'])
            ->where('race_status', '!=', 'pending_payment')
            ->orderBy('id')
            ->get();

        $standard = ['first_name', 'last_name', 'email', 'phone_number', 'gender', 'age', 'date_of_birth'];
        $hidden = ['payment_method', 'payment_status', 'checkout_token', 'subtotal', 'discount_amount', 'total',
            'promo_code', 'promo_code_id', 'paid_at', 'payment_intent_id', 'stripe_payment_intent_id', 'name'];
        $extra = $attendees
            ->flatMap(fn (EventAttendee $a): array => array_keys($a->attendee_data ?? []))
            ->unique()
            ->reject(fn (string $key): bool => in_array($key, [...$standard, ...$hidden], true))
            ->values()
            ->all();

        $rows = [[
            'Bib', 'First name', 'Last name', 'Email', 'Phone', 'Gender', 'Age', 'Date of birth',
            'Username', 'Ticket', 'Status', 'Payment', 'Paid', 'Promo code', 'Registered at', ...$extra,
        ]];

        foreach ($attendees as $attendee) {
            $data = $attendee->attendee_data ?? [];
            $user = $attendee->user;
            $rows[] = [
                $attendee->bib_number,
                $data['first_name'] ?? $user?->first_name,
                $data['last_name'] ?? $user?->last_name,
                $data['email'] ?? $user?->email,
                $data['phone_number'] ?? null,
                $data['gender'] ?? null,
                $data['age'] ?? null,
                $data['date_of_birth'] ?? null,
                $user?->username,
                $attendee->ticket?->name,
                $attendee->race_status,
                $data['payment_method'] ?? null,
                $data['total'] ?? null,
                $data['promo_code'] ?? null,
                $attendee->registered_at?->toIso8601String(),
                ...array_map(fn (string $key): mixed => $data[$key] ?? null, $extra),
            ];
        }

        $stream = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($stream, array_map($this->csvCell(...), $row), escape: '');
        }
        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        return $csv;
    }

    /**
     * Text for one CSV cell; a leading = + - @ is neutralised so a
     * spreadsheet never runs a runner's answer as a formula.
     */
    private function csvCell(mixed $value): string
    {
        $text = is_array($value) ? implode(', ', array_map('strval', $value)) : (string) ($value ?? '');

        return preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }

    public function join(string $slug, array $data): array
    {
        $event = Event::query()->where('slug', $slug)->firstOrFail();
        /** @var User|null $user */
        $user = Auth::user();

        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $existing = EventAttendee::query()
            ->where('event_id', $event->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing && $existing->race_status !== 'pending_payment') {
            throw new ApiException('Already joined this event', 400);
        }

        if ($event->status !== 'publish') {
            throw new ApiException("This event isn't open for registration.", 422);
        }

        if ($event->end_date && $event->end_date->copy()->endOfDay()->isPast()) {
            throw new ApiException('This event has ended.', 422);
        }

        $ticketId = $data['ticket_id'] ?? null;
        $ticket = null;

        if ($ticketId) {
            $ticket = $event->tickets()->where('id', $ticketId)->first();
            if (! $ticket) {
                throw new ApiException('Selected ticket is invalid for this event', 400);
            }
        } else {
            $ticket = $event->tickets()->first();
            $ticketId = $ticket?->id;
        }

        if ($ticket) {
            if (! $ticket->is_access_open) {
                throw new ApiException('Registration for this ticket is closed.', 422);
            }

            if ($ticket->quantity !== null && $ticket->sold_count >= $ticket->quantity) {
                throw new ApiException('Selected ticket is sold out', 400);
            }

            if ($ticket->access_code_enabled) {
                $providedCode = $data['access_code'] ?? null;
                if (! $providedCode || $providedCode !== $ticket->access_code) {
                    throw new ApiException('Invalid ticket access code', 400);
                }
            }
        }

        $attendeeData = $data['attendee_data'] ?? [];
        $requiredInfo = $event->required_attendee_info;

        if (! empty($requiredInfo) && is_array($requiredInfo)) {
            $errors = [];

            foreach ($requiredInfo as $info) {
                $key = $info['key'] ?? null;
                $label = $info['label'] ?? $key;

                if (! $key) {
                    continue;
                }

                $value = $attendeeData[$key] ?? null;

                if ($value === null || $value === '' || (is_array($value) && empty($value))) {
                    $errors["attendee_data.{$key}"] = ["The {$label} field is required."];
                }
            }

            if (! empty($errors)) {
                throw ValidationException::withMessages($errors);
            }
        }

        $ticketPrice = (float) ($ticket?->price ?? 0);
        $discountAmount = 0.0;
        $appliedPromo = null;

        if (! empty($data['promo_code'])) {
            $appliedPromo = $this->promoCodes->resolveForEvent((string) $data['promo_code'], $event);
            $discountAmount = $this->promoCodes->discountFor($appliedPromo, $ticketPrice);
        }

        $finalPrice = max(0.0, $ticketPrice - $discountAmount);
        $isFree = $ticket ? ((bool) $ticket->is_free || $finalPrice <= 0) : true;
        $checkoutToken = 'EVT-'.now()->format('Ymd').'-'.Str::upper(Str::random(8));

        $bibNumber = $existing?->bib_number;

        if ($isFree) {
            if ($appliedPromo && ! $this->promoCodes->claimUse($appliedPromo)) {
                throw new ApiException('This promo code has reached its usage limit.', 422);
            }

            $attendeeData['payment_method'] = 'free';
            $attendeeData['payment_status'] = 'paid';
            $attendeeData['subtotal'] = number_format($ticketPrice, 2, '.', '');
            $attendeeData['discount_amount'] = number_format($discountAmount, 2, '.', '');
            $attendeeData['total'] = number_format($finalPrice, 2, '.', '');
            if ($appliedPromo) {
                $attendeeData['promo_code'] = $appliedPromo->code;
                $attendeeData['promo_code_id'] = $appliedPromo->id;
            }

            $attendee = $this->saveAttendee($event, $user, $bibNumber, [
                'event_ticket_id' => $ticketId,
                'race_status' => 'registered',
                'attendee_data' => $attendeeData,
                'registered_at' => now(),
            ]);

            if ($ticketId) {
                $event->tickets()->where('id', $ticketId)->increment('sold_count');
            }

            // Award points assigned to the event/ticket
            $pointsToAward = (int) ($event->points ?? $event->points_reward ?? $event->reward_points ?? $ticket?->points ?? $ticket?->points_reward ?? 0);
            if ($pointsToAward > 0) {
                $user->increment('points_balance', $pointsToAward);
                $user->increment('lifetime_points', $pointsToAward);
            }

            EventJoined::dispatch($attendee);

            return [
                'slug' => $event->slug,
                'is_joined' => true,
                'payment_required' => false,
                'bib_number' => $attendee->bib_number,
                'points_earned' => $pointsToAward,
                'points_balance' => (int) $user->fresh()->points_balance,
                'discount_amount' => number_format($discountAmount, 2, '.', ''),
                'final_price' => number_format($finalPrice, 2, '.', ''),
            ];
        }

        $attendeeData['payment_method'] = 'stripe';
        $attendeeData['payment_status'] = 'pending';
        $attendeeData['checkout_token'] = $checkoutToken;
        $attendeeData['subtotal'] = number_format($ticketPrice, 2, '.', '');
        $attendeeData['discount_amount'] = number_format($discountAmount, 2, '.', '');
        $attendeeData['total'] = number_format($finalPrice, 2, '.', '');
        if ($appliedPromo) {
            $attendeeData['promo_code'] = $appliedPromo->code;
            $attendeeData['promo_code_id'] = $appliedPromo->id;
        }

        $attendee = $this->saveAttendee($event, $user, $bibNumber, [
            'event_ticket_id' => $ticketId,
            'race_status' => 'pending_payment',
            'attendee_data' => $attendeeData,
            'registered_at' => null,
        ]);

        // Reuse the attendee's open PaymentIntent so retries never create a
        // second payable charge for the same registration.
        $amountInCents = (int) round($finalPrice * 100);
        $paymentIntent = $this->reusablePaymentIntent($existing, $amountInCents)
            ?? $this->stripe->createPaymentIntent([
                'amount' => $amountInCents,
                'currency' => 'usd',
                'automatic_payment_methods' => ['enabled' => true],
                'metadata' => [
                    'type' => 'event_registration',
                    'checkout_token' => $checkoutToken,
                    'attendee_id' => (string) $attendee->id,
                    'event_id' => (string) $event->id,
                    'ticket_id' => (string) ($ticketId ?? ''),
                    'user_id' => (string) $user->id,
                    'promo_code_id' => (string) ($appliedPromo?->id ?? ''),
                    'total' => number_format($finalPrice, 2, '.', ''),
                ],
                'description' => "Event Registration #{$event->slug} (Attendee #{$attendee->id})",
            ]);

        $attendee->update([
            'attendee_data' => array_merge($attendee->attendee_data ?? [], [
                'payment_intent_id' => $paymentIntent->id,
            ]),
        ]);

        return [
            'checkout_token' => $checkoutToken,
            'payment_method' => 'stripe',
            'subtotal' => number_format($ticketPrice, 2, '.', ''),
            'discount_amount' => number_format($discountAmount, 2, '.', ''),
            'total' => number_format($finalPrice, 2, '.', ''),
            'client_secret' => $paymentIntent->client_secret,
            'payment_intent_id' => $paymentIntent->id,
            'publishable_key' => $this->stripe->publishableKey(),
            'slug' => $event->slug,
            'attendee_id' => $attendee->id,
            'is_joined' => false,
            'payment_required' => true,
            'items' => [[
                'event_slug' => $event->slug,
                'ticket_id' => $ticket?->id,
                'name' => $event->title.' - '.($ticket?->name ?? 'Event Ticket'),
                'sku' => 'EVT-'.strtoupper($event->slug),
                'unit_price' => number_format($ticketPrice, 2, '.', ''),
                'quantity' => 1,
                'line_total' => number_format($ticketPrice, 2, '.', ''),
            ]],
        ];
    }

    /**
     * Called by the app after the Stripe payment sheet closes. Stripe is asked
     * directly whether this participant's payment succeeded, so registration
     * does not depend on the webhook arriving first. Safe to call repeatedly.
     */
    public function confirmPayment(string $slug, string $paymentIntentId): array
    {
        $event = Event::query()->where('slug', $slug)->firstOrFail();
        /** @var User $user */
        $user = Auth::user();

        $attendee = EventAttendee::query()
            ->where('event_id', $event->id)
            ->where('user_id', $user->id)
            ->first();

        if (! $attendee) {
            throw new ApiException('You have not started registration for this event.', 404);
        }

        if ($attendee->race_status === 'pending_payment') {
            if (($attendee->attendee_data['payment_intent_id'] ?? null) !== $paymentIntentId) {
                throw new ApiException('This payment does not belong to your registration.', 422);
            }

            $paymentIntent = $this->stripe->retrievePaymentIntent($paymentIntentId);
            $expectedCents = (int) round(((float) ($attendee->attendee_data['total'] ?? 0)) * 100);

            if ((string) ($paymentIntent->metadata['attendee_id'] ?? '') !== (string) $attendee->id
                || (int) $paymentIntent->amount !== $expectedCents) {
                Log::warning("Payment {$paymentIntentId} does not match attendee {$attendee->id}.");

                throw new ApiException('This payment does not belong to your registration.', 422);
            }

            if ($paymentIntent->status === 'succeeded') {
                $promoCodeId = (int) ($paymentIntent->metadata['promo_code_id'] ?? 0);
                $this->markAttendeeAsRegistered($attendee, $promoCodeId > 0 ? $promoCodeId : null);
            } elseif ($paymentIntent->status !== 'processing') {
                throw new ApiException('Payment was not completed.', 402);
            }
        }

        $attendee->refresh();
        $isJoined = $attendee->race_status !== 'pending_payment';

        return [
            'slug' => $event->slug,
            'attendee_id' => $attendee->id,
            'is_joined' => $isJoined,
            // "processing" means Stripe accepted the payment but has not
            // settled it; the webhook completes the registration.
            'payment_status' => $isJoined ? 'paid' : 'processing',
            'race_status' => $attendee->race_status,
            'bib_number' => $attendee->bib_number,
        ];
    }

    private function reusablePaymentIntent(?EventAttendee $existing, int $amountInCents): ?PaymentIntent
    {
        $paymentIntentId = $existing?->attendee_data['payment_intent_id'] ?? null;
        if (! $paymentIntentId) {
            return null;
        }

        $paymentIntent = $this->stripe->retrievePaymentIntent($paymentIntentId);
        $reusable = in_array($paymentIntent->status, ['requires_payment_method', 'requires_confirmation', 'requires_action'], true)
            && (int) $paymentIntent->amount === $amountInCents;

        return $reusable ? $paymentIntent : null;
    }

    public function handleStripeWebhook(string $payload, string $sigHeader): array
    {
        $webhookSecret = (string) config('services.stripe.webhook_secret');

        if ($webhookSecret === '') {
            Log::error('Stripe webhook rejected: STRIPE_WEBHOOK_SECRET is not configured.');

            throw new ApiException('Stripe webhook is not configured', 503);
        }

        // Every environment verifies the signature. For local testing, use the
        // whsec_ secret printed by `stripe listen` as STRIPE_WEBHOOK_SECRET.
        try {
            $event = Webhook::constructEvent($payload, $sigHeader, $webhookSecret);
        } catch (\UnexpectedValueException|SignatureVerificationException $e) {
            Log::warning('Stripe webhook rejected: '.$e->getMessage());

            throw new ApiException('Invalid webhook signature', 400);
        }

        // A completed Checkout Session is not necessarily paid (e.g. delayed
        // payment methods). Only act on it once Stripe reports it as paid.
        if (($event->type ?? null) === 'checkout.session.completed'
            && ($event->data->object->payment_status ?? null) !== 'paid') {
            return [
                'event_type' => $event->type,
                'handled' => false,
                'reason' => 'payment_not_completed',
            ];
        }

        // Conditionally pass to Shop / Ecommerce module if event belongs to a shop order
        if ($this->isShopOrderEvent($event)) {
            app(CheckoutService::class)->handleStripeWebhookEvent($event);

            return [
                'event_type' => $event->type ?? 'unknown',
                'module' => 'shop',
                'handled' => true,
            ];
        }

        if (in_array($event->type, ['checkout.session.completed', 'payment_intent.succeeded', 'charge.succeeded'])) {
            $dataObject = $event->data->object ?? null;
            $metadata = $dataObject->metadata ?? null;
            $attendeeId = $metadata->attendee_id ?? null;
            $promoCodeId = (int) ($metadata->promo_code_id ?? 0);

            if ($attendeeId) {
                $attendee = EventAttendee::query()->find($attendeeId);
                if ($attendee) {
                    $this->markAttendeeAsRegistered($attendee, $promoCodeId > 0 ? $promoCodeId : null);
                }
            }
        }

        return [
            'event_type' => $event->type ?? 'unknown',
            'handled' => true,
        ];
    }

    private function isShopOrderEvent(mixed $event): bool
    {
        $dataObject = $event->data->object ?? null;
        if (! $dataObject) {
            return false;
        }

        $metadata = $dataObject->metadata ?? null;
        if (! $metadata) {
            return false;
        }

        return ($metadata->type ?? null) === 'shop_order'
            || ! empty($metadata->order_uid)
            || ! empty($metadata->order_id);
    }

    /**
     * Registers a paid attendee exactly once. The app's confirm call and the
     * Stripe webhook can arrive together, so the row is locked and re-checked.
     */
    private function markAttendeeAsRegistered(EventAttendee $attendee, ?int $promoCodeId = null): void
    {
        $registered = DB::transaction(function () use ($attendee, $promoCodeId): ?EventAttendee {
            $attendee = EventAttendee::query()->lockForUpdate()->find($attendee->id);
            if (! $attendee || $attendee->race_status === 'registered') {
                return null;
            }

            $data = $attendee->attendee_data ?? [];
            $data['payment_status'] = 'paid';
            $data['paid_at'] = now()->toIso8601String();

            if ($promoCodeId && empty($data['promo_code_id'])) {
                $data['promo_code_id'] = $promoCodeId;
                $pCode = PromoCode::find($promoCodeId);
                if ($pCode) {
                    $data['promo_code'] = $pCode->code;
                }
            }

            $updatePayload = [
                'race_status' => 'registered',
                'attendee_data' => $data,
                'registered_at' => now(),
            ];

            if ($attendee->event?->auto_assign_race_bib && empty($attendee->bib_number)) {
                Event::query()->whereKey($attendee->event_id)->lockForUpdate()->first();
                $updatePayload['bib_number'] = $this->getNextBibNumber($attendee->event);
            }

            $attendee->update($updatePayload);

            if ($attendee->event_ticket_id) {
                $attendee->event?->tickets()->where('id', $attendee->event_ticket_id)->increment('sold_count');
            }

            if ($promoCodeId) {
                PromoCode::query()->where('id', $promoCodeId)->increment('used_count');
            }

            // Award points assigned to the event/ticket
            $event = $attendee->event ?? Event::find($attendee->event_id);
            $ticket = $attendee->ticket ?? ($attendee->event_ticket_id ? $event?->tickets()->find($attendee->event_ticket_id) : null);
            $user = $attendee->user ?? User::find($attendee->user_id);

            $pointsToAward = (int) ($event?->points ?? $event?->points_reward ?? $event?->reward_points ?? $ticket?->points ?? $ticket?->points_reward ?? 0);
            if ($user && $pointsToAward > 0) {
                $user->increment('points_balance', $pointsToAward);
                $user->increment('lifetime_points', $pointsToAward);
            }

            return $attendee;
        });

        if ($registered) {
            EventJoined::dispatch($registered);
        }
    }

    /**
     * Saves the attendee with the event row locked, so two runners joining at
     * the same moment never receive the same automatic bib.
     *
     * @param  array<string, mixed>  $values
     */
    private function saveAttendee(Event $event, User $user, ?string $bibNumber, array $values): EventAttendee
    {
        return DB::transaction(function () use ($event, $user, $bibNumber, $values): EventAttendee {
            Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

            if ($event->auto_assign_race_bib && empty($bibNumber)) {
                $bibNumber = $this->getNextBibNumber($event);
            }

            return EventAttendee::updateOrCreate(
                ['event_id' => $event->id, 'user_id' => $user->id],
                [...$values, 'bib_number' => $bibNumber],
            );
        });
    }

    private function getNextBibNumber(Event $event): string
    {
        // Works on every database: only all-digit bibs count, so custom bibs
        // such as "A12" never break the sequence.
        $maxBib = EventAttendee::query()
            ->where('event_id', $event->id)
            ->whereNotNull('bib_number')
            ->pluck('bib_number')
            ->filter(fn (mixed $bib): bool => is_string($bib) && ctype_digit($bib))
            ->map(fn (string $bib): int => (int) $bib)
            ->max();

        return (string) ($maxBib ? $maxBib + 1 : 101);
    }

    public function leave(string $slug): array
    {
        $event = Event::query()->where('slug', $slug)->firstOrFail();
        $user = Auth::user();

        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        return DB::transaction(function () use ($event, $user): array {
            Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $attendee = EventAttendee::query()
                ->where('event_id', $event->id)
                ->where('user_id', $user->id)
                ->first();

            if (! $attendee) {
                throw new ApiException('Not joined this event', 400);
            }

            // A paid registration holds the payment record, so the runner
            // cannot drop it themselves; the organizer decides on refunds.
            $payment = $attendee->attendee_data ?? [];
            $paid = $attendee->race_status !== 'pending_payment'
                && ($payment['payment_method'] ?? null) === 'stripe'
                && ($payment['payment_status'] ?? null) === 'paid'
                && (float) ($payment['total'] ?? 0) > 0;
            if ($paid) {
                throw new ApiException("Paid registrations can't be cancelled in the app. Contact the organizer about a refund.", 422);
            }

            $this->ensureTimedRunnerCanBeRemoved($event, $attendee);
            $ticketId = $attendee->event_ticket_id;
            $wasRegistered = $attendee->race_status !== 'pending_payment';
            $attendee->delete();

            if ($ticketId && $wasRegistered) {
                $event->tickets()
                    ->where('id', $ticketId)
                    ->where('sold_count', '>', 0)
                    ->decrement('sold_count');
            }

            return ['slug' => $event->slug, 'is_joined' => false];
        });
    }

    public function removeParticipant(string $slug, int $participantId): array
    {
        $event = Event::query()->where('slug', $slug)->firstOrFail();
        $user = Auth::user();

        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $organizationId = Organization::query()->where('owner_id', $user->id)->value('id');
        $isOrganizer = $organizationId && (int) $event->organization_id === (int) $organizationId;
        $isAdmin = $user->hasAnyRole(['admin', 'super-admin']);

        if (! $isOrganizer && ! $isAdmin) {
            throw new ApiException('Unauthorized to manage participants for this event', 403);
        }

        return DB::transaction(function () use ($event, $participantId): array {
            Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $attendee = EventAttendee::query()
                ->where('event_id', $event->id)
                ->where(function ($q) use ($participantId) {
                    $q->where('id', $participantId)
                        ->orWhere('user_id', $participantId);
                })
                ->first();

            if (! $attendee) {
                throw new ApiException('Participant not found for this event', 404);
            }

            $this->ensureTimedRunnerCanBeRemoved($event, $attendee);
            $ticketId = $attendee->event_ticket_id;
            $wasRegistered = $attendee->race_status !== 'pending_payment';
            $attendee->delete();

            if ($ticketId && $wasRegistered) {
                $event->tickets()
                    ->where('id', $ticketId)
                    ->where('sold_count', '>', 0)
                    ->decrement('sold_count');
            }

            return [
                'event_slug' => $event->slug,
                'removed' => true,
                'total_participants' => $event->attendees()->where('race_status', '!=', 'pending_payment')->count(),
            ];
        });
    }

    private function ensureTimedRunnerCanBeRemoved(Event $event, EventAttendee $attendee): void
    {
        $session = $event->raceSession()->first();
        if ($session?->results_revision !== null && (
            (int) $attendee->race_session_id === (int) $session->id
            || ($session->status === 'prepared' && in_array($attendee->id, array_column($session->timing_plan['roster'] ?? [], 'id'), true))
        )) {
            throw new ApiException('This runner is on the timing roster. Use results review to update their race status.', 409);
        }
    }

    public function update(string $slug, array $data): Event
    {
        $event = Event::query()->where('slug', $slug)->firstOrFail();

        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $isAdmin = $user->hasRole('admin');

        if (! $isAdmin) {
            if (! $event->organization || $event->organization->owner_id !== $user->id) {
                abort(403, 'Unauthorized action.');
            }
        }

        try {
            return DB::transaction(function () use ($event, $data) {
                $requiredAttendeeInfo = [];
                $questions = [
                    'question_first_name' => ['key' => 'first_name', 'label' => 'First Name', 'type' => 'text'],
                    'question_last_name' => ['key' => 'last_name', 'label' => 'Last Name', 'type' => 'text'],
                    'question_email' => ['key' => 'email', 'label' => 'Email', 'type' => 'email'],
                    'question_phone_number' => ['key' => 'phone_number', 'label' => 'Phone Number', 'type' => 'phone'],
                    'question_gender' => ['key' => 'gender', 'label' => 'Gender', 'type' => 'select', 'options' => ['Male', 'Female']],
                    'question_age' => ['key' => 'age', 'label' => 'Age', 'type' => 'number'],
                    'question_date_of_birth' => ['key' => 'date_of_birth', 'label' => 'Date of Birth', 'type' => 'date'],
                ];

                foreach ($questions as $inputKey => $field) {
                    if (isset($data[$inputKey]) && filter_var($data[$inputKey], FILTER_VALIDATE_BOOLEAN)) {
                        $requiredAttendeeInfo[] = $field;
                    }
                }

                if (! empty($data['question_custome']) && is_array($data['question_custome'])) {
                    foreach ($data['question_custome'] as $index => $customQ) {
                        $requiredAttendeeInfo[] = [
                            'key' => 'custom_'.($index + 1),
                            'label' => $customQ,
                            'type' => 'text',
                        ];
                    }
                }

                $updateData = [];

                if (isset($data['event_title'])) {
                    $updateData['title'] = $data['event_title'];
                }

                if (isset($data['event_type'])) {
                    $updateData['type'] = $data['event_type'];
                }

                if (! empty($data['event_category_slug'])) {
                    $updateData['category_id'] = Category::query()->where('slug', $data['event_category_slug'])->value('id');
                } elseif (isset($data['event_category_id'])) {
                    $updateData['category_id'] = $data['event_category_id'];
                }

                if (isset($data['location'])) {
                    $updateData['location_name'] = $data['location'];
                }

                if (isset($data['description'])) {
                    $updateData['description'] = $data['description'];
                }

                if (isset($data['auto_assign_race_bib'])) {
                    $updateData['auto_assign_race_bib'] = filter_var($data['auto_assign_race_bib'], FILTER_VALIDATE_BOOLEAN);
                }

                if (isset($data['event_visibility'])) {
                    $updateData['visibility'] = $data['event_visibility'];
                }

                if (isset($data['event_status'])) {
                    $updateData['status'] = $data['event_status'];
                }

                if (isset($data['event_start_date'])) {
                    $updateData['start_date'] = $data['event_start_date'];
                }

                if (isset($data['event_end_date'])) {
                    $updateData['end_date'] = $data['event_end_date'];
                }

                if (! empty($requiredAttendeeInfo)) {
                    $updateData['required_attendee_info'] = $requiredAttendeeInfo;
                }

                if (isset($data['event_remainder'])) {
                    $updateData['reminder'] = (int) $data['event_remainder'];
                }

                if (isset($data['event_repeat_on'])) {
                    $updateData['has_recurrence'] = ! empty($data['event_repeat_on']);
                }

                if (isset($data['cover_photo']) && $data['cover_photo'] instanceof UploadedFile) {
                    $updateData['cover_url'] = $data['cover_photo']->store('events/covers', 'public');
                }

                if (isset($data['latitude'])) {
                    $updateData['latitude'] = $data['latitude'];
                }

                if (isset($data['longitude'])) {
                    $updateData['longitude'] = $data['longitude'];
                }

                if (isset($data['distance_meters'])) {
                    $updateData['distance_meters'] = $data['distance_meters'];
                }

                if (array_key_exists('sections', $data)) {
                    $existingSections = $event->getRawOriginal('sections');
                    if (is_string($existingSections)) {
                        $existingSections = json_decode($existingSections, true);
                    }
                    if (! is_array($existingSections)) {
                        $existingSections = [];
                    }

                    $sectionsData = [];
                    if (is_array($data['sections'])) {
                        foreach ($data['sections'] as $index => $section) {
                            $existingSection = $existingSections[$index] ?? [];

                            $sectionImageUrl = $section['image_url'] ?? ($existingSection['image_url'] ?? null);

                            // Handle optional image upload per section
                            if (isset($section['image']) && $section['image'] instanceof UploadedFile) {
                                $sectionImageUrl = $section['image']->store('events/sections', 'public');
                            }

                            $sectionsData[] = [
                                'title' => $section['title'] ?? ($existingSection['title'] ?? null),
                                'description' => $section['description'] ?? ($existingSection['description'] ?? null),
                                'image_url' => $sectionImageUrl,
                            ];
                        }
                    }
                    $updateData['sections'] = $sectionsData;
                }

                $event->update($updateData);

                if (! empty($data['tickets'])) {
                    $this->syncTickets($event, $data['tickets']);
                } elseif (! empty($data['ticket_name']) || isset($data['ticket_price']) || isset($data['is_free']) || isset($data['ticket_total_quantity'])) {
                    $existingTicket = $event->tickets()->first();
                    $event->tickets()->updateOrCreate(
                        ['id' => $existingTicket?->id],
                        [
                            'name' => ! empty($data['ticket_name']) ? $data['ticket_name'] : ($existingTicket?->name ?? 'General Ticket'),
                            'price' => $data['ticket_price'] ?? ($existingTicket?->price ?? 0),
                            'quantity' => $data['ticket_total_quantity'] ?? ($existingTicket?->quantity ?? null),
                            'is_free' => isset($data['is_free']) ? filter_var($data['is_free'], FILTER_VALIDATE_BOOLEAN) : ($existingTicket?->is_free ?? false),
                            'is_access_open' => isset($data['ticket_accessibility_open']) ? filter_var($data['ticket_accessibility_open'], FILTER_VALIDATE_BOOLEAN) : ($existingTicket?->is_access_open ?? true),
                            'access_code_enabled' => isset($data['has_access_code']) ? filter_var($data['has_access_code'], FILTER_VALIDATE_BOOLEAN) : ($existingTicket?->access_code_enabled ?? false),
                            'access_code' => $data['access_code'] ?? ($existingTicket?->access_code ?? null),
                            'min_per_user' => $data['min_per_user'] ?? ($existingTicket?->min_per_user ?? 1),
                            'max_per_user' => $data['max_per_user'] ?? ($existingTicket?->max_per_user ?? 10),
                        ]
                    );
                }

                return $event->load('tickets');
            });
        } catch (\Exception $e) {
            Log::error('EventService::update error', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Makes the event's tickets match the organizer's list: listed ids are
     * updated, rows without an id are added, and tickets left out are
     * removed unless runners already hold them.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function syncTickets(Event $event, array $rows): void
    {
        $flag = fn (mixed $value, bool $default): bool => $value === null || $value === ''
            ? $default
            : filter_var($value, FILTER_VALIDATE_BOOLEAN);
        $existing = $event->tickets()->get()->keyBy('id');
        $kept = [];

        foreach (array_values($rows) as $row) {
            $isFree = $flag($row['is_free'] ?? null, false);
            $codeOn = $flag($row['access_code_enabled'] ?? null, false);
            $values = [
                'name' => trim((string) $row['name']),
                'is_free' => $isFree,
                'price' => $isFree ? 0 : (float) ($row['price'] ?? 0),
                'quantity' => (int) $row['quantity'],
                'is_access_open' => $flag($row['is_access_open'] ?? null, true),
                'access_code_enabled' => $codeOn,
                'access_code' => $codeOn ? trim((string) ($row['access_code'] ?? '')) : null,
                'min_per_user' => (int) ($row['min_per_user'] ?? 1),
                'max_per_user' => (int) ($row['max_per_user'] ?? 10),
            ];

            $ticket = isset($row['id']) ? $existing->get((int) $row['id']) : null;
            if ($ticket) {
                $ticket->update($values);
            } else {
                $ticket = $event->tickets()->create($values);
            }
            $kept[] = $ticket->id;
        }

        foreach ($existing->except($kept) as $ticket) {
            $held = $ticket->sold_count > 0
                || EventAttendee::query()->where('event_ticket_id', $ticket->id)->exists();
            if ($held) {
                throw new ApiException("\"{$ticket->name}\" already has runners, so it can't be removed. Close it instead.", 422);
            }
            $ticket->delete();
        }
    }

    public function delete(string $slug): bool
    {
        $event = Event::query()->where('slug', $slug)->firstOrFail();

        /** @var User|null $user */
        $user = request()->user('api') ?? auth('api')->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $isAdmin = $user->hasRole('admin');

        if (! $isAdmin) {
            if (! $event->organization || $event->organization->owner_id !== $user->id) {
                abort(403, 'Unauthorized action.');
            }
        }

        return (bool) $event->delete();
    }
}
