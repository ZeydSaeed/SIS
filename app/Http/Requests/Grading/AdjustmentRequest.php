<?php

namespace App\Http\Requests\Grading;

/** Propose an adjustment (decision mark, authorised addition …). */
final class AdjustmentRequest extends GradingWriteRequest
{
    protected function writeRules(): array
    {
        return [
            'enrollment_id' => ['required', 'integer', 'min:1'],
            'subject_id' => ['required', 'integer', 'min:1'],
            'adjustment_type' => ['required', 'integer', 'in:1,2,3,9'],
            'amount' => ['required', 'numeric', 'between:-100,100'],
            'reason' => ['required', 'string', 'max:500'],
            'reference' => ['nullable', 'string', 'max:200'],
            'authority' => ['nullable', 'string', 'max:200'],
        ];
    }
}
