<?php

namespace App\Models;

use App\Concerns\HasStorageUrl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Certificate extends Model
{
    use HasStorageUrl;

    protected $fillable = [
        'certificate_code',
        'user_id',
        'event_attendee_id',
        'event_id',
        'title',
        'file_url',
        'issued_at',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
        ];
    }

    public function getFileUrlAttribute(?string $value): ?string
    {
        return $this->resolveStorageUrl($value);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function eventAttendee(): BelongsTo
    {
        return $this->belongsTo(EventAttendee::class);
    }
}
