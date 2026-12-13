<?php

namespace App\Application\Academic\Queries;

use App\Application\Academic\Contracts\AcademicYearReadRepositoryInterface;
use App\Application\Contracts\Query;
use App\Application\Contracts\QueryHandler;

final class GetAcademicYearOverviewHandler implements QueryHandler
{
    public function __construct(private readonly AcademicYearReadRepositoryInterface $reads) {}

    /** @return array{rows: list<array<string, mixed>>, counts: array<int, int>, total: int} counts by state over every year */
    public function handle(Query $query): array
    {
        assert($query instanceof GetAcademicYearOverviewQuery);
        $all = $this->reads->overview();
        $counts = [];
        foreach ($all as $year) {
            $counts[$year['status']] = ($counts[$year['status']] ?? 0) + 1;
        }
        $needle = mb_strtolower(trim($query->search));
        $rows = array_values(array_filter($all, static fn (array $y): bool => ($query->status === null || $y['status'] === $query->status)
            && ($needle === '' || str_contains(mb_strtolower($y['name'].' '.$y['code']), $needle))));

        return ['rows' => $rows, 'counts' => $counts, 'total' => count($all)];
    }
}
