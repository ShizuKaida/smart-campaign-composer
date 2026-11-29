<?php

namespace App\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Reads `{"rule": ...}` from a request body. The raw body is decoded without associative arrays so JSON objects stay
 * objects, which the JSON Schema check needs ({} and [] are different there).
 */
final class RuleInput
{
    public static function from(Request $request): ?object
    {
        $body = json_decode($request->getContent());

        return is_object($body) && isset($body->rule) && is_object($body->rule) ? $body->rule : null;
    }

    /**
     * The error returned when the body has no rule object (D-70).
     */
    public static function missing(): JsonResponse
    {
        return self::invalid([['path' => 'rule', 'code' => 'missing_rule', 'params' => []]]);
    }

    /**
     * @param  list<array{path: string, code: string, params: array<string, mixed>}>  $errors
     */
    public static function invalid(array $errors): JsonResponse
    {
        return ApiError::response('invalid_segment_rule', ['errors' => $errors]);
    }
}
