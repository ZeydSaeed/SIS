<?php

namespace App\Http\Requests\Grading;

use App\Http\Requests\Exams\AssessmentPlanRequest;

/** Remove templates from the «البداية» list. (exam.type.manage) */
final class SchemeTemplateDeleteRequest extends AssessmentPlanRequest
{
    protected function planRules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'min:1'],
        ];
    }
}
