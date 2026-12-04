<?php

namespace App\Http\Requests\Grading;

use App\Http\Requests\Exams\AssessmentPlanRequest;

/** Add, rename or archive a school type («نوع المكوّن» / «نوع التقويم»). (exam.type.manage) */
final class GradingItemTypeRequest extends AssessmentPlanRequest
{
    protected function planRules(): array
    {
        return [
            'category' => ['required', 'integer', 'in:1,2'],
            'type_id' => ['nullable', 'integer', 'min:1'],
            'name' => ['nullable', 'string', 'max:100'],
            'archive' => ['nullable', 'boolean'],
            'built_in_code' => ['nullable', 'integer', 'min:1', 'max:99'],
            'code' => ['nullable', 'integer', 'min:100', 'max:32767'],
        ];
    }
}
