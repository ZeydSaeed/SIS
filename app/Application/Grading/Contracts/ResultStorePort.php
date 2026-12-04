<?php

namespace App\Application\Grading\Contracts;

/** Calculation runs and calculated subject results (grading.calculation_runs / subject_results). Append-only. */
interface ResultStorePort
{
    /** @param  array<string, int>  $counts students, complete, incomplete, passed, failed */
    public function insertRun(int $schoolId, int $academicYearId, int $planId, int $subjectId, int $sectionId, array $counts, int $actorUserId): int;

    /**
     * @param  list<int>  $enrollmentIds
     * @return array<int, string> enrollment id → fingerprint of its current result
     */
    public function currentFingerprints(int $schoolId, int $academicYearId, int $subjectId, array $enrollmentIds): array;

    /** @param  list<int>  $enrollmentIds */
    public function supersede(int $schoolId, int $academicYearId, int $subjectId, array $enrollmentIds): void;

    /** @param  array<string, mixed>  $row */
    public function insertResult(array $row): void;
}
