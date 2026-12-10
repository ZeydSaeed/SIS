<?php

namespace App\Infrastructure\Committee;

use App\Application\Committee\Contracts\CommitteeReadPort;
use App\Database\SchemaHelper;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The read models of «اللجنة الامتحانية». Every query is bounded by the school and the year (RLS applies too); the
 * sheets come with their entry figures, covering deadline, lateness and latest audit in a fixed number of queries.
 */
final class DbCommitteeReadAdapter implements CommitteeReadPort
{
    /** A sheet's flags (side panel «الحالة الخاصة»): late, needs correction, not audited, audited as it is. */
    public const FLAG_LATE = 1;

    public const FLAG_CORRECTION = 2;

    public const FLAG_UNAUDITED = 3;

    public const FLAG_AUDITED_OK = 4;

    private static function t(string $schema, string $table): string
    {
        return SchemaHelper::qualified($schema, $table);
    }

    /** @return list<int> */
    private static function list(mixed $v): array
    {
        return is_array($v) ? array_values(array_filter(array_map('intval', $v), static fn (int $x): bool => $x > 0)) : [];
    }

    /** The teachers assigned to a sheet's subject there (as the grading review list). */
    private const SHEET_TEACHERS = <<<'SQL'
        (SELECT string_agg(DISTINCT t.full_name, '، ')
            FROM teachers.teaching_assignments ta JOIN teachers.teachers t ON t.id = ta.teacher_id
            WHERE ta.subject_id = g.subject_id AND ta.school_id = g.school_id AND ta.academic_year_id = g.academic_year_id
                AND ta.status = 1
                AND (ta.section_id = g.section_id OR (ta.section_id IS NULL AND (ta.class_id = c.id OR ta.class_id IS NULL))))
        SQL;

    /** The earliest active deadline covering the sheet. */
    private const SHEET_DEADLINE = <<<'SQL'
        (SELECT MIN(d.closes_at) FROM grading.entry_deadlines d
            WHERE d.school_id = g.school_id AND d.academic_year_id = g.academic_year_id AND d.status = 1
                AND (d.item_id IS NULL OR d.item_id = g.item_id) AND (d.subject_id IS NULL OR d.subject_id = g.subject_id)
                AND (d.class_id IS NULL OR d.class_id = c.id) AND (d.section_id IS NULL OR d.section_id = g.section_id))
        SQL;

    /**
     * The sheets of a department-bound user (PD-018): a sheet whose section holds an active student of one of his
     * departments. null = every sheet; an empty list = none.
     *
     * @param  list<int>|null  $departmentIds
     */
    private static function inDepartments(Builder $q, ?array $departmentIds): Builder
    {
        return $departmentIds === null ? $q : $q->whereExists(static fn ($x) => $x->selectRaw('1')
            ->from(self::t('enrollment', 'enrollments').' as en')
            ->whereColumn('en.section_id', 'g.section_id')->whereColumn('en.academic_year_id', 'g.academic_year_id')
            ->where('en.status', 1)->whereIn('en.department_id', $departmentIds === [] ? [0] : $departmentIds));
    }

    /** @param  list<int>|null  $departmentIds */
    private function sheetBase(int $schoolId, int $academicYearId, ?array $departmentIds = null): Builder
    {
        return self::inDepartments(DB::table(self::t('grading', 'gradebook_sheets').' as g')
            ->join(self::t('exams', 'assessment_plan_items').' as i', 'i.id', '=', 'g.item_id')
            ->join(self::t('curriculum', 'subjects').' as su', 'su.id', '=', 'g.subject_id')
            ->join(self::t('enrollment', 'sections').' as s', 's.id', '=', 'g.section_id')
            ->join(self::t('enrollment', 'classes').' as c', 'c.id', '=', 's.class_id')
            ->where('g.school_id', $schoolId)
            ->where('g.academic_year_id', $academicYearId), $departmentIds);
    }

    public function overview(int $schoolId, int $academicYearId, ?array $departmentIds = null): array
    {
        $now = now();
        $sheets = $this->sheetBase($schoolId, $academicYearId, $departmentIds)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(*) FILTER (WHERE g.status = 1) AS draft')
            ->selectRaw('COUNT(*) FILTER (WHERE g.status IN (2, 3)) AS in_review')
            ->selectRaw('COUNT(*) FILTER (WHERE g.status IN (4, 5)) AS approved')
            ->selectRaw('COUNT(*) FILTER (WHERE g.status = 1 AND '.self::SHEET_DEADLINE.' < ?) AS late', [$now])
            ->first();
        $audits = self::inDepartments(DB::table(self::t('grading', 'sheet_audits').' as a')
            ->join(self::t('grading', 'gradebook_sheets').' as g', 'g.id', '=', 'a.sheet_id')
            ->where('a.school_id', $schoolId)->where('g.academic_year_id', $academicYearId), $departmentIds)
            ->selectRaw('COUNT(DISTINCT a.sheet_id) AS audited')
            ->selectRaw('COUNT(DISTINCT a.sheet_id) FILTER (WHERE a.verdict = 2) AS correction')
            ->first();
        $deadlines = DB::table(self::t('grading', 'entry_deadlines'))
            ->where('school_id', $schoolId)->where('academic_year_id', $academicYearId)->where('status', 1)
            ->selectRaw('COUNT(*) AS active')
            ->selectRaw('COUNT(*) FILTER (WHERE (opens_at IS NULL OR opens_at <= ?) AND closes_at >= ?) AS open_now', [$now, $now])
            ->selectRaw('COUNT(*) FILTER (WHERE closes_at < ?) AS closed', [$now])
            ->first();
        $committees = DB::table(self::t('grading', 'committees').' as k')
            ->where('k.school_id', $schoolId)->where('k.academic_year_id', $academicYearId)
            ->selectRaw('COUNT(*) FILTER (WHERE k.status = 1) AS active')
            ->selectRaw('(SELECT COUNT(*) FROM grading.committee_members m JOIN grading.committees k2 ON k2.id = m.committee_id WHERE k2.school_id = ? AND k2.academic_year_id = ? AND k2.status = 1 AND m.effective_to IS NULL) AS members', [$schoolId, $academicYearId])
            ->first();
        $extensions = DB::table(self::t('grading', 'deadline_extensions').' as e')
            ->join(self::t('grading', 'entry_deadlines').' as d', 'd.id', '=', 'e.deadline_id')
            ->where('e.school_id', $schoolId)->where('d.academic_year_id', $academicYearId)->where('e.status', 1)->where('e.until', '>=', $now)
            ->count();
        $notices = DB::table(self::t('grading', 'committee_notices').' as n')
            ->where('n.school_id', $schoolId)->where('n.academic_year_id', $academicYearId)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('(SELECT COUNT(*) FROM grading.committee_notice_recipients r JOIN grading.committee_notices n2 ON n2.id = r.notice_id WHERE n2.school_id = ? AND n2.academic_year_id = ? AND r.read_at IS NULL) AS unread', [$schoolId, $academicYearId])
            ->first();

        return [
            'sheets' => (int) ($sheets->total ?? 0),
            'draft' => (int) ($sheets->draft ?? 0),
            'in_review' => (int) ($sheets->in_review ?? 0),
            'approved' => (int) ($sheets->approved ?? 0),
            'late' => (int) ($sheets->late ?? 0),
            'audited' => (int) ($audits->audited ?? 0),
            'correction' => (int) ($audits->correction ?? 0),
            'deadlines' => (int) ($deadlines->active ?? 0),
            'deadlines_open' => (int) ($deadlines->open_now ?? 0),
            'deadlines_closed' => (int) ($deadlines->closed ?? 0),
            'committees' => (int) ($committees->active ?? 0),
            'members' => (int) ($committees->members ?? 0),
            'extensions' => $extensions,
            'notices' => (int) ($notices->total ?? 0),
            'unread' => (int) ($notices->unread ?? 0),
        ];
    }

    public function committees(int $schoolId, int $academicYearId): array
    {
        return DB::table(self::t('grading', 'committees').' as k')
            ->leftJoin('users as u', 'u.id', '=', 'k.created_by')
            ->where('k.school_id', $schoolId)->where('k.academic_year_id', $academicYearId)
            ->orderBy('k.status')->orderByDesc('k.formed_on')->orderBy('k.id')
            ->select(['k.id', 'k.name', 'k.kind', 'k.decree_no', 'k.formed_on', 'k.status', 'k.notes', 'u.name as created_by'])
            ->selectRaw('(SELECT COUNT(*) FROM grading.committee_members m WHERE m.committee_id = k.id AND m.effective_to IS NULL) AS members')
            ->selectRaw("(SELECT string_agg(t.full_name, '، ') FROM grading.committee_members m JOIN teachers.teachers t ON t.id = m.teacher_id WHERE m.committee_id = k.id AND m.effective_to IS NULL AND m.role = 1) AS chair")
            ->get()
            ->map(static fn (object $k): array => [
                'id' => (int) $k->id, 'name' => (string) $k->name, 'kind' => (int) $k->kind, 'decree_no' => $k->decree_no,
                'formed_on' => (string) $k->formed_on, 'status' => (int) $k->status, 'notes' => $k->notes, 'created_by' => $k->created_by,
                'members' => (int) $k->members, 'chair' => $k->chair,
            ])
            ->pipe(static fn ($c): array => array_values($c->all()));
    }

    public function members(int $schoolId, int $academicYearId, ?int $committeeId): array
    {
        return DB::table(self::t('grading', 'committee_members').' as m')
            ->join(self::t('grading', 'committees').' as k', 'k.id', '=', 'm.committee_id')
            ->leftJoin(self::t('teachers', 'teachers').' as t', 't.id', '=', 'm.teacher_id')
            ->leftJoin('users as u', 'u.id', '=', 'm.user_id')
            ->where('k.school_id', $schoolId)->where('k.academic_year_id', $academicYearId)
            ->when($committeeId !== null, static fn ($q) => $q->where('m.committee_id', $committeeId))
            ->orderByRaw('m.effective_to IS NOT NULL')->orderBy('m.role')->orderBy('t.full_name')
            ->get(['m.id', 'm.committee_id', 'k.name as committee', 'm.teacher_id', 't.full_name', 't.employee_code', 'u.username', 'm.role', 'm.effective_from', 'm.effective_to'])
            ->map(static fn (object $m): array => [
                'id' => (int) $m->id, 'committee_id' => (int) $m->committee_id, 'committee' => (string) $m->committee,
                'teacher_id' => $m->teacher_id === null ? null : (int) $m->teacher_id, 'name' => (string) ($m->full_name ?? $m->username ?? ''),
                'code' => $m->employee_code, 'role' => (int) $m->role, 'from' => (string) $m->effective_from,
                'to' => $m->effective_to === null ? null : (string) $m->effective_to,
            ])
            ->pipe(static fn ($c): array => array_values($c->all()));
    }

    public function deadlines(int $schoolId, int $academicYearId): array
    {
        $now = now();

        return DB::table(self::t('grading', 'entry_deadlines').' as d')
            ->leftJoin(self::t('grading', 'committees').' as k', 'k.id', '=', 'd.committee_id')
            ->leftJoin(self::t('exams', 'assessment_plan_items').' as i', 'i.id', '=', 'd.item_id')
            ->leftJoin(self::t('curriculum', 'subjects').' as su', 'su.id', '=', 'd.subject_id')
            ->leftJoin(self::t('enrollment', 'classes').' as c', 'c.id', '=', 'd.class_id')
            ->leftJoin(self::t('enrollment', 'sections').' as s', 's.id', '=', 'd.section_id')
            ->where('d.school_id', $schoolId)->where('d.academic_year_id', $academicYearId)
            ->orderBy('d.status')->orderBy('d.closes_at')
            ->select(['d.id', 'd.title', 'd.committee_id', 'k.name as committee', 'd.item_id', 'i.title as item', 'd.subject_id', 'su.name as subject',
                'd.class_id', 'c.name as class_name', 'd.section_id', 's.name as section', 'd.opens_at', 'd.closes_at', 'd.submit_by', 'd.status', 'd.note'])
            ->selectRaw('(SELECT COUNT(*) FROM grading.deadline_extensions e WHERE e.deadline_id = d.id AND e.status = 1) AS extensions')
            ->get()
            ->map(static function (object $d) use ($now): array {
                $state = (int) $d->status === 2 ? 4 : ($d->opens_at !== null && $now->lt($d->opens_at) ? 1 : ($now->gt($d->closes_at) ? 3 : 2));

                return [
                    'id' => (int) $d->id, 'title' => (string) $d->title, 'committee_id' => $d->committee_id === null ? null : (int) $d->committee_id,
                    'committee' => $d->committee, 'item_id' => $d->item_id === null ? null : (int) $d->item_id, 'item' => $d->item,
                    'subject_id' => $d->subject_id === null ? null : (int) $d->subject_id, 'subject' => $d->subject,
                    'class_id' => $d->class_id === null ? null : (int) $d->class_id, 'class_name' => $d->class_name,
                    'section_id' => $d->section_id === null ? null : (int) $d->section_id, 'section' => $d->section,
                    'opens_at' => $d->opens_at === null ? null : substr((string) $d->opens_at, 0, 16),
                    'closes_at' => substr((string) $d->closes_at, 0, 16),
                    'submit_by' => $d->submit_by === null ? null : substr((string) $d->submit_by, 0, 16),
                    // 1 لم يُفتح بعد، 2 مفتوح، 3 انتهى، 4 ملغى
                    'state' => $state, 'note' => $d->note, 'extensions' => (int) $d->extensions,
                ];
            })
            ->pipe(static fn ($c): array => array_values($c->all()));
    }

    public function extensions(int $schoolId, int $academicYearId): array
    {
        return DB::table(self::t('grading', 'deadline_extensions').' as e')
            ->join(self::t('grading', 'entry_deadlines').' as d', 'd.id', '=', 'e.deadline_id')
            ->join(self::t('teachers', 'teachers').' as t', 't.id', '=', 'e.teacher_id')
            ->leftJoin('users as u', 'u.id', '=', 'e.granted_by')
            ->where('e.school_id', $schoolId)->where('d.academic_year_id', $academicYearId)
            ->orderBy('e.status')->orderByDesc('e.until')
            ->get(['e.id', 'e.deadline_id', 'd.title as deadline', 'd.closes_at', 'e.teacher_id', 't.full_name', 'e.until', 'e.reason', 'e.status', 'u.name as granted_by', 'e.created_at'])
            ->map(static fn (object $e): array => [
                'id' => (int) $e->id, 'deadline_id' => (int) $e->deadline_id, 'deadline' => (string) $e->deadline,
                'closes_at' => substr((string) $e->closes_at, 0, 16), 'teacher_id' => (int) $e->teacher_id, 'teacher' => (string) $e->full_name,
                'until' => substr((string) $e->until, 0, 16), 'reason' => (string) $e->reason, 'status' => (int) $e->status,
                'granted_by' => $e->granted_by, 'granted_at' => substr((string) $e->created_at, 0, 16),
            ])
            ->pipe(static fn ($c): array => array_values($c->all()));
    }

    public function sheets(int $schoolId, int $academicYearId, array $filters, int $page, int $perPage): array
    {
        $now = now();
        $departments = array_key_exists('department_id', $filters) && is_array($filters['department_id']) ? $filters['department_id'] : null;
        $q = $this->sheetBase($schoolId, $academicYearId, $departments)
            ->when(self::list($filters['status'] ?? null) !== [], static fn ($w) => $w->whereIn('g.status', self::list($filters['status'] ?? null)))
            ->when(self::list($filters['subject_id'] ?? null) !== [], static fn ($w) => $w->whereIn('g.subject_id', self::list($filters['subject_id'] ?? null)))
            ->when(self::list($filters['class_id'] ?? null) !== [], static fn ($w) => $w->whereIn('c.id', self::list($filters['class_id'] ?? null)))
            ->when(self::list($filters['teacher_id'] ?? null) !== [], static fn ($w) => $w->whereExists(static fn ($x) => $x->selectRaw('1')
                ->from(self::t('teachers', 'teaching_assignments').' as ta')
                ->whereColumn('ta.subject_id', 'g.subject_id')->whereColumn('ta.school_id', 'g.school_id')->whereColumn('ta.academic_year_id', 'g.academic_year_id')
                ->where('ta.status', 1)->whereIn('ta.teacher_id', self::list($filters['teacher_id'] ?? null))
                ->where(static fn ($y) => $y->whereColumn('ta.section_id', 'g.section_id')->orWhere(static fn ($z) => $z->whereNull('ta.section_id')->where(static fn ($v) => $v->whereColumn('ta.class_id', 'c.id')->orWhereNull('ta.class_id'))))));
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%'.mb_strtolower($search).'%';
            $q->where(static fn ($w) => $w->whereRaw('LOWER(su.name) LIKE ?', [$like])->orWhereRaw('LOWER(s.name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(c.name) LIKE ?', [$like])->orWhereRaw('LOWER('.self::SHEET_TEACHERS.') LIKE ?', [$like]));
        }
        $latest = '(SELECT a.verdict FROM grading.sheet_audits a WHERE a.sheet_id = g.id ORDER BY a.created_at DESC, a.id DESC LIMIT 1)';
        foreach (self::list($filters['flag'] ?? null) as $flag) {
            match ($flag) {
                self::FLAG_LATE => $q->where('g.status', 1)->whereRaw(self::SHEET_DEADLINE.' < ?', [$now]),
                self::FLAG_CORRECTION => $q->whereRaw($latest.' = 2'),
                self::FLAG_UNAUDITED => $q->whereRaw($latest.' IS NULL'),
                self::FLAG_AUDITED_OK => $q->whereRaw($latest.' = 1'),
                default => null,
            };
        }
        $total = (clone $q)->count('g.id');
        $rows = $q->orderByRaw('g.status, '.self::SHEET_DEADLINE.' NULLS LAST, su.name, c.name, s.name')
            ->offset(($page - 1) * $perPage)->limit($perPage)
            ->select(['g.id', 'g.status', 'g.lock_version', 'g.item_id', 'g.subject_id', 'g.section_id', 'c.id as class_id', 'g.updated_at', 'g.submitted_at', 'g.approved_at', 'g.last_note',
                'i.title as item', 'su.name as subject', 's.name as section', 'c.name as class_name'])
            ->selectRaw(self::SHEET_TEACHERS.' AS teachers')
            ->selectRaw(self::SHEET_DEADLINE.' AS closes_at')
            ->get();

        $ids = array_values($rows->pluck('id')->map(static fn ($id): int => (int) $id)->all());
        $figures = $this->entryFigures($ids);
        $audits = $ids === [] ? collect() : DB::table(self::t('grading', 'sheet_audits').' as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.audited_by')
            ->whereIn('a.sheet_id', $ids)
            ->orderBy('a.sheet_id')->orderByDesc('a.created_at')->orderByDesc('a.id')
            ->get(['a.sheet_id', 'a.verdict', 'a.note', 'a.created_at', 'u.name as auditor'])
            ->unique('sheet_id')
            ->keyBy('sheet_id');

        return [
            'total' => $total,
            'rows' => $rows->map(static function (object $g) use ($figures, $audits, $now): array {
                $f = $figures[(int) $g->id] ?? ['students' => 0, 'leaves' => 0, 'entered' => 0];
                $expected = $f['students'] * $f['leaves'];
                $audit = $audits->get($g->id);

                return [
                    'id' => (int) $g->id, 'status' => (int) $g->status, 'lock_version' => (int) $g->lock_version,
                    'item_id' => (int) $g->item_id, 'subject_id' => (int) $g->subject_id, 'section_id' => (int) $g->section_id, 'class_id' => (int) $g->class_id,
                    'item' => (string) $g->item, 'subject' => (string) $g->subject, 'section' => (string) $g->section, 'class_name' => (string) $g->class_name,
                    'teachers' => $g->teachers, 'students' => $f['students'], 'entered' => $f['entered'], 'expected' => $expected,
                    'percent' => $expected > 0 ? (int) round(100 * min($f['entered'], $expected) / $expected) : 0,
                    'closes_at' => $g->closes_at === null ? null : substr((string) $g->closes_at, 0, 16),
                    'late' => (int) $g->status === 1 && $g->closes_at !== null && $now->gt($g->closes_at),
                    'updated_at' => substr((string) $g->updated_at, 0, 16),
                    'submitted_at' => $g->submitted_at === null ? null : substr((string) $g->submitted_at, 0, 16),
                    'approved_at' => $g->approved_at === null ? null : substr((string) $g->approved_at, 0, 16),
                    'last_note' => $g->last_note,
                    'audit' => $audit === null ? null : ['verdict' => (int) $audit->verdict, 'note' => $audit->note, 'at' => substr((string) $audit->created_at, 0, 16), 'auditor' => $audit->auditor],
                ];
            })->pipe(static fn ($c): array => array_values($c->all())),
        ];
    }

    /**
     * Each sheet's active students, entry items (the period's leaves that are typed, not calculated) and current marks.
     *
     * @param  list<int>  $sheetIds
     * @return array<int, array{students: int, leaves: int, entered: int}>
     */
    private function entryFigures(array $sheetIds): array
    {
        if ($sheetIds === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($sheetIds), '?'));
        $rows = DB::select(<<<SQL
            WITH RECURSIVE tree AS (
                SELECT g.id AS sheet_id, i.id AS item_id FROM grading.gradebook_sheets g JOIN exams.assessment_plan_items i ON i.id = g.item_id WHERE g.id IN ({$in})
                UNION ALL
                SELECT t.sheet_id, c.id FROM tree t JOIN exams.assessment_plan_items c ON c.parent_id = t.item_id
            ), leaves AS (
                SELECT t.sheet_id, t.item_id FROM tree t JOIN exams.assessment_plan_items i ON i.id = t.item_id
                WHERE i.function_code IS NULL AND NOT EXISTS (SELECT 1 FROM exams.assessment_plan_items c WHERE c.parent_id = t.item_id)
            )
            SELECT g.id AS sheet_id,
                (SELECT COUNT(*) FROM enrollment.enrollments e WHERE e.section_id = g.section_id AND e.school_id = g.school_id AND e.academic_year_id = g.academic_year_id AND e.status = 1 AND e.effective_to IS NULL) AS students,
                (SELECT COUNT(*) FROM leaves l WHERE l.sheet_id = g.id) AS leaves,
                (SELECT COUNT(*) FROM exams.student_grades sg
                    JOIN enrollment.enrollments e ON e.id = sg.enrollment_id AND e.section_id = g.section_id AND e.status = 1 AND e.effective_to IS NULL
                    WHERE sg.school_id = g.school_id AND sg.academic_year_id = g.academic_year_id AND sg.subject_id = g.subject_id AND sg.is_current
                        AND sg.assessment_item_id IN (SELECT l.item_id FROM leaves l WHERE l.sheet_id = g.id)) AS entered
            FROM grading.gradebook_sheets g WHERE g.id IN ({$in})
            SQL, [...$sheetIds, ...$sheetIds]);
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->sheet_id] = ['students' => (int) $r->students, 'leaves' => (int) $r->leaves, 'entered' => (int) $r->entered];
        }

        return $out;
    }

    public function teacherReport(int $schoolId, int $academicYearId, ?array $departmentIds = null): array
    {
        $now = now();
        // A department-bound user (PD-018): only the sheets whose section holds an active student of his departments.
        $scope = '';
        $scopeBindings = [];
        if ($departmentIds !== null) {
            $list = $departmentIds === [] ? [0] : $departmentIds;
            $scope = ' AND EXISTS (SELECT 1 FROM enrollment.enrollments en WHERE en.section_id = g.section_id AND en.academic_year_id = g.academic_year_id AND en.status = 1 AND en.department_id IN ('.implode(',', array_fill(0, count($list), '?')).'))';
            $scopeBindings = $list;
        }
        $sql = <<<'SQL'
            SELECT t.id, t.full_name, t.employee_code,
                COUNT(DISTINCT g.id) AS sheets,
                COUNT(DISTINCT g.id) FILTER (WHERE g.status IN (4, 5)) AS approved,
                COUNT(DISTINCT g.id) FILTER (WHERE g.status IN (2, 3)) AS in_review,
                COUNT(DISTINCT g.id) FILTER (WHERE g.status = 1) AS draft,
                COUNT(DISTINCT g.id) FILTER (WHERE g.status = 1 AND (SELECT MIN(d.closes_at) FROM grading.entry_deadlines d
                    WHERE d.school_id = g.school_id AND d.academic_year_id = g.academic_year_id AND d.status = 1
                        AND (d.item_id IS NULL OR d.item_id = g.item_id) AND (d.subject_id IS NULL OR d.subject_id = g.subject_id)
                        AND (d.class_id IS NULL OR d.class_id = s.class_id) AND (d.section_id IS NULL OR d.section_id = g.section_id)) < ?) AS late,
                COUNT(DISTINCT a.sheet_id) FILTER (WHERE a.verdict = 2) AS corrections,
                (SELECT COUNT(*) FROM grading.deadline_extensions e JOIN grading.entry_deadlines d2 ON d2.id = e.deadline_id
                    WHERE e.teacher_id = t.id AND e.status = 1 AND d2.academic_year_id = ?) AS extensions
            FROM teachers.teaching_assignments ta
            JOIN teachers.teachers t ON t.id = ta.teacher_id
            JOIN grading.gradebook_sheets g ON g.subject_id = ta.subject_id AND g.school_id = ta.school_id AND g.academic_year_id = ta.academic_year_id
            JOIN enrollment.sections s ON s.id = g.section_id
            LEFT JOIN grading.sheet_audits a ON a.sheet_id = g.id
            WHERE ta.school_id = ? AND ta.academic_year_id = ? AND ta.status = 1
                AND (ta.section_id = g.section_id OR (ta.section_id IS NULL AND (ta.class_id = s.class_id OR ta.class_id IS NULL)))
                {SCOPE}
            GROUP BY t.id, t.full_name, t.employee_code
            ORDER BY t.full_name
            SQL;
        $rows = DB::select(str_replace('{SCOPE}', $scope, $sql), [$now, $academicYearId, $schoolId, $academicYearId, ...$scopeBindings]);

        return array_values(array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'name' => (string) $r['full_name'], 'code' => $r['employee_code'],
            'sheets' => (int) $r['sheets'], 'approved' => (int) $r['approved'], 'in_review' => (int) $r['in_review'], 'draft' => (int) $r['draft'],
            'late' => (int) $r['late'], 'corrections' => (int) $r['corrections'], 'extensions' => (int) $r['extensions'],
            'percent' => (int) $r['sheets'] > 0 ? (int) round(100 * (int) $r['approved'] / (int) $r['sheets']) : 0,
        ], array_map(static fn (object $r): array => (array) $r, $rows)));
    }

    public function notices(int $schoolId, int $academicYearId): array
    {
        return DB::table(self::t('grading', 'committee_notices').' as n')
            ->leftJoin(self::t('grading', 'committees').' as k', 'k.id', '=', 'n.committee_id')
            ->leftJoin('users as u', 'u.id', '=', 'n.sent_by')
            ->where('n.school_id', $schoolId)->where('n.academic_year_id', $academicYearId)
            ->orderByDesc('n.created_at')->orderByDesc('n.id')
            ->select(['n.id', 'n.kind', 'n.title', 'n.body', 'n.created_at', 'k.name as committee', 'u.name as sent_by'])
            ->selectRaw('(SELECT COUNT(*) FROM grading.committee_notice_recipients r WHERE r.notice_id = n.id) AS recipients')
            ->selectRaw('(SELECT COUNT(*) FROM grading.committee_notice_recipients r WHERE r.notice_id = n.id AND r.read_at IS NOT NULL) AS read')
            ->limit(500)
            ->get()
            ->map(static fn (object $n): array => [
                'id' => (int) $n->id, 'kind' => (int) $n->kind, 'title' => (string) $n->title, 'body' => (string) $n->body,
                'at' => substr((string) $n->created_at, 0, 16), 'committee' => $n->committee, 'sent_by' => $n->sent_by,
                'recipients' => (int) $n->recipients, 'read' => (int) $n->read,
            ])
            ->pipe(static fn ($c): array => array_values($c->all()));
    }

    public function heading(int $schoolId, int $academicYearId): array
    {
        $school = DB::table(self::t('organization', 'schools'))->where('id', $schoolId)->value('name');
        $year = DB::table(self::t('academic', 'academic_years'))->where('id', $academicYearId)->value('name');

        return ['school' => $school === null ? null : (string) $school, 'year' => $year === null ? null : (string) $year];
    }

    public function teacherOfUser(int $userId): ?int
    {
        $id = DB::table(self::t('teachers', 'teachers'))->where('user_id', $userId)->value('id');

        return $id === null ? null : (int) $id;
    }

    public function inbox(int $schoolId, int $academicYearId, int $teacherId): array
    {
        $notices = DB::table(self::t('grading', 'committee_notice_recipients').' as r')
            ->join(self::t('grading', 'committee_notices').' as n', 'n.id', '=', 'r.notice_id')
            ->leftJoin(self::t('grading', 'committees').' as k', 'k.id', '=', 'n.committee_id')
            ->where('r.school_id', $schoolId)->where('r.teacher_id', $teacherId)->where('n.academic_year_id', $academicYearId)
            ->orderByDesc('n.created_at')
            ->limit(300)
            ->get(['n.id', 'n.kind', 'n.title', 'n.body', 'n.created_at', 'k.name as committee', 'r.read_at'])
            ->map(static fn (object $n): array => [
                'id' => (int) $n->id, 'kind' => (int) $n->kind, 'title' => (string) $n->title, 'body' => (string) $n->body,
                'at' => substr((string) $n->created_at, 0, 16), 'committee' => $n->committee, 'read' => $n->read_at !== null,
            ])
            ->pipe(static fn ($c): array => array_values($c->all()));
        $deadlines = array_values(array_filter($this->deadlines($schoolId, $academicYearId), static fn (array $d): bool => $d['state'] !== 4));

        return ['notices' => $notices, 'deadlines' => $deadlines];
    }
}
