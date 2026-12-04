<?php

namespace App\Http\Requests\Grading;

use App\Http\Requests\Exams\AssessmentPlanRequest;

/** The grading settings of a draft scheme. (exam.type.manage) */
final class SchemeSettingsRequest extends AssessmentPlanRequest
{
    protected function planRules(): array
    {
        return [
            'pass' => ['nullable', 'string', 'max:10'],
            'decimals' => ['required', 'integer', 'between:0,4'],
            'max_failed_subjects' => ['nullable', 'integer', 'between:0,50'],
            'decision_cap' => ['nullable', 'string', 'max:10'],
        ];
    }
}
