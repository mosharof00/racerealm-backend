<?php

namespace App\Models;

use App\Concerns\HasShareLink;
use App\Concerns\HasStorageUrl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Event extends Model
{
    use HasShareLink, HasStorageUrl, SoftDeletes;

    protected $fillable = [
        'organization_id',
        'title',
        'slug',
        'description',
        'type',
        'category_id',
        'distance_meters',
        'start_date',
        'end_date',
        'location_name',
        'latitude',
        'longitude',
        'cover_url',
        'auto_assign_race_bib',
        'status',
        'visibility',
        'required_attendee_info',
        'reminder',
        'has_recurrence',
        'sections',
        'is_featured',
        'race_categories',
        'category_exclude_top',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'datetime',
            'end_date' => 'datetime',
            'auto_assign_race_bib' => 'boolean',
            'has_recurrence' => 'boolean',
            'is_featured' => 'boolean',
            'required_attendee_info' => 'array',
            'distance_meters' => 'string',
            'latitude' => 'string',
            'longitude' => 'string',
            'sections' => 'array',
            'race_categories' => 'array',
            'category_exclude_top' => 'integer',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(EventTicket::class);
    }

    public function attendees(): HasMany
    {
        return $this->hasMany(EventAttendee::class);
    }

    public function raceSession(): HasOne
    {
        return $this->hasOne(RaceSession::class);
    }

    public function getCoverUrlAttribute(?string $value): ?string
    {
        return $this->resolveStorageUrl($value);
    }

    public function getSectionsAttribute(mixed $value): array
    {
        if (is_string($value)) {
            $raw = json_decode($value, true);
        } else {
            $raw = $value;
        }

        if (! is_array($raw)) {
            return [];
        }

        foreach ($raw as &$section) {
            if (isset($section['image_url']) && ! empty($section['image_url'])) {
                $section['image_url'] = $this->resolveStorageUrl($section['image_url']);
            }
        }

        return $raw;
    }
}
