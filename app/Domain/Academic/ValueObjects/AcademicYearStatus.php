<?php

namespace App\Domain\Academic\ValueObjects;

/**
 * The state of an academic year (owner's decision, 2026-12-13). The current year is always an active one; the
 * other states are shown and kept on «السنوات الدراسية» (blocking writes in other modules for a closed year is a
 * later phase).
 */
enum AcademicYearStatus: int
{
    case Active = 1;
    case Inactive = 2;
    case Draft = 3;
    case Closed = 4;
    case Archived = 5;

    /** A closed or archived year is read-only in every module (database trigger `academic_year_lock`). */
    public function locked(): bool
    {
        return $this === self::Closed || $this === self::Archived;
    }

    /** @return list<int> */
    public static function values(): array
    {
        return array_map(static fn (self $s): int => $s->value, self::cases());
    }
}
