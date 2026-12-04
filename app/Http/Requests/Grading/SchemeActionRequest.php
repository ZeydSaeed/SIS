<?php

namespace App\Http\Requests\Grading;

use App\Http\Requests\Exams\AssessmentPlanRequest;

/** Activate, retire or version a scheme. (exam.type.manage) */
final class SchemeActionRequest extends AssessmentPlanRequest
{
    protected function planRules(): array
    {
        return [

        ];
    }
}
