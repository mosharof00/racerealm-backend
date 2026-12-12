<?php

namespace App\Models;

use App\Concerns\HasShareLink;
use App\Concerns\HasStorageUrl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Club extends Model
{
    use HasShareLink, HasStorageUrl, SoftDeletes;

    protected $fillable = [
        'organization_id',
        'name',
        'slug',
        'category_id',
        'location',
        'description',
        'avatar_url',
        'cover_url',
        'social_links',
    ];

    protected function casts(): array
    {
        return [
            'social_links' => 'array',
        ];
    }

    public function getAvatarUrlAttribute(?string $value): ?string
    {
        return $this->resolveStorageUrl($value);
    }

    public function getCoverUrlAttribute(?string $value): ?string
    {
        return $this->resolveStorageUrl($value);
    }

    public function getSocialLinksAttribute(mixed $value): array
    {
        $raw = $value;
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (! is_array($raw)) {
            $raw = $this->attributes['social_links'] ?? null;
            if (is_string($raw)) {
                $raw = json_decode($raw, true);
            }
        }

        if (! is_array($raw)) {
            return [];
        }

        $icons = [
            'website' => 'https://cdn-icons-png.flaticon.com/512/1006/1006771.png',
            'facebook' => 'https://cdn-icons-png.flaticon.com/512/733/733547.png',
            'instagram' => 'https://cdn-icons-png.flaticon.com/512/2111/2111463.png',
            'twitter' => 'https://cdn-icons-png.flaticon.com/512/3256/3256013.png',
            'x' => 'https://cdn-icons-png.flaticon.com/512/5969/5969020.png',
            'tiktok' => 'https://cdn-icons-png.flaticon.com/512/3046/3046124.png',
            'youtube' => 'https://cdn-icons-png.flaticon.com/512/1384/1384060.png',
        ];

        $mutated = [];
        foreach ($raw as $key => $url) {
            if (empty($url)) {
                continue;
            }
            $platform = strtolower($key);
            $mutated[] = [
                'platform' => $key,
                'url' => $url,
                'icon' => $icons[$platform] ?? 'https://cdn-icons-png.flaticon.com/512/1006/1006771.png',
            ];
        }

        return $mutated;
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(ClubMember::class)->where('status', 'approved');
    }

    public function pendingMembers(): HasMany
    {
        return $this->hasMany(ClubMember::class)->where('status', 'pending');
    }

    public function allMembers(): HasMany
    {
        return $this->hasMany(ClubMember::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function challenges(): HasMany
    {
        return $this->hasMany(Challenge::class);
    }
}
