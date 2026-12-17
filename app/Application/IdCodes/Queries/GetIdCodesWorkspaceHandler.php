<?php

namespace App\Application\IdCodes\Queries;

use App\Application\Contracts\Query;
use App\Application\Contracts\QueryHandler;
use App\Application\IdCodes\Contracts\IdCodeReadRepositoryInterface;
use App\Domain\IdCodes\Services\IdCodeGenerator;
use App\Domain\IdCodes\ValueObjects\IdCodeKind;

final class GetIdCodesWorkspaceHandler implements QueryHandler
{
    public function __construct(
        private readonly IdCodeReadRepositoryInterface $reads,
    ) {}

    /**
     * @return array{categories: list<array<string, mixed>>, holders: array{rows: list<array<string, mixed>>, total: int, counts: array<string, int>}, people: list<array{type: string, id: int, name: string}>, letters: list<string>}
     */
    public function handle(Query $query): array
    {
        assert($query instanceof GetIdCodesWorkspaceQuery);
        $state = in_array($query->state, GetIdCodesWorkspaceQuery::STATES, true) ? $query->state : 'all';

        return [
            'categories' => $this->reads->categories($query->schoolId),
            'holders' => $this->reads->holders($query->schoolId, $query->kind, $state, $query->search, max(1, $query->page), $query->perPage, $query->today, [
                'year' => $query->academicYearId,
                'branch' => $query->branchIds,
                'department' => $query->departmentIds,
                'class' => $query->classIds,
                'section' => $query->sectionIds,
            ]),
            'people' => $query->kind === IdCodeKind::Duty->value ? $this->reads->people($query->schoolId) : [],
            'letters' => str_split(IdCodeGenerator::LETTERS),
        ];
    }
}
