<?php

namespace App\Domain\IdCodes\ValueObjects;

/**
 * How long a category's codes stay valid: until revoked; N months; N academic years (the year of issue counts as
 * the first — 1 = until the end of the current year, i.e. one class); or until the holder leaves (a student's
 * graduation / withdrawal, a teacher's end of service, the end of a duty).
 */
enum ValidityMode: int
{
    case UntilRevoked = 1;
    case Months = 2;
    case AcademicYears = 3;
    case UntilLeaving = 4;

    public function takesValue(): bool
    {
        return $this === self::Months || $this === self::AcademicYears;
    }

    /** @return list<int> */
    public static function values(): array
    {
        return array_map(static fn (self $m): int => $m->value, self::cases());
    }
}
