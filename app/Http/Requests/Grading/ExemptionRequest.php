<?php

namespace App\Http\Requests\Grading;

/** Propose an exemption (individual or general). */
final class ExemptionRequest extends GradingWriteRequest
{
    protected function writeRules(): array
    {
        return [
            'academic_year_id' => ['required', 'integer', 'min:1'],
            'enrollment_id' => ['nullable', 'integer', 'min:1'],
            'department_id' => ['nullable', 'integer', 'min:1'],
            'class_id' => ['nullable', 'integer', 'min:1'],
            'section_id' => ['nullable', 'integer', 'min:1'],
            'subject_id' => ['required', 'integer', 'min:1'],
            'method' => ['required', 'integer', 'in:1,2'],
            'score' => ['nullable', 'required_if:method,2', 'numeric', 'min:0', 'max:1000'],
            'reason' => ['required', 'string', 'max:500'],
            'reference' => ['nullable', 'string', 'max:200'],
        ];
    }
}
