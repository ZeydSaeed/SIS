<?php

namespace App\Domain\Academic\Services;

/**
 * «نسخ السنة» (2026-12-13): a draft of the next year from an existing one — every date one year later, «2026-2027»
 * in the code and name becomes «2027-2028». Nothing is written: the draft opens on the new year's page.
 */
final class AcademicYearCopy
{
    public static function shiftDate(string $date): string
    {
        return (new \DateTimeImmutable($date))->modify('+1 year')->format('Y-m-d');
    }

    public static function shiftText(string $text): string
    {
        // Every year number (19xx / 20xx …) moves one on: «2026-2027» → «2027-2028», «QA-2091» → «QA-2092».
        return preg_replace_callback('/(?<!\d)(19|2\d)(\d{2})(?!\d)/u', static fn (array $m): string => (string) ((int) ($m[1].$m[2]) + 1), $text) ?? $text;
    }
}
