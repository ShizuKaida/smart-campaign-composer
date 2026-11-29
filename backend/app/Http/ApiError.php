<?php

namespace App\Http;

use Illuminate\Http\JsonResponse;

/**
 * Builds the response body for user-facing API errors: a stable code plus parameters, never display text (D-56).
 */
final class ApiError
{
    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, string>  $headers
     */
    public static function response(string $code, array $params = [], int $status = 422, array $headers = []): JsonResponse
    {
        return new JsonResponse(
            ['error' => ['code' => $code, 'params' => (object) $params]],
            $status,
            $headers,
        );
    }
}
