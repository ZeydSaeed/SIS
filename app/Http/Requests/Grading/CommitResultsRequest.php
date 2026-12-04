<?php

namespace App\Http\Requests\Grading;

/** Calculate and record the results of a section and subject. */
final class CommitResultsRequest extends GradingWriteRequest
{
    protected function writeRules(): array
    {
        return [
            'academic_year_id' => ['required', 'integer', 'min:1'],
            'section_id' => ['required', 'integer', 'min:1'],
            'subject_id' => ['required', 'integer', 'min:1'],
        ];
    }
}
