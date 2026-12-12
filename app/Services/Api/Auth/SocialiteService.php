<?php

namespace App\Services\Api\Auth;

use App\Models\OauthAccount;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

class SocialiteService
{
    public function __construct(private TokenService $tokenService) {}

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function loginWithSocialite(
        string $provider,
        string $socialToken,
        // string $role = 'user',
        string $deviceId = '',
        ?string $deviceName = null,
    ): array {
        try {
            $socialUser = Socialite::driver($provider)->stateless()->userFromToken($socialToken);
        } catch (Exception $e) {
            Log::error(strtoupper($provider).' login error: '.$e->getMessage());
            throw new UnauthorizedHttpException('', 'Invalid token or provider');
        }

        if (! $socialUser || ! $socialUser->getEmail()) {
            throw new UnauthorizedHttpException('', 'Invalid social user data');
        }

        $user = User::query()->where('email', $socialUser->getEmail())->first();
        $isNewUser = false;

        if (! $user) {
            $user = $this->createNewUser($socialUser);
            $isNewUser = true;
        }

        // Upsert oauth account link
        OauthAccount::updateOrCreate(
            [
                'provider' => $provider,
                'provider_id' => (string) $socialUser->getId(),
            ],
            [
                'user_id' => $user->id,
                'avatar_url' => $socialUser->getAvatar(),
            ]
        );

        $tokens = $this->tokenService->generateTokens($user, $deviceId, $deviceName);

        return [
            'status' => true,
            'message' => $isNewUser ? 'User registered successfully' : 'User logged in successfully',
            'code' => $isNewUser ? 201 : 200,
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'],
            'expires_in' => $tokens['expires_in'],
            'data' => $user,
        ];
    }

    private function createNewUser(object $socialUser): User
    {
        $fullName = $socialUser->getName() ?? $socialUser->getNickname() ?? 'Unknown';

        $nameParts = explode(' ', $fullName, 2);
        $firstName = $nameParts[0];
        $lastName = $nameParts[1] ?? null;

        $username = strtolower(substr($firstName, 0, 6).(isset($lastName) ? substr($lastName, 0, 6) : ''));

        if (User::query()->where('username', $username)->exists()) {
            $username .= rand(1000, 9999);
        }

        $user = User::create([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $socialUser->getEmail(),
            'username' => $username,
            'password' => bcrypt(Str::random(16)),
            'email_verified_at' => now(),
            'terms_accepted_at' => now(),
        ]);

        return $user;
    }
}
