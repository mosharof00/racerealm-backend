<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'activity_logs';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'client_uuid',
        'activity_type',
        'distance_meters',
        'duration_seconds',
        'calories_burned',
        'steps',
        'start_time',
        'end_time',
        'start_location',
        'end_location',
        'route_geometry',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'distance_meters' => 'string',
            'duration_seconds' => 'integer',
            'calories_burned' => 'integer',
            'steps' => 'integer',
            'start_time' => 'datetime',
            'end_time' => 'datetime',
            'route_geometry' => 'array',
        ];
    }

    /**
     * Get the user that owns the activity log.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
