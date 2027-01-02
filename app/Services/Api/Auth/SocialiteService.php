<?php

namespace App\Services\Api\Auth;

use App\Exceptions\ApiException;
use App\Models\OauthAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class SocialiteService
{
    public function __construct(
        private TokenService $tokenService,
        private SocialTokenVerifier $verifier,
        private UsernameGeneratorService $usernames,
    ) {}

    /**
     * Sign in with the identity token from Google or Apple, creating the
     * account the first time.
     *
     * @param  ?string  $name  Apple gives the name to the phone, and only on the first sign-in.
     * @return array{user: User, is_new: bool, access_token: string, refresh_token: string, expires_in: int}
     */
    public function signIn(
        string $provider,
        string $token,
        ?string $name = null,
        string $deviceId = '',
        ?string $deviceName = null,
    ): array {
        $identity = $this->verifier->verify($provider, $token);

        [$user, $isNew] = DB::transaction(fn (): array => $this->findOrCreateUser($provider, $identity, $name));

        return [
            'user' => $user,
            'is_new' => $isNew,
            ...$this->tokenService->generateTokens($user, $deviceId, $deviceName),
        ];
    }

    /**
     * @param  array{id: string, email: ?string, email_verified: bool, name: ?string, avatar: ?string}  $identity
     * @return array{0: User, 1: bool}
     */
    private function findOrCreateUser(string $provider, array $identity, ?string $name): array
    {
        $linked = OauthAccount::query()
            ->where('provider', $provider)
            ->where('provider_id', $identity['id'])
            ->first()?->user;
        if ($linked) {
            return [$linked, false];
        }

        $email = $identity['email'];
        if (! $email || ! $identity['email_verified']) {
            throw new ApiException(
                ucfirst($provider)." didn't share a confirmed email address. Please sign up with your email instead.",
                422,
            );
        }

        $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();
        $isNew = $user === null;

        if ($isNew) {
            $user = $this->createUser($identity, $name);
        } elseif ($user->email_verified_at === null) {
            // Nobody proved they own this address when the account was made, so
            // whoever set its password must not keep a way in.
            $user->forceFill(['email_verified_at' => now(), 'password' => Hash::make(Str::random(64))])->save();
            $this->tokenService->revokeAllDevices($user);
        }

        OauthAccount::query()->updateOrCreate(
            ['provider' => $provider, 'provider_id' => $identity['id']],
            ['user_id' => $user->id, 'avatar_url' => $identity['avatar']],
        );

        return [$user, $isNew];
    }

    /**
     * @param  array{id: string, email: ?string, email_verified: bool, name: ?string, avatar: ?string}  $identity
     */
    private function createUser(array $identity, ?string $name): User
    {
        $fullName = trim((string) ($identity['name'] ?: $name)) ?: 'Runner';
        $parts = preg_split('/\s+/', $fullName, 2);
        $first = Str::limit($parts[0], 100, '');
        $last = isset($parts[1]) ? Str::limit($parts[1], 100, '') : null;

        return User::query()->create([
            'first_name' => $first,
            'last_name' => $last,
            'email' => $identity['email'],
            'username' => $this->usernames->generateFromNames($first, $last),
            'password' => Hash::make(Str::random(64)),
            'avatar_url' => $identity['avatar'],
            'email_verified_at' => now(),
            'terms_accepted_at' => now(),
        ])->refresh();
    }
}
