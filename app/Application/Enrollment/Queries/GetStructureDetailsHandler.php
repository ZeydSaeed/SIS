<?php

namespace App\Application\Enrollment\Queries;

use App\Application\Contracts\Query;
use App\Application\Contracts\QueryHandler;
use App\Domain\Enrollment\Repositories\EnrollmentStructureRepositoryInterface;

final class GetStructureDetailsHandler implements QueryHandler
{
    public function __construct(
        private readonly EnrollmentStructureRepositoryInterface $structure,
    ) {}

    /** @return array{classes: array<int, array{branch_id: ?int, department_id: ?int, description: ?string}>, sections: array<int, array{max_capacity: ?int, description: ?string}>} */
    public function handle(Query $query): array
    {
        assert($query instanceof GetStructureDetailsQuery);

        return $this->structure->detailsForYear($query->schoolId, $query->academicYearId);
    }
}
