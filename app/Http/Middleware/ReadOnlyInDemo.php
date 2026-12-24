<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The client demo runs on a developer's machine, where saving these settings
 * would overwrite the real .env and delete the real key files.
 */
class ReadOnlyInDemo
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->environment('demo') && ! $request->isMethodSafe()) {
            return back()->with('error', 'These settings are read-only in the demo.');
        }

        return $next($request);
    }
}
