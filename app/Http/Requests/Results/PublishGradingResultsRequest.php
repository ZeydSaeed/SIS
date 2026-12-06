<?php

namespace App\Http\Requests\Results;

use App\Http\Requests\Grading\GradingWriteRequest;

/** «نشر النتائج للطلاب» (DEC-077): a section, and an entry period of the scheme or none (the final result). */
final class PublishGradingResultsRequest extends GradingWriteRequest
{
    protected function writeRules(): array
    {
        return [
            'academic_year_id' => ['required', 'integer', 'min:1'],
            'section_id' => ['required', 'integer', 'min:1'],
            'period_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
