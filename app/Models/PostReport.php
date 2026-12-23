<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PostReport extends Model
{
    public const REASONS = [
        'spam' => 'Spam',
        'harassment' => 'Harassment or bullying',
        'hate' => 'Hate speech',
        'violence' => 'Violence or threats',
        'nudity' => 'Nudity or sexual content',
        'false_information' => 'False information',
        'other' => 'Something else',
    ];

    protected $fillable = [
        'post_id',
        'reporter_id',
        'reason',
        'details',
        'status',
    ];

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class)->withTrashed();
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }
}
