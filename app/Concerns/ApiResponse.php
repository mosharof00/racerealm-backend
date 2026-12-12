<?php

namespace App\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

trait ApiResponse
{
    /**
     * Returns a standardized success response.
     *
     * @param  mixed  $data  The data to be included.
     * @param  string|null  $message  An optional success message.
     * @param  int  $code  The HTTP status code.
     */
    public function success(mixed $data = [], ?string $message = null, int $code = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'code' => $code,
            'message' => $message,
            'data' => $data,
            'timestamp' => now()->toIso8601String().' GMT'.now()->format('P'),
        ], $code);
    }

    /**
     * Returns a standardized error response.
     *
     * @param  string|null  $message  An optional error message.
     * @param  int  $code  The HTTP status code.
     * @param  array  $errors  The error details.
     * @param  string|null  $redirectTo  The URL to redirect to.
     */
    public function error(?string $message = null, int $code = 500, array $errors = [], ?string $redirectTo = null): JsonResponse
    {
        return response()->json([
            'success' => false,
            'code' => $code,
            'message' => $message,
            'errors' => $errors,
            'redirectTo' => $redirectTo ?? '',
            'timestamp' => now()->toIso8601String().' GMT'.now()->format('P'),
        ], $code);
    }

    /**
     * Handles validation exceptions and returns a formatted error response.
     */
    private function validationError(ValidationException $exception): JsonResponse
    {
        // Cleanly extract the first validation error message without nested loops
        $firstError = collect($exception->errors())->flatten()->first();

        return $this->error(
            message: $firstError ?? 'Validation failed.',
            code: 422,
            errors: $exception->errors()
        );
    }
}
