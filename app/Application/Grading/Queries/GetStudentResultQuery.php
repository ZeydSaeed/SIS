<?php

namespace App\Application\Grading\Queries;

/** «نتيجة الطالب»: one enrollment's result page in a school and academic year. */
final readonly class GetStudentResultQuery
{
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public int $enrollmentId,
        /**
         * The views to show, in any order: «final» (the final result) and / or periods of the student's schemes by their
         * title paths («… › الفصل الأول › الشهر الأول»); none or none known = the final result.
         *
         * @var list<string>
         */
        public array $periods = [],
    ) {}
}
