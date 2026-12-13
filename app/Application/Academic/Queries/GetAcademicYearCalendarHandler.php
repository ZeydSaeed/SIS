<?php

namespace App\Application\Academic\Queries;

use App\Application\Academic\Contracts\AcademicYearReadRepositoryInterface;
use App\Application\Contracts\Query;
use App\Application\Contracts\QueryHandler;

final class GetAcademicYearCalendarHandler implements QueryHandler
{
    public function __construct(private readonly AcademicYearReadRepositoryInterface $reads) {}

    /** @return array<string, mixed>|null */
    public function handle(Query $query): ?array
    {
        assert($query instanceof GetAcademicYearCalendarQuery);

        return $this->reads->calendar($query->academicYearId);
    }
}
