<?php

namespace App\Http\Requests\Grading;

use App\Http\Requests\Exams\AssessmentPlanRequest;

/** «نسخ القالب»: copies of a template. (exam.type.manage) */
final class SchemeTemplateCopyRequest extends AssessmentPlanRequest
{
    protected function planRules(): array
    {
        return [
            'template_id' => ['required', 'integer', 'min:1'],
            'copies' => ['required', 'integer', 'between:1,20'],
        ];
    }
}
