<?php

namespace App\Http\Controllers;

use App\Domain\Segment\AudienceCounter;
use App\Domain\Segment\SegmentRuleValidator;
use App\Http\ApiError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SegmentPreviewController extends Controller
{
    /**
     * Validates a rule and counts its audience, for the live count in the rule editor (D-70).
     */
    public function __invoke(Request $request, SegmentRuleValidator $validator, AudienceCounter $counter): JsonResponse
    {
        // The raw body keeps JSON objects as objects, which the JSON Schema check needs.
        $body = json_decode($request->getContent());
        $rule = is_object($body) && property_exists($body, 'rule') ? $body->rule : null;

        if (! is_object($rule)) {
            return $this->invalid([['path' => 'rule', 'code' => 'missing_rule', 'params' => []]]);
        }

        $result = $validator->validate($rule);

        if (! $result->isValid()) {
            return $this->invalid($result->errors());
        }

        return response()->json(['data' => [
            'rule' => $result->rule(),
            'audience' => $counter->count($result->rule()),
        ]]);
    }

    /**
     * @param  list<array{path: string, code: string, params: array<string, mixed>}>  $errors
     */
    private function invalid(array $errors): JsonResponse
    {
        return ApiError::response('invalid_segment_rule', ['errors' => $errors]);
    }
}
