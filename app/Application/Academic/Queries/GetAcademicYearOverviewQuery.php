<?php

namespace App\Application\Academic\Queries;

use App\Application\Contracts\Query;

/** «السنوات الدراسية»: every year with its counts, narrowed by state (null = all) and a search in code / name. */
final readonly class GetAcademicYearOverviewQuery implements Query
{
    public function __construct(
        public ?int $status = null,
        public string $search = '',
    ) {}
}
