<?php

namespace App\Application\Exams\Queries;

final readonly class ListAssessmentPlansQuery
{
    /** @param  array{branch: list<int>, department: list<int>, class: list<int>, section: list<int>}  $where */
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
        public ?int $status,
        public array $where,
        public int $page = 1,
        public int $perPage = 25,
    ) {}
}
