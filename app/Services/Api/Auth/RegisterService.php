<?php

namespace App\Services\Api\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class RegisterService
{
    public function __construct(
        private OTPService $otpService,
        private TokenService $tokenService,
        private UsernameGeneratorService $usernameGeneratorService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function register(array $data, bool $otpVerification = true): array
    {
        $data['username'] = $this->usernameGeneratorService->generateFromNames(
            (string) $data['first_name'],
            $data['last_name'] ?? null
        );

        if ($otpVerification) {
            $otpToken = $this->otpService->createOtpForRegistration($data);

            $pendingUser = new User([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'] ?? null,
                'email' => $data['email'],
                'phone_number' => $data['phone'] ?? null,
                'username' => $data['username'],
                'terms_accepted_at' => ($data['terms_and_conditions'] ?? false) ? now() : null,
            ]);

            return [
                'user' => $pendingUser,
                'otp_token' => $otpToken,
            ];
        }

        $user = DB::transaction(function () use ($data) {
            return User::create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'] ?? null,
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'phone_number' => $data['phone'] ?? null,
                'terms_accepted_at' => ($data['terms_and_conditions'] ?? false) ? now() : null,
                'username' => $data['username'],
            ]);
        });

        $deviceId = (string) ($data['device_id'] ?? '');
        $deviceName = $data['device_name'] ?? null;
        $fcmToken = $data['fcm_token'] ?? null;
        $tokens = $this->tokenService->generateTokens($user, $deviceId, $deviceName, $fcmToken);

        return [
            'user' => $user,
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'],
            'expires_in' => $tokens['expires_in'],
        ];
    }
}
