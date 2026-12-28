<?php

namespace App\Models;

use App\Concerns\HasShareLink;
use App\Concerns\HasStorageUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Challenge extends Model
{
    use HasShareLink;
    use HasStorageUrl;

    protected $fillable = [
        'club_id',
        'slug',
        'title',
        'description',
        'goal_type',
        'goal_value',
        'thumbnail_url',
        'start_date',
        'end_date',
    ];

    protected function casts(): array
    {
        return [
            'goal_value' => 'string',
            'start_date' => 'datetime',
            'end_date' => 'datetime',
        ];
    }

    public function getThumbnailUrlAttribute(?string $value): ?string
    {
        return $this->resolveStorageUrl($value);
    }

    /** Leaves out challenges of clubs that were removed. */
    public function scopeOutsideRemovedClubs(Builder $query): void
    {
        $query->whereHas('club');
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ChallengeParticipant::class);
    }
}
