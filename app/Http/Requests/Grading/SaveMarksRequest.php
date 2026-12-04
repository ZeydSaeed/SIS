<?php

namespace App\Http\Requests\Grading;

/** Save typed / pasted marks of one sheet. */
final class SaveMarksRequest extends GradingWriteRequest
{
    protected function writeRules(): array
    {
        return [
            'academic_year_id' => ['required', 'integer', 'min:1'],
            'section_id' => ['required', 'integer', 'min:1'],
            'subject_id' => ['required', 'integer', 'min:1'],
            'item_id' => ['required', 'integer', 'min:1'],
            'lock_version' => ['nullable', 'integer', 'min:0'],
            'rows' => ['required', 'array', 'min:1', 'max:5000'],
            'rows.*.enrollment_id' => ['required', 'integer', 'min:1'],
            'rows.*.item_id' => ['required', 'integer', 'min:1'],
            'rows.*.value' => ['nullable', 'string', 'max:20'],
        ];
    }
}
