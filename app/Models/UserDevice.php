<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserDevice extends Model
{
    protected $fillable = [
        'user_id',
        'device_id',
        'device_name',
        'jti',
        'refresh_token_hash',
        'fcm_token',
        'last_active_at',
        'expires_at',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'last_active_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')
            ->where('expires_at', '>', now());
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForDevice(Builder $query, string $deviceId): Builder
    {
        return $query->where('device_id', $deviceId);
    }

    public function revoke(): void
    {
        $this->update([
            'revoked_at' => now(),
            'refresh_token_hash' => null,
        ]);
    }

    /**
     * Link a phone's push token to this sign-in only. A phone keeps its token
     * across accounts, so it is removed from any other sign-in first: a shared
     * phone must not receive the previous user's notifications.
     */
    public function assignFcmToken(?string $token): void
    {
        if ($token !== null && $token !== '') {
            self::query()
                ->where('fcm_token', $token)
                ->whereKeyNot($this->getKey())
                ->update(['fcm_token' => null]);
        }

        $this->update(['fcm_token' => $token]);
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
