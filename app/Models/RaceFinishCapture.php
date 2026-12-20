<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RaceFinishCapture extends Model
{
    protected $fillable = [
        'race_session_id',
        'run_key',
        'operation_id',
        'elapsed_ms',
        'original_attendee_id',
        'attendee_id',
        'device_id',
        'duplicate_of',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'elapsed_ms' => 'integer',
            'original_attendee_id' => 'integer',
            'attendee_id' => 'integer',
            'duplicate_of' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }
}
