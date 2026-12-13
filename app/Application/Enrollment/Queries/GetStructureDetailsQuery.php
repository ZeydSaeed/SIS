<?php

namespace App\Application\Enrollment\Queries;

use App\Application\Contracts\Query;

/** «الصفوف والشعب» details of a year's classes (branch, department, description) and sections (max, description). */
final readonly class GetStructureDetailsQuery implements Query
{
    public function __construct(
        public int $schoolId,
        public int $academicYearId,
    ) {}
}
