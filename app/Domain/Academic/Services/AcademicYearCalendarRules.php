<?php

namespace App\Domain\Academic\Services;

use App\Domain\Academic\Exceptions\AcademicTermException;

/**
 * The calendar of one academic year as the owner builds it on the year's page (2026-12-13): its terms (one or
 * more, the usual term rules), its breaks (holidays shared by every school) and its other items (exam periods,
 * registration, occasions…). Everything lies inside the year's dates. Answers with the first broken rule's code.
 */
final class AcademicYearCalendarRules
{
    /** Holiday types a year's page sets: 1 official, 3 mid-year / between terms, 4 spring break, 5 end of year. */
    public const BREAK_TYPES = [1, 3, 4, 5];

    /** 1 exam period, 2 registration / admission, 3 occasion / activity, 4 other. */
    public const EVENT_TYPES = [1, 2, 3, 4];

    public const MAX_BREAK_NAME = 255;

    public const MAX_EVENT_NAME = 150;

    /**
     * @param  list<array{id: ?int, code: string, name: string, order: int, start: string, end: string}>  $terms
     * @param  list<array{id: ?int, name: string, type: int, start: string, end: string}>  $breaks
     * @param  list<array{id: ?int, name: string, type: int, start: string, end: string}>  $events
     * @return array{error: ?string, terms: list<array{id: ?int, code: string, name: string, order: int, start: string, end: string}>}
     */
    public static function check(string $yearStart, string $yearEnd, array $terms, array $breaks, array $events): array
    {
        try {
            $checkedTerms = TermPlanRules::check($terms, $yearStart, $yearEnd);
        } catch (AcademicTermException $e) {
            return ['error' => $e->errorCode(), 'terms' => []];
        }

        foreach ($breaks as $b) {
            $error = self::item($b, self::BREAK_TYPES, self::MAX_BREAK_NAME, $yearStart, $yearEnd, 'academic.year_break');
            if ($error !== null) {
                return ['error' => $error, 'terms' => []];
            }
        }
        foreach ($events as $e) {
            $error = self::item($e, self::EVENT_TYPES, self::MAX_EVENT_NAME, $yearStart, $yearEnd, 'academic.year_event');
            if ($error !== null) {
                return ['error' => $error, 'terms' => []];
            }
        }

        return ['error' => null, 'terms' => $checkedTerms];
    }

    /**
     * @param  array{id: ?int, name: string, type: int, start: string, end: string}  $row
     * @param  list<int>  $types
     */
    private static function item(array $row, array $types, int $maxName, string $yearStart, string $yearEnd, string $prefix): ?string
    {
        $name = trim($row['name']);
        if ($name === '' || mb_strlen($name) > $maxName || ! in_array($row['type'], $types, true)) {
            return $prefix.'_invalid';
        }
        if (! self::isDate($row['start']) || ! self::isDate($row['end']) || $row['end'] < $row['start']) {
            return $prefix.'_dates_invalid';
        }
        if (! AcademicYearDateWindow::contains($yearStart, $yearEnd, $row['start'], $row['end'])) {
            return $prefix.'_outside_year';
        }

        return null;
    }

    private static function isDate(string $value): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $parsed !== false && $parsed->format('Y-m-d') === $value;
    }
}
