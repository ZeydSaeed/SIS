<?php

namespace App\Application\Grading\Contracts;

/** The state of the last «احتساب الكل» of a school and year (cache only: the results themselves are in PostgreSQL). */
interface GradingStatusStore
{
    /** @param  array<string, mixed>  $state */
    public function putYearCalculation(int $schoolId, int $academicYearId, array $state): void;

    /** @return array<string, mixed>|null */
    public function yearCalculation(int $schoolId, int $academicYearId): ?array;
}
