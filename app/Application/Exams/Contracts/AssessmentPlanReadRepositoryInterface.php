<?php

namespace App\Application\Exams\Contracts;

use App\Domain\Exams\Data\AssessmentPlanSnapshot;
use App\Domain\Exams\Data\PlanScope;

/** Read side of assessment plans (no locks). */
interface AssessmentPlanReadRepositoryInterface
{
    /**
     * Plans of a school-year that apply to the filter (a plan applies when one of its scopes leaves the field empty
     * or names one of the chosen ids). Newest first, one page.
     *
     * @param  array{branch: list<int>, department: list<int>, class: list<int>, section: list<int>}  $where
     * @return array{rows: list<array{id: int, code: string, name: string, status: int, version_no: int, effective_from: ?string, effective_to: ?string, items: int, exams: int, scopes: int, updated_at: string}>, total: int}
     */
    public function page(int $schoolId, int $academicYearId, ?int $status, array $where, int $page, int $perPage): array;

    public function find(int $planId, int $schoolId): ?AssessmentPlanSnapshot;

    /** @return array{draft: int, active: int, retired: int} */
    public function counts(int $schoolId, int $academicYearId): array;

    /** @return list<array{id: int, name: string, order: int}> */
    public function terms(int $academicYearId): array;

    /** @return list<array{id: int, code: string, name: string}> */
    public function subjects(): array;

    /** @return list<array{id: int, code: string, name: string, version_no: int, status: int}> plans of the year (copy source list) */
    public function plansOfYear(int $schoolId, int $academicYearId): array;

    /** @return list<array{planId: int, scope: PlanScope}> */
    public function activeCandidates(int $schoolId, int $academicYearId): array;

    /** @return array{exams: int, types: int, plans: int, active_plans: int} counts for the «الامتحانات» side panel and rail */
    public function shellCounts(int $schoolId, ?int $academicYearId): array;
}
