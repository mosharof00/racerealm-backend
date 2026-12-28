<?php

namespace App\Models;

use App\Concerns\HasStorageUrl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaceResultSubmission extends Model
{
    use HasStorageUrl;

    protected $fillable = [
        'event_id',
        'event_attendee_id',
        'activity_log_id',
        'source',
        'activity_type',
        'distance_meters',
        'duration_seconds',
        'performed_at',
        'photo_path',
        'status',
        'review_note',
        'reviewed_by',
        'reviewed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'distance_meters' => 'float',
            'duration_seconds' => 'integer',
            'performed_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function photoUrl(): ?string
    {
        return $this->resolveStorageUrl($this->photo_path);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function attendee(): BelongsTo
    {
        return $this->belongsTo(EventAttendee::class, 'event_attendee_id');
    }
}
