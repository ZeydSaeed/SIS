<?php

namespace App\Application\Enrollment\Queries;

use App\Application\Contracts\Query;

/** The school's single-section classes (PD-029: shown without the section letter on every page). */
final readonly class ListSoleSectionsQuery implements Query
{
    public function __construct(
        public int $schoolId,
        public ?int $academicYearId,
    ) {}
}
