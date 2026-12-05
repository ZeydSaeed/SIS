<?php

namespace App\Application\Grading\Queries;

/** «نتيجة الطالب»: one enrollment's result page in a school and academic year. */
final readonly class GetStudentResultQuery
{
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public int $enrollmentId,
    ) {}
}
