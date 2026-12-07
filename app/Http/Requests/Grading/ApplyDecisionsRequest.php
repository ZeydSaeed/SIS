<?php

namespace App\Http\Requests\Grading;

/** «توزيع درجات القرار» on a section: the budget and the priorities of the window (DEC-078). */
final class ApplyDecisionsRequest extends GradingWriteRequest
{
    protected function writeRules(): array
    {
        return [
            'academic_year_id' => ['required', 'integer', 'min:1'],
            'section_id' => ['required', 'integer', 'min:1'],
            'budget' => ['nullable', 'string', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
            'priorities' => ['nullable', 'array', 'min:1', 'max:12'],
            'priorities.*.kind' => ['required', 'string', 'in:type,subject'],
            'priorities.*.id' => ['required', 'integer', 'min:1'],
        ];
    }
}
