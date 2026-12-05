<?php

namespace App\Application\Grading\Queries;

/** «نتيجة الطالب»: one enrollment's result page in a school and academic year. */
final readonly class GetStudentResultQuery
{
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public int $enrollmentId,
        /** A period of the student's schemes by its title path («الفصل الأول › الشهر الأول»); null = the final result. */
        public ?string $period = null,
    ) {}
}
