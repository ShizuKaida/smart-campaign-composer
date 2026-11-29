<?php

namespace App\Http\Controllers;

use App\Domain\Segment\AudienceCounter;
use App\Domain\Segment\SegmentRuleValidator;
use App\Http\RuleInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SegmentPreviewController extends Controller
{
    /**
     * Validates a rule and counts its audience, for the live count in the rule editor (D-70).
     */
    public function __invoke(Request $request, SegmentRuleValidator $validator, AudienceCounter $counter): JsonResponse
    {
        $rule = RuleInput::from($request);

        if ($rule === null) {
            return RuleInput::missing();
        }

        $result = $validator->validate($rule);

        if (! $result->isValid()) {
            return RuleInput::invalid($result->errors());
        }

        return response()->json(['data' => [
            'rule' => $result->rule(),
            'audience' => $counter->count($result->rule()),
        ]]);
    }
}
