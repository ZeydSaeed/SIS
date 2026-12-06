<?php

namespace App\Http\Requests\Results;

use App\Http\Requests\Grading\GradingWriteRequest;

/**
 * Marks entered on the «النتائج» sheet (DEC-077): one subject of one section in one entry period of the scheme — the
 * gradebook sheet the marks belong to — with a row per student and component (the raw text: a number, «غ» absent,
 * «م» excused, empty to clear). The gradebook command checks the exact ability (enter any, or the teacher's own
 * assignments), the sheet's state and every row, as on /exams/gradebook.
 */
final class EnterSheetMarkRequest extends GradingWriteRequest
{
    protected function writeRules(): array
    {
        return [
            'academic_year_id' => ['required', 'integer', 'min:1'],
            'section_id' => ['required', 'integer', 'min:1'],
            'subject_id' => ['required', 'integer', 'min:1'],
            'period_id' => ['required', 'integer', 'min:1'],
            'rows' => ['required', 'array', 'min:1', 'max:5000'],
            'rows.*.enrollment_id' => ['required', 'integer', 'min:1'],
            'rows.*.item_id' => ['required', 'integer', 'min:1'],
            'rows.*.value' => ['nullable', 'string', 'max:20'],
            'student_id' => ['prohibited'],
            'exam_enrollment_id' => ['prohibited'],
        ];
    }
}
