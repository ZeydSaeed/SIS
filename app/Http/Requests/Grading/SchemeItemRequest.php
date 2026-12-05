<?php

namespace App\Http\Requests\Grading;

use App\Http\Requests\Exams\AssessmentPlanRequest;
use Illuminate\Support\Facades\DB;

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
            'aggregation' => ['nullable', 'integer', 'between:1,4'],
            'max' => ['nullable', 'string', 'max:10'],
            'weight' => ['nullable', 'string', 'max:10'],
            'title_en' => ['nullable', 'string', 'max:150'],
            'pass' => ['nullable', 'string', 'max:10'],
            'is_required' => ['nullable', 'boolean'],
            'component_type' => ['nullable', 'integer', 'min:1', 'max:32767', self::schoolType(1)],
            'function_code' => ['nullable', 'string', 'max:30'],
            'function_arg' => ['nullable', 'string', 'max:10'],
            'function_params' => ['nullable', 'array'],
            'sources' => ['nullable', 'array', 'max:50'],
            'sources.*' => ['integer', 'min:1'],
            'is_final' => ['nullable', 'boolean'],
            'abbreviation' => ['nullable', 'string', 'max:20'],
            'function_params.op' => ['nullable', 'string', 'max:2'],
            'function_params.value' => ['nullable', 'numeric', 'between:0,100'],
            'function_params.then' => ['nullable', 'string', 'max:10'],
            'function_params.else' => ['nullable', 'string', 'max:10'],
            'function_params.then_value' => ['nullable', 'numeric', 'between:0,100'],
            'function_params.else_value' => ['nullable', 'numeric', 'between:0,100'],
            'evaluation_type' => ['nullable', 'integer', 'min:100', 'max:32767', self::schoolType(2)],
        ];
    }

    /** A code >= 100 must be one of the school's active types of the category (RLS keeps it to the school). */
    private static function schoolType(int $category): \Closure
    {
        return static function (string $attribute, mixed $value, \Closure $fail) use ($category): void {
            if ((int) $value >= 100 && ! DB::table('grading.item_types')->where('category', $category)->where('code', (int) $value)->where('status', 1)->exists()) {
                $fail('grading.type_unknown');
            }
        };
    }
}
