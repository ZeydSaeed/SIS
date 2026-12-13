<?php

namespace App\Domain\Enrollment\Services;

use App\Domain\Enrollment\ValueObjects\SectionLetter;

/**
 * Rules for creating / editing classes (الصفوف) and sections (الشعب).
 * Returns the first violated rule as an error code, or null when the input is valid.
 *
 * - Names are required (≤ 100 chars) and unique among the class's year / the section's class.
 * - Capacity is optional; when set it is 1…500 and never below the active enrollments it holds.
 * - A class's grade level changes only while the class has no active enrollments
 *   (the governing curriculum is matched by grade level).
 */
final class EnrollmentStructureGuard
{
    public const MAX_NAME_LENGTH = 100;

    public const MAX_CAPACITY = 500;

    public function nameError(string $name, bool $taken, string $prefix): ?string
    {
        $trimmed = trim($name);
        if ($trimmed === '' || mb_strlen($trimmed) > self::MAX_NAME_LENGTH) {
            return $prefix.'_name_invalid';
        }

        return $taken ? $prefix.'_name_taken' : null;
    }

    /** A section name is a letter A / B / C or another name («أخرى», see SectionLetter::name), unique within its class. */
    public function sectionNameError(string $name, bool $taken): ?string
    {
        if (SectionLetter::name($name) === null) {
            return 'enrollment.section_letter_invalid';
        }

        return $taken ? 'enrollment.section_name_taken' : null;
    }

    public function capacityError(?int $capacity, int $activeEnrollments, string $prefix): ?string
    {
        if ($capacity === null) {
            return null;
        }

        if ($capacity < 1 || $capacity > self::MAX_CAPACITY) {
            return $prefix.'_capacity_invalid';
        }

        return $capacity < $activeEnrollments ? $prefix.'_capacity_below_enrolled' : null;
    }

    /**
     * A class that holds fewer seats than its sections together can never fill them: not an error (a class limit
     * below the sections is a legitimate cap), but worth telling the user.
     *
     * @return list<string> warning keys (with `?class=…&sections=…` parameters)
     */
    public function capacityWarnings(?int $classCapacity, int $sectionsCapacitySum): array
    {
        return $classCapacity !== null && $sectionsCapacitySum > $classCapacity
            ? ['enrollment.class_capacity_below_sections?class='.$classCapacity.'&sections='.$sectionsCapacitySum]
            : [];
    }

    public const MAX_CODE_LENGTH = 20;

    public const MAX_DESCRIPTION_LENGTH = 1000;

    /** A typed code (optional — blank = generated): up to 20 letters, digits, dashes or underscores, unique. */
    public function codeError(?string $code, bool $taken, string $prefix): ?string
    {
        if ($code === null) {
            return null;
        }
        if (preg_match('/^[\p{L}\p{N}_-]{1,'.self::MAX_CODE_LENGTH.'}$/u', $code) !== 1) {
            return $prefix.'_code_invalid';
        }

        return $taken ? $prefix.'_code_taken' : null;
    }

    public function descriptionError(?string $description, string $prefix): ?string
    {
        return $description !== null && mb_strlen($description) > self::MAX_DESCRIPTION_LENGTH ? $prefix.'_description_invalid' : null;
    }

    /**
     * «الحد الأقصى» of a section (optional): 1…500, not below its «السعة المسموح بها» nor below the students it
     * already holds.
     */
    public function maxCapacityError(?int $capacity, ?int $maxCapacity, int $activeEnrollments): ?string
    {
        return match (true) {
            $maxCapacity === null => null,
            $maxCapacity < 1 || $maxCapacity > self::MAX_CAPACITY => 'enrollment.section_max_capacity_invalid',
            $capacity !== null && $maxCapacity < $capacity => 'enrollment.section_max_below_capacity',
            $maxCapacity < $activeEnrollments => 'enrollment.section_max_below_enrolled',
            default => null,
        };
    }

    public function gradeLevelChangeError(int $currentGradeLevelId, int $newGradeLevelId, int $activeEnrollments): ?string
    {
        if ($currentGradeLevelId === $newGradeLevelId || $activeEnrollments === 0) {
            return null;
        }

        return 'enrollment.class_grade_level_locked';
    }
}
