<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Event\StoreEventRequest;
use App\Http\Requests\Api\Event\UpdateEventRequest;
use App\Models\Category;
use App\Services\EventService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EventController extends Controller
{
    public function __construct(private readonly EventService $eventService) {}

    public function categories(): JsonResponse
    {
        // Return event category list
        $categories = Category::select('slug', 'name')->get();

        return $this->success($categories, 'Event categories retrieved successfully');
    }

    public function create(StoreEventRequest $request): JsonResponse
    {
        $event = $this->eventService->create($request->validated());
        $returnData = [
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
            'latitude' => $event->latitude,
            'longitude' => $event->longitude,
            'cover_url' => $event->cover_url,
            'auto_assign_race_bib' => $event->auto_assign_race_bib,
            'status' => $event->status,
            'visibility' => $event->visibility,
            'required_attendee_info' => $event->required_attendee_info,
            'reminder' => $event->reminder,
            'has_recurrence' => $event->has_recurrence,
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
                'access_code' => $ticket->access_code,
                'min_per_user' => $ticket->min_per_user,
                'max_per_user' => $ticket->max_per_user,
                'sold_count' => $ticket->sold_count,
            ]),
            'total_participant' => $event->attendees_count,
            'complete_parcentage' => 0,
            'sections' => $event->sections,
        ];

        return $this->success($returnData, 'Event created successfully');
    }

    public function list(Request $request): JsonResponse
    {
        $params = $request->all();

        // Default scope based on role when not explicitly provided
        if (! isset($params['scope'])) {
            if ($request->user()?->hasRole('organizer')) {
                $params['scope'] = 'organizerself';
            } else {
                $params['scope'] = 'joined';
            }
        }

        return $this->success($this->eventService->list($params), 'Events retrieved successfully');
    }

    public function leaderboardEvents(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:255',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        return $this->success(
            $this->eventService->leaderboardEvents($filters),
            'Leaderboard events retrieved successfully'
        );
    }

    public function leaderboard(Request $request, string $slug): JsonResponse
    {
        if ($request->has('age_group')) {
            $rawAgeGroup = trim((string) $request->input('age_group'));
            if (in_array($rawAgeGroup, ['50', '50 ', '50 plus', '50_plus', '50-plus', '50+'], true)) {
                $request->merge(['age_group' => '50+']);
            }
        }

        $filters = $request->validate([
            'search' => 'nullable|string|max:255',
            'gender' => 'nullable|string|in:all,male,female,other',
            'age_group' => 'nullable|string|in:all,under_18,18-29,30-39,40-49,50+,50 ,50_plus,50-plus',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        if (! empty($filters['age_group']) && in_array($filters['age_group'], ['50', '50 ', '50 plus', '50_plus', '50-plus'], true)) {
            $filters['age_group'] = '50+';
        }

        return $this->success(
            $this->eventService->leaderboard($slug, $filters),
            'Event leaderboard retrieved successfully'
        );
    }

    public function show(string $slug): JsonResponse
    {
        $event = $this->eventService->show($slug);

        $data = [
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
            'latitude' => $event->latitude,
            'longitude' => $event->longitude,
            'cover_url' => $event->cover_url,
            'auto_assign_race_bib' => $event->auto_assign_race_bib,
            'status' => $event->status,
            'visibility' => $event->visibility,
            'required_attendee_info' => $event->required_attendee_info,
            'reminder' => $event->reminder,
            'has_recurrence' => $event->has_recurrence,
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
                'access_code' => $ticket->access_code,
                'min_per_user' => $ticket->min_per_user,
                'max_per_user' => $ticket->max_per_user,
                'sold_count' => $ticket->sold_count,
            ]),
            'total_participant' => $event->attendees_count,
            'complete_parcentage' => 0,
            'sections' => $event->sections,
        ];

        return $this->success($data, 'Event retrieved successfully');
    }

    public function participantShow(string $slug): JsonResponse
    {
        $data = $this->eventService->participantShow($slug);

        return $this->success($data, 'Event retrieved successfully');
    }

    public function organizerParticipants(Request $request, ?string $slug = null): JsonResponse
    {
        $filters = $request->validate([
            'query' => 'nullable|string',
            'race_status' => 'nullable|string',
            'ticket_id' => 'nullable|integer',
            'per_page' => 'nullable|integer|min:1|max:500',
            'event_slug' => 'nullable|string',
        ]);

        if ($slug) {
            $filters['event_slug'] = $slug;
        }

        $data = $this->eventService->organizerParticipants($filters);

        return $this->success($data, 'Event participants retrieved successfully');
    }

    public function join(Request $request, string $slug): JsonResponse
    {
        $validated = $request->validate([
            'ticket_id' => 'nullable|exists:event_tickets,id',
            'access_code' => 'nullable|string',
            'attendee_data' => 'nullable|array',
            'promo_code' => 'nullable|string',
        ]);

        $data = $this->eventService->join($slug, $validated);

        $message = ! empty($data['payment_required'])
            ? ($data['message'] ?? 'Stripe checkout session initialized successfully.')
            : 'Joined event successfully';

        return $this->success($data, $message);
    }

    public function leave(string $slug): JsonResponse
    {
        $data = $this->eventService->leave($slug);

        return $this->success($data, 'Left event successfully');
    }

    public function removeParticipant(Request $request, string $slug, ?int $participantId = null): JsonResponse
    {
        $targetId = $participantId ?? (int) ($request->input('participant_id'));

        if (! $targetId) {
            return $this->error('Participant ID is required', 400);
        }

        $data = $this->eventService->removeParticipant($slug, $targetId);

        return $this->success($data, 'Participant removed successfully');
    }

    public function demoPayment(Request $request): JsonResponse
    {
        $attendeeId = (int) $request->input('attendee_id');
        if (! $attendeeId) {
            return $this->error('Attendee ID is required', 400);
        }

        $data = $this->eventService->demoPayment($attendeeId);

        return $this->success($data, 'Payment processed successfully');
    }

    public function stripeSuccess(Request $request): RedirectResponse|JsonResponse
    {
        $sessionId = (string) $request->input('session_id', '');
        $attendeeId = (int) $request->input('attendee_id', 0);

        if (! $sessionId || ! $attendeeId) {
            if ($request->wantsJson()) {
                return $this->error('Invalid payment callback parameters', 400);
            }

            return redirect()->to('/');
        }

        $data = $this->eventService->handleStripeSuccess($sessionId, $attendeeId);

        if ($request->wantsJson()) {
            return $this->success($data, 'Payment completed successfully');
        }

        $redirectUrl = $data['redirect_url'] ?? url('/app/event/share/'.($data['event_slug'] ?? ''));

        return redirect()->away($redirectUrl);
    }

    public function stripeWebhook(Request $request): JsonResponse
    {
        $payload = $request->getContent();
        $sigHeader = (string) $request->header('Stripe-Signature', '');

        $data = $this->eventService->handleStripeWebhook($payload, $sigHeader);

        return $this->success($data, 'Webhook processed successfully');
    }

    public function update(UpdateEventRequest $request, string $slug): JsonResponse
    {
        $event = $this->eventService->update($slug, $request->validated());
        $returnData = [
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
            'latitude' => $event->latitude,
            'longitude' => $event->longitude,
            'cover_url' => $event->cover_url,
            'auto_assign_race_bib' => $event->auto_assign_race_bib,
            'status' => $event->status,
            'visibility' => $event->visibility,
            'required_attendee_info' => $event->required_attendee_info,
            'reminder' => $event->reminder,
            'has_recurrence' => $event->has_recurrence,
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
                'access_code' => $ticket->access_code,
                'min_per_user' => $ticket->min_per_user,
                'max_per_user' => $ticket->max_per_user,
                'sold_count' => $ticket->sold_count,
            ]),
            'total_participant' => $event->attendees_count,
            'complete_parcentage' => 0,
            'sections' => $event->sections,
        ];

        return $this->success($returnData, 'Event updated successfully');
    }

    public function delete(string $slug): JsonResponse
    {
        $this->eventService->delete($slug);

        return $this->success([], 'Event deleted successfully');
    }
}
