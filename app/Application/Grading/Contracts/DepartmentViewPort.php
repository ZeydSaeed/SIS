<?php

namespace App\Application\Grading\Contracts;

/**
 * What a department-bound user (PD-018, «رئيس القسم») may read in «سجل الدرجات»: his departments and the sections of
 * the year that hold an active student of them. Read only — entry stays with the teachers and who may enter any mark.
 */
interface DepartmentViewPort
{
    /** @return array{departments: list<int>, sections: list<int>}|null null = the user is not bound to departments */
    public function places(int $schoolId, int $academicYearId): ?array;
}
