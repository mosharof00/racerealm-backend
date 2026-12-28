<?php

namespace App\Models;

use App\Concerns\HasShareLink;
use App\Concerns\HasStorageUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

class Post extends Model
{
    use HasShareLink, HasStorageUrl, SoftDeletes;

    protected $fillable = [
        'slug',
        'club_id',
        'author_id',
        'caption',
        'images',
        'video',
        'videos',
        'external_link',
        'post_date',
        'status',
        'pinned_at',
        'pinned_by',
        'likes_count',
        'comments_count',
    ];

    protected function casts(): array
    {
        return [
            'images' => 'array',
            'videos' => 'array',
            'post_date' => 'datetime',
            'pinned_at' => 'datetime',
            'likes_count' => 'integer',
            'comments_count' => 'integer',
        ];
    }

    public function getImagesAttribute(mixed $value): array
    {
        $raw = $value;
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_map(fn ($path) => $this->resolveStorageUrl($path), $raw));
    }

    public function getVideosAttribute(mixed $value): array
    {
        $raw = $value;
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_map(fn ($path) => $this->resolveStorageUrl($path), $raw));
    }

    public function getIsLikedAttribute(): bool
    {
        $userId = Auth::id();
        if (! $userId) {
            return false;
        }

        return $this->likes()->where('user_id', $userId)->exists();
    }

    /** Leaves out posts of clubs that were removed. */
    public function scopeOutsideRemovedClubs(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('club_id')->orWhereHas('club'));
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function pinnedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pinned_by');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(PostReport::class);
    }

    public function likes(): MorphMany
    {
        return $this->morphMany(Like::class, 'likeable');
    }
}
