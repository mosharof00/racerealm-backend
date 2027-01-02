<?php

use App\Models\OauthAccount;
use App\Models\User;
use App\Services\Api\Auth\TokenService;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

/**
 * @return array{private: string, jwk: array<string, string>}
 */
function signingKey(string $id): array
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $private);
    $rsa = openssl_pkey_get_details($key)['rsa'];

    return ['private' => $private, 'jwk' => [
        'kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => $id,
        'n' => JWT::urlsafeB64Encode($rsa['n']), 'e' => JWT::urlsafeB64Encode($rsa['e']),
    ]];
}

beforeEach(function (): void {
    Cache::flush();
    config(['services.google.audiences' => ['race-web'], 'services.apple.audiences' => ['com.racerealm.app']]);
    $this->key = signingKey('key-1');
    $this->served = [$this->key['jwk']];
    Http::fake(fn () => Http::response(['keys' => $this->served]));

    $this->token = fn (array $claims = [], ?array $key = null): string => JWT::encode($claims + [
        'iss' => 'https://accounts.google.com',
        'aud' => 'race-web',
        'sub' => 'google-123',
        'email' => 'Maya.Joseph@example.com',
        'email_verified' => true,
        'name' => 'Maya Joseph',
        'picture' => 'https://lh3.googleusercontent.com/a/maya',
        'iat' => time(),
        'exp' => time() + 600,
    ], ($key ?? $this->key)['private'], 'RS256', ($key ?? $this->key)['jwk']['kid']);
    $this->signIn = fn (string $token, string $provider = 'google', array $more = []) => $this->postJson(
        '/api/auth/social-login',
        ['provider' => $provider, 'token' => $token, 'device_id' => 'phone-a'] + $more,
    );
});

test('a first Google sign-in makes an account and the next one reuses it', function (): void {
    ($this->signIn)(($this->token)())
        ->assertOk()
        ->assertJsonPath('data.user.email', 'maya.joseph@example.com')
        ->assertJsonPath('data.user.first_name', 'Maya')
        ->assertJsonPath('data.user.avatar', 'https://lh3.googleusercontent.com/a/maya')
        ->assertJsonPath('data.is_profile_selected', false)
        ->assertJsonStructure(['data' => ['access_token', 'refresh_token', 'expires_in']]);

    // The same person, after changing their Google address.
    ($this->signIn)(($this->token)(['email' => 'new@example.com']))
        ->assertOk()
        ->assertJsonPath('data.user.email', 'maya.joseph@example.com');

    expect(User::query()->where('first_name', 'Maya')->count())->toBe(1)
        ->and(OauthAccount::query()->count())->toBe(1);
});

test('it signs in to an existing account with the same confirmed email', function (): void {
    $user = User::factory()->create([
        'email' => 'maya.joseph@example.com', 'password' => Hash::make('keep-this-one'),
        'is_profile_selected' => true, 'email_verified_at' => now(),
    ]);

    ($this->signIn)(($this->token)())->assertOk()->assertJsonPath('data.is_profile_selected', true);

    expect(Hash::check('keep-this-one', $user->refresh()->password))->toBeTrue()
        ->and(OauthAccount::query()->value('user_id'))->toBe($user->id);
});

test('whoever registered an address without confirming it loses access', function (): void {
    $user = User::factory()->create([
        'email' => 'maya.joseph@example.com', 'password' => Hash::make('someone-else'), 'email_verified_at' => null,
    ]);
    app(TokenService::class)->generateTokens($user, 'their-phone');

    ($this->signIn)(($this->token)())->assertOk();

    expect(Hash::check('someone-else', $user->refresh()->password))->toBeFalse()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->devices()->where('device_id', 'their-phone')->value('revoked_at'))->not->toBeNull()
        ->and($user->devices()->where('device_id', 'phone-a')->value('revoked_at'))->toBeNull();
});

test('tokens that are not ours are refused', function (array $claims): void {
    ($this->signIn)(($this->token)($claims))->assertUnauthorized();
    expect(User::query()->where('first_name', 'Maya')->exists())->toBeFalse();
})->with([
    'made for another app' => [['aud' => 'some-other-app']],
    'from another issuer' => [['iss' => 'https://evil.example']],
    'expired' => [['exp' => time() - 3600]],
]);

test('a token signed by someone else is refused', function (): void {
    ($this->signIn)(($this->token)([], signingKey('key-1')))->assertUnauthorized();
    ($this->signIn)('not-a-token')->assertUnauthorized();
});

test('an unconfirmed address cannot open an account', function (): void {
    User::factory()->create(['email' => 'maya.joseph@example.com']);
    ($this->signIn)(($this->token)(['email_verified' => false]))->assertUnprocessable();
    expect(OauthAccount::query()->exists())->toBeFalse();
});

test('new signing keys are picked up', function (): void {
    ($this->signIn)(($this->token)())->assertOk();
    $next = signingKey('key-2');
    $this->served = [$next['jwk']];
    ($this->signIn)(($this->token)([], $next))->assertOk();
});

test('Apple sign-in uses the name from the phone', function (): void {
    $token = ($this->token)([
        'iss' => 'https://appleid.apple.com', 'aud' => 'com.racerealm.app', 'sub' => 'apple-9',
        'email' => 'x7@privaterelay.appleid.com', 'email_verified' => 'true', 'name' => null, 'picture' => null,
    ]);

    ($this->signIn)($token, 'apple', ['name' => 'Andre Charles'])
        ->assertOk()
        ->assertJsonPath('data.user.first_name', 'Andre');
    // A Google token is no good here.
    ($this->signIn)(($this->token)(), 'apple')->assertUnauthorized();
});

test('a suspended account stays out', function (): void {
    User::factory()->create(['email' => 'maya.joseph@example.com', 'status' => 'suspended']);
    ($this->signIn)(($this->token)())->assertForbidden();
});

test('it says so when sign-in is not set up', function (): void {
    config(['services.google.audiences' => []]);
    ($this->signIn)(($this->token)())
        ->assertStatus(503)
        ->assertJsonPath('message', "Google sign-in isn't available yet. Please use your email.");
});
