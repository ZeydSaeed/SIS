<?php

namespace App\Application\Enrollment\Queries;

use App\Application\Contracts\Query;
use App\Application\Contracts\QueryHandler;
use App\Domain\Enrollment\Repositories\EnrollmentStructureRepositoryInterface;

final class ListSoleSectionsHandler implements QueryHandler
{
    public function __construct(
        private readonly EnrollmentStructureRepositoryInterface $structure,
    ) {}

    /** @return list<array{id: int, class_id: int, class_name: string, name: string, name_unique: bool}> */
    public function handle(Query $query): array
    {
        assert($query instanceof ListSoleSectionsQuery);

        return $this->structure->soleSections($query->schoolId, $query->academicYearId);
    }
}
