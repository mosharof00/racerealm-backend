<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavedRoute extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'activity_type',
        'distance_meters',
        'geometry',
        'start_latitude',
        'start_longitude',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'distance_meters' => 'float',
            'geometry' => 'array',
            'start_latitude' => 'float',
            'start_longitude' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
