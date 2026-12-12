<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class ShopCategory extends Model
{
    use SoftDeletes;

    protected $table = 'shop_categories';

    protected $fillable = [
        'name',
        'slug',
        'parent_id',
        'icon_url',
        'description',
        'status',
    ];

    protected $appends = [
        'icon_full_url',
    ];

    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('name');
    }

    public function getIconFullUrlAttribute(): ?string
    {
        if (! $this->icon_url) {
            return null;
        }

        if (str_starts_with($this->icon_url, 'http://') || str_starts_with($this->icon_url, 'https://')) {
            return $this->icon_url;
        }

        return Storage::disk('public')->url($this->icon_url);
    }
}
