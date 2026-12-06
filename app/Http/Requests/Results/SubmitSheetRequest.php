<?php

namespace App\Http\Requests\Results;

use App\Http\Requests\Grading\GradingWriteRequest;

/**
 * «إرسال للاعتماد» from the «النتائج» sheet (DEC-077): the subject's gradebook sheet of the section in the entry period
 * goes to the approvers on /exams (the gradebook's own submit — complete marks, the teacher's own assignments).
 */
final class SubmitSheetRequest extends GradingWriteRequest
{
    protected function writeRules(): array
    {
        return [
            'academic_year_id' => ['required', 'integer', 'min:1'],
            'section_id' => ['required', 'integer', 'min:1'],
            'subject_id' => ['required', 'integer', 'min:1'],
            'period_id' => ['required', 'integer', 'min:1'],
        ];
    }
}
