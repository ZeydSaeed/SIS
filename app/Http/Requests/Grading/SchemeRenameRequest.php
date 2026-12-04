<?php

namespace App\Http\Requests\Grading;

use App\Http\Requests\Exams\AssessmentPlanRequest;

/** Rename a draft scheme. (exam.type.manage) */
final class SchemeRenameRequest extends AssessmentPlanRequest
{
    protected function planRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'scheme_type' => ['nullable', 'string', 'max:100'],
        ];
    }
}
