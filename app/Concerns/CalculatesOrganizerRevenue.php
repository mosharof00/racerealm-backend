<?php

namespace App\Concerns;

use App\Models\EventAttendee;

trait CalculatesOrganizerRevenue
{
    /**
     * Calculate total revenue earned from organizer events.
     *
     * @param  array<int>|int  $eventIds
     */
    public function calculateTotalRevenue(array|int $eventIds): string
    {
        $ids = is_array($eventIds) ? $eventIds : [$eventIds];

        if (empty($ids)) {
            return '0.00';
        }

        $attendees = EventAttendee::query()
            ->whereIn('event_id', $ids)
            ->where('race_status', '!=', 'pending_payment')
            ->with('ticket')
            ->get();

        $totalRevenue = 0.0;

        foreach ($attendees as $attendee) {
            $data = $attendee->attendee_data ?? [];
            if (isset($data['total']) && is_numeric($data['total'])) {
                $totalRevenue += (float) $data['total'];
            } elseif ($attendee->ticket && is_numeric($attendee->ticket->price)) {
                $totalRevenue += (float) $attendee->ticket->price;
            }
        }

        return number_format($totalRevenue, 2, '.', '');
    }

    /**
     * Calculate total gross sales price from organizer events.
     *
     * @param  array<int>|int  $eventIds
     */
    public function calculateTotalSell(array|int $eventIds): string
    {
        $ids = is_array($eventIds) ? $eventIds : [$eventIds];

        if (empty($ids)) {
            return '0.00';
        }

        $attendees = EventAttendee::query()
            ->whereIn('event_id', $ids)
            ->where('race_status', '!=', 'pending_payment')
            ->with('ticket')
            ->get();

        $totalSell = 0.0;

        foreach ($attendees as $attendee) {
            $data = $attendee->attendee_data ?? [];
            if (isset($data['subtotal']) && is_numeric($data['subtotal'])) {
                $totalSell += (float) $data['subtotal'];
            } elseif (isset($data['total']) && is_numeric($data['total'])) {
                $totalSell += (float) $data['total'];
            } elseif ($attendee->ticket && is_numeric($attendee->ticket->price)) {
                $totalSell += (float) $attendee->ticket->price;
            }
        }

        return number_format($totalSell, 2, '.', '');
    }
}
