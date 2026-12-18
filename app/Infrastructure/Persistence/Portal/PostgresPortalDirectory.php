<?php

namespace App\Infrastructure\Persistence\Portal;

use App\Application\Portal\Contracts\PortalDirectoryPort;
use App\Domain\Portal\ValueObjects\PortalKind;
use App\Domain\Portal\ValueObjects\PortalScope;
use Illuminate\Support\Facades\DB;

/**
 * «البوابات الأكاديمية» reads (PD-038). Constant SQL, parameters only; the school context (RLS) is set by the portal
 * middleware from the link's school before any of these run. A code opens a portal only when it is in the registry
 * (`security.id_codes`) as the active, unexpired code of an active holder of that portal's kind.
 */
final class PostgresPortalDirectory implements PortalDirectoryPort
{
    /** A section's letter is shown only when its class has more than one active section (PD-029). */
    /*
     * PD-040 — restricted links and the links page's list. A student's place is the year's active enrollment; a teacher's
     * is any active teaching assignment of the year (a class-wide or department-wide one covers what is under it).
     * Every parameter is bound once, in the row `f` (a named placeholder cannot repeat); NULL / '' = not filtered.
     */
    private const PARAMS = '
        CROSS JOIN (SELECT CAST(:school AS bigint) AS school, CAST(:year AS bigint) AS year, CAST(:b AS bigint) AS b,
                           CAST(:d AS bigint) AS d, CAST(:c AS bigint) AS c, CAST(:s AS bigint) AS s,
                           CAST(:code AS text) AS code, CAST(:signed AS text) AS signed, CAST(:device AS text) AS device,
                           CAST(:ready AS text) AS ready, CAST(:holder AS bigint) AS holder,
                           CAST(:htype AS smallint) AS htype) f';

    /* A teaching assignment `a` placed in the filtered group (class-wide / department-wide ones cover what is under them). */
    private const ASSIGNMENT_IN_GROUP = '
        a.school_id = f.school AND a.academic_year_id = f.year AND a.status = 1 AND a.effective_to IS NULL
        AND (f.b IS NULL OR a.branch_id = f.b)
        AND (f.d IS NULL OR a.department_id IS NULL OR a.department_id = f.d)
        AND (f.c IS NULL OR a.class_id IS NULL OR a.class_id = f.c)
        AND (f.s IS NULL OR a.section_id = f.s
             OR (a.section_id IS NULL AND (a.class_id IS NULL OR a.class_id = (SELECT class_id FROM enrollment.sections WHERE id = f.s))))';

    private const STUDENT_IN_SCOPE = '
        SELECT 1 FROM enrollment.enrollments e'.self::PARAMS.'
        WHERE e.student_id = f.holder AND e.school_id = f.school AND e.academic_year_id = f.year AND e.status = 1 AND e.effective_to IS NULL
          AND (f.b IS NULL OR e.branch_id = f.b) AND (f.d IS NULL OR e.department_id = f.d)
          AND (f.c IS NULL OR e.class_id = f.c) AND (f.s IS NULL OR e.section_id = f.s)
        LIMIT 1';

    private const TEACHER_IN_SCOPE = '
        SELECT 1 FROM teachers.teaching_assignments a'.self::PARAMS.'
        WHERE a.teacher_id = f.holder AND '.self::ASSIGNMENT_IN_GROUP.'
        LIMIT 1';

    /* The active code `ac`, the code state, the open devices — shared by both lists (f.htype = the holder type). */
    private const CODE_COLUMNS = "
            CASE WHEN ac.id IS NOT NULL THEN 'active' WHEN EXISTS (
                SELECT 1 FROM security.id_codes x WHERE x.holder_type = f.htype AND x.holder_id = h.id AND x.school_id = f.school) THEN 'ended' ELSE 'none' END AS code_state,
            ac.code, ac.portal_first_at, ac.portal_last_at,
            (SELECT COUNT(*) FROM security.portal_devices pd WHERE pd.school_id = f.school AND pd.holder_type = f.htype AND pd.holder_id = h.id
               AND pd.revoked_at IS NULL AND pd.expires_at > NOW()) AS devices";

    private const ACTIVE_CODE = '
        LEFT JOIN LATERAL (SELECT c.id, c.code, c.portal_first_at, c.portal_last_at FROM security.id_codes c
            WHERE c.holder_type = f.htype AND c.holder_id = h.id AND c.status = 1 LIMIT 1) ac ON true';

    private const ACTIVE_CODE_WITHOUT_VISITS = '
        LEFT JOIN LATERAL (SELECT c.id, c.code, NULL::timestamptz AS portal_first_at, NULL::timestamptz AS portal_last_at FROM security.id_codes c
            WHERE c.holder_type = f.htype AND c.holder_id = h.id AND c.status = 1 LIMIT 1) ac ON true';

    private ?bool $visits = null;

    /** Whether the code's visit columns exist on this server (migration 2026_12_18_210000) — read once per instance. */
    private function visitsAvailable(): bool
    {
        return $this->visits ??= DB::selectOne("SELECT 1 AS ok FROM information_schema.columns
            WHERE table_schema = 'security' AND table_name = 'id_codes' AND column_name = 'portal_last_at'") !== null;
    }

    private const CODE_FILTERS = "
          AND (f.code = '' OR (f.code = 'active' AND ac.id IS NOT NULL)
               OR (f.code <> 'active' AND ac.id IS NULL AND (f.code = 'ended') = EXISTS (
                   SELECT 1 FROM security.id_codes x WHERE x.holder_type = f.htype AND x.holder_id = h.id AND x.school_id = f.school)))
          AND (f.signed = '' OR (f.signed = 'yes') = (ac.portal_last_at IS NOT NULL))
          AND (f.device = '' OR (f.device = 'yes') = EXISTS (
               SELECT 1 FROM security.portal_devices pd WHERE pd.school_id = f.school AND pd.holder_type = f.htype AND pd.holder_id = h.id
                 AND pd.revoked_at IS NULL AND pd.expires_at > NOW()))";

    private const STUDENT_PEOPLE_HEAD = '
        SELECT h.id, h.full_name AS name, '.self::CODE_COLUMNS.",
               NULLIF(btrim(COALESCE(cl.name, '') || ' ' || COALESCE(se.name, '')), '') AS place,
               COUNT(*) OVER () AS total
        FROM students.students h".self::PARAMS.'
        LEFT JOIN LATERAL (SELECT e.branch_id, e.department_id, e.class_id, e.section_id FROM enrollment.enrollments e
            WHERE e.student_id = h.id AND e.academic_year_id = f.year AND e.status = 1 AND e.effective_to IS NULL
            ORDER BY e.effective_from DESC, e.id DESC LIMIT 1) pe ON true
        LEFT JOIN enrollment.classes cl ON cl.id = pe.class_id
        LEFT JOIN enrollment.sections se ON se.id = pe.section_id';

    private const STUDENT_PEOPLE_TAIL = '
        WHERE h.school_id = f.school AND h.status = 1
          AND (f.b IS NULL OR pe.branch_id = f.b) AND (f.d IS NULL OR pe.department_id = f.d)
          AND (f.c IS NULL OR pe.class_id = f.c) AND (f.s IS NULL OR pe.section_id = f.s)'.self::CODE_FILTERS.'
        ORDER BY h.full_name, h.id
        LIMIT :limit OFFSET :offset';

    private const STUDENT_PEOPLE = self::STUDENT_PEOPLE_HEAD.self::ACTIVE_CODE.self::STUDENT_PEOPLE_TAIL;

    private const STUDENT_PEOPLE_NO_VISITS = self::STUDENT_PEOPLE_HEAD.self::ACTIVE_CODE_WITHOUT_VISITS.self::STUDENT_PEOPLE_TAIL;

    private const TEACHER_PEOPLE_HEAD = '
        SELECT h.id, h.full_name AS name, '.self::CODE_COLUMNS.",
               (SELECT string_agg(DISTINCT su.name, '، ') FROM teachers.teaching_assignments a JOIN curriculum.subjects su ON su.id = a.subject_id
                 WHERE a.teacher_id = h.id AND a.school_id = f.school AND a.academic_year_id = f.year AND a.status = 1 AND a.effective_to IS NULL) AS place,
               (u.id IS NOT NULL) AS ready,
               COUNT(*) OVER () AS total
        FROM teachers.teachers h".self::PARAMS.'
        LEFT JOIN users u ON u.id = h.user_id AND u.status = 1';

    private const TEACHER_PEOPLE_TAIL = '
        WHERE h.status = 1 AND EXISTS (SELECT 1 FROM teachers.teacher_schools ts WHERE ts.teacher_id = h.id AND ts.school_id = f.school)
          AND ((f.b IS NULL AND f.d IS NULL AND f.c IS NULL AND f.s IS NULL)
               OR EXISTS (SELECT 1 FROM teachers.teaching_assignments a WHERE a.teacher_id = h.id AND '.self::ASSIGNMENT_IN_GROUP."))
          AND (f.ready = '' OR (f.ready = 'yes') = (u.id IS NOT NULL))".self::CODE_FILTERS.'
        ORDER BY h.full_name, h.id
        LIMIT :limit OFFSET :offset';

    private const TEACHER_PEOPLE = self::TEACHER_PEOPLE_HEAD.self::ACTIVE_CODE.self::TEACHER_PEOPLE_TAIL;

    private const TEACHER_PEOPLE_NO_VISITS = self::TEACHER_PEOPLE_HEAD.self::ACTIVE_CODE_WITHOUT_VISITS.self::TEACHER_PEOPLE_TAIL;

    private const SECTION_COUNTS = '(SELECT class_id, COUNT(*) AS n FROM enrollment.sections WHERE status = 1 GROUP BY class_id)';

    public function schoolByCode(string $schoolCode): ?array
    {
        $row = DB::selectOne(
            'SELECT id, code, name FROM organization.schools WHERE UPPER(code) = UPPER(?) AND status = 1 LIMIT 1',
            [$schoolCode],
        );

        return $row === null ? null : ['id' => (int) $row->id, 'code' => (string) $row->code, 'name' => (string) $row->name];
    }

    public function school(int $schoolId): ?array
    {
        $row = DB::selectOne('SELECT id, code, name FROM organization.schools WHERE id = ?', [$schoolId]);

        return $row === null ? null : ['id' => (int) $row->id, 'code' => (string) $row->code, 'name' => (string) $row->name];
    }

    public function activeHolder(int $schoolId, PortalKind $kind, string $code): ?array
    {
        $holder = $kind === PortalKind::Student
            ? 'JOIN students.students h ON h.id = c.holder_id AND h.school_id = c.school_id AND h.status = 1'
            : 'JOIN teachers.teachers h ON h.id = c.holder_id AND h.status = 1';
        $row = DB::selectOne(
            'SELECT c.id AS code_id, c.holder_id FROM security.id_codes c '.$holder.'
             WHERE c.school_id = ? AND c.holder_type = ? AND c.code = ? AND c.status = 1
               AND (c.valid_until IS NULL OR c.valid_until >= CURRENT_DATE)
             LIMIT 1',
            [$schoolId, $kind->holderType(), $code],
        );

        return $row === null ? null : ['code_id' => (int) $row->code_id, 'holder_id' => (int) $row->holder_id];
    }

    public function isActiveCode(int $schoolId, PortalKind $kind, int $codeId, int $holderId): bool
    {
        return DB::selectOne(
            'SELECT 1 AS ok FROM security.id_codes
             WHERE id = ? AND school_id = ? AND holder_type = ? AND holder_id = ? AND status = 1
               AND (valid_until IS NULL OR valid_until >= CURRENT_DATE)',
            [$codeId, $schoolId, $kind->holderType(), $holderId],
        ) !== null;
    }

    public function profile(int $schoolId, PortalKind $kind, int $holderId): ?array
    {
        $school = DB::selectOne('SELECT name FROM organization.schools WHERE id = ?', [$schoolId]);
        $year = DB::selectOne('SELECT id, name FROM academic.academic_years WHERE is_current = true ORDER BY id DESC LIMIT 1');
        $yearId = $year === null ? 0 : (int) $year->id;

        $row = $kind === PortalKind::Student ? $this->student($schoolId, $holderId, $yearId) : $this->teacher($schoolId, $holderId, $yearId);
        if ($row === null) {
            return null;
        }
        $lines = [];
        foreach ($row['lines'] as $label => $value) {
            if ($value !== null && trim((string) $value) !== '') {
                $lines[] = ['label' => $label, 'value' => (string) $value];
            }
        }

        return [
            'name' => $row['name'],
            'code' => $row['code'],
            'school' => $school === null ? '' : (string) $school->name,
            'year' => $year === null ? null : (string) $year->name,
            'lines' => $lines,
        ];
    }

    public function currentYearId(): ?int
    {
        $row = DB::selectOne('SELECT id FROM academic.academic_years WHERE is_current = true ORDER BY id DESC LIMIT 1');

        return $row === null ? null : (int) $row->id;
    }

    public function teacherAccountId(int $schoolId, int $teacherId): ?int
    {
        $row = DB::selectOne('
            SELECT u.id FROM teachers.teachers t
            JOIN users u ON u.id = t.user_id AND u.status = 1
            WHERE t.id = ? AND t.status = 1
              AND EXISTS (SELECT 1 FROM teachers.teacher_schools ts WHERE ts.teacher_id = t.id AND ts.school_id = ?)', [$teacherId, $schoolId]);

        return $row === null ? null : (int) $row->id;
    }

    public function committeeMemberships(int $schoolId, int $teacherId, int $yearId): array
    {
        return array_map(static fn (object $r): array => ['member_id' => (int) $r->id, 'committee_id' => (int) $r->committee_id,
            'committee' => (string) $r->name, 'kind' => (int) $r->kind, 'role' => (int) $r->role], DB::select('
            SELECT m.id, m.committee_id, c.name, c.kind, m.role FROM grading.committee_members m
            JOIN grading.committees c ON c.id = m.committee_id AND c.school_id = m.school_id
            WHERE m.school_id = ? AND m.teacher_id = ? AND c.academic_year_id = ? AND c.status = 1
              AND m.effective_from <= CURRENT_DATE AND (m.effective_to IS NULL OR m.effective_to >= CURRENT_DATE)
            ORDER BY m.role, c.name', [$schoolId, $teacherId, $yearId]));
    }

    public function admits(int $schoolId, PortalKind $kind, int $holderId): bool
    {
        if ($kind !== PortalKind::Committee) {
            return true;
        }
        $yearId = $this->currentYearId();

        return $yearId !== null && $this->committeeMemberships($schoolId, $holderId, $yearId) !== [];
    }

    public function committeeMemberCount(int $schoolId, int $yearId): int
    {
        return (int) (DB::selectOne('
            SELECT COUNT(DISTINCT m.teacher_id) AS n FROM grading.committee_members m
            JOIN grading.committees c ON c.id = m.committee_id AND c.school_id = m.school_id
            WHERE m.school_id = ? AND c.academic_year_id = ? AND c.status = 1 AND m.teacher_id IS NOT NULL
              AND m.effective_from <= CURRENT_DATE AND (m.effective_to IS NULL OR m.effective_to >= CURRENT_DATE)',
            [$schoolId, $yearId])->n ?? 0);
    }

    public function teacherReadiness(int $schoolId): array
    {
        $r = DB::selectOne('
            SELECT COUNT(*) AS coded, COUNT(u.id) AS ready
            FROM security.id_codes c
            JOIN teachers.teachers t ON t.id = c.holder_id AND t.status = 1
            LEFT JOIN users u ON u.id = t.user_id AND u.status = 1
            WHERE c.school_id = ? AND c.holder_type = 2 AND c.status = 1', [$schoolId]);

        return ['coded' => (int) ($r->coded ?? 0), 'ready' => (int) ($r->ready ?? 0)];
    }

    public function holderInScope(int $schoolId, PortalKind $kind, int $holderId, PortalScope $scope, int $yearId): bool
    {
        if ($scope->isEmpty()) {
            return true;
        }

        return DB::selectOne($kind === PortalKind::Student ? self::STUDENT_IN_SCOPE : self::TEACHER_IN_SCOPE,
            self::params($schoolId, $yearId, $scope, [], $holderId, $kind)) !== null;
    }

    public function holderInScopeNow(int $schoolId, PortalKind $kind, int $holderId, PortalScope $scope): bool
    {
        if ($scope->isEmpty()) {
            return true;
        }
        $yearId = $this->currentYearId();

        return $yearId !== null && $this->holderInScope($schoolId, $kind, $holderId, $scope, $yearId);
    }

    public function scopeLabel(int $schoolId, PortalScope $scope): ?string
    {
        if ($scope->isEmpty()) {
            return null;
        }
        $name = static fn (string $sql, ?int $id): ?string => $id === null ? null : (DB::selectOne($sql, [$id, $schoolId])->name ?? null);
        $section = $name('SELECT se.name FROM enrollment.sections se JOIN enrollment.classes cl ON cl.id = se.class_id WHERE se.id = ? AND cl.school_id = ?', $scope->sectionId);
        $parts = array_values(array_filter([
            $name('SELECT name FROM organization.branches WHERE id = ? AND school_id = ?', $scope->branchId),
            $name('SELECT name FROM organization.departments WHERE id = ? AND school_id = ?', $scope->departmentId),
            trim(($name('SELECT name FROM enrollment.classes WHERE id = ? AND school_id = ?', $scope->classId) ?? '').' '.($section ?? '')),
        ], static fn ($v): bool => is_string($v) && trim($v) !== ''));

        return $parts === [] ? null : implode(' · ', $parts);
    }

    public function recordVisit(int $schoolId, int $codeId): void
    {
        if (! $this->visitsAvailable()) {
            return;
        }
        DB::update('UPDATE security.id_codes SET portal_first_at = COALESCE(portal_first_at, NOW()), portal_last_at = NOW()
            WHERE id = ? AND school_id = ? AND status = 1', [$codeId, $schoolId]);
    }

    public function linkFilters(int $schoolId, int $yearId): array
    {
        $rows = static fn (array $found): array => array_map(static fn (object $r): array => (array) $r, $found);

        return [
            'branches' => $rows(DB::select('SELECT id, name FROM organization.branches WHERE school_id = ? AND status = 1 ORDER BY name', [$schoolId])),
            'departments' => $rows(DB::select('SELECT id, name, branch_id FROM organization.departments WHERE school_id = ? AND status = 1 ORDER BY name', [$schoolId])),
            'classes' => $rows(DB::select('SELECT id, name, branch_id, department_id FROM enrollment.classes WHERE school_id = ? AND academic_year_id = ? AND status = 1 ORDER BY name', [$schoolId, $yearId])),
            'sections' => $rows(DB::select('SELECT se.id, se.name, se.class_id FROM enrollment.sections se JOIN enrollment.classes cl ON cl.id = se.class_id
                WHERE cl.school_id = ? AND cl.academic_year_id = ? AND se.status = 1 ORDER BY se.name', [$schoolId, $yearId])),
        ];
    }

    public function people(int $schoolId, PortalKind $kind, int $yearId, array $filters, int $page, int $perPage): array
    {
        $perPage = max(1, min(200, $perPage));
        $visits = $this->visitsAvailable();
        // Constant SQL per kind; until migration 2026_12_18_210000 runs on a server the visits read as empty (never «دخل»).
        $rows = DB::select(match (true) {
            $kind === PortalKind::Student && $visits => self::STUDENT_PEOPLE,
            $kind === PortalKind::Student => self::STUDENT_PEOPLE_NO_VISITS,
            $visits => self::TEACHER_PEOPLE,
            default => self::TEACHER_PEOPLE_NO_VISITS,
        }, self::params($schoolId, $yearId, $filters['scope'], $filters, null, $kind)
            + ['limit' => $perPage, 'offset' => max(0, ($page - 1) * $perPage)]);

        return ['total' => $rows === [] ? 0 : (int) $rows[0]->total, 'rows' => array_map(static fn (object $r): array => [
            'id' => (int) $r->id,
            'name' => (string) $r->name,
            'code' => $r->code === null ? null : (string) $r->code,
            'code_state' => (string) $r->code_state,
            'place' => $r->place === null ? null : (string) $r->place,
            'first_visit' => $r->portal_first_at === null ? null : (string) $r->portal_first_at,
            'last_visit' => $r->portal_last_at === null ? null : (string) $r->portal_last_at,
            'devices' => (int) $r->devices,
            'ready' => property_exists($r, 'ready') ? (bool) $r->ready : null,
        ], $rows)];
    }

    /**
     * The `f` row's values: each bound once; an unknown filter value counts as «not filtered».
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private static function params(int $schoolId, int $yearId, PortalScope $scope, array $filters, ?int $holderId, PortalKind $kind): array
    {
        $pick = static fn (string $key, array $allowed): string => in_array($filters[$key] ?? '', $allowed, true) ? (string) $filters[$key] : '';

        return [
            'school' => $schoolId, 'year' => $yearId, 'holder' => $holderId, 'htype' => $kind->holderType(),
            'b' => $scope->branchId, 'd' => $scope->departmentId, 'c' => $scope->classId, 's' => $scope->sectionId,
            'code' => $pick('code', ['active', 'none', 'ended']), 'signed' => $pick('signed', ['yes', 'no']),
            'device' => $pick('device', ['yes', 'no']), 'ready' => $pick('ready', ['yes', 'no']),
        ];
    }

    public function subjectNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        return array_map(static fn (object $r): array => ['id' => (int) $r->id, 'name' => (string) $r->name],
            DB::table('curriculum.subjects')->whereIn('id', $ids)->orderBy('name')->get(['id', 'name'])->all());
    }

    public function activeCodeCounts(int $schoolId): array
    {
        $out = ['student' => 0, 'teacher' => 0];
        foreach (DB::select('SELECT holder_type, COUNT(*) AS n FROM security.id_codes WHERE school_id = ? AND status = 1 AND holder_type IN (1, 2) GROUP BY holder_type', [$schoolId]) as $r) {
            $kind = PortalKind::tryFrom((int) $r->holder_type);
            if ($kind !== null) {
                $out[$kind->slug()] = (int) $r->n;
            }
        }

        return $out;
    }

    /** @return array{name: string, code: string, lines: array<string, ?string>}|null */
    private function student(int $schoolId, int $studentId, int $yearId): ?array
    {
        $r = DB::selectOne('
            SELECT s.full_name, s.student_code, b.name AS branch, d.name AS department, cl.name AS class_name,
                   CASE WHEN sc.n > 1 THEN se.name END AS section
            FROM students.students s
            LEFT JOIN LATERAL (
                SELECT COALESCE(e.branch_id, s.branch_id) AS branch_id, COALESCE(e.department_id, s.department_id) AS department_id,
                       e.class_id, e.section_id
                FROM enrollment.enrollments e
                WHERE e.student_id = s.id AND e.academic_year_id = ? AND e.status = 1 AND e.effective_to IS NULL
                ORDER BY e.effective_from DESC, e.id DESC
                LIMIT 1
            ) pe ON true
            LEFT JOIN organization.branches b ON b.id = COALESCE(pe.branch_id, s.branch_id)
            LEFT JOIN organization.departments d ON d.id = COALESCE(pe.department_id, s.department_id)
            LEFT JOIN enrollment.classes cl ON cl.id = pe.class_id
            LEFT JOIN enrollment.sections se ON se.id = pe.section_id
            LEFT JOIN '.self::SECTION_COUNTS.' sc ON sc.class_id = pe.class_id
            WHERE s.id = ? AND s.school_id = ?', [$yearId, $studentId, $schoolId]);

        return $r === null ? null : [
            'name' => (string) $r->full_name,
            'code' => (string) $r->student_code,
            'lines' => ['branch' => $r->branch, 'department' => $r->department, 'class' => $r->class_name, 'section' => $r->section],
        ];
    }

    /** @return array{name: string, code: string, lines: array<string, ?string>}|null */
    private function teacher(int $schoolId, int $teacherId, int $yearId): ?array
    {
        $r = DB::selectOne("
            SELECT t.full_name, t.employee_code, ta.subjects, ta.departments, ta.classes
            FROM teachers.teachers t
            LEFT JOIN LATERAL (
                SELECT string_agg(DISTINCT su.name, '، ') AS subjects,
                       string_agg(DISTINCT ad.name, '، ') AS departments,
                       string_agg(DISTINCT ac.name, '، ') AS classes
                FROM teachers.teaching_assignments a
                LEFT JOIN curriculum.subjects su ON su.id = a.subject_id
                LEFT JOIN organization.departments ad ON ad.id = a.department_id
                LEFT JOIN enrollment.classes ac ON ac.id = a.class_id
                WHERE a.teacher_id = t.id AND a.school_id = ? AND a.academic_year_id = ? AND a.status = 1 AND a.effective_to IS NULL
            ) ta ON true
            WHERE t.id = ?", [$schoolId, $yearId, $teacherId]);

        return $r === null ? null : [
            'name' => (string) $r->full_name,
            'code' => (string) $r->employee_code,
            'lines' => ['subjects' => $r->subjects, 'department' => $r->departments, 'class' => $r->classes],
        ];
    }
}
