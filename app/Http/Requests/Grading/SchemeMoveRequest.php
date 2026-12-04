<?php

namespace App\Http\Requests\Grading;

use App\Http\Requests\Exams\AssessmentPlanRequest;

/** Move an item of a draft scheme. (exam.type.manage) */
final class SchemeMoveRequest extends AssessmentPlanRequest
{
    protected function planRules(): array
    {
        return [
            'parent_id' => ['nullable', 'integer', 'min:1'],
            'position' => ['required', 'integer', 'min:1', 'max:1000'],
        ];
    }
}
