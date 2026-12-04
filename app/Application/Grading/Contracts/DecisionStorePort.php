<?php

namespace App\Application\Grading\Contracts;

use App\Domain\Grading\Data\CalcAdjustment;
use App\Domain\Grading\Data\CalcExemption;
use App\Domain\Grading\Data\StudentPlace;
use App\Domain\Grading\ValueObjects\DecisionStatus;

/** Adjustments (decision marks …) and exemptions: proposed, then decided by someone else; never deleted. */
interface DecisionStorePort
{
    /** The reference of the decision marks worked out by «تطبيق قرار الدرجات» (not typed by a person). */
    public const AUTO_REFERENCE = 'قرار-تلقائي';

    /** @return array{enrollment_id: int, student_id: int, academic_year_id: int, section_id: int, class_id: int}|null */
    public function enrollment(int $schoolId, int $enrollmentId): ?array;

    /** @param  array<string, mixed>  $row */
    public function insertAdjustment(array $row): int;

    /** @param  array<string, mixed>  $row */
    public function insertExemption(array $row): int;

    /** @return array{id: int, status: int, requested_by: ?int}|null locked for update */
    public function lockDecision(string $table, int $id, int $schoolId): ?array;

    public function decide(string $table, int $id, DecisionStatus $status, int $actorUserId, ?string $note): void;

    /**
     * @param  list<int>  $enrollmentIds
     * @return array<int, list<CalcAdjustment>> approved adjustments by enrollment
     */
    public function approvedAdjustments(int $schoolId, int $academicYearId, int $subjectId, array $enrollmentIds, bool $includeAuto = true): array;

    /**
     * Cancels the approved automatic decision marks of these students (before they are worked out again).
     *
     * @param  list<int>  $enrollmentIds
     */
    public function cancelAutoDecisions(int $schoolId, int $academicYearId, array $enrollmentIds, int $actorUserId): int;

    /**
     * The approved exemption that applies to each student: an individual one first, else the most specific general one.
     *
     * @param  list<StudentPlace>  $students
     * @return array<int, CalcExemption> by enrollment
     */
    public function approvedExemptions(int $schoolId, int $academicYearId, int $subjectId, array $students): array;
}
