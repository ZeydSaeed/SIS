<?php

namespace App\Http\Requests\Grading;

use App\Http\Requests\Exams\AssessmentPlanRequest;

/** Save a scheme as a template, or rename a template. (exam.type.manage) */
final class SchemeTemplateRequest extends AssessmentPlanRequest
{
    protected function planRules(): array
    {
        return [
            'plan_id' => ['nullable', 'integer', 'min:1'],
            'template_id' => ['nullable', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'tree' => ['nullable', 'array', 'max:50'],
            'settings' => ['nullable', 'array'],
        ];
    }
}
