<?php

namespace App\Events;

use App\Models\EventAttendee;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class EventJoined
{
    use Dispatchable, SerializesModels;

    public function __construct(public EventAttendee $attendee) {}
}
