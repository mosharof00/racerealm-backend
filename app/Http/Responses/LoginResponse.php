<?php

namespace App\Http\Responses;

use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

class LoginResponse implements LoginResponseContract
{
    public function toResponse($request): Response
    {
        $redirectUrl = $this->resolveRedirectUrl($request);

        return $request->wantsJson()
            ? response()->json(['two_factor' => false])
            : redirect()->to($redirectUrl);
    }

    /**
     * Determine the post-login redirect URL based on the authenticated user's role.
     */
    private function resolveRedirectUrl($request): string
    {
        $user = $request->user();

        if ($user->hasAnyRole(['admin', 'super-admin'])) {
            return route('dashboard');
        }

        return '/users';
    }
}
