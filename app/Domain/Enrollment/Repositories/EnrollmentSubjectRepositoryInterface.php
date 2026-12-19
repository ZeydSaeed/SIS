<?php

namespace App\Domain\Enrollment\Repositories;

use App\Domain\Enrollment\Data\EnrollmentSubjectSnapshot;

interface EnrollmentSubjectRepositoryInterface
{
    public function studentHasSubjectHistory(int $schoolId, int $studentId, int $subjectId): bool;

    public function assignOrReactivate(
        int $schoolId,
        int $enrollmentId,
        int $subjectId,
        bool $isElective,
        string $createdAt,
    ): int;

    public function findActive(int $schoolId, int $linkId): ?EnrollmentSubjectSnapshot;

    public function findInactive(int $schoolId, int $linkId): ?EnrollmentSubjectSnapshot;

    /** @return list<EnrollmentSubjectSnapshot> */
    public function listActive(int $schoolId, int $enrollmentId): array;

    /**
     * The active subjects of several enrollments of the school in one read (enrollments of another school are left out).
     *
     * @param  list<int>  $enrollmentIds
     * @return list<EnrollmentSubjectSnapshot>
     */
    public function listActiveForEnrollments(int $schoolId, array $enrollmentIds): array;

    /** @return list<int> Subjects ever linked to the enrollment (any status). */
    public function linkedSubjectIds(int $schoolId, int $enrollmentId): array;

    public function deactivate(int $schoolId, int $linkId): bool;

    public function reactivate(int $schoolId, int $linkId): bool;
}
