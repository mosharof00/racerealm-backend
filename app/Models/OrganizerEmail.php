<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrganizerEmail extends Model
{
    protected $fillable = [
        'user_id',
        'organization_id',
        'event_id',
        'audience_type',
        'audience_title',
        'subject',
        'message',
        'recipient_count',
        'status',
        'recipients_data',
    ];

    protected function casts(): array
    {
        return [
            'recipients_data' => 'array',
            'recipient_count' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
