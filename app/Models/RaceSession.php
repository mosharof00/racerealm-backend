<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RaceSession extends Model
{
    protected $fillable = [
        'event_id',
        'run_key',
        'started_by',
        'status',
        'started_at',
        'ended_at',
        'timing_plan',
        'clock_adjustment_ms',
        'results_revision',
        'results_published_at',
        'published_results',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'timing_plan' => 'array',
            'clock_adjustment_ms' => 'integer',
            'results_revision' => 'integer',
            'results_published_at' => 'datetime',
            'published_results' => 'array',
        ];
    }

    public function hasTimingDevice(?string $deviceId): bool
    {
        return $deviceId !== null && isset($this->timing_plan['devices'][$deviceId]);
    }

    public function timingDeviceIsReady(string $deviceId): bool
    {
        return $this->timing_plan['devices'][$deviceId] ?? false;
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function attendees(): HasMany
    {
        return $this->hasMany(EventAttendee::class);
    }
}
