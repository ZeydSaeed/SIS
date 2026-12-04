<?php

namespace App\Http\Requests\Grading;

use App\Http\Requests\Exams\AssessmentPlanRequest;

/** Where a draft scheme applies. (exam.type.manage) */
final class SchemeScopesRequest extends AssessmentPlanRequest
{
    protected function planRules(): array
    {
        return [
            'scopes' => ['present', 'array', 'max:100'],
            'scopes.*.branch_id' => ['nullable', 'integer', 'min:1'],
            'scopes.*.department_id' => ['nullable', 'integer', 'min:1'],
            'scopes.*.class_id' => ['nullable', 'integer', 'min:1'],
            'scopes.*.section_id' => ['nullable', 'integer', 'min:1'],
            'scopes.*.subject_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
