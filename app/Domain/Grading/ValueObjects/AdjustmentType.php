<?php

namespace App\Domain\Grading\ValueObjects;

/** grading.adjustments.adjustment_type — decision marks and other authorised additions (never written over a grade). */
enum AdjustmentType: int
{
    case Decision = 1;
    case Authorized = 2;
    case Administrative = 3;
    case Other = 9;

    /** Only decision marks are bounded by the plan's decision cap (HOLD H3 until the regulation is confirmed). */
    public function isCapped(): bool
    {
        return $this === self::Decision;
    }
}
