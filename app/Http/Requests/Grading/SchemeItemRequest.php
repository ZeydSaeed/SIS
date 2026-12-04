<?php

namespace App\Http\Requests\Grading;

use App\Http\Requests\Exams\AssessmentPlanRequest;

/** Add items under a parent, or change one item, of a draft scheme. (exam.type.manage) */
final class SchemeItemRequest extends AssessmentPlanRequest
{
    protected function planRules(): array
    {
        return [
            'parent_id' => ['nullable', 'integer', 'min:1'],
            'titles' => ['nullable', 'array', 'max:12'],
            'titles.*' => ['string', 'max:150'],
            'title' => ['nullable', 'string', 'max:150'],
            'kind' => ['required', 'integer', 'between:1,4'],
            'term_id' => ['nullable', 'integer', 'min:1'],
            'delivery_mode' => ['nullable', 'integer', 'between:1,6'],
            'aggregation' => ['nullable', 'integer', 'between:1,3'],
            'max' => ['nullable', 'string', 'max:10'],
            'weight' => ['nullable', 'string', 'max:10'],
            'title_en' => ['nullable', 'string', 'max:150'],
            'pass' => ['nullable', 'string', 'max:10'],
            'is_required' => ['nullable', 'boolean'],
            'component_type' => ['nullable', 'integer'],
        ];
    }
}
