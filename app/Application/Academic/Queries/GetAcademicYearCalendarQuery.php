<?php

namespace App\Application\Academic\Queries;

use App\Application\Contracts\Query;

/** «السنوات الدراسية» › one year's page: the year, its terms, shared breaks and other items. */
final readonly class GetAcademicYearCalendarQuery implements Query
{
    public function __construct(public int $academicYearId) {}
}
