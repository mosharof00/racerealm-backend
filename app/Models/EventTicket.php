<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventTicket extends Model
{
    protected $fillable = [
        'event_id',
        'name',
        'price',
        'quantity',
        'is_free',
        'is_access_open',
        'access_code_enabled',
        'access_code',
        'min_per_user',
        'max_per_user',
        'sold_count',
        'points_awarded',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'string',
            'is_free' => 'boolean',
            'is_access_open' => 'boolean',
            'access_code_enabled' => 'boolean',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
