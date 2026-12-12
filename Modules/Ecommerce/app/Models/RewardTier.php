<?php

namespace Modules\Ecommerce\Models;

use Illuminate\Database\Eloquent\Model;

class RewardTier extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'min_points',
        'color',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'min_points' => 'integer',
        ];
    }
}
