<?php

namespace App\Http\Requests\Grading;

/** «احتساب الكل» of a year (queued). */
final class CalculateYearRequest extends GradingWriteRequest
{
    protected function writeRules(): array
    {
        return ['academic_year_id' => ['required', 'integer', 'min:1']];
    }
}
