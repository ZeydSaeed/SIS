<?php

namespace App\Application\Grading\Contracts;

/**
 * Publishing «نظام الدرجات» results to the students (DEC-077, phase 4): a section's current calculated results, frozen
 * as a snapshot in results.result_publications (kind `grading`; one entry period or the final result), never changed —
 * withdrawn and published again. Every read and write is bounded by the school and the year.
 */
interface GradingPublicationStorePort
{
    /** How many of the section's gradebook sheets (of the period, or of every period) are not approved or locked. */
    public function unfinishedSheets(int $schoolId, int $academicYearId, int $sectionId, ?int $periodId): int;

    /**
     * The current results of the section's active students, locked FOR SHARE (they cannot change while publishing).
     *
     * @return list<array{result_id: int, enrollment_id: int, subject_id: int, final_score: string, max_score: string, status: int, trace: string}>
     */
    public function lockCurrentResults(int $schoolId, int $academicYearId, int $sectionId): array;

    /** The section's active students without any current result. */
    public function studentsWithoutResults(int $schoolId, int $academicYearId, int $sectionId): int;

    /** Current results calculated before a later change of their marks (stale: calculate again first). */
    public function staleResults(int $schoolId, int $academicYearId, int $sectionId): int;

    /** The section's class (null = not the school's section of the year). */
    public function classOf(int $schoolId, int $academicYearId, int $sectionId): ?int;

    public function activePublication(int $schoolId, int $academicYearId, int $sectionId, ?int $periodId): ?int;

    /**
     * @param  list<array<string, mixed>>  $snapshot
     */
    public function insert(int $schoolId, int $academicYearId, int $classId, int $sectionId, ?int $periodId, array $snapshot, string $fingerprint, int $actorUserId): int;

    /**
     * Every section that holds active students, with what still keeps it from publishing.
     *
     * @return list<array{section_id: int, class_id: int, class_name: string, section_name: string, students: int, results: int, unfinished: int, without_results: int, stale: int}>
     */
    public function readiness(int $schoolId, int $academicYearId): array;

    /**
     * The entry periods of the year's active schemes (what can be published besides the final result).
     *
     * @return list<array{id: int, title: string, plan: string}>
     */
    public function periods(int $schoolId, int $academicYearId): array;

    /**
     * The school-year's grading publications (active and withdrawn), newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function publications(int $schoolId, int $academicYearId): array;
}
