<?php

namespace App\Domain\Grading\ValueObjects;

/** Status of an adjustment or an exemption: proposed → approved | rejected | cancelled; approved → cancelled. */
enum DecisionStatus: int
{
    case Proposed = 1;
    case Approved = 2;
    case Rejected = 3;
    case Cancelled = 4;

    public function canBecome(self $next): bool
    {
        return match ($this) {
            self::Proposed => in_array($next, [self::Approved, self::Rejected, self::Cancelled], true),
            self::Approved => $next === self::Cancelled,
            default => false,
        };
    }
}
