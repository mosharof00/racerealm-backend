<?php

namespace App\Services\Api\Auth;

use App\Exceptions\ApiException;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\Auth;

class LoginService
{
    public function __construct(private TokenService $tokenService) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function login(array $data): array
    {
        if (! Auth::guard('api')->validate(['email' => $data['email'], 'password' => $data['password']])) {
            throw new Exception('Invalid email or password.');
        }

        $user = User::query()->where('email', $data['email'])->first();

        if (config('auth.verification.enabled') && is_null($user->email_verified_at)) {
            throw new ApiException('Please verify your email address before logging in.', 403, [], 'otpVerification');
        }

        $deviceId = (string) ($data['device_id'] ?? '');
        $deviceName = $data['device_name'] ?? null;
        $fcmToken = $data['fcm_token'] ?? null;

        $tokens = $this->tokenService->generateTokens($user, $deviceId, $deviceName, $fcmToken);

        return [
            'user' => $user,
            'is_profile_selected' => $user->is_profile_selected,
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'],
            'expires_in' => $tokens['expires_in'],
        ];
    }
}
