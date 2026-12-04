<?php

namespace App\Application\Exams\Queries;

use App\Application\Exams\Contracts\AssessmentPlanReadRepositoryInterface;

final class ListAssessmentPlansHandler
{
    public function __construct(private readonly AssessmentPlanReadRepositoryInterface $reads) {}

    /**
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, per_page: int, counts: array{draft: int, active: int, retired: int}, copy_sources: list<array<string, mixed>>}
     */
    public function handle(ListAssessmentPlansQuery $query): array
    {
        $perPage = max(5, min(100, $query->perPage));
        $page = max(1, $query->page);
        $result = $this->reads->page($query->schoolId, $query->academicYearId, $query->status, $query->where, $page, $perPage);

        return [
            'rows' => $result['rows'],
            'total' => $result['total'],
            'page' => $page,
            'per_page' => $perPage,
            'counts' => $this->reads->counts($query->schoolId, $query->academicYearId),
            'copy_sources' => $this->reads->plansOfYear($query->schoolId, $query->academicYearId),
        ];
    }
}
