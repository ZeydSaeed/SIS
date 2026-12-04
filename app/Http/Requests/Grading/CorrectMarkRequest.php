<?php

namespace App\Http\Requests\Grading;

/** Correct one mark of an approved sheet (with a reason). */
final class CorrectMarkRequest extends GradingWriteRequest
{
    protected function writeRules(): array
    {
        return [
            'enrollment_id' => ['required', 'integer', 'min:1'],
            'item_id' => ['required', 'integer', 'min:1'],
            'value' => ['required', 'string', 'max:20'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
