<?php

namespace App\Infrastructure\Grading;

use App\Application\Grading\Contracts\DepartmentViewPort;
use App\Database\SchemaHelper;
use App\Security\Context\DepartmentScope;
use Illuminate\Support\Facades\DB;

/** The signed-in user's departments (`DepartmentScope`, set by `EnforceDepartmentScope`) and their sections of the year. */
final class DbDepartmentView implements DepartmentViewPort
{
    public function __construct(private readonly DepartmentScope $scope) {}

    public function places(int $schoolId, int $academicYearId): ?array
    {
        $departments = $this->scope->ids();
        if ($departments === null) {
            return null;
        }
        $sections = $departments === [] ? [] : DB::table(SchemaHelper::qualified('enrollment', 'enrollments'))
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)
            ->where('status', 1)->whereNull('effective_to')->whereNotNull('section_id')
            ->whereIn('department_id', $departments)
            ->distinct()->orderBy('section_id')
            ->pluck('section_id')
            ->map(static fn ($id): int => (int) $id)
            ->pipe(static fn ($c): array => array_values($c->all()));

        return ['departments' => $departments, 'sections' => $sections];
    }
}
