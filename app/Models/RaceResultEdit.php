<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RaceResultEdit extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'race_session_id', 'actor_id', 'operation_id', 'action', 'reason', 'payload', 'before', 'after',
    ];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    protected function casts(): array
    {
        return ['payload' => 'array', 'before' => 'array', 'after' => 'array'];
    }
}
