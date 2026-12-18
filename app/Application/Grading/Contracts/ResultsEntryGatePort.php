<?php

namespace App\Application\Grading\Contracts;

use App\Domain\Results\Services\ResultsEntryPolicy;

/**
 * The teachers' entry rules stored on the «النتائج» pages (DEC-077, phase 2), as the gradebook needs them: the policy
 * of the school-year, a section's place key, and when each mark was first entered (its edit limit counts from there).
 */
interface ResultsEntryGatePort
{
    public function policy(int $schoolId, int $academicYearId): ResultsEntryPolicy;

    /**
     * «صلاحيات المدرسين» (page `teacher-permissions`, DEC-087): each teacher's own setting by teacher id — mode, reason,
     * limit, `sections` (teaching assignment id → mode, grantHours) and `view_subjects` (subjects they may read).
     *
     * @return array<int, array<string, mixed>>
     */
    public function teacherSettings(int $schoolId, int $academicYearId): array;

    /** The section's place key («branch:specialization:class:section name») — null when the section is not the school's. */
    public function placeKey(int $schoolId, int $sectionId, ?int $branchId, ?int $departmentId, int $classId): ?string;

    /**
     * The first entry time of each mark (every version, voided ones too) of the students and items in the subject.
     *
     * @param  list<int>  $enrollmentIds
     * @param  list<int>  $itemIds
     * @return array<int, array<int, string>> enrollment id → item id → timestamp
     */
    public function firstEntered(int $schoolId, int $academicYearId, int $subjectId, array $enrollmentIds, array $itemIds): array;
}
