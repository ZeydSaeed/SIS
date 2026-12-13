<?php

namespace App\Application\Academic\Queries;

use App\Application\Contracts\Query;

/** «نسخ السنة»: the next year's draft made from this one (nothing written). */
final readonly class GetAcademicYearCopyQuery implements Query
{
    public function __construct(public int $academicYearId) {}
}
