<?php

namespace App\Application\Enrollment\Queries;

use App\Application\Enrollment\DTOs\EnrollmentSubjectDTO;
use App\Domain\Enrollment\Repositories\EnrollmentSubjectRepositoryInterface;

final class ListEnrollmentsSubjectsHandler
{
    /** At most a page of students at once. */
    public const MAX_ENROLLMENTS = 50;

    public function __construct(
        private readonly EnrollmentSubjectRepositoryInterface $enrollmentSubjects,
    ) {}

    /** @return array<int, list<EnrollmentSubjectDTO>> enrollment id → its active subjects (every asked id present) */
    public function handle(ListEnrollmentsSubjectsQuery $query): array
    {
        $ids = array_slice(array_values(array_unique(array_filter($query->enrollmentIds, static fn (int $id): bool => $id > 0))), 0, self::MAX_ENROLLMENTS);
        $byEnrollment = array_fill_keys($ids, []);
        foreach ($this->enrollmentSubjects->listActiveForEnrollments($query->schoolId, $ids) as $row) {
            $byEnrollment[$row->enrollmentId][] = new EnrollmentSubjectDTO(
                id: $row->id,
                enrollmentId: $row->enrollmentId,
                subjectId: $row->subjectId,
                isElective: $row->isElective,
                status: $row->status,
            );
        }

        return $byEnrollment;
    }
}
