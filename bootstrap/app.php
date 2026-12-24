<?php

use App\Exceptions\ApiException;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RejectRevokedDeviceTokens;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // A proxy on this machine (a tunnel or nginx) may set the real scheme and
        // client address. Requests from anywhere else cannot.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);
        $middleware->preventRequestForgery(except: [
            'api/*',
        ]);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->api(append: [
            RejectRevokedDeviceTokens::class,
        ]);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(function (Request $request) {
            return $request->is('api/*');
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $statusCode = 500;
            $errors = [];
            $redirectTo = '';

            $modelException = $e instanceof ModelNotFoundException
                ? $e
                : ($e->getPrevious() instanceof ModelNotFoundException ? $e->getPrevious() : null);

            if ($e instanceof ApiException) {
                $statusCode = $e->getStatusCode();
                $errors = $e->getErrors();
                $redirectTo = $e->getRedirectTo() ?? '';
            } elseif ($modelException) {
                $statusCode = 404;
            } elseif ($e instanceof ValidationException) {
                $statusCode = 422;
                $errors = $e->errors();
            } elseif ($e instanceof AuthenticationException) {
                $statusCode = 401;
            } elseif ($e instanceof HttpExceptionInterface) {
                $statusCode = $e->getStatusCode();
            }

            $safeMessage = match ($statusCode) {
                401 => 'Unauthenticated.',
                403 => 'You are not authorized to perform this action.',
                404 => $modelException
                    ? class_basename($modelException->getModel()).' not found.'
                    : 'Resource not found.',
                422 => 'The given data was invalid.',
                default => 'Something went wrong. Please try again later.',
            };

            $message = (app()->environment('local') || $e instanceof ApiException) && ! $modelException
                ? $e->getMessage()
                : $safeMessage;

            return response()->json([
                'success' => false,
                'code' => $statusCode,
                'message' => $message,
                'errors' => $errors,
                'redirectTo' => $redirectTo,
                'timestamp' => now()->toIso8601String().' GMT'.now()->format('P'),
            ], $statusCode);
        });

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            if ($request->is('api/*')) {
                return $response;
            }

            $statusCode = $response->getStatusCode();

            if (in_array($statusCode, [500, 503, 404, 403, 419, 429, 401])) {
                $isLocal = app()->environment('local');
                if ($statusCode === 500 && $isLocal) {
                    return $response;
                }

                return Inertia::render('error', [
                    'status' => $statusCode,
                ])
                    ->toResponse($request)
                    ->setStatusCode($statusCode);
            }

            return $response;
        });
    })->create();
