<?php

namespace App\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Reads `{"fields": {...}}` from a request body without turning JSON objects into arrays, so the schema sees the
 * content exactly as it was sent (D-39).
 */
final class ContentInput
{
    public static function from(Request $request): ?object
    {
        $body = json_decode($request->getContent());

        return is_object($body) && isset($body->fields) && is_object($body->fields) ? $body->fields : null;
    }

    public static function missing(): JsonResponse
    {
        return self::invalid([['path' => 'fields', 'code' => 'missing_content', 'params' => []]]);
    }

    /**
     * @param  list<array{path: string, code: string, params: array<string, mixed>}>  $errors
     */
    public static function invalid(array $errors): JsonResponse
    {
        return ApiError::response('invalid_content', ['errors' => $errors]);
    }
}
