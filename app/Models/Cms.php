<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Cms extends Model
{
    protected $table = 'cms';

    protected $fillable = [
        'page',
        'section',
        'title',
        'subtitle',
        'description',
        'subdescription',
        'image',
        'content',
    ];

    protected function casts(): array
    {
        return [
            'image' => 'array',
            'content' => 'array',
        ];
    }
}
