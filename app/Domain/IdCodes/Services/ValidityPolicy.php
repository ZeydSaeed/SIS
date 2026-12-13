<?php

namespace App\Domain\IdCodes\Services;

use App\Domain\IdCodes\ValueObjects\ValidityMode;

/** The last day a new code is valid, from its category's validity rule. Null = no end date. */
final class ValidityPolicy
{
    /**
     * @param  list<string>  $yearEnds  end dates (Y-m-d) of the year of issue and the years after it, in order —
     *                                  when fewer are known than needed, each missing year adds one calendar year.
     */
    public static function validUntil(ValidityMode $mode, ?int $value, \DateTimeImmutable $issuedOn, array $yearEnds): ?string
    {
        return match ($mode) {
            ValidityMode::UntilRevoked, ValidityMode::UntilLeaving => null,
            ValidityMode::Months => $issuedOn->modify('+'.max(1, (int) $value).' months')->modify('-1 day')->format('Y-m-d'),
            ValidityMode::AcademicYears => self::yearsEnd(max(1, (int) $value), $issuedOn, $yearEnds),
        };
    }

    /** @param  list<string>  $yearEnds */
    private static function yearsEnd(int $years, \DateTimeImmutable $issuedOn, array $yearEnds): string
    {
        if (isset($yearEnds[$years - 1])) {
            return $yearEnds[$years - 1];
        }
        if ($yearEnds === []) {
            // No academic year known: a year counts as twelve months from the day of issue.
            return $issuedOn->modify('+'.$years.' years')->modify('-1 day')->format('Y-m-d');
        }
        $last = new \DateTimeImmutable($yearEnds[count($yearEnds) - 1]);

        return $last->modify('+'.($years - count($yearEnds)).' years')->format('Y-m-d');
    }
}
