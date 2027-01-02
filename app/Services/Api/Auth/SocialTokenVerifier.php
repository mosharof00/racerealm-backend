<?php

namespace App\Services\Api\Auth;

use App\Exceptions\ApiException;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use stdClass;
use Throwable;

/**
 * Checks the identity token the phone gets from Google or Apple: signed by
 * them, not expired, and issued to this app rather than to some other one.
 */
class SocialTokenVerifier
{
    private const PROVIDERS = [
        'google' => [
            'keys' => 'https://www.googleapis.com/oauth2/v3/certs',
            'issuers' => ['https://accounts.google.com', 'accounts.google.com'],
        ],
        'apple' => [
            'keys' => 'https://appleid.apple.com/auth/keys',
            'issuers' => ['https://appleid.apple.com'],
        ],
    ];

    /**
     * @return array{id: string, email: ?string, email_verified: bool, name: ?string, avatar: ?string}
     */
    public function verify(string $provider, string $token): array
    {
        $name = ucfirst($provider);
        $audiences = config("services.{$provider}.audiences", []);
        if ($audiences === []) {
            throw new ApiException("{$name} sign-in isn't available yet. Please use your email.", 503);
        }

        $claims = $this->decode($provider, $token);
        if (
            ! in_array($claims->iss ?? null, self::PROVIDERS[$provider]['issuers'], true)
            || ! is_string($claims->aud ?? null)
            || ! in_array($claims->aud, $audiences, true)
            || ! isset($claims->exp)
            || (string) ($claims->sub ?? '') === ''
        ) {
            throw new ApiException("{$name} couldn't confirm who you are. Please try again.", 401);
        }

        return [
            'id' => (string) $claims->sub,
            'email' => isset($claims->email) ? mb_strtolower(trim((string) $claims->email)) : null,
            // Apple sends this as the text "true".
            'email_verified' => filter_var($claims->email_verified ?? false, FILTER_VALIDATE_BOOLEAN),
            'name' => isset($claims->name) ? trim((string) $claims->name) : null,
            'avatar' => isset($claims->picture) ? (string) $claims->picture : null,
        ];
    }

    private function decode(string $provider, string $token): stdClass
    {
        $name = ucfirst($provider);
        $keyId = $this->keyId($token);

        try {
            $keys = $this->keys($provider);
            if (! in_array($keyId, array_column($keys['keys'] ?? [], 'kid'), true)) {
                // They change their keys from time to time.
                $keys = $this->keys($provider, fresh: true);
            }
        } catch (Throwable $e) {
            Log::error("{$name} sign-in keys could not be loaded: {$e->getMessage()}");
            throw new ApiException("{$name} can't be reached right now. Please try again in a moment.", 503);
        }

        try {
            return JWT::decode($token, JWK::parseKeySet($keys, 'RS256'));
        } catch (Throwable $e) {
            Log::warning("{$name} sign-in token refused: {$e->getMessage()}");
            throw new ApiException("{$name} couldn't confirm who you are. Please try again.", 401);
        }
    }

    private function keyId(string $token): ?string
    {
        $header = json_decode((string) base64_decode(strtr(explode('.', $token)[0], '-_', '+/')), true);

        return is_array($header) && is_string($header['kid'] ?? null) ? $header['kid'] : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function keys(string $provider, bool $fresh = false): array
    {
        $cacheKey = "social_sign_in_keys:{$provider}";
        // Made-up tokens must not make us ask Google or Apple every time.
        if ($fresh && ! Cache::add("{$cacheKey}:refreshed", true, now()->addMinute())) {
            $fresh = false;
        }
        if ($fresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember(
            $cacheKey,
            now()->addHours(6),
            fn (): array => Http::timeout(8)->retry(2, 200)->get(self::PROVIDERS[$provider]['keys'])->throw()->json(),
        );
    }
}
