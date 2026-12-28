<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventAttendee;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;

class EventRegistrationController extends Controller
{
    public function index(Request $request): Response
    {
        $query = EventAttendee::query()
            ->with([
                'user:id,username,first_name,last_name,email,avatar_url',
                'event:id,title,slug,type,start_date,end_date,location_name',
                'ticket:id,event_id,name,price,is_free',
            ]);

        $search = $request->input('search');
        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('bib_number', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('username', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    })
                    ->orWhereHas('event', function ($eq) use ($search) {
                        $eq->where('title', 'like', "%{$search}%")
                            ->orWhere('slug', 'like', "%{$search}%");
                    });
            });
        }

        $eventId = $request->input('event_id');
        if (! empty($eventId)) {
            $query->where('event_id', $eventId);
        }

        $status = $request->input('status');
        if (! empty($status)) {
            $query->where('race_status', $status);
        }

        $registrations = $query->orderByDesc('created_at')->paginate(15)->withQueryString();

        $events = Event::query()
            ->select('id', 'title', 'slug')
            ->orderBy('title')
            ->get();

        return inertia('events/registrations/index', [
            'registrations' => $registrations,
            'events' => $events,
            'filters' => [
                'search' => $search ?? '',
                'event_id' => $eventId ?? '',
                'status' => $status ?? '',
            ],
        ]);
    }

    public function show(EventAttendee $attendee): Response
    {
        $attendee->load([
            'user:id,username,first_name,last_name,email,avatar_url,phone_number',
            'event:id,title,slug,type,start_date,end_date,location_name,description',
            'ticket:id,event_id,name,price,is_free,points_awarded',
        ]);

        return inertia('events/registrations/show', [
            'registration' => $attendee,
        ]);
    }

    public function updateStatus(Request $request, EventAttendee $attendee): RedirectResponse
    {
        $validated = $request->validate([
            'race_status' => ['required', 'string', 'in:pending_payment,registered,in_progress,completed,finished,dns,dnf,dsq'],
        ]);

        $newStatus = $validated['race_status'];
        $updateData = ['race_status' => $newStatus];

        if ($newStatus === 'registered' && ! $attendee->registered_at) {
            $updateData['registered_at'] = now();
            if ($attendee->event_ticket_id) {
                $attendee->event?->tickets()->where('id', $attendee->event_ticket_id)->increment('sold_count');
            }
        }

        $attendee->update($updateData);

        return back()->with('success', 'Registration status updated successfully.');
    }

    public function updateBib(Request $request, EventAttendee $attendee): RedirectResponse
    {
        $validated = $request->validate([
            'bib_number' => ['nullable', 'string', 'max:50'],
        ]);

        $attendee->update([
            'bib_number' => $validated['bib_number'] ?? null,
        ]);

        return back()->with('success', 'Bib number updated successfully.');
    }

    public function destroy(EventAttendee $attendee): RedirectResponse
    {
        $attendee->delete();

        return back()->with('success', 'Registration deleted successfully.');
    }
}
