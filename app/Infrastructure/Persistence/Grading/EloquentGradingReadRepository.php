<?php

namespace App\Infrastructure\Persistence\Grading;

use App\Application\Grading\Contracts\GradingReadPort;
use App\Application\Grading\Support\GradingReportBuilder;
use App\Database\SchemaHelper;
use App\Domain\Exams\ValueObjects\AssessmentPlanStatus;
use App\Domain\Exams\ValueObjects\GradeStatus;
use App\Domain\Grading\Services\ExamExemption;
use App\Domain\Grading\ValueObjects\DecisionStatus;
use App\Domain\Teachers\ValueObjects\TeachingAssignmentStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** «نظام الدرجات» read models — explicit columns, school-scoped filters (RLS also applies), no N+1. */
final class EloquentGradingReadRepository implements GradingReadPort
{
    private ?bool $ready = null;

    public function ready(): bool
    {
        return $this->ready ??= DB::table('information_schema.columns')
            ->where('table_schema', 'exams')->where('table_name', 'student_grades')->where('column_name', 'assessment_item_id')
            ->exists()
            && DB::table('information_schema.tables')->where('table_schema', 'grading')->where('table_name', 'subject_results')->exists();
    }

    /**
     * The dashboard's counts — at the side panel's filters on «لوحة الدرجات» (owner's request, 2026-12-05); none = the year.
     * «الحالة» is the results' status (as on «التقارير»); the sheets keep every state.
     */
    public function dashboard(int $schoolId, int $academicYearId, array $filters = []): array
    {
        $sheets = array_fill_keys(['draft', 'submitted', 'under_review', 'approved', 'locked'], 0);
        $names = [1 => 'draft', 2 => 'submitted', 3 => 'under_review', 4 => 'approved', 5 => 'locked'];
        $this->filteredSheets($schoolId, $academicYearId, ['status' => null] + $filters)
            ->groupBy('g.status')->get(['g.status', DB::raw('count(*) as n')])
            ->each(static function (object $r) use (&$sheets, $names): void {
                $sheets[$names[(int) $r->status]] = (int) $r->n;
            });

        $placed = self::list($filters['branch_id'] ?? null) !== [] || self::list($filters['department_id'] ?? null) !== [];
        $results = ['passed' => 0, 'failed' => 0, 'exempt' => 0, 'incomplete' => 0, 'absent' => 0];
        $rNames = [1 => 'passed', 2 => 'failed', 3 => 'exempt', 4 => 'incomplete', 5 => 'absent'];
        $this->resultQuery($schoolId)
            ->where('r.academic_year_id', $academicYearId)
            ->tap(static fn ($q) => self::match($q, 'r.section_id', $filters['section_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'r.subject_id', $filters['subject_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'r.status', $filters['status'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'c.id', $filters['class_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'r.plan_id', $filters['plan_id'] ?? null))
            ->when($placed, fn ($q) => $this->enrolledIn($q, 'e.id', 'r.enrollment_id', $filters))
            ->groupBy('r.status')->get(['r.status', DB::raw('count(*) as n')])
            ->each(static function (object $r) use (&$results, $rNames): void {
                $results[$rNames[(int) $r->status]] = (int) $r->n;
            });

        $plans = DB::table(self::t('exams', 'assessment_plans'))
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)
            ->tap(static fn ($q) => self::match($q, 'id', $filters['plan_id'] ?? null))
            ->selectRaw('count(*) filter (where status = ?) as active, count(*) filter (where status <> 2) as draft', [AssessmentPlanStatus::Active->value])
            ->first();
        // An enrollment at the chosen places (branch, specialization, class, section).
        $inPlace = static fn ($q, string $enrollmentColumn) => $q->whereExists(static fn ($w) => $w->select(DB::raw(1))
            ->from(self::t('enrollment', 'enrollments').' as pe')->whereColumn('pe.id', $enrollmentColumn)
            ->tap(static fn ($x) => self::match($x, 'pe.branch_id', $filters['branch_id'] ?? null))
            ->tap(static fn ($x) => self::match($x, 'pe.department_id', $filters['department_id'] ?? null))
            ->tap(static fn ($x) => self::match($x, 'pe.class_id', $filters['class_id'] ?? null))
            ->tap(static fn ($x) => self::match($x, 'pe.section_id', $filters['section_id'] ?? null)));
        $anyPlace = $placed || self::list($filters['class_id'] ?? null) !== [] || self::list($filters['section_id'] ?? null) !== [];
        $adjustments = (int) DB::table(self::t('grading', 'adjustments').' as a')
            ->where('a.school_id', $schoolId)->where('a.academic_year_id', $academicYearId)
            ->where('a.status', DecisionStatus::Proposed->value)
            ->tap(static fn ($q) => self::match($q, 'a.subject_id', $filters['subject_id'] ?? null))
            ->when($anyPlace, static fn ($q) => $inPlace($q, 'a.enrollment_id'))
            ->count();
        // An exemption may cover a whole specialization, class or section (its place columns empty = wider).
        $wide = static fn ($q, string $column, mixed $value) => self::list($value) === [] ? $q
            : $q->where(static fn ($x) => $x->whereNull($column)->orWhereIn($column, self::list($value)));
        $exemptions = (int) DB::table(self::t('grading', 'exemptions').' as x')
            ->where('x.school_id', $schoolId)->where('x.academic_year_id', $academicYearId)
            ->where('x.status', DecisionStatus::Proposed->value)
            ->tap(static fn ($q) => self::match($q, 'x.subject_id', $filters['subject_id'] ?? null))
            ->tap(static fn ($q) => $wide($q, 'x.department_id', $filters['department_id'] ?? null))
            ->tap(static fn ($q) => $wide($q, 'x.class_id', $filters['class_id'] ?? null))
            ->tap(static fn ($q) => $wide($q, 'x.section_id', $filters['section_id'] ?? null))
            ->count();
        $people = DB::table(self::t('enrollment', 'enrollments'))
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->where('status', 1)->whereNull('effective_to')
            ->tap(static fn ($x) => self::match($x, 'branch_id', $filters['branch_id'] ?? null))
            ->tap(static fn ($x) => self::match($x, 'department_id', $filters['department_id'] ?? null))
            ->tap(static fn ($x) => self::match($x, 'class_id', $filters['class_id'] ?? null))
            ->tap(static fn ($x) => self::match($x, 'section_id', $filters['section_id'] ?? null))
            ->selectRaw('count(*) as students, count(distinct section_id) as sections')->first();
        $items = $this->itemsUnder($schoolId, $academicYearId, self::list($filters['period_id'] ?? null));
        $marks = (int) DB::table(self::t('exams', 'student_grades').' as g')
            ->where('g.school_id', $schoolId)->where('g.academic_year_id', $academicYearId)
            ->whereNotNull('g.assessment_item_id')->where('g.is_current', true)
            ->tap(static fn ($q) => self::match($q, 'g.subject_id', $filters['subject_id'] ?? null))
            ->when($items !== null, static fn ($q) => $q->whereIn('g.assessment_item_id', $items === [] ? [0] : $items))
            ->when(self::list($filters['plan_id'] ?? null) !== [], static fn ($q) => $q->whereExists(static fn ($w) => $w->select(DB::raw(1))
                ->from(self::t('exams', 'assessment_plan_items').' as i')->whereColumn('i.id', 'g.assessment_item_id')
                ->whereIn('i.plan_id', self::list($filters['plan_id'] ?? null))))
            ->when($anyPlace, static fn ($q) => $inPlace($q, 'g.enrollment_id'))
            ->count();

        // The students with a current result (the «النتائج النهائية للطلاب» badge, owner's request 2026-12-08).
        $resultStudents = (int) DB::table(self::t('grading', 'subject_results'))
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->where('is_current', true)
            ->when($anyPlace, static fn ($q) => $inPlace($q, 'enrollment_id'))
            ->distinct()->count('enrollment_id');
        // The active teaching assignments (the «التكليفات» badge, owner's request 2026-12-15).
        $assignments = (int) DB::table(self::t('teachers', 'teaching_assignments'))
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->where('status', 1)
            ->tap(static fn ($q) => self::match($q, 'branch_id', $filters['branch_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'department_id', $filters['department_id'] ?? null))
            ->count();

        return [
            'sheets' => $sheets,
            'results' => $results,
            'result_students' => $resultStudents,
            'plans' => ['active' => (int) ($plans->active ?? 0), 'draft' => (int) ($plans->draft ?? 0)],
            'adjustments_pending' => $adjustments,
            'exemptions_pending' => $exemptions,
            'assignments_active' => $assignments,
            'students' => (int) ($people->students ?? 0),
            'sections' => (int) ($people->sections ?? 0),
            'marks' => $marks,
        ];
    }

    public function lookups(int $schoolId, int $academicYearId): array
    {
        $sections = DB::table(self::t('enrollment', 'sections').' as s')
            ->join(self::t('enrollment', 'classes').' as c', 'c.id', '=', 's.class_id')
            ->where('c.school_id', $schoolId)->where('c.academic_year_id', $academicYearId)->where('s.status', 1)->where('c.status', 1)
            ->orderBy('c.name')->orderBy('s.name')
            ->get(['s.id', 's.name', 'c.id as class_id', 'c.name as class_name'])
            ->map(static fn (object $r): array => ['id' => (int) $r->id, 'name' => (string) $r->name, 'class_id' => (int) $r->class_id, 'class_name' => (string) $r->class_name])
            ->all();
        $subjects = DB::table(self::t('curriculum', 'curriculum_subjects').' as cs')
            ->join(self::t('curriculum', 'curricula').' as cu', 'cu.id', '=', 'cs.curriculum_id')
            ->join(self::t('curriculum', 'subjects').' as su', 'su.id', '=', 'cs.subject_id')
            ->where('cu.school_id', $schoolId)->where('cu.academic_year_id', $academicYearId)->where('cs.status', 1)
            ->groupBy('su.id', 'su.name', 'su.code')
            ->orderBy('su.name')
            ->get(['su.id', 'su.name', 'su.code'])
            ->map(static fn (object $r): array => ['id' => (int) $r->id, 'name' => (string) $r->name, 'code' => (string) $r->code])
            ->all();
        $classes = DB::table(self::t('enrollment', 'classes'))
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->where('status', 1)
            ->orderBy('name')->get(['id', 'name'])
            ->map(static fn (object $r): array => ['id' => (int) $r->id, 'name' => (string) $r->name])->all();
        $departments = DB::table(self::t('organization', 'departments'))
            ->where('school_id', $schoolId)->where('status', 1)
            ->orderBy('name')->get(['id', 'name', 'branch_id'])
            ->map(static fn (object $r): array => ['id' => (int) $r->id, 'name' => (string) $r->name, 'branch_id' => $r->branch_id === null ? null : (int) $r->branch_id])->all();

        $branches = DB::table(self::t('organization', 'branches'))
            ->where('school_id', $schoolId)->where('status', 1)
            ->orderBy('name')->get(['id', 'name'])
            ->map(static fn (object $r): array => ['id' => (int) $r->id, 'name' => (string) $r->name])->all();

        // Which branches / specializations each class and section holds (its active students): the side panel
        // narrows the classes and sections to the chosen branch or specialization.
        $places = DB::table(self::t('enrollment', 'enrollments'))
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->where('status', 1)->whereNull('effective_to')
            ->distinct()->get(['class_id', 'section_id', 'branch_id', 'department_id']);
        $add = static function (array &$into, ?int $key, mixed $branch, mixed $department): void {
            if ($key === null) {
                return;
            }
            if ($branch !== null) {
                $into[$key]['b'][(int) $branch] = true;
            }
            if ($department !== null) {
                $into[$key]['d'][(int) $department] = true;
            }
        };
        $byClass = [];
        $bySection = [];
        foreach ($places as $p) {
            $add($byClass, $p->class_id === null ? null : (int) $p->class_id, $p->branch_id, $p->department_id);
            $add($bySection, $p->section_id === null ? null : (int) $p->section_id, $p->branch_id, $p->department_id);
        }
        // The curricula link classes (and their subjects) to branches and specializations too.
        $bySubject = [];
        $curricula = DB::table(self::t('curriculum', 'curricula').' as cu')
            ->join(self::t('curriculum', 'curriculum_subjects').' as cs', 'cs.curriculum_id', '=', 'cu.id')
            ->where('cu.school_id', $schoolId)->where('cu.academic_year_id', $academicYearId)->where('cu.status', 1)->where('cs.status', 1)
            ->distinct()->get(['cu.class_id', 'cu.section_id', 'cu.branch_id', 'cu.department_id', 'cs.subject_id']);
        foreach ($curricula as $c) {
            $add($byClass, $c->class_id === null ? null : (int) $c->class_id, $c->branch_id, $c->department_id);
            $add($bySection, $c->section_id === null ? null : (int) $c->section_id, $c->branch_id, $c->department_id);
            $add($bySubject, (int) $c->subject_id, $c->branch_id, $c->department_id);
            if ($c->class_id !== null) {
                $bySubject[(int) $c->subject_id]['c'][(int) $c->class_id] = true;
            }
        }
        $with = static fn (array $row, array $map): array => $row + [
            'branch_ids' => array_keys($map[$row['id']]['b'] ?? []),
            'department_ids' => array_keys($map[$row['id']]['d'] ?? []),
        ];
        $classes = array_map(static fn (array $c): array => $with($c, $byClass), $classes);
        $sections = array_map(static fn (array $c): array => $with($c, $bySection), $sections);
        $subjects = array_map(static fn (array $c): array => $with($c, $bySubject) + ['class_ids' => array_keys($bySubject[$c['id']]['c'] ?? [])], $subjects);

        // The side panel offers what the curricula hold (owner's request, 2026-12-05 — «المناهج»): each curriculum's
        // branch, specialization, class, section (none = the whole class) and subjects.
        $curriculaRows = [];
        foreach ($curricula as $c) {
            $key = implode(':', [(int) $c->branch_id, (int) $c->department_id, (int) $c->class_id, (int) $c->section_id]);
            $curriculaRows[$key] ??= [
                'branch_id' => $c->branch_id === null ? null : (int) $c->branch_id,
                'department_id' => $c->department_id === null ? null : (int) $c->department_id,
                'class_id' => $c->class_id === null ? null : (int) $c->class_id,
                'section_id' => $c->section_id === null ? null : (int) $c->section_id,
                'subject_ids' => [],
            ];
            $curriculaRows[$key]['subject_ids'][] = (int) $c->subject_id;
        }

        // «المخطط» and «الفترة» of the side panel (owner's request, 2026-12-05): the year's schemes and their entry
        // periods (kind 2); «اسم المدرس»: the teachers with an active assignment this year.
        $plans = DB::table(self::t('exams', 'assessment_plans'))
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)
            ->orderBy('name')->orderByDesc('version_no')
            ->get(['id', 'name', 'version_no', 'status'])
            ->map(static fn (object $r): array => ['id' => (int) $r->id, 'name' => (string) $r->name, 'version' => (int) $r->version_no, 'status' => (int) $r->status])->all();
        // Each period with the heading it sits under (الفصل الاول → its months), in the scheme's order.
        $items = DB::table(self::t('exams', 'assessment_plan_items').' as i')
            ->join(self::t('exams', 'assessment_plans').' as p', 'p.id', '=', 'i.plan_id')
            ->where('p.school_id', $schoolId)->where('p.academic_year_id', $academicYearId)
            ->orderBy('i.plan_id')->orderBy('i.sort_order')->orderBy('i.id')
            ->get(['i.id', 'i.plan_id', 'i.parent_id', 'i.kind', 'i.aggregation', 'i.title'])
            ->keyBy('id');
        $headingOf = static function (object $item) use ($items): ?string {
            for ($x = $item->parent_id === null ? null : $items->get($item->parent_id); $x !== null; $x = $x->parent_id === null ? null : $items->get($x->parent_id)) {
                if ((int) $x->kind === 1 && $x->aggregation === null) {
                    return (string) $x->title;
                }
            }

            return null;
        };
        // Tree order (each item, then its children by position) — the scheme as it reads top to bottom.
        $children = [];
        foreach ($items as $r) {
            $children[(int) $r->plan_id][(int) ($r->parent_id ?? 0)][] = $r;
        }
        $ordered = [];
        $walk = static function (int $planId, int $parent) use (&$walk, &$ordered, $children): void {
            foreach ($children[$planId][$parent] ?? [] as $r) {
                $ordered[] = $r;
                $walk($planId, (int) $r->id);
            }
        };
        foreach (array_keys($children) as $planId) {
            $walk($planId, 0);
        }
        $periods = array_values(array_map(
            static fn (object $r): array => ['id' => (int) $r->id, 'plan_id' => (int) $r->plan_id, 'title' => (string) $r->title, 'heading' => $headingOf($r)],
            array_filter($ordered, static fn (object $r): bool => (int) $r->kind === 2),
        ));
        // Each teacher with the subjects they teach (owner's request, 2026-12-07): «المادة» and «اسم المدرس» narrow each other.
        $teachers = [];
        DB::table(self::t('teachers', 'teaching_assignments').' as a')
            ->join(self::t('teachers', 'teachers').' as t', 't.id', '=', 'a.teacher_id')
            ->where('a.school_id', $schoolId)->where('a.academic_year_id', $academicYearId)->where('a.status', 1)
            ->distinct()->orderBy('t.full_name')->orderBy('a.subject_id')
            ->get(['t.id', 't.full_name', 'a.subject_id'])
            ->each(static function (object $r) use (&$teachers): void {
                $id = (int) $r->id;
                $teachers[$id] ??= ['id' => $id, 'name' => (string) $r->full_name, 'subject_ids' => []];
                $teachers[$id]['subject_ids'][] = (int) $r->subject_id;
            });
        $teachers = array_values($teachers);

        return ['sections' => $sections, 'subjects' => $subjects, 'classes' => $classes, 'departments' => $departments, 'branches' => $branches,
            'plans' => $plans, 'periods' => $periods, 'teachers' => $teachers,
            'curricula' => array_values(array_map(static fn (array $r): array => ['subject_ids' => array_values(array_unique($r['subject_ids']))] + $r, $curriculaRows))];
    }

    public function sheets(int $schoolId, int $academicYearId, array $filters): array
    {
        return $this->filteredSheets($schoolId, $academicYearId, $filters)
            ->orderByDesc('g.updated_at')->orderByDesc('g.id')
            ->limit(500)
            ->get([...self::SHEET_COLUMNS, DB::raw(self::SHEET_TEACHERS)])
            ->map(static fn (object $r): array => self::sheetRow($r, self::list($filters['teacher_id'] ?? null)))
            ->all();
    }

    public function sheet(int $schoolId, int $sheetId): ?array
    {
        $row = $this->sheetQuery($schoolId)->where('g.id', $sheetId)->first([...self::SHEET_COLUMNS, DB::raw(self::SHEET_TEACHERS)]);

        return $row === null ? null : self::sheetRow($row);
    }

    public function sheetIdFor(int $schoolId, int $academicYearId, int $itemId, int $subjectId, int $sectionId): ?int
    {
        $id = DB::table(self::t('grading', 'gradebook_sheets'))
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)
            ->where('item_id', $itemId)->where('subject_id', $subjectId)->where('section_id', $sectionId)
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    public function sheetEvents(int $schoolId, int $sheetId): array
    {
        return DB::table(self::t('grading', 'gradebook_sheet_events').' as e')
            ->leftJoin('users as u', 'u.id', '=', 'e.actor_id')
            ->where('e.school_id', $schoolId)->where('e.sheet_id', $sheetId)
            ->orderByDesc('e.id')->limit(200)
            ->get(['e.id', 'e.action', 'e.from_status', 'e.to_status', 'e.note', 'e.affected', 'e.created_at', 'u.name as actor'])
            ->map(static fn (object $r): array => [
                'id' => (int) $r->id,
                'action' => (int) $r->action,
                'from_status' => $r->from_status === null ? null : (int) $r->from_status,
                'to_status' => (int) $r->to_status,
                'note' => $r->note,
                'affected' => (int) $r->affected,
                'at' => (string) $r->created_at,
                'actor' => $r->actor,
            ])->all();
    }

    public function registerHeading(int $schoolId, int $academicYearId, array $place, int $subjectId): array
    {
        $school = DB::table(self::t('organization', 'schools'))->where('id', $schoolId)->value('name');
        $year = DB::table(self::t('academic', 'academic_years'))->where('id', $academicYearId)->value('name');
        $sectionId = $place['section_id'] ?? null;
        $classId = $place['class_id'] ?? null;
        // The active assignments of the subject at the place: one for the whole class (no section) covers each section.
        $rows = DB::table(self::t('teachers', 'teaching_assignments').' as a')
            ->join(self::t('teachers', 'teachers').' as t', 't.id', '=', 'a.teacher_id')
            ->where('a.school_id', $schoolId)->where('a.academic_year_id', $academicYearId)
            ->where('a.subject_id', $subjectId)->where('a.status', 1)
            ->tap(static fn ($q) => self::match($q, 'a.branch_id', $place['branch_id'] ?? null))
            ->when(self::list($place['department_id'] ?? null) !== [], static fn ($q) => $q->where(static fn ($w) => $w->whereIn('a.department_id', self::list($place['department_id'] ?? null))->orWhereNull('a.department_id')))
            ->when(self::list($classId) !== [], static fn ($q) => $q->where(static fn ($w) => $w->whereIn('a.class_id', self::list($classId))->orWhereNull('a.class_id')))
            ->when(self::list($sectionId) !== [], static fn ($q) => $q->where(static fn ($w) => $w->whereIn('a.section_id', self::list($sectionId))->orWhereNull('a.section_id')))
            ->orderBy('t.full_name')
            ->get(['a.role', 't.full_name']);
        $names = static fn (int $role): array => array_values(array_unique($rows->filter(static fn (object $r): bool => (int) $r->role === $role)->map(static fn (object $r): string => (string) $r->full_name)->all()));

        $subject = DB::table(self::t('curriculum', 'subjects'))->where('id', $subjectId)->value('name');

        return ['school' => $school === null ? null : (string) $school, 'year' => $year === null ? null : (string) $year, 'subject' => $subject === null ? null : (string) $subject, 'main' => $names(1), 'assistant' => $names(2)];
    }

    public function gradeHistory(int $schoolId, int $academicYearId, int $enrollmentId, int $subjectId): array
    {
        return DB::table(self::t('exams', 'student_grades').' as g')
            ->join(self::t('exams', 'assessment_plan_items').' as i', 'i.id', '=', 'g.assessment_item_id')
            ->leftJoin('users as u', 'u.id', '=', 'g.entered_by')
            ->where('g.school_id', $schoolId)->where('g.academic_year_id', $academicYearId)
            ->where('g.enrollment_id', $enrollmentId)->where('g.subject_id', $subjectId)
            ->whereNotNull('g.assessment_item_id')
            ->orderByDesc('g.entered_at')->orderByDesc('g.id')
            ->limit(500)
            ->get(['g.id', 'g.assessment_item_id', 'i.title', 'i.abbreviation', 'g.score', 'g.max_score', 'g.is_absent', 'g.is_excused', 'g.is_current', 'g.status', 'g.entry_note', 'g.entered_at', 'u.name as actor'])
            ->map(static fn (object $r): array => [
                'id' => (int) $r->id,
                'item_id' => (int) $r->assessment_item_id,
                'item' => $r->abbreviation !== null && $r->abbreviation !== '' ? $r->abbreviation.' — '.$r->title : (string) $r->title,
                'value' => $r->is_absent ? ($r->is_excused ? 'م' : 'غ') : ($r->score === null ? '' : (string) $r->score),
                'max' => (string) $r->max_score,
                'current' => (bool) $r->is_current,
                'status' => (int) $r->status,
                'note' => $r->entry_note,
                'at' => (string) $r->entered_at,
                'actor' => $r->actor,
            ])->all();
    }

    public function results(int $schoolId, int $academicYearId, array $filters): array
    {
        return $this->resultQuery($schoolId)
            ->where('r.academic_year_id', $academicYearId)
            ->tap(static fn ($q) => self::match($q, 'r.section_id', $filters['section_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'r.subject_id', $filters['subject_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'r.status', $filters['status'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'c.id', $filters['class_id'] ?? null))
            ->when(($filters['branch_id'] ?? null) !== null || ($filters['department_id'] ?? null) !== null, fn ($q) => $this->enrolledIn($q, 'e.id', 'r.enrollment_id', $filters))
            ->tap(static fn ($q) => self::match($q, 'r.plan_id', $filters['plan_id'] ?? null))
            ->orderBy('su.name')->orderBy('st.full_name')
            ->limit(2000)
            ->get(self::RESULT_COLUMNS)
            ->map(static fn (object $r): array => self::resultRow($r))
            ->all();
    }

    public function finalResults(int $schoolId, int $academicYearId, array $filters, int $limit, bool $allNodes = true): array
    {
        // The students first (one page of them), then all their current results — no row cap cutting a student short.
        $ids = $this->resultQuery($schoolId)
            ->where('r.academic_year_id', $academicYearId)
            ->tap(static fn ($q) => self::match($q, 'r.section_id', $filters['section_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'r.subject_id', $filters['subject_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'c.id', $filters['class_id'] ?? null))
            ->when(($filters['branch_id'] ?? null) !== null || ($filters['department_id'] ?? null) !== null, fn ($q) => $this->enrolledIn($q, 'e.id', 'r.enrollment_id', $filters))
            ->tap(static fn ($q) => self::match($q, 'r.plan_id', $filters['plan_id'] ?? null))
            ->groupBy('r.enrollment_id', 'c.name', 's.name', 'st.full_name')
            ->orderBy('c.name')->orderBy('s.name')->orderBy('st.full_name')->orderBy('r.enrollment_id')
            ->limit($limit + 1)
            ->pluck('r.enrollment_id')->map(static fn (mixed $v): int => (int) $v)->all();
        $more = count($ids) > $limit;
        $ids = array_slice($ids, 0, $limit);
        if ($ids === []) {
            return ['students' => [], 'more' => false, 'approvers' => []];
        }

        $students = [];
        // The calculation's nodes: the whole tree when periods are shown; otherwise only the coursework node, picked in
        // SQL so the rest of each trace never reaches PHP (QA-D-005 — the same title match as ExamExemption).
        $nodes = $allNodes
            ? DB::raw("r.trace->'nodes' AS trace_nodes")
            : DB::raw("(SELECT coalesce(jsonb_agg(jsonb_build_object('title', n->'title', 'score', n->'score', 'max', n->'max')), '[]'::jsonb)
                FROM jsonb_array_elements(r.trace->'nodes') AS n WHERE btrim(n->>'title') = "
                .DB::getPdo()->quote(ExamExemption::COURSEWORK_TITLE).') AS trace_nodes');
        $this->resultQuery($schoolId)
            ->where('r.academic_year_id', $academicYearId)->whereIn('r.enrollment_id', $ids)
            ->tap(static fn ($q) => self::match($q, 'r.subject_id', $filters['subject_id'] ?? null))
            ->orderBy('su.name')
            ->get([...self::RESULT_COLUMNS, $nodes])
            ->each(static function (object $r) use (&$students): void {
                $decoded = json_decode((string) $r->trace_nodes, true);
                $row = self::resultRow($r) + ['nodes' => is_array($decoded) ? $decoded : []];
                $id = $row['enrollment_id'];
                $students[$id] ??= ['enrollment_id' => $id, 'student_name' => $row['student_name'], 'student_code' => $row['student_code'],
                    'class_name' => $row['class_name'], 'section_name' => $row['section_name'], 'section_id' => $row['section_id'], 'subjects' => []];
                $students[$id]['subjects'][] = $row;
            });
        $ordered = [];
        foreach ($ids as $id) {
            if (isset($students[$id])) {
                $ordered[] = $students[$id];
            }
        }

        // «المدقق»: who approved the sheets of each section's subjects (the four-eyes approver of «المراجعة والاعتماد»).
        $sections = array_values(array_unique(array_map(static fn (array $s): int => $s['section_id'], $ordered)));
        $approvers = [];
        DB::table(self::t('grading', 'gradebook_sheets').' as g')
            ->join('users as u', 'u.id', '=', 'g.approved_by')
            ->where('g.school_id', $schoolId)->where('g.academic_year_id', $academicYearId)
            ->whereIn('g.section_id', $sections)->whereNotNull('g.approved_by')
            ->distinct()->orderBy('u.name')
            ->get(['g.section_id', 'g.subject_id', 'u.name'])
            ->each(static function (object $r) use (&$approvers): void {
                $approvers[(int) $r->section_id][(int) $r->subject_id][] = (string) $r->name;
            });

        return ['students' => $ordered, 'more' => $more, 'approvers' => $approvers];
    }

    public function approvedPeriodMarks(int $schoolId, int $academicYearId, array $filters, array $itemIds, int $limit): array
    {
        if ($itemIds === []) {
            return [];
        }

        return DB::table(self::t('exams', 'student_grades').' as g')
            ->join(self::t('enrollment', 'enrollments').' as e', 'e.id', '=', 'g.enrollment_id')
            ->join(self::t('students', 'students').' as st', 'st.id', '=', 'g.student_id')
            ->join(self::t('curriculum', 'subjects').' as su', 'su.id', '=', 'g.subject_id')
            ->join(self::t('enrollment', 'sections').' as s', 's.id', '=', 'e.section_id')
            ->join(self::t('enrollment', 'classes').' as c', 'c.id', '=', 's.class_id')
            ->where('g.school_id', $schoolId)->where('g.academic_year_id', $academicYearId)
            ->where('g.is_current', true)->where('g.status', GradeStatus::Finalized->value)
            ->whereIn('g.assessment_item_id', $itemIds)
            ->where('e.status', 1)->whereNull('e.effective_to')
            ->tap(static fn ($q) => self::match($q, 'e.branch_id', $filters['branch_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'e.department_id', $filters['department_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'c.id', $filters['class_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'e.section_id', $filters['section_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'g.subject_id', $filters['subject_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'g.assessment_plan_id', $filters['plan_id'] ?? null))
            ->orderBy('c.name')->orderBy('s.name')->orderBy('st.full_name')->orderBy('g.enrollment_id')->orderBy('su.name')
            ->limit($limit)
            ->get(['g.enrollment_id', 'g.subject_id', 'g.assessment_item_id', 'g.score', 'g.max_score', 'g.is_absent', 'g.is_excused',
                'e.section_id', 'st.full_name', 'st.student_code', 'su.name as subject_name', 's.name as section_name', 'c.name as class_name'])
            ->map(static fn (object $r): array => [
                'enrollment_id' => (int) $r->enrollment_id,
                'subject_id' => (int) $r->subject_id,
                'item_id' => (int) $r->assessment_item_id,
                'score' => $r->score === null ? null : bcadd((string) $r->score, '0', 2),
                'max_score' => bcadd((string) $r->max_score, '0', 2),
                'absent' => (bool) $r->is_absent,
                'excused' => (bool) $r->is_excused,
                'section_id' => (int) $r->section_id,
                'student_name' => (string) $r->full_name,
                'student_code' => $r->student_code,
                'subject_name' => (string) $r->subject_name,
                'section_name' => (string) $r->section_name,
                'class_name' => (string) $r->class_name,
            ])
            ->all();
    }

    public function objections(int $schoolId, int $academicYearId, array $filters): array
    {
        return DB::table(self::t('exams', 'grade_reviews').' as v')
            ->join(self::t('exams', 'student_grades').' as g', static fn ($j) => $j->on('g.id', '=', 'v.grade_id')->on('g.academic_year_id', '=', 'v.academic_year_id'))
            ->join(self::t('enrollment', 'enrollments').' as e', 'e.id', '=', 'g.enrollment_id')
            ->join(self::t('students', 'students').' as st', 'st.id', '=', 'e.student_id')
            ->join(self::t('enrollment', 'sections').' as s', 's.id', '=', 'e.section_id')
            ->join(self::t('enrollment', 'classes').' as c', 'c.id', '=', 'e.class_id')
            ->join(self::t('curriculum', 'subjects').' as su', 'su.id', '=', 'g.subject_id')
            ->where('v.school_id', $schoolId)->where('v.academic_year_id', $academicYearId)
            ->tap(static fn ($q) => self::match($q, 'e.branch_id', $filters['branch_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'e.department_id', $filters['department_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'e.class_id', $filters['class_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'e.section_id', $filters['section_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'g.subject_id', $filters['subject_id'] ?? null))
            ->orderByDesc('v.requested_at')->orderByDesc('v.id')
            ->limit(2000)
            ->get(['v.id', 'v.review_number', 'st.full_name', 'st.student_code', 'c.name as class_name', 's.name as section_name', 'su.name as subject_name',
                'v.status', 'v.score_at_request', 'v.reason', 'v.requested_at', 'v.decided_at'])
            ->map(static fn (object $r): array => [
                'id' => (int) $r->id,
                'number' => (string) $r->review_number,
                'student_name' => (string) $r->full_name,
                'student_code' => $r->student_code === null ? null : (string) $r->student_code,
                'class_name' => (string) $r->class_name,
                'section_name' => (string) $r->section_name,
                'subject_name' => (string) $r->subject_name,
                'status' => (string) $r->status,
                'score' => $r->score_at_request === null ? null : (string) $r->score_at_request,
                'reason' => (string) $r->reason,
                'requested_at' => (string) $r->requested_at,
                'decided_at' => $r->decided_at === null ? null : (string) $r->decided_at,
            ])->all();
    }

    public function result(int $schoolId, int $resultId): ?array
    {
        $row = $this->resultQuery($schoolId)->where('r.id', $resultId)->first([...self::RESULT_COLUMNS, 'r.trace', 'r.input_fingerprint', 'r.run_id']);
        if ($row === null) {
            return null;
        }

        return self::resultRow($row) + [
            'trace' => json_decode((string) $row->trace, true),
            'fingerprint' => trim((string) $row->input_fingerprint),
            'run_id' => (int) $row->run_id,
        ];
    }

    public function transcript(int $schoolId, int $academicYearId, int $enrollmentId): array
    {
        $student = DB::table(self::t('enrollment', 'enrollments').' as e')
            ->join(self::t('students', 'students').' as st', 'st.id', '=', 'e.student_id')
            ->join(self::t('enrollment', 'classes').' as c', 'c.id', '=', 'e.class_id')
            ->join(self::t('enrollment', 'sections').' as s', 's.id', '=', 'e.section_id')
            ->leftJoin(self::t('organization', 'branches').' as b', 'b.id', '=', 'e.branch_id')
            ->leftJoin(self::t('organization', 'departments').' as d', 'd.id', '=', 'e.department_id')
            ->leftJoin(self::t('academic', 'academic_years').' as y', 'y.id', '=', 'e.academic_year_id')
            ->where('e.school_id', $schoolId)->where('e.id', $enrollmentId)->where('e.academic_year_id', $academicYearId)
            ->first(['e.id', 'st.full_name', 'st.student_code', 'c.name as class_name', 's.name as section_name',
                'b.name as branch_name', 'd.name as department_name', 'y.name as year_name']);
        if ($student === null) {
            return ['student' => null, 'results' => []];
        }
        $results = $this->resultQuery($schoolId)
            ->where('r.academic_year_id', $academicYearId)->where('r.enrollment_id', $enrollmentId)
            ->orderBy('su.name')
            ->get(self::RESULT_COLUMNS)
            ->map(static fn (object $r): array => self::resultRow($r))->all();

        return ['student' => (array) $student, 'results' => $results];
    }

    public function students(int $schoolId, int $academicYearId, string $search, int $limit, array $place = []): array
    {
        $search = trim($search);

        return DB::table(self::t('enrollment', 'enrollments').' as e')
            ->join(self::t('students', 'students').' as st', 'st.id', '=', 'e.student_id')
            ->join(self::t('enrollment', 'classes').' as c', 'c.id', '=', 'e.class_id')
            ->join(self::t('enrollment', 'sections').' as s', 's.id', '=', 'e.section_id')
            ->where('e.school_id', $schoolId)->where('e.academic_year_id', $academicYearId)
            ->where('e.status', 1)->whereNull('e.effective_to')
            ->tap(static fn ($q) => self::match($q, 'e.branch_id', $place['branch_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'e.department_id', $place['department_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'e.class_id', $place['class_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'e.section_id', $place['section_id'] ?? null))
            ->tap(fn ($q) => $this->gradedBy($q, 'e.id', null, $place['plan_id'] ?? null))
            ->when($search !== '', static fn ($q) => $q->where(static fn ($w) => $w
                ->where('st.full_name', 'ilike', '%'.$search.'%')->orWhere('st.student_code', 'ilike', '%'.$search.'%')))
            ->orderBy('st.full_name')
            ->limit($limit)
            ->get(['e.id', 'st.full_name', 'st.student_code', 'c.name as class_name', 's.name as section_name'])
            ->map(static fn (object $r): array => [
                'enrollment_id' => (int) $r->id,
                'name' => (string) $r->full_name,
                'code' => $r->student_code,
                'class_name' => (string) $r->class_name,
                'section_name' => (string) $r->section_name,
            ])->all();
    }

    public function decisions(string $table, int $schoolId, int $academicYearId, int|array|null $status, array $place = []): array
    {
        $exemptions = $table === 'exemptions';
        $q = DB::table(self::t('grading', $exemptions ? 'exemptions' : 'adjustments').' as x')
            ->join(self::t('curriculum', 'subjects').' as su', 'su.id', '=', 'x.subject_id')
            ->leftJoin(self::t('enrollment', 'enrollments').' as e', 'e.id', '=', 'x.enrollment_id')
            ->leftJoin(self::t('students', 'students').' as st', 'st.id', '=', 'e.student_id')
            ->leftJoin('users as ru', 'ru.id', '=', 'x.requested_by')
            ->leftJoin('users as du', 'du.id', '=', 'x.decided_by')
            ->where('x.school_id', $schoolId)->where('x.academic_year_id', $academicYearId)
            ->tap(static fn ($q) => self::match($q, 'x.status', $status))
            ->tap(static fn ($q) => self::match($q, 'e.branch_id', $place['branch_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'e.department_id', $place['department_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'e.class_id', $place['class_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'x.subject_id', $place['subject_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'e.section_id', $place['section_id'] ?? null))
            ->tap(fn ($q) => $this->gradedBy($q, 'x.enrollment_id', 'x.subject_id', $place['plan_id'] ?? null))
            // The student's current result in the subject: the mark before / after the decision is read from it.
            ->leftJoin(self::t('grading', 'subject_results').' as sr', static fn ($j) => $j->on('sr.enrollment_id', '=', 'x.enrollment_id')
                ->on('sr.subject_id', '=', 'x.subject_id')->on('sr.school_id', '=', 'x.school_id')->where('sr.is_current', true))
            ->orderByDesc('x.id')->limit(1000);
        $columns = ['x.id', 'x.status', 'x.reason', 'x.reference', 'x.requested_at', 'x.decided_at', 'x.decision_note', 'x.requested_by',
            'su.name as subject_name', 'st.full_name as student_name', 'ru.name as requested_name', 'du.name as decided_name', 'x.enrollment_id',
            'sr.raw_score as result_raw', 'sr.final_score as result_final', 'sr.max_score as result_max',
            // Whether the result already counts this decision (its id in the result's trace).
            $exemptions
                ? DB::raw("COALESCE((sr.trace->'exemption'->>'id')::bigint = x.id, false) AS applied")
                : DB::raw("COALESCE(EXISTS (SELECT 1 FROM jsonb_array_elements(COALESCE(sr.trace->'adjustments', '[]'::jsonb)) a WHERE a->>'id' = x.id::text), false) AS applied")];
        if ($exemptions) {
            $q->leftJoin(self::t('enrollment', 'sections').' as sc', 'sc.id', '=', 'x.section_id')
                ->leftJoin(self::t('enrollment', 'classes').' as cl', 'cl.id', '=', 'x.class_id')
                ->leftJoin(self::t('organization', 'departments').' as dp', 'dp.id', '=', 'x.department_id');
            $columns = [...$columns, 'x.method', 'x.score', 'sc.name as section_name', 'cl.name as class_name', 'dp.name as department_name'];
        } else {
            $columns = [...$columns, 'x.adjustment_type', 'x.amount', 'x.authority'];
        }

        return $q->get($columns)->map(static fn (object $r): array => array_merge((array) $r, [
            'id' => (int) $r->id,
            'status' => (int) $r->status,
            'requested_by' => $r->requested_by === null ? null : (int) $r->requested_by,
            'enrollment_id' => $r->enrollment_id === null ? null : (int) $r->enrollment_id,
            'applied' => (bool) $r->applied,
        ]))->all();
    }

    public function assignments(int $schoolId, int $academicYearId, ?int $teacherUserId, array $filters = []): array
    {
        $part = $filters['part'] ?? null;

        return DB::table(self::t('teachers', 'teaching_assignments').' as a')
            ->join(self::t('teachers', 'teachers').' as t', 't.id', '=', 'a.teacher_id')
            ->join(self::t('curriculum', 'subjects').' as su', 'su.id', '=', 'a.subject_id')
            ->join(self::t('organization', 'branches').' as b', 'b.id', '=', 'a.branch_id')
            ->leftJoin(self::t('organization', 'departments').' as d', 'd.id', '=', 'a.department_id')
            ->leftJoin(self::t('enrollment', 'classes').' as c', 'c.id', '=', 'a.class_id')
            ->leftJoin(self::t('enrollment', 'sections').' as s', 's.id', '=', 'a.section_id')
            // The teacher's own details, as on «المعلمون» (owner's request, 2026-12-05).
            ->leftJoin(self::t('teachers', 'teacher_schools').' as ts', static fn ($j) => $j->on('ts.teacher_id', '=', 'a.teacher_id')->on('ts.school_id', '=', 'a.school_id')->on('ts.academic_year_id', '=', 'a.academic_year_id'))
            ->leftJoin(self::t('teachers', 'academic_titles').' as at', 'at.id', '=', 't.academic_title_id')
            ->where('a.school_id', $schoolId)->where('a.academic_year_id', $academicYearId)
            ->when($teacherUserId !== null, static fn ($q) => $q->where('t.user_id', $teacherUserId))
            // The side panel (owner's request, 2026-12-05): each place, subject, part, role and state, strictly.
            ->tap(static fn ($q) => self::match($q, 'a.branch_id', $filters['branch_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'a.department_id', $filters['department_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'a.class_id', $filters['class_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'a.section_id', $filters['section_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'a.subject_id', $filters['subject_id'] ?? null))
            // «الجزء»: one or more of «كل المادة» (no part) and the parts.
            ->when($part !== null && $part !== [], static fn ($q) => $q->where(static function ($w) use ($part): void {
                $parts = (array) $part;
                $types = array_values(array_map('intval', array_filter($parts, static fn ($x): bool => $x !== 'whole')));
                $w->when(in_array('whole', $parts, true), static fn ($x) => $x->orWhereNull('a.subject_type'))
                    ->when($types !== [], static fn ($x) => $x->orWhereIn('a.subject_type', $types));
            }))
            ->tap(static fn ($q) => self::match($q, 'a.role', $filters['role'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'a.status', $filters['status'] ?? null))
            // «المخطط»: assignments whose subject is graded there by one of the chosen schemes.
            ->when(self::list($filters['plan_id'] ?? null) !== [], static fn ($q) => $q->whereExists(static fn ($w) => $w->select(DB::raw(1))
                ->from(self::t('grading', 'subject_results').' as sr')
                ->whereColumn('sr.subject_id', 'a.subject_id')->whereColumn('sr.school_id', 'a.school_id')->whereColumn('sr.academic_year_id', 'a.academic_year_id')
                ->where('sr.is_current', true)->whereIn('sr.plan_id', self::list($filters['plan_id'] ?? null))
                ->where(static fn ($x) => $x->whereNull('a.section_id')->orWhereColumn('sr.section_id', 'a.section_id'))))
            ->orderBy('t.full_name')->orderBy('su.name')
            ->limit(3000)
            ->get(['a.id', 'a.status', 'a.role', 'a.subject_type', 'a.effective_from', 'a.effective_to', 't.full_name as teacher_name',
                'su.name as subject_name', 'b.name as branch_name', 'd.name as department_name', 'c.name as class_name', 's.name as section_name',
                'a.teacher_id', 't.employee_code', 't.degree', 't.specialization_field', 't.status as teacher_status', 'at.name as title_name', 'ts.employment_type',
                DB::raw('(SELECT CASE WHEN a.subject_type IS NULL THEN SUM(st.hours) ELSE SUM(st.hours) FILTER (WHERE st.subject_type = a.subject_type) END FROM '.self::t('curriculum', 'subject_types').' st WHERE st.subject_id = a.subject_id) as hours')])
            ->map(static fn (object $r): array => array_merge((array) $r, [
                'id' => (int) $r->id,
                'status' => (int) $r->status,
                'role' => (int) $r->role,
                'subject_type' => $r->subject_type === null ? null : (int) $r->subject_type,
                'active' => (int) $r->status === TeachingAssignmentStatus::Active,
                'teacher_id' => (int) $r->teacher_id,
                'degree' => $r->degree === null ? null : (int) $r->degree,
                'teacher_status' => (int) $r->teacher_status,
                'employment_type' => $r->employment_type === null ? null : (int) $r->employment_type,
                'hours' => $r->hours === null ? null : (int) $r->hours,
            ]))->all();
    }

    public function reports(int $schoolId, int $academicYearId, array $filters = []): array
    {
        // «التقارير» (owner's request, 2026-12-05): the side panel's filters choose the rows; with «الفترة» each
        // result counts with the chosen period's mark (read from its trace), as on «نتيجة الطالب».
        $periodIds = self::list($filters['period_id'] ?? null);
        $byPeriod = $periodIds !== [];
        $columns = [
            'r.enrollment_id', 'r.subject_id', 'r.section_id', 'c.id as class_id', 'e.branch_id', 'e.department_id',
            'su.name as subject_name', 's.name as section_name', 'c.name as class_name', 'b.name as branch_name', 'd.name as department_name',
            'st.full_name as student_name', 'st.student_code', 'r.final_score as score', 'r.max_score as max', 'r.pass_score as pass', 'r.status',
        ];
        $q = DB::table(self::t('grading', 'subject_results').' as r')
            ->join(self::t('enrollment', 'enrollments').' as e', 'e.id', '=', 'r.enrollment_id')
            ->join(self::t('students', 'students').' as st', 'st.id', '=', 'r.student_id')
            ->join(self::t('curriculum', 'subjects').' as su', 'su.id', '=', 'r.subject_id')
            ->join(self::t('enrollment', 'sections').' as s', 's.id', '=', 'r.section_id')
            ->join(self::t('enrollment', 'classes').' as c', 'c.id', '=', 's.class_id')
            ->leftJoin(self::t('organization', 'branches').' as b', 'b.id', '=', 'e.branch_id')
            ->leftJoin(self::t('organization', 'departments').' as d', 'd.id', '=', 'e.department_id')
            ->where('r.school_id', $schoolId)->where('r.academic_year_id', $academicYearId)->where('r.is_current', true)
            ->tap(static fn ($q) => self::match($q, 'e.branch_id', $filters['branch_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'e.department_id', $filters['department_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'c.id', $filters['class_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'r.section_id', $filters['section_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'r.subject_id', $filters['subject_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'r.plan_id', $filters['plan_id'] ?? null))
            ->when(self::list($filters['teacher_id'] ?? null) !== [], fn ($q) => $this->taughtBy($q, self::list($filters['teacher_id'] ?? null)));
        if ($byPeriod) {
            // One row per result and chosen period that its scheme has.
            $q->crossJoin(DB::raw("LATERAL jsonb_array_elements(COALESCE(r.trace->'nodes', '[]'::jsonb)) AS n(node)"))
                ->whereIn(DB::raw("(n.node->>'id')::bigint"), $periodIds);
            $columns = [...$columns, DB::raw("n.node->>'score' as node_score"), DB::raw("n.node->>'max' as node_max"),
                DB::raw("n.node->>'state' as node_state"), DB::raw("n.node->>'pass' as node_pass")];
        }
        $rows = $q->orderBy('r.id')->limit(60000)->get($columns)->map(static fn (object $r): array => [
            ...(array) $r,
            'enrollment_id' => (int) $r->enrollment_id,
            'subject_id' => (int) $r->subject_id,
            'section_id' => (int) $r->section_id,
            'class_id' => (int) $r->class_id,
            'branch_id' => $r->branch_id === null ? null : (int) $r->branch_id,
            'department_id' => $r->department_id === null ? null : (int) $r->department_id,
            'status' => (int) $r->status,
            'score' => $r->score === null ? null : (string) $r->score,
        ])->all();
        $rows = GradingReportBuilder::normalize($rows, $byPeriod);
        // «الحالة»: the shown mark's status (a period's own status when periods are chosen).
        $statuses = self::list($filters['status'] ?? null);
        if ($statuses !== []) {
            $rows = array_values(array_filter($rows, static fn (array $r): bool => in_array((int) $r['status'], $statuses, true)));
        }

        $assignments = DB::table(self::t('teachers', 'teaching_assignments').' as a')
            ->join(self::t('teachers', 'teachers').' as t', 't.id', '=', 'a.teacher_id')
            ->where('a.school_id', $schoolId)->where('a.academic_year_id', $academicYearId)->where('a.status', 1)
            ->get(['a.teacher_id', 't.full_name as teacher_name', 't.employee_code', 'a.subject_id', 'a.branch_id', 'a.department_id', 'a.class_id', 'a.section_id', 'a.role'])
            ->map(static fn (object $r): array => (array) $r)->all();

        return [
            ...GradingReportBuilder::build($rows, $assignments, self::list($filters['teacher_id'] ?? null)),
            'progress' => $this->reportProgress($schoolId, $academicYearId, $filters),
            'teacher_progress' => $this->teacherProgress($schoolId, $academicYearId, $filters),
            'teachers' => $this->reportActivity($schoolId, $academicYearId, $filters),
            'by_period' => $byPeriod,
        ];
    }

    public function progress(int $schoolId, int $academicYearId, array $filters = []): array
    {
        return $this->reportProgress($schoolId, $academicYearId, $filters);
    }

    /** «تقدّم إدخال الدرجات»: the sheets of each subject by state, with the same filters as «المراجعة». */
    private function reportProgress(int $schoolId, int $academicYearId, array $filters): array
    {
        // The panel's «الحالة» is the results' status, not the sheets'.
        return $this->filteredSheets($schoolId, $academicYearId, ['status' => null] + $filters)
            ->groupBy('su.id', 'su.name')->orderBy('su.name')
            ->get([
                'su.id', 'su.name',
                DB::raw('count(*) as sheets'),
                DB::raw('count(*) filter (where g.status = 1) as draft'),
                DB::raw('count(*) filter (where g.status in (2, 3)) as in_review'),
                DB::raw('count(*) filter (where g.status in (4, 5)) as approved'),
            ])->map(static fn (object $r): array => array_map(static fn (mixed $v): mixed => is_numeric($v) ? $v + 0 : $v, (array) $r))->all();
    }

    /**
     * «إنجاز الإدخال حسب المدرس» (owner's request, 2026-12-08): the sheets each teacher's active assignments cover (a
     * whole-class / whole-school assignment covers each section — the «اسم المدرس» rule), by state.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function teacherProgress(int $schoolId, int $academicYearId, array $filters): array
    {
        return $this->filteredSheets($schoolId, $academicYearId, ['status' => null] + $filters)
            ->join(self::t('teachers', 'teaching_assignments').' as ta', static fn ($j) => $j->on('ta.subject_id', '=', 'g.subject_id')
                ->on('ta.school_id', '=', 'g.school_id')->on('ta.academic_year_id', '=', 'g.academic_year_id'))
            ->join(self::t('teachers', 'teachers').' as tt', 'tt.id', '=', 'ta.teacher_id')
            ->where('ta.status', 1)
            ->where(static fn ($x) => $x->whereColumn('ta.section_id', 'g.section_id')
                ->orWhere(static fn ($y) => $y->whereNull('ta.section_id')->where(static fn ($z) => $z->whereColumn('ta.class_id', 'c.id')->orWhereNull('ta.class_id'))))
            ->groupBy('tt.id', 'tt.full_name', 'tt.employee_code')->orderBy('tt.full_name')
            ->get([
                'tt.id', 'tt.full_name as name', 'tt.employee_code as code',
                DB::raw('count(distinct g.id) as sheets'),
                DB::raw('count(distinct g.id) filter (where g.status = 1) as draft'),
                DB::raw('count(distinct g.id) filter (where g.status in (2, 3)) as in_review'),
                DB::raw('count(distinct g.id) filter (where g.status in (4, 5)) as approved'),
                DB::raw('count(distinct g.subject_id) as subjects'),
                DB::raw('max(g.updated_at) as last_change'),
            ])->map(static fn (object $r): array => [
                'id' => (int) $r->id,
                'name' => (string) $r->name,
                'code' => $r->code === null ? null : (string) $r->code,
                'sheets' => (int) $r->sheets,
                'draft' => (int) $r->draft,
                'in_review' => (int) $r->in_review,
                'approved' => (int) $r->approved,
                'subjects' => (int) $r->subjects,
                'last_change' => $r->last_change === null ? null : (string) $r->last_change,
            ])->all();
    }

    /**
     * «نشاط إدخال الدرجات»: the marks each user entered — at the chosen places, subjects, schemes and periods (a period
     * brings the items under it); «اسم المدرس» = the marks those teachers entered.
     */
    private function reportActivity(int $schoolId, int $academicYearId, array $filters): array
    {
        $items = $this->itemsUnder($schoolId, $academicYearId, self::list($filters['period_id'] ?? null));
        $placed = self::list($filters['branch_id'] ?? null) !== [] || self::list($filters['department_id'] ?? null) !== []
            || self::list($filters['class_id'] ?? null) !== [] || self::list($filters['section_id'] ?? null) !== [];

        return DB::table(self::t('exams', 'student_grades').' as g')
            ->join('users as u', 'u.id', '=', 'g.entered_by')
            // The teacher behind the user (their employee number, owner's request 2026-12-08).
            ->leftJoin(self::t('teachers', 'teachers').' as tt', 'tt.user_id', '=', 'u.id')
            ->where('g.school_id', $schoolId)->where('g.academic_year_id', $academicYearId)->whereNotNull('g.assessment_item_id')
            ->tap(static fn ($q) => self::match($q, 'g.subject_id', $filters['subject_id'] ?? null))
            ->when($items !== null, static fn ($q) => $q->whereIn('g.assessment_item_id', $items === [] ? [0] : $items))
            ->when(self::list($filters['plan_id'] ?? null) !== [], static fn ($q) => $q->whereExists(static fn ($w) => $w->select(DB::raw(1))
                ->from(self::t('exams', 'assessment_plan_items').' as i')->whereColumn('i.id', 'g.assessment_item_id')
                ->whereIn('i.plan_id', self::list($filters['plan_id'] ?? null))))
            ->when($placed, static fn ($q) => $q->whereExists(static fn ($w) => $w->select(DB::raw(1))
                ->from(self::t('enrollment', 'enrollments').' as e')->whereColumn('e.id', 'g.enrollment_id')
                ->tap(static fn ($x) => self::match($x, 'e.branch_id', $filters['branch_id'] ?? null))
                ->tap(static fn ($x) => self::match($x, 'e.department_id', $filters['department_id'] ?? null))
                ->tap(static fn ($x) => self::match($x, 'e.class_id', $filters['class_id'] ?? null))
                ->tap(static fn ($x) => self::match($x, 'e.section_id', $filters['section_id'] ?? null))))
            ->when(self::list($filters['teacher_id'] ?? null) !== [], static fn ($q) => $q->whereIn('g.entered_by', DB::table(self::t('teachers', 'teachers'))
                ->whereIn('id', self::list($filters['teacher_id'] ?? null))->whereNotNull('user_id')->select('user_id')))
            ->groupBy('u.id', 'u.name', 'tt.employee_code')->orderBy('u.name')
            ->get([
                'u.id', 'u.name', 'tt.employee_code as code',
                DB::raw('count(*) as entries'),
                DB::raw('count(*) filter (where g.is_current) as current'),
                DB::raw('count(*) filter (where g.correction_of_grade_id is not null) as corrections'),
                DB::raw('max(g.entered_at) as last_entry'),
            ])->map(static fn (object $r): array => (array) $r)->all();
    }

    /**
     * The chosen periods and every item under them (marks are entered on a period's components); null = no period chosen.
     *
     * @param  list<int>  $periodIds
     * @return list<int>|null
     */
    private function itemsUnder(int $schoolId, int $academicYearId, array $periodIds): ?array
    {
        if ($periodIds === []) {
            return null;
        }
        $children = [];
        DB::table(self::t('exams', 'assessment_plan_items').' as i')
            ->join(self::t('exams', 'assessment_plans').' as p', 'p.id', '=', 'i.plan_id')
            ->where('p.school_id', $schoolId)->where('p.academic_year_id', $academicYearId)->whereNotNull('i.parent_id')
            ->get(['i.id', 'i.parent_id'])
            ->each(static function (object $r) use (&$children): void {
                $children[(int) $r->parent_id][] = (int) $r->id;
            });
        $out = [];
        $queue = $periodIds;
        while ($queue !== []) {
            $id = array_shift($queue);
            if (isset($out[$id])) {
                continue;
            }
            $out[$id] = true;
            array_push($queue, ...($children[$id] ?? []));
        }

        return array_keys($out);
    }

    /**
     * Rows (with r.subject_id, r.section_id, c.id and e.*) of a subject the chosen teachers teach there: an active
     * assignment of the subject in the student's branch, for the class (or the whole branch) and the section (or the
     * whole class).
     *
     * @param  list<int>  $teacherIds
     */
    private function taughtBy(Builder $q, array $teacherIds): Builder
    {
        return $q->whereExists(static fn ($w) => $w->select(DB::raw(1))
            ->from(self::t('teachers', 'teaching_assignments').' as ta')
            ->whereColumn('ta.subject_id', 'r.subject_id')->whereColumn('ta.school_id', 'r.school_id')->whereColumn('ta.academic_year_id', 'r.academic_year_id')
            ->where('ta.status', 1)->whereIn('ta.teacher_id', $teacherIds)
            ->where(static fn ($x) => $x->whereNull('e.branch_id')->orWhereColumn('ta.branch_id', 'e.branch_id'))
            ->where(static fn ($x) => $x->whereNull('ta.department_id')->orWhereColumn('ta.department_id', 'e.department_id'))
            ->where(static fn ($x) => $x->whereNull('ta.class_id')->orWhereColumn('ta.class_id', 'c.id'))
            ->where(static fn ($x) => $x->whereNull('ta.section_id')->orWhereColumn('ta.section_id', 'r.section_id')));
    }

    /**
     * «id:name|id:name» → the names in order; with teachers chosen, theirs only (owner's request, 2026-12-07).
     *
     * @param  list<int>  $teacherIds
     */
    private static function teacherNames(?string $pairs, array $teacherIds): ?string
    {
        $names = [];
        foreach ($pairs === null || $pairs === '' ? [] : explode('|', $pairs) as $pair) {
            [$id, $name] = array_pad(explode(':', $pair, 2), 2, '');
            if ($teacherIds === [] || in_array((int) $id, $teacherIds, true)) {
                $names[] = $name;
            }
        }
        sort($names);

        return $names === [] ? null : implode('، ', array_unique($names));
    }

    // ── helpers ──────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * «المدرس» of a sheet (owner's request, 2026-12-07): the teachers assigned to its subject in its section — or in its
     * class, or the whole school, without a section — the same rule as the «اسم المدرس» filter; names in order.
     */
    private const SHEET_TEACHERS = <<<'SQL'
        (SELECT string_agg(DISTINCT t.id || ':' || t.full_name, '|' ORDER BY t.id || ':' || t.full_name)
            FROM teachers.teaching_assignments ta JOIN teachers.teachers t ON t.id = ta.teacher_id
            WHERE ta.subject_id = g.subject_id AND ta.school_id = g.school_id AND ta.academic_year_id = g.academic_year_id
                AND ta.status = 1
                AND (ta.section_id = g.section_id OR (ta.section_id IS NULL AND (ta.class_id = c.id OR ta.class_id IS NULL)))) AS teacher_names
        SQL;

    private const SHEET_COLUMNS = [
        'g.id', 'g.status', 'g.lock_version', 'g.academic_year_id', 'g.plan_id', 'g.item_id', 'g.subject_id', 'g.section_id',
        'g.submitted_at', 'g.approved_at', 'g.updated_at', 'g.last_note',
        'i.title as item_title', 'su.name as subject_name', 's.name as section_name', 'c.name as class_name', 'p.name as plan_name',
        'sb.name as submitted_name', 'ab.name as approved_name', 'g.submitted_by', 'g.approved_by',
    ];

    /**
     * Rows with an active enrollment of the chosen branch / specialization (side panel filters, 2026-12-04).
     *
     * @param  array<string, mixed>  $filters
     */
    /** One id or a list of ids (none = no filter). @return list<int> */
    private static function list(mixed $value): array
    {
        return $value === null ? [] : array_values(array_map('intval', is_array($value) ? $value : [$value]));
    }

    /** The side panel's filters choose one value or several (owner's request, 2026-12-05). */
    private static function match(Builder $q, string $column, mixed $value): Builder
    {
        $ids = self::list($value);

        return match (count($ids)) {
            0 => $q,
            1 => $q->where($column, $ids[0]),
            default => $q->whereIn($column, $ids),
        };
    }

    /** Rows of a student (and subject) whose current result was calculated by one of the chosen schemes. */
    private function gradedBy(Builder $q, string $enrollmentColumn, ?string $subjectColumn, mixed $planIds): Builder
    {
        $ids = self::list($planIds);

        return $ids === [] ? $q : $q->whereExists(static fn ($w) => $w->select(DB::raw(1))->from(self::t('grading', 'subject_results').' as sr')
            ->whereColumn('sr.enrollment_id', $enrollmentColumn)->where('sr.is_current', true)->whereIn('sr.plan_id', $ids)
            ->when($subjectColumn !== null, static fn ($x) => $x->whereColumn('sr.subject_id', $subjectColumn)));
    }

    private function enrolledIn(Builder $q, string $enrollmentColumn, string $outerColumn, array $filters): Builder
    {
        return $q->whereExists(static fn ($w) => $w->select(DB::raw(1))->from(self::t('enrollment', 'enrollments').' as e')
            ->whereColumn($enrollmentColumn, $outerColumn)->where('e.status', 1)->whereNull('e.effective_to')
            ->tap(static fn ($q) => self::match($q, 'e.branch_id', $filters['branch_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'e.department_id', $filters['department_id'] ?? null)));
    }

    /** The year's sheets at the side panel's filters («المراجعة» and «تقدّم إدخال الدرجات»). */
    private function filteredSheets(int $schoolId, int $academicYearId, array $filters): Builder
    {
        return $this->sheetQuery($schoolId)
            ->where('g.academic_year_id', $academicYearId)
            ->tap(static fn ($q) => self::match($q, 'g.status', $filters['status'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'g.section_id', $filters['section_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'g.subject_id', $filters['subject_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'c.id', $filters['class_id'] ?? null))
            ->when(($filters['branch_id'] ?? null) !== null || ($filters['department_id'] ?? null) !== null, fn ($q) => $this->enrolledIn($q, 'e.section_id', 'g.section_id', $filters))
            // «المخطط» and «الفترة» (owner's request, 2026-12-05): the sheet's scheme and its entry period.
            ->tap(static fn ($q) => self::match($q, 'g.plan_id', $filters['plan_id'] ?? null))
            ->tap(static fn ($q) => self::match($q, 'g.item_id', $filters['period_id'] ?? null))
            // «اسم المدرس»: a teacher assigned to the sheet's subject there (a whole-class or whole-branch assignment covers it).
            ->when(self::list($filters['teacher_id'] ?? null) !== [], static fn ($q) => $q->whereExists(static fn ($w) => $w->select(DB::raw(1))
                ->from(self::t('teachers', 'teaching_assignments').' as ta')
                ->whereColumn('ta.subject_id', 'g.subject_id')->whereColumn('ta.school_id', 'g.school_id')->whereColumn('ta.academic_year_id', 'g.academic_year_id')
                ->where('ta.status', 1)->whereIn('ta.teacher_id', self::list($filters['teacher_id'] ?? null))
                ->where(static fn ($x) => $x->whereColumn('ta.section_id', 'g.section_id')
                    ->orWhere(static fn ($y) => $y->whereNull('ta.section_id')->where(static fn ($z) => $z->whereColumn('ta.class_id', 'c.id')->orWhereNull('ta.class_id'))))));
    }

    private function sheetQuery(int $schoolId): Builder
    {
        return DB::table(self::t('grading', 'gradebook_sheets').' as g')
            ->join(self::t('exams', 'assessment_plan_items').' as i', 'i.id', '=', 'g.item_id')
            ->join(self::t('exams', 'assessment_plans').' as p', 'p.id', '=', 'g.plan_id')
            ->join(self::t('curriculum', 'subjects').' as su', 'su.id', '=', 'g.subject_id')
            ->join(self::t('enrollment', 'sections').' as s', 's.id', '=', 'g.section_id')
            ->join(self::t('enrollment', 'classes').' as c', 'c.id', '=', 's.class_id')
            ->leftJoin('users as sb', 'sb.id', '=', 'g.submitted_by')
            ->leftJoin('users as ab', 'ab.id', '=', 'g.approved_by')
            ->where('g.school_id', $schoolId);
    }

    /**
     * @param  list<int>  $teacherIds  the chosen teachers: only they are named (none = every teacher of the subject there)
     */
    private static function sheetRow(object $r, array $teacherIds = []): array
    {
        return [
            'id' => (int) $r->id,
            'status' => (int) $r->status,
            'lock_version' => (int) $r->lock_version,
            'academic_year_id' => (int) $r->academic_year_id,
            'plan_id' => (int) $r->plan_id,
            'item_id' => (int) $r->item_id,
            'subject_id' => (int) $r->subject_id,
            'section_id' => (int) $r->section_id,
            'item_title' => (string) $r->item_title,
            'subject_name' => (string) $r->subject_name,
            'teacher_names' => self::teacherNames(isset($r->teacher_names) ? (string) $r->teacher_names : null, $teacherIds),
            'section_name' => (string) $r->section_name,
            'class_name' => (string) $r->class_name,
            'plan_name' => (string) $r->plan_name,
            'submitted_name' => $r->submitted_name,
            'submitted_by' => $r->submitted_by === null ? null : (int) $r->submitted_by,
            'approved_name' => $r->approved_name,
            'approved_by' => $r->approved_by === null ? null : (int) $r->approved_by,
            'submitted_at' => $r->submitted_at,
            'approved_at' => $r->approved_at,
            'updated_at' => (string) $r->updated_at,
            'last_note' => $r->last_note,
        ];
    }

    private const RESULT_COLUMNS = [
        'r.id', 'r.enrollment_id', 'r.subject_id', 'r.section_id', 'r.raw_score', 'r.adjustment_total', 'r.final_score', 'r.max_score',
        'r.pass_score', 'r.status', 'r.calculated_at', 'st.full_name', 'st.student_code', 'su.name as subject_name',
        's.name as section_name', 'c.name as class_name',
    ];

    private function resultQuery(int $schoolId): Builder
    {
        return DB::table(self::t('grading', 'subject_results').' as r')
            ->join(self::t('students', 'students').' as st', 'st.id', '=', 'r.student_id')
            ->join(self::t('curriculum', 'subjects').' as su', 'su.id', '=', 'r.subject_id')
            ->join(self::t('enrollment', 'sections').' as s', 's.id', '=', 'r.section_id')
            ->join(self::t('enrollment', 'classes').' as c', 'c.id', '=', 's.class_id')
            ->where('r.school_id', $schoolId)->where('r.is_current', true);
    }

    private static function resultRow(object $r): array
    {
        $num = static fn (mixed $v): ?string => $v === null ? null : bcadd((string) $v, '0', 2);

        return [
            'id' => (int) $r->id,
            'enrollment_id' => (int) $r->enrollment_id,
            'subject_id' => (int) $r->subject_id,
            'section_id' => (int) $r->section_id,
            'student_name' => (string) $r->full_name,
            'student_code' => $r->student_code,
            'subject_name' => (string) $r->subject_name,
            'section_name' => (string) $r->section_name,
            'class_name' => (string) $r->class_name,
            'raw_score' => $num($r->raw_score),
            'adjustment_total' => $num($r->adjustment_total),
            'final_score' => $num($r->final_score),
            'max_score' => $num($r->max_score),
            'pass_score' => $num($r->pass_score),
            'status' => (int) $r->status,
            'calculated_at' => (string) $r->calculated_at,
        ];
    }

    private static function t(string $schema, string $table): string
    {
        return SchemaHelper::qualified($schema, $table);
    }
}
