<?php

namespace App\Domain\Grading\ValueObjects;

/** grading.gradebook_sheets.status — the life of one gradebook sheet (ADR-026). */
enum GradebookSheetStatus: int
{
    case Draft = 1;
    case Submitted = 2;
    case UnderReview = 3;
    case Approved = 4;
    case Locked = 5;

    /** Marks may be typed only while the sheet is a draft. */
    public function isEditable(): bool
    {
        return $this === self::Draft;
    }

    /** Approved and locked sheets hold finalized official grades. */
    public function isFinal(): bool
    {
        return $this === self::Approved || $this === self::Locked;
    }
}
