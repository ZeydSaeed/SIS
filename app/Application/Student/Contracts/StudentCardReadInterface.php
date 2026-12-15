<?php

namespace App\Application\Student\Contracts;

/**
 * «البطاقات التعريفية للطلاب» reads — the students placed for a year, filtered by branch / department / class /
 * section, one view (all, male, female, with or without a code), paginated on the server. Bounded by the school (RLS).
 */
interface StudentCardReadInterface
{
    /**
     * @param  list<int>  $branchIds
     * @param  list<int>  $departmentIds
     * @param  list<int>  $classIds
     * @param  list<int>  $sectionIds
     * @return array{
     *   items: list<array{id: int, name: string, code: string|null, gender: int|null, class_name: string, section_name: string|null, branch_name: string|null, department_name: string|null}>,
     *   total: int,
     *   counts: array{all: int, male: int, female: int, with_code: int, without_code: int}
     * }
     */
    public function cards(
        int $schoolId,
        int $academicYearId,
        array $branchIds,
        array $departmentIds,
        array $classIds,
        array $sectionIds,
        string $view,
        string $search,
        int $page,
        int $perPage,
    ): array;
}
