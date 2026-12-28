<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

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
        'race_category',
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

    public function resultName(): string
    {
        if (! empty($this->attendee_data['name'])) {
            $name = trim((string) $this->attendee_data['name']);
            if ($name !== '') {
                return $name;
            }
        }

        if (! empty($this->attendee_data['first_name'])) {
            $name = trim(($this->attendee_data['first_name'] ?? '').' '.($this->attendee_data['last_name'] ?? ''));
            if ($name !== '') {
                return $name;
            }
        }

        $u = $this->user;
        $name = $u ? trim(($u->first_name ?? '').' '.($u->last_name ?? '')) : '';

        if (empty($name) && $u) {
            $name = $u->username;
        }

        return $name ?: 'Participant';
    }

    public function resultElapsedMs(): ?int
    {
        return $this->recorded_time_ms ?? ($this->recorded_time === null ? null : (int) $this->recorded_time * 1000);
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

    public function resultSubmission(): HasOne
    {
        return $this->hasOne(RaceResultSubmission::class);
    }

    /** Runners whose time will come from the organizer, not from an approved virtual result. */
    public function scopeTimedByOrganizer(Builder $query): void
    {
        $query->whereDoesntHave('resultSubmission', fn (Builder $submission) => $submission->where('status', 'approved'));
    }

    public function raceSession(): BelongsTo
    {
        return $this->belongsTo(RaceSession::class);
    }
}
