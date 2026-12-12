<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'type',
        'sort_order',
    ];

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    public function clubs(): HasMany
    {
        return $this->hasMany(Club::class);
    }
}
