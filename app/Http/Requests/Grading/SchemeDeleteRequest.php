<?php

namespace App\Http\Requests\Grading;

use App\Http\Requests\Exams\AssessmentPlanRequest;

/** Delete draft schemes that were never used. (exam.type.manage) */
final class SchemeDeleteRequest extends AssessmentPlanRequest
{
    protected function planRules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'min:1'],
        ];
    }
}
