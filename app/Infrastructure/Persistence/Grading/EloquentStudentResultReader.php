<?php

namespace App\Infrastructure\Persistence\Grading;

use App\Application\Grading\Contracts\StudentResultReadPort;
use App\Database\SchemaHelper;
use App\Domain\Grading\ValueObjects\DecisionStatus;
use App\Domain\Teachers\ValueObjects\TeachingAssignmentStatus;
use Illuminate\Support\Facades\DB;

/** «نتيجة الطالب» reads over enrollment, grading.subject_results, teachers.teaching_assignments and grading.exemptions. */
final class EloquentStudentResultReader implements StudentResultReadPort
{
    private const ACTIVE_ENROLLMENT = 1;

    public function student(int $schoolId, int $academicYearId, int $enrollmentId): ?array
    {
        $row = DB::table(self::t('enrollment', 'enrollments').' as e')
            ->join(self::t('students', 'students').' as st', 'st.id', '=', 'e.student_id')
            ->join(self::t('enrollment', 'classes').' as c', 'c.id', '=', 'e.class_id')
            ->join(self::t('enrollment', 'sections').' as s', 's.id', '=', 'e.section_id')
            ->leftJoin(self::t('organization', 'branches').' as b', 'b.id', '=', 'e.branch_id')
            ->leftJoin(self::t('organization', 'departments').' as d', 'd.id', '=', 'e.department_id')
            ->leftJoin(self::t('academic', 'academic_years').' as y', 'y.id', '=', 'e.academic_year_id')
            ->leftJoin(self::t('organization', 'schools').' as sc', 'sc.id', '=', 'e.school_id')
            ->where('e.school_id', $schoolId)->where('e.academic_year_id', $academicYearId)->where('e.id', $enrollmentId)
            ->first(['e.id', 'e.student_id', 'st.full_name', 'st.student_code', 'e.branch_id', 'e.department_id', 'e.class_id', 'e.section_id',
                'b.name as branch_name', 'd.name as department_name', 'c.name as class_name', 's.name as section_name', 'y.name as year_name', 'sc.name as school_name']);
        if ($row === null) {
            return null;
        }

        // The sequence in the section: the active roster ordered by name, as the section's lists are.
        $roster = DB::table(self::t('enrollment', 'enrollments').' as e')
            ->join(self::t('students', 'students').' as st', 'st.id', '=', 'e.student_id')
            ->where('e.school_id', $schoolId)->where('e.academic_year_id', $academicYearId)->where('e.section_id', (int) $row->section_id)
            ->where('e.status', self::ACTIVE_ENROLLMENT)->whereNull('e.effective_to')
            ->select(['e.id', DB::raw('row_number() over (order by st.full_name, e.id) as serial'), DB::raw('count(*) over () as size')]);
        $place = DB::query()->fromSub($roster, 'x')->where('x.id', $enrollmentId)->first(['x.serial', 'x.size']);
        $size = $place?->size ?? DB::query()->fromSub($roster, 'x')->count();
        $int = static fn (mixed $v): ?int => $v === null ? null : (int) $v;

        return [
            'enrollment_id' => (int) $row->id,
            'student_id' => (int) $row->student_id,
            'full_name' => (string) $row->full_name,
            'student_code' => $row->student_code === null ? null : (string) $row->student_code,
            'branch_id' => $int($row->branch_id),
            'department_id' => $int($row->department_id),
            'class_id' => (int) $row->class_id,
            'section_id' => (int) $row->section_id,
            'branch_name' => $row->branch_name === null ? null : (string) $row->branch_name,
            'department_name' => $row->department_name === null ? null : (string) $row->department_name,
            'class_name' => (string) $row->class_name,
            'section_name' => (string) $row->section_name,
            'year_name' => $row->year_name === null ? null : (string) $row->year_name,
            'school_name' => $row->school_name === null ? null : (string) $row->school_name,
            'serial' => $int($place?->serial),
            'section_size' => (int) $size,
        ];
    }

    public function results(int $schoolId, int $academicYearId, int $enrollmentId): array
    {
        return DB::table(self::t('grading', 'subject_results').' as r')
            ->join(self::t('curriculum', 'subjects').' as su', 'su.id', '=', 'r.subject_id')
            ->leftJoin(self::t('exams', 'assessment_plans').' as p', 'p.id', '=', 'r.plan_id')
            ->where('r.school_id', $schoolId)->where('r.academic_year_id', $academicYearId)->where('r.enrollment_id', $enrollmentId)
            ->where('r.is_current', true)
            ->orderBy('su.name')->orderBy('r.subject_id')
            ->get(['r.subject_id', 'su.name as subject_name', 'p.name as plan_name', 'r.raw_score', 'r.adjustment_total', 'r.final_score',
                'r.max_score', 'r.pass_score', 'r.status', 'r.calculated_at',
                DB::raw("(r.trace->'exemption'->>'id') as exemption_id"),
                DB::raw("(r.trace->'exemption'->>'method') as exemption_method"),
                DB::raw("(r.trace->'exemption'->>'score') as exemption_score"),
                DB::raw("(r.trace->'nodes') as nodes")])
            ->map(static fn (object $r): array => [
                'subject_id' => (int) $r->subject_id,
                'subject_name' => (string) $r->subject_name,
                'plan_name' => $r->plan_name === null ? null : (string) $r->plan_name,
                'raw_score' => self::num($r->raw_score),
                'adjustment_total' => self::num($r->adjustment_total),
                'final_score' => self::num($r->final_score),
                'max_score' => (string) self::num($r->max_score),
                'pass_score' => (string) self::num($r->pass_score),
                'status' => (int) $r->status,
                'exemption_id' => is_numeric($r->exemption_id) ? (int) $r->exemption_id : null,
                'exemption_method' => is_numeric($r->exemption_method) ? (int) $r->exemption_method : null,
                'exemption_score' => self::num($r->exemption_score),
                'calculated_at' => $r->calculated_at === null ? null : (string) $r->calculated_at,
                'nodes' => self::nodes($r->nodes),
            ])->all();
    }

    public function cohort(int $schoolId, int $academicYearId, int $classId, ?int $branchId, bool $withNodes = false): array
    {
        return DB::table(self::t('grading', 'subject_results').' as r')
            ->join(self::t('enrollment', 'enrollments').' as e', 'e.id', '=', 'r.enrollment_id')
            ->where('r.school_id', $schoolId)->where('r.academic_year_id', $academicYearId)->where('r.is_current', true)
            ->where('e.school_id', $schoolId)->where('e.academic_year_id', $academicYearId)->where('e.class_id', $classId)
            ->when($branchId !== null, static fn ($q) => $q->where('e.branch_id', $branchId))
            ->where('e.status', self::ACTIVE_ENROLLMENT)->whereNull('e.effective_to')
            ->get(['r.enrollment_id', 'e.section_id', 'r.subject_id', 'r.final_score', 'r.max_score', 'r.pass_score', 'r.status',
                ...($withNodes ? [DB::raw("(r.trace->'nodes') as nodes")] : [])])
            ->map(static fn (object $r): array => [
                'enrollment_id' => (int) $r->enrollment_id,
                'section_id' => (int) $r->section_id,
                'subject_id' => (int) $r->subject_id,
                'final_score' => self::num($r->final_score),
                'max_score' => (string) self::num($r->max_score),
                'pass_score' => (string) self::num($r->pass_score),
                'status' => (int) $r->status,
                'nodes' => $withNodes ? self::nodes($r->nodes ?? null) : [],
            ])->all();
    }

    public function teachers(int $schoolId, int $academicYearId, ?int $branchId, ?int $departmentId, int $classId, int $sectionId, array $subjectIds): array
    {
        if ($subjectIds === []) {
            return [];
        }

        return DB::table(self::t('teachers', 'teaching_assignments').' as a')
            ->join(self::t('teachers', 'teachers').' as t', 't.id', '=', 'a.teacher_id')
            ->where('a.school_id', $schoolId)->where('a.academic_year_id', $academicYearId)
            ->where('a.status', TeachingAssignmentStatus::Active)
            ->whereIn('a.subject_id', $subjectIds)
            ->when($branchId !== null, static fn ($q) => $q->where('a.branch_id', $branchId))
            ->where(static fn ($q) => $q->whereNull('a.department_id')->when($departmentId !== null, static fn ($w) => $w->orWhere('a.department_id', $departmentId)))
            ->where(static fn ($q) => $q->whereNull('a.class_id')->orWhere('a.class_id', $classId))
            ->where(static fn ($q) => $q->whereNull('a.section_id')->orWhere('a.section_id', $sectionId))
            ->orderBy('a.subject_id')->orderBy('a.role')->orderByRaw('a.section_id is null, a.class_id is null')->orderBy('t.full_name')
            ->get(['a.subject_id', 't.full_name', 'a.role'])
            ->map(static fn (object $r): array => ['subject_id' => (int) $r->subject_id, 'teacher_name' => (string) $r->full_name, 'role' => (int) $r->role])
            ->all();
    }

    public function exemptions(int $schoolId, int $academicYearId, int $enrollmentId, ?int $departmentId, int $classId, int $sectionId): array
    {
        return DB::table(self::t('grading', 'exemptions').' as x')
            ->join(self::t('curriculum', 'subjects').' as su', 'su.id', '=', 'x.subject_id')
            ->where('x.school_id', $schoolId)->where('x.academic_year_id', $academicYearId)
            ->where('x.status', DecisionStatus::Approved->value)
            ->where(static fn ($q) => $q->where('x.enrollment_id', $enrollmentId)
                ->orWhere(static fn ($g) => $g->whereNull('x.enrollment_id')
                    ->where(static fn ($w) => $w->whereNull('x.section_id')->orWhere('x.section_id', $sectionId))
                    ->where(static fn ($w) => $w->whereNull('x.class_id')->orWhere('x.class_id', $classId))
                    ->where(static fn ($w) => $w->whereNull('x.department_id')->when($departmentId !== null, static fn ($v) => $v->orWhere('x.department_id', $departmentId)))))
            ->orderBy('su.name')->orderBy('x.decided_at')->orderBy('x.id')
            ->get(['x.id', 'x.enrollment_id', 'x.department_id', 'x.class_id', 'x.section_id', 'x.subject_id', 'su.name as subject_name',
                'x.method', 'x.score', 'x.reason', 'x.reference', 'x.decided_at'])
            ->map(static fn (object $r): array => [
                'id' => (int) $r->id,
                'enrollment_id' => $r->enrollment_id === null ? null : (int) $r->enrollment_id,
                'department_id' => $r->department_id === null ? null : (int) $r->department_id,
                'class_id' => $r->class_id === null ? null : (int) $r->class_id,
                'section_id' => $r->section_id === null ? null : (int) $r->section_id,
                'subject_id' => (int) $r->subject_id,
                'subject_name' => (string) $r->subject_name,
                'method' => (int) $r->method,
                'score' => self::num($r->score),
                'reason' => $r->reason === null ? null : (string) $r->reason,
                'reference' => $r->reference === null ? null : (string) $r->reference,
                'decided_at' => $r->decided_at === null ? null : (string) $r->decided_at,
            ])->all();
    }

    public function adjustments(int $schoolId, int $academicYearId, int $enrollmentId): array
    {
        return DB::table(self::t('grading', 'adjustments').' as x')
            ->join(self::t('curriculum', 'subjects').' as su', 'su.id', '=', 'x.subject_id')
            ->leftJoin('users as ru', 'ru.id', '=', 'x.requested_by')
            ->leftJoin('users as du', 'du.id', '=', 'x.decided_by')
            ->leftJoin(self::t('grading', 'subject_results').' as sr', static fn ($j) => $j->on('sr.enrollment_id', '=', 'x.enrollment_id')
                ->on('sr.subject_id', '=', 'x.subject_id')->on('sr.school_id', '=', 'x.school_id')->where('sr.is_current', true))
            ->where('x.school_id', $schoolId)->where('x.academic_year_id', $academicYearId)->where('x.enrollment_id', $enrollmentId)
            ->orderBy('su.name')->orderBy('x.id')
            ->get(['x.id', 'x.subject_id', 'su.name as subject_name', 'x.adjustment_type', 'x.amount', 'x.status', 'x.reason', 'x.reference', 'x.authority',
                'x.decision_note', 'ru.name as requested_name', 'du.name as decided_name', 'x.requested_at', 'x.decided_at',
                DB::raw("COALESCE(EXISTS (SELECT 1 FROM jsonb_array_elements(COALESCE(sr.trace->'adjustments', '[]'::jsonb)) a WHERE a->>'id' = x.id::text), false) AS applied")])
            ->map(static fn (object $r): array => [
                'id' => (int) $r->id,
                'subject_id' => (int) $r->subject_id,
                'subject_name' => (string) $r->subject_name,
                'adjustment_type' => (int) $r->adjustment_type,
                'amount' => (string) self::num($r->amount),
                'status' => (int) $r->status,
                'reason' => (string) $r->reason,
                'reference' => $r->reference === null ? null : (string) $r->reference,
                'authority' => $r->authority === null ? null : (string) $r->authority,
                'decision_note' => $r->decision_note === null ? null : (string) $r->decision_note,
                'requested_name' => $r->requested_name === null ? null : (string) $r->requested_name,
                'decided_name' => $r->decided_name === null ? null : (string) $r->decided_name,
                'requested_at' => $r->requested_at === null ? null : (string) $r->requested_at,
                'decided_at' => $r->decided_at === null ? null : (string) $r->decided_at,
                'applied' => (bool) $r->applied,
            ])->all();
    }

    public function approvers(int $schoolId, int $academicYearId, int $sectionId, array $subjectIds): array
    {
        if ($subjectIds === []) {
            return [];
        }
        $out = [];
        DB::table(self::t('grading', 'gradebook_sheets').' as g')
            ->join('users as u', 'u.id', '=', 'g.approved_by')
            ->where('g.school_id', $schoolId)->where('g.academic_year_id', $academicYearId)->where('g.section_id', $sectionId)
            ->whereIn('g.subject_id', $subjectIds)->whereNotNull('g.approved_by')
            ->distinct()->orderBy('u.name')
            ->get(['g.subject_id', 'u.name'])
            ->each(static function (object $r) use (&$out): void {
                $out[(int) $r->subject_id][] = (string) $r->name;
            });

        return $out;
    }

    /** @return list<array<string, mixed>> the trace's nodes (empty when there is no trace) */
    private static function nodes(mixed $json): array
    {
        $nodes = is_string($json) ? json_decode($json, true) : null;

        return is_array($nodes) ? array_values(array_filter($nodes, 'is_array')) : [];
    }

    private static function num(mixed $v): ?string
    {
        return $v === null || $v === '' ? null : bcadd((string) $v, '0', 2);
    }

    private static function t(string $schema, string $table): string
    {
        return SchemaHelper::qualified($schema, $table);
    }
}
