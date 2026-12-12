<?php

namespace App\Models;

use App\Concerns\HasShareLink;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PromoCode extends Model
{
    use HasShareLink, SoftDeletes;

    protected $fillable = [
        'organization_id',
        'name',
        'code',
        'slug',
        'discount_type',
        'discount_value',
        'max_uses',
        'used_count',
        'start_date',
        'end_date',
        'apply_to',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'string',
            'start_date' => 'datetime',
            'end_date' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function events(): BelongsToMany
    {
        return $this->belongsToMany(Event::class, 'event_promo_code');
    }

    public function isExpired(): bool
    {
        if ($this->end_date && $this->end_date->isPast()) {
            return true;
        }

        if ($this->max_uses && $this->used_count >= $this->max_uses) {
            return true;
        }

        return false;
    }

    public function isValid(): bool
    {
        if ($this->status !== 'active') {
            return false;
        }

        if ($this->start_date && $this->start_date->isFuture()) {
            return false;
        }

        return ! $this->isExpired();
    }
}
