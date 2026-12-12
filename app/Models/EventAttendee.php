<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventAttendee extends Model
{
    protected $fillable = [
        'event_id',
        'user_id',
        'event_ticket_id',
        'race_session_id',
        'bib_number',
        'race_status',
        'recorded_time',
        'recorded_time_ms',
        'attendee_data',
        'registered_at',
    ];

    protected function casts(): array
    {
        return [
            'attendee_data' => 'array',
            'recorded_time_ms' => 'integer',
            'registered_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(EventTicket::class, 'event_ticket_id');
    }

    public function eventTicket(): BelongsTo
    {
        return $this->ticket();
    }

    public function raceSession(): BelongsTo
    {
        return $this->belongsTo(RaceSession::class);
    }
}
