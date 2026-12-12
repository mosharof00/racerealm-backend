<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Badge extends Model
{

    protected $fillable = [
        'title',
        'icon',
        'description',
        'sort_number',
        'trigger_rule',
        'condition',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'condition' => 'array',
            'sort_number' => 'integer',
        ];
    }

    public function getIconAttribute(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        if (filter_var($value, FILTER_VALIDATE_URL)) {
            return $value;
        }

        return asset(ltrim($value, '/'));
    }

    public function userBadges(): HasMany
    {
        return $this->hasMany(UserBadge::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_badges')
            ->withPivot(['status', 'progress', 'completed_at'])
            ->withTimestamps();
    }
}
