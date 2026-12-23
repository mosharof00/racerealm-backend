<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\UserDevice;
use Closure;
use Illuminate\Http\Request;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Symfony\Component\HttpFoundation\Response;

/**
 * An access token stays valid until it expires, even after its device is
 * signed out. This ends it at once: a token whose device was revoked (logout,
 * "sign out of all devices", password change) is refused.
 */
class RejectRevokedDeviceTokens
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->bearerToken() === null) {
            return $next($request);
        }

        try {
            $payload = JWTAuth::setRequest($request)->parseToken()->getPayload();
        } catch (JWTException) {
            // Missing, expired or malformed: the auth guard answers that.
            return $next($request);
        }

        $deviceId = $payload->get('jti');
        if ($deviceId === null || $payload->get('type') !== 'access') {
            return $next($request);
        }

        $active = UserDevice::query()
            ->whereKey($deviceId)
            ->where('user_id', $payload->get('sub'))
            ->whereNull('revoked_at')
            ->exists();

        if (! $active) {
            throw new ApiException('You were signed out on this device. Please sign in again.', 401);
        }

        return $next($request);
    }
}
