<?php

namespace App\Http\Requests\Grading;

use App\Http\Requests\Exams\AssessmentPlanRequest;

/** Create a grading scheme (blank, the default template, or a copy). (exam.type.manage) */
final class CreateSchemeRequest extends AssessmentPlanRequest
{
    protected function planRules(): array
    {
        return [
            'academic_year_id' => ['required', 'integer', 'min:1'],
            'code' => ['required', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:150'],
            'source' => ['required', 'string', 'in:blank,template,copy,saved'],
            'template_id' => ['nullable', 'required_if:source,saved', 'integer', 'min:1'],
            'copy_from_plan_id' => ['nullable', 'required_if:source,copy', 'integer', 'min:1'],
            'months_per_term' => ['nullable', 'integer', 'between:1,12'],
            'scopes' => ['nullable', 'array', 'max:200'],
            'scopes.*.branch_id' => ['nullable', 'integer', 'min:1'],
            'scopes.*.department_id' => ['nullable', 'integer', 'min:1'],
            'scopes.*.class_id' => ['nullable', 'integer', 'min:1'],
            'scopes.*.section_id' => ['nullable', 'integer', 'min:1'],
            'scopes.*.subject_id' => ['nullable', 'integer', 'min:1'],
            'scheme_type' => ['nullable', 'string', 'max:100'],
            'delivery_mode' => ['nullable', 'integer', 'between:1,6'],
            'settings' => ['nullable', 'array'],
            'settings.pass' => ['nullable', 'string', 'max:10'],
            'settings.decimals' => ['nullable', 'integer', 'between:0,4'],
            'settings.max_failed_subjects' => ['nullable', 'integer', 'between:0,50'],
            'settings.decision_cap' => ['nullable', 'string', 'max:10'],
        ];
    }
}
