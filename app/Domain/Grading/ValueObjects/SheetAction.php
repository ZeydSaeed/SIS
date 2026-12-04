<?php

namespace App\Domain\Grading\ValueObjects;

/** grading.gradebook_sheet_events.action — every step of a sheet is logged (append-only). */
enum SheetAction: int
{
    case Created = 1;
    case Saved = 2;
    case Submitted = 3;
    case Taken = 4;
    case Approved = 5;
    case Returned = 6;
    case Reopened = 7;
    case Locked = 8;
    case Corrected = 9;

    public static function fromName(string $name): ?self
    {
        return match ($name) {
            'submit' => self::Submitted,
            'take' => self::Taken,
            'approve' => self::Approved,
            'return' => self::Returned,
            'reopen' => self::Reopened,
            'lock' => self::Locked,
            default => null,
        };
    }

    /** A reason is required to send a sheet back or to reopen it. */
    public function needsNote(): bool
    {
        return $this === self::Returned || $this === self::Reopened || $this === self::Corrected;
    }
}
