<?php

namespace App\Domain\Academic\Services;

use App\Domain\Academic\Data\AcademicYearSnapshot;
use App\Domain\Academic\Repositories\AcademicYearRepositoryInterface;
use App\Domain\Academic\ValueObjects\AcademicYearStatus;

/**
 * Rules of «السنوات الدراسية». Answers with the first broken rule's error code (Arabic text in the UI), so a database
 * constraint behind it never surfaces as a 500. The code is fixed after creation; the current year stays active.
 */
final class AcademicYearGuard
{
    public const MAX_CODE = 20;

    public const MAX_NAME = 100;

    public function __construct(
        private readonly AcademicYearRepositoryInterface $years,
    ) {}

    /** @return string|null error code */
    public function saveRejection(?int $yearId, string $code, string $name, string $startDate, string $endDate, int $status): ?string
    {
        $year = null;
        if ($yearId !== null) {
            $year = $this->years->findById($yearId);
            if ($year === null) {
                return 'academic.year_not_found';
            }
        } else {
            if ($code === '' || mb_strlen($code) > self::MAX_CODE) {
                return 'academic.year_code_invalid';
            }
            if ($this->years->findIdByCode($code) !== null) {
                return 'academic.year_code_taken';
            }
        }
        if ($name === '' || mb_strlen($name) > self::MAX_NAME) {
            return 'academic.year_name_invalid';
        }
        if (! self::isDate($startDate) || ! self::isDate($endDate) || $endDate <= $startDate) {
            return 'academic.year_dates_invalid';
        }

        // A closed / archived year's calendar is read-only — unless this save reopens it.
        if ($year !== null && AcademicYearStatus::tryFrom($year->status)?->locked() === true && AcademicYearStatus::tryFrom($status)?->locked() === true) {
            return 'academic.year_locked';
        }

        return $this->statusRejection($year, $status);
    }

    /** @return string|null error code */
    public function statusRejection(?AcademicYearSnapshot $year, int $status): ?string
    {
        $next = AcademicYearStatus::tryFrom($status);
        if ($next === null) {
            return 'academic.year_status_invalid';
        }
        if ($year !== null && $year->isCurrent && $status !== AcademicYearStatus::Active->value) {
            return 'academic.year_current_must_be_active';
        }

        return null;
    }

    /** @return string|null error code */
    public function currentRejection(?AcademicYearSnapshot $year): ?string
    {
        if ($year === null) {
            return 'academic.year_not_found';
        }

        return $year->status === AcademicYearStatus::Active->value ? null : 'academic.year_not_active';
    }

    /** «تلوين»: blank abbreviation = none. */
    public static function abbreviation(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @param  list<int>  $ids
     * @return string|null error code
     */
    public function appearanceRejection(array $ids, ?string $abbreviation, ?int $colorHue): ?string
    {
        if ($ids === [] || ($abbreviation !== null && mb_strlen($abbreviation) > 20) || ($colorHue !== null && ($colorHue < 0 || $colorHue > 359))) {
            return 'appearance.target_invalid';
        }
        foreach ($ids as $id) {
            if ($this->years->findById($id) === null) {
                return 'academic.year_not_found';
            }
        }

        return null;
    }

    private static function isDate(string $value): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $parsed !== false && $parsed->format('Y-m-d') === $value;
    }
}
