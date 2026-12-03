<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GenerateSegmentRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // A changed brief to read the rule from; without it the stored brief is used (D-87).
            'brief' => ['sometimes', 'required', 'string', 'min:10', 'max:2000'],
        ];
    }
}
