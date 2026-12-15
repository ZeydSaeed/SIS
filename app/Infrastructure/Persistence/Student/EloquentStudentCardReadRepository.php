<?php

namespace App\Infrastructure\Persistence\Student;

use App\Application\Student\Contracts\StudentCardReadInterface;
use App\Database\SchemaHelper;
use App\Domain\Enrollment\ValueObjects\EnrollmentStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The year's active placements as ID cards: one query for the page, one for the view counts. Explicit columns;
 * the filters are bound parameters.
 */
final class EloquentStudentCardReadRepository implements StudentCardReadInterface
{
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
    ): array {
        DB::statement("SELECT set_config('app.current_school_id', ?, true)", [(string) $schoolId]);

        $base = $this->base($schoolId, $academicYearId, $branchIds, $departmentIds, $classIds, $sectionIds, $search);

        $c = (clone $base)->selectRaw("
            COUNT(*) AS all_n,
            COUNT(*) FILTER (WHERE s.gender = 1) AS male_n,
            COUNT(*) FILTER (WHERE s.gender = 2) AS female_n,
            COUNT(*) FILTER (WHERE NULLIF(btrim(s.student_code), '') IS NOT NULL) AS with_n
        ")->first();
        $counts = [
            'all' => (int) ($c->all_n ?? 0),
            'male' => (int) ($c->male_n ?? 0),
            'female' => (int) ($c->female_n ?? 0),
            'with_code' => (int) ($c->with_n ?? 0),
            'without_code' => (int) ($c->all_n ?? 0) - (int) ($c->with_n ?? 0),
        ];

        $rows = $this->view($base, $view)
            ->leftJoin(SchemaHelper::qualified('organization', 'branches').' as br', 'br.id', '=', 'e.branch_id')
            ->leftJoin(SchemaHelper::qualified('organization', 'departments').' as dep', 'dep.id', '=', 'e.department_id')
            ->orderBy('c.name')
            ->orderBy('sec.name')
            ->orderBy('s.full_name')
            ->orderBy('s.id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get([
                's.id', 's.full_name', 's.student_code', 's.gender', 'c.name as class_name', 'sec.name as section_name',
                'br.name as branch_name', 'dep.name as department_name',
            ]);

        return [
            'items' => array_values($rows->map(static fn (object $r): array => [
                'id' => (int) $r->id,
                'name' => (string) $r->full_name,
                'code' => $r->student_code !== null && trim((string) $r->student_code) !== '' ? (string) $r->student_code : null,
                'gender' => $r->gender !== null ? (int) $r->gender : null,
                'class_name' => (string) $r->class_name,
                'section_name' => $r->section_name !== null ? (string) $r->section_name : null,
                'branch_name' => $r->branch_name !== null ? (string) $r->branch_name : null,
                'department_name' => $r->department_name !== null ? (string) $r->department_name : null,
            ])->all()),
            'total' => $counts[$view] ?? $counts['all'],
            'counts' => $counts,
        ];
    }

    /**
     * @param  list<int>  $branchIds
     * @param  list<int>  $departmentIds
     * @param  list<int>  $classIds
     * @param  list<int>  $sectionIds
     */
    private function base(int $schoolId, int $academicYearId, array $branchIds, array $departmentIds, array $classIds, array $sectionIds, string $search): Builder
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

        return DB::table(SchemaHelper::qualified('enrollment', 'enrollments').' as e')
            ->join(SchemaHelper::qualified('students', 'students').' as s', 's.id', '=', 'e.student_id')
            ->join(SchemaHelper::qualified('enrollment', 'classes').' as c', 'c.id', '=', 'e.class_id')
            ->leftJoin(SchemaHelper::qualified('enrollment', 'sections').' as sec', 'sec.id', '=', 'e.section_id')
            ->where('e.school_id', $schoolId)
            ->where('s.school_id', $schoolId)
            ->where('e.academic_year_id', $academicYearId)
            ->where('e.status', EnrollmentStatus::ACTIVE)
            ->whereNull('e.effective_to')
            ->when($branchIds !== [], static fn (Builder $q) => $q->whereIn('e.branch_id', $branchIds))
            ->when($departmentIds !== [], static fn (Builder $q) => $q->whereIn('e.department_id', $departmentIds))
            ->when($classIds !== [], static fn (Builder $q) => $q->whereIn('e.class_id', $classIds))
            ->when($sectionIds !== [], static fn (Builder $q) => $q->whereIn('e.section_id', $sectionIds))
            ->when($search !== '', static fn (Builder $q) => $q->where(static fn (Builder $w) => $w
                ->where('s.full_name', 'ILIKE', $like)
                ->orWhere('s.student_code', 'ILIKE', $like)));
    }

    private function view(Builder $base, string $view): Builder
    {
        $q = clone $base;

        return match ($view) {
            'male' => $q->where('s.gender', 1),
            'female' => $q->where('s.gender', 2),
            'with_code' => $q->whereRaw("NULLIF(btrim(s.student_code), '') IS NOT NULL"),
            'without_code' => $q->whereRaw("NULLIF(btrim(s.student_code), '') IS NULL"),
            default => $q,
        };
    }
}
