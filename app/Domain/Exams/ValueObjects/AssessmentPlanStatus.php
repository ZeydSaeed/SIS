<?php

namespace App\Domain\Exams\ValueObjects;

/** exams.assessment_plans.status — draft (editable) → active (frozen) → retired. */
enum AssessmentPlanStatus: int
{
    case Draft = 1;
    case Active = 2;
    case Retired = 3;

    public function isEditable(): bool
    {
        return $this === self::Draft;
    }
}
