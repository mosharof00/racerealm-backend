<?php

namespace App\Services\Api\Auth;

use App\Jobs\SendOtpEmailJob;
use App\Mail\OTPMail;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class OTPService
{
    private const REGISTRATION_OTP_CACHE_PREFIX = 'registration_otp:';

    private const REGISTRATION_OTP_EMAIL_INDEX_PREFIX = 'registration_otp_email:';

    private const REGISTRATION_OTP_EMAIL_DEVICE_INDEX_PREFIX = 'registration_otp_email_device:';

    private function userOtpCacheKey(int|string $userId, string $token): string
    {
        return 'user_otp:'.$userId.':'.$token;
    }

    private function userActiveOtpKey(int|string $userId, string $type): string
    {
        return 'user_active_otp:'.$userId.':'.$type;
    }

    public function __construct(
        private UsernameGeneratorService $usernameGeneratorService
    ) {}

    private function usesDynamicOtp(): bool
    {
        return ! app()->environment('local', 'testing') || config('auth.dynamic_otp', true);
    }

    public function createOtpForUser(User $user, string $type): string
    {
        $otpLength = config('auth.otp_length', 6);
        $otpExpiry = $this->resolveOtpExpiry($type);

        if ($this->usesDynamicOtp()) {
            $otp = str_pad((string) random_int(0, pow(10, $otpLength) - 1), $otpLength, '0', STR_PAD_LEFT);
        } else {
            $otp = config('auth.otp_testing_value', str_pad('1', $otpLength, '1'));
        }

        $otpToken = bin2hex(random_bytes(32));

        $activeTokenKey = $this->userActiveOtpKey($user->id, $type);
        $oldToken = Cache::get($activeTokenKey);
        if ($oldToken) {
            Cache::forget($this->userOtpCacheKey($user->id, $oldToken));
        }

        Cache::put(
            $this->userOtpCacheKey($user->id, $otpToken),
            [
                'user_id' => $user->id,
                'otp' => $otp,
                'type' => $type,
                'token' => $otpToken,
                'expires_at' => now()->addMinutes($otpExpiry)->timestamp,
                'used' => false,
            ],
            now()->addMinutes($otpExpiry)
        );

        Cache::put($activeTokenKey, $otpToken, now()->addMinutes($otpExpiry));

        if (config('auth.send_otp_to_mail', true)) {
            SendOtpEmailJob::dispatch($user->email, $otp)->onQueue('high');
        }

        return $otpToken;
    }

    public function createOtpForRegistration(array $data): string
    {
        $otpLength = config('auth.otp_length', 6);
        $otpExpiry = $this->resolveOtpExpiry('registration');

        if ($this->usesDynamicOtp()) {
            $otp = str_pad((string) random_int(0, pow(10, $otpLength) - 1), $otpLength, '0', STR_PAD_LEFT);
        } else {
            $otp = config('auth.otp_testing_value', str_pad('1', $otpLength, '1'));
        }

        $emailKey = strtolower(trim($data['email']));
        $deviceId = $this->normalizeDeviceId($data['device_id'] ?? null);

        $otpExpiresAt = now()->addMinutes($otpExpiry);
        $cacheTtl = now()->addMinutes($this->resolveResendWindow());
        $registrationPayload = $this->buildRegistrationPayload($data);

        $otpToken = $this->resolvePendingRegistrationToken(
            $emailKey,
            $deviceId,
            null,
            ! $deviceId
        );

        if (! is_string($otpToken)) {
            $otpToken = bin2hex(random_bytes(32));
        }

        Cache::put(
            $this->registrationOtpCacheKey($otpToken),
            [
                'email' => $emailKey,
                'otp' => (string) $otp,
                'otp_expires_at' => $otpExpiresAt->timestamp,
                'data' => $registrationPayload,
                'device_id' => $deviceId,
            ],
            $cacheTtl
        );

        Cache::put($this->registrationOtpEmailIndexKey($emailKey), $otpToken, $cacheTtl);

        if ($deviceId) {
            Cache::put($this->registrationOtpEmailDeviceIndexKey($emailKey, $deviceId), $otpToken, $cacheTtl);
        }

        if (config('auth.send_otp_to_mail', true)) {
            SendOtpEmailJob::dispatch($data['email'], $otp)->onQueue('high');
        } else {
            //
        }

        return $otpToken;
    }

    public function verifyOtp(string $email, string $otpToken, string $otp, ?string $deviceId = null): User|array
    {
        $emailKey = strtolower(trim($email));
        $normalizedDeviceId = $this->normalizeDeviceId($deviceId);

        $resolvedToken = $this->resolvePendingRegistrationToken($emailKey, $normalizedDeviceId, $otpToken);
        $registrationCacheRecord = is_string($resolvedToken)
            ? Cache::get($this->registrationOtpCacheKey($resolvedToken))
            : null;

        if (is_array($registrationCacheRecord)) {
            if (($registrationCacheRecord['email'] ?? null) !== $emailKey) {
                throw new Exception('Invalid OTP Provided.');
            }

            if (! hash_equals((string) ($registrationCacheRecord['otp'] ?? ''), (string) $otp)) {
                throw new Exception('Invalid OTP Provided.');
            }

            if (isset($registrationCacheRecord['otp_expires_at']) && now()->timestamp > $registrationCacheRecord['otp_expires_at']) {
                throw new Exception('OTP has expired. Please request a new one.');
            }

            $userData = $registrationCacheRecord['data'] ?? null;

            if (! is_array($userData)) {
                if (is_string($resolvedToken)) {
                    Cache::forget($this->registrationOtpCacheKey($resolvedToken));
                }

                $this->clearRegistrationIndexes($emailKey, $normalizedDeviceId, $resolvedToken);

                throw new Exception('Session expired.');
            }

            $user = DB::transaction(function () use ($userData) {
                if (User::query()->where('email', $userData['email'])->exists()) {
                    throw new Exception('This email is already registered. Please login.');
                }

                if (! empty($userData['phone']) && User::query()->where('phone_number', $userData['phone'])->exists()) {
                    throw new Exception('This phone number is already associated with an account.');
                }

                $username = $this->usernameGeneratorService->resolveUniqueUsername(
                    (string) ($userData['username'] ?? ''),
                    (string) ($userData['first_name'] ?? ''),
                    (string) ($userData['last_name'] ?? '')
                );

                $user = User::create([
                    'first_name' => $userData['first_name'],
                    'last_name' => $userData['last_name'] ?? null,
                    'email' => $userData['email'],
                    'password' => $userData['password'],
                    'phone_number' => $userData['phone'] ?? null,
                    'terms_accepted_at' => ($userData['terms_and_conditions'] ?? false) ? now() : null,
                    'username' => $username,
                    'email_verified_at' => now(),
                ]);

                return $user;
            });

            if (is_string($resolvedToken)) {
                Cache::forget($this->registrationOtpCacheKey($resolvedToken));
            }
            $this->clearRegistrationIndexes($emailKey, $normalizedDeviceId, $resolvedToken);

            return [
                'user' => $user,
                'type' => 'registration',
                'fcm_token' => $userData['fcm_token'] ?? null,
            ];
        }

        $user = User::query()->where('email', $email)->firstOrFail();

        $otpRecord = Cache::get($this->userOtpCacheKey($user->id, $otpToken));

        if (! $otpRecord || ($otpRecord['used'] ?? true) || ! hash_equals((string) $otpRecord['otp'], $otp)) {
            throw new Exception('Invalid OTP Provided.');
        }

        if (now()->timestamp > ($otpRecord['expires_at'] ?? 0)) {
            throw new Exception('OTP has expired.');
        }

        Cache::forget($this->userOtpCacheKey($user->id, $otpToken));
        Cache::forget($this->userActiveOtpKey($user->id, $otpRecord['type']));

        if ($otpRecord['type'] === 'registration') {
            if (is_null($user->email_verified_at)) {
                $user->email_verified_at = now();
                $user->save();
            }

            return [
                'user' => $user,
                'type' => $otpRecord['type'],
            ];
        }

        if ($otpRecord['type'] === 'password_reset') {
            $resetToken = bin2hex(random_bytes(32));

            cache()->put(
                "password_reset_token_{$user->id}",
                $resetToken,
                now()->addMinutes(config('auth.password_reset.expire', 60))
            );

            if (is_null($user->email_verified_at)) {
                $user->email_verified_at = now();
                $user->save();
            }

            return [
                'resetToken' => $resetToken,
                'type' => $otpRecord['type'],
            ];
        }

        throw new Exception('Invalid OTP type.');
    }

    public function resendOtp(string $email, ?string $deviceId = null): string
    {
        $emailKey = strtolower(trim($email));
        $normalizedDeviceId = $this->normalizeDeviceId($deviceId);
        $otpExpiry = $this->resolveOtpExpiry('registration');
        $cacheTtl = now()->addMinutes($this->resolveResendWindow());

        $registrationToken = $this->resolvePendingRegistrationToken($emailKey, $normalizedDeviceId);

        if (is_string($registrationToken)) {
            $registrationCacheRecord = Cache::get($this->registrationOtpCacheKey($registrationToken));

            if (is_array($registrationCacheRecord) && isset($registrationCacheRecord['data']) && is_array($registrationCacheRecord['data'])) {

                $otpLength = config('auth.otp_length', 4);

                if ($this->usesDynamicOtp()) {
                    $newOtp = str_pad((string) random_int(0, pow(10, $otpLength) - 1), $otpLength, '0', STR_PAD_LEFT);
                } else {
                    $newOtp = str_pad('1', $otpLength, '1');
                }

                $registrationCacheRecord['otp'] = (string) $newOtp;
                $registrationCacheRecord['otp_expires_at'] = now()->addMinutes($otpExpiry)->timestamp;
                $registrationCacheRecord['device_id'] = $normalizedDeviceId ?? ($registrationCacheRecord['device_id'] ?? null);

                Cache::put($this->registrationOtpCacheKey($registrationToken), $registrationCacheRecord, $cacheTtl);
                Cache::put($this->registrationOtpEmailIndexKey($emailKey), $registrationToken, $cacheTtl);

                if ($normalizedDeviceId) {
                    Cache::put($this->registrationOtpEmailDeviceIndexKey($emailKey, $normalizedDeviceId), $registrationToken, $cacheTtl);
                }

                try {
                    Mail::to($emailKey)->queue(new OTPMail($newOtp));
                } catch (\Throwable $e) {
                    Log::error("Failed to resend registration OTP mail for {$emailKey}: {$e->getMessage()}");
                }

                return $registrationToken;
            }

            Cache::forget($this->registrationOtpCacheKey($registrationToken));
            $this->clearRegistrationIndexes($emailKey, $normalizedDeviceId, $registrationToken);
        }

        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            throw new Exception('Registration session has expired. Please register again.');
        }

        if (is_null($user->email_verified_at)) {
            $type = 'registration';
        } else {
            $type = 'password_reset';
        }

        $activeTokenKey = $this->userActiveOtpKey($user->id, $type);
        $oldToken = Cache::get($activeTokenKey);
        if ($oldToken) {
            Cache::forget($this->userOtpCacheKey($user->id, $oldToken));
        }

        return $this->createOtpForUser($user, $type);
    }

    private function normalizeDeviceId(?string $deviceId): ?string
    {
        $normalized = strtolower(trim((string) $deviceId));
        $normalized = (string) preg_replace('/[^a-z0-9._:-]/i', '', $normalized);

        if ($normalized === '') {
            return null;
        }

        return Str::limit($normalized, 191, '');
    }

    private function resolvePendingRegistrationToken(
        string $emailKey,
        ?string $deviceId = null,
        ?string $preferredToken = null,
        bool $allowCanonicalFallback = true
    ): ?string {
        if (is_string($preferredToken) && Cache::has($this->registrationOtpCacheKey($preferredToken))) {
            return $preferredToken;
        }

        if ($deviceId) {
            $deviceToken = Cache::get($this->registrationOtpEmailDeviceIndexKey($emailKey, $deviceId));

            if (is_string($deviceToken) && Cache::has($this->registrationOtpCacheKey($deviceToken))) {
                return $deviceToken;
            }

            if (is_string($deviceToken)) {
                Cache::forget($this->registrationOtpEmailDeviceIndexKey($emailKey, $deviceId));
            }
        }

        if (! $allowCanonicalFallback) {
            return null;
        }

        $canonicalToken = Cache::get($this->registrationOtpEmailIndexKey($emailKey));

        if (is_string($canonicalToken) && Cache::has($this->registrationOtpCacheKey($canonicalToken))) {
            return $canonicalToken;
        }

        if (is_string($canonicalToken)) {
            Cache::forget($this->registrationOtpEmailIndexKey($emailKey));
        }

        return null;
    }

    private function clearRegistrationIndexes(string $emailKey, ?string $deviceId = null, ?string $token = null): void
    {
        $canonicalToken = Cache::get($this->registrationOtpEmailIndexKey($emailKey));

        if (! is_string($canonicalToken) || ! is_string($token) || hash_equals($canonicalToken, $token)) {
            Cache::forget($this->registrationOtpEmailIndexKey($emailKey));
        }

        if ($deviceId) {
            $deviceIndexKey = $this->registrationOtpEmailDeviceIndexKey($emailKey, $deviceId);
            $deviceToken = Cache::get($deviceIndexKey);

            if (! is_string($deviceToken) || ! is_string($token) || hash_equals($deviceToken, $token)) {
                Cache::forget($deviceIndexKey);
            }
        }
    }

    private function buildRegistrationPayload(array $data): array
    {
        return [
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'] ?? null,
            'email' => strtolower(trim((string) $data['email'])),
            'password' => Hash::make((string) $data['password']),
            'phone' => $data['phone'] ?? null,
            'daily_reminders' => (bool) ($data['daily_reminders'] ?? false),
            'terms_and_conditions' => (bool) ($data['terms_and_conditions'] ?? false),
            'username' => strtolower(trim((string) ($data['username'] ?? ''))),
            'device_id' => $this->normalizeDeviceId($data['device_id'] ?? null),
            'fcm_token' => $data['fcm_token'] ?? null,
            'role' => $data['role'] ?? 'user',
        ];
    }

    private function resolveOtpExpiry(string $type): int
    {
        if ($type === 'registration' && config('auth.verification.enabled', true)) {
            return (int) config('auth.otp_expires_in', 5);
        }

        return (int) config('auth.otp_expires_in', 5);
    }

    private function resolveResendWindow(): int
    {
        return (int) config('auth.verification.resend_window', 30);
    }

    private function registrationOtpCacheKey(string $otpToken): string
    {
        return self::REGISTRATION_OTP_CACHE_PREFIX.$otpToken;
    }

    private function registrationOtpEmailIndexKey(string $email): string
    {
        return self::REGISTRATION_OTP_EMAIL_INDEX_PREFIX.$email;
    }

    private function registrationOtpEmailDeviceIndexKey(string $email, string $deviceId): string
    {
        return self::REGISTRATION_OTP_EMAIL_DEVICE_INDEX_PREFIX.$email.':'.$deviceId;
    }
}
