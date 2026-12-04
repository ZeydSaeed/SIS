<?php

namespace App\Application\Grading\Contracts;

use App\Domain\Grading\Data\TeacherAssignment;

/** The user's active teaching assignments (teachers.teaching_assignments) in one school and year. */
interface TeachingAssignmentsPort
{
    /** @return list<TeacherAssignment> empty when the user is not a teacher of the school */
    public function of(int $userId, int $schoolId, int $academicYearId): array;
}
