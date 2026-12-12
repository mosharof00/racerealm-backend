<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventTicket;
use Illuminate\Http\Request;

class EventController extends Controller
{
    public function index(Request $request)
    {
        $events = Event::query()
            ->with('tickets')
            ->orderByDesc('created_at')
            ->paginate(15);

        return inertia('events/index', [
            'events' => $events,
        ]);
    }

    public function assignPoints(Request $request, EventTicket $ticket)
    {
        $validated = $request->validate([
            'points_awarded' => ['required', 'integer', 'min:0'],
        ]);

        $ticket->update([
            'points_awarded' => $validated['points_awarded'],
        ]);

        return back()->with('success', 'Points updated successfully.');
    }

    public function show(Event $event)
    {
        $event->load(['tickets', 'organization', 'category']);

        return inertia('events/show', [
            'event' => $event,
        ]);
    }

    public function toggleStatus(Event $event)
    {
        $event->update([
            'status' => $event->status === 'draft' ? 'publish' : 'draft',
        ]);

        return back()->with('success', 'Event status updated successfully.');
    }

    public function toggleFeature(Event $event)
    {
        $event->update([
            'is_featured' => ! $event->is_featured,
        ]);

        return back()->with('success', 'Event feature status updated successfully.');
    }

    public function destroy(Event $event)
    {
        $event->delete();

        return redirect()->route('events.index')->with('success', 'Event deleted successfully.');
    }
}
