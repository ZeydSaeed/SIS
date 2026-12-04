<?php

namespace App\Http\Requests\Grading;

/** «تطبيق قرار الدرجات» on a section. */
final class ApplyDecisionsRequest extends GradingWriteRequest
{
    protected function writeRules(): array
    {
        return [
            'academic_year_id' => ['required', 'integer', 'min:1'],
            'section_id' => ['required', 'integer', 'min:1'],
        ];
    }
}
