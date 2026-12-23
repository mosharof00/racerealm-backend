<?php

namespace App\Services\Api\Auth;

use App\Exceptions\ApiException;
use App\Models\User;
use App\Models\UserDevice;
use Exception;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

class TokenService
{
    private const REFRESH_TOKEN_EXPIRY_DAYS = 60;

    /**
     * Generate access + opaque refresh token and persist the device session.
     *
     * @return array{access_token: string, refresh_token: string, expires_in: int}
     */
    public function generateTokens(User $user, string $deviceId, ?string $deviceName = null, ?string $fcmToken = null): array
    {
        $this->ensureCanSignIn($user);

        $refreshToken = bin2hex(random_bytes(32));

        $device = UserDevice::query()
            ->where('user_id', $user->id)
            ->where('device_id', $deviceId)
            ->first();

        if ($device) {
            $device->update([
                'device_name' => $deviceName ?? $device->device_name,
                'refresh_token_hash' => hash('sha256', $refreshToken),
                'expires_at' => now()->addDays(self::REFRESH_TOKEN_EXPIRY_DAYS),
                'last_active_at' => now(),
                'revoked_at' => null,
            ]);
        } else {
            $device = UserDevice::create([
                'user_id' => $user->id,
                'device_id' => $deviceId,
                'device_name' => $deviceName,
                'refresh_token_hash' => hash('sha256', $refreshToken),
                'expires_at' => now()->addDays(self::REFRESH_TOKEN_EXPIRY_DAYS),
                'last_active_at' => now(),
            ]);
        }

        if ($fcmToken !== null) {
            $device->assignFcmToken($fcmToken);
        }

        $accessTokenTtl = (int) config('jwt.ttl', 3);

        $accessToken = JWTAuth::claims([
            'type' => 'access',
            'jti' => (string) $device->id,
            'exp' => now()->addMinutes($accessTokenTtl)->timestamp,
        ])->fromUser($user);

        $device->update(['jti' => (string) $device->id]);

        return [
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'expires_in' => $accessTokenTtl * 60,
        ];
    }

    /**
     * Refresh the access token using an opaque refresh token.
     * Implements token rotation — old refresh token is invalidated.
     *
     * @return array{access_token: string, refresh_token: string, expires_in: int}
     */
    public function refreshAccessToken(string $refreshToken): array
    {
        $hash = hash('sha256', $refreshToken);

        $device = UserDevice::query()
            ->where('refresh_token_hash', $hash)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();

        if (! $device) {
            throw new Exception('Invalid or expired refresh token.');
        }

        $user = $device->user;

        if (! $user) {
            throw new Exception('User not found.');
        }

        $this->ensureCanSignIn($user);

        // Rotate refresh token
        $newRefreshToken = bin2hex(random_bytes(32));

        $accessTokenTtl = (int) config('jwt.ttl', 3);

        $accessToken = JWTAuth::claims([
            'type' => 'access',
            'jti' => (string) $device->id,
            'exp' => now()->addMinutes($accessTokenTtl)->timestamp,
        ])->fromUser($user);

        $device->update([
            'refresh_token_hash' => hash('sha256', $newRefreshToken),
            'last_active_at' => now(),
            'jti' => (string) $device->id,
        ]);

        return [
            'access_token' => $accessToken,
            'refresh_token' => $newRefreshToken,
            'expires_in' => $accessTokenTtl * 60,
        ];
    }

    /**
     * Revoke a single device session.
     */
    public function revokeDevice(UserDevice $device): void
    {
        $device->revoke();
    }

    /**
     * Revoke all device sessions for a user, optionally keeping one.
     */
    public function revokeAllDevices(User $user, ?int $exceptDeviceId = null): void
    {
        $query = $user->devices()->whereNull('revoked_at');

        if ($exceptDeviceId !== null) {
            $query->where('id', '!=', $exceptDeviceId);
        }

        $query->update([
            'revoked_at' => now(),
            'refresh_token_hash' => null,
        ]);
    }

    private function ensureCanSignIn(User $user): void
    {
        if ($user->status !== null && $user->status !== 'active') {
            throw new ApiException('This account is suspended. Please contact support.', 403);
        }
    }
}
