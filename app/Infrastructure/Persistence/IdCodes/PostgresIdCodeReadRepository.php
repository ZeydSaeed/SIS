<?php

namespace App\Infrastructure\Persistence\IdCodes;

use App\Application\IdCodes\Contracts\IdCodeReadRepositoryInterface;
use App\Domain\IdCodes\Services\IdCodeGenerator;
use App\Domain\IdCodes\ValueObjects\IdCodeKind;
use Illuminate\Support\Facades\DB;

/**
 * «الأرقام التعريفية» reads. A holder's state: `current` (an active code still valid), `expired` (active but past its
 * date — the daily run ends it), `ended` (its last code was ended and none replaced it), `legacy` (a code on the
 * record made before this registry — kept as it is), `none`. Paginated on the server; one query for the page and
 * one for the counts.
 */
final class PostgresIdCodeReadRepository implements IdCodeReadRepositoryInterface
{
    /*
     * The holders of a kind in the school, with the columns every row shares (id, name, record_code, detail,
     * holder_status) — plus, for duties, the duty's own. Constant SQL; the page's choices are parameters.
     */
    private const BASE_STUDENTS = '
        SELECT s.id, s.full_name AS name, s.student_code AS record_code, s.status AS holder_status,
               NULL::varchar AS detail, NULL::bigint AS category_id, NULL::date AS effective_from, NULL::date AS effective_to
        FROM students.students s WHERE s.school_id = :school';

    private const BASE_TEACHERS = '
        SELECT t.id, t.full_name AS name, t.employee_code AS record_code, t.status AS holder_status,
               t.specialization_field AS detail, NULL::bigint AS category_id, NULL::date AS effective_from, NULL::date AS effective_to
        FROM teachers.teachers t
        WHERE EXISTS (SELECT 1 FROM teachers.teacher_schools ts WHERE ts.teacher_id = t.id AND ts.school_id = :school AND ts.left_at IS NULL)';

    private const BASE_DUTIES = "
        SELECT d.id, COALESCE(t.full_name, e.full_name, u.name, '') AS name, NULL::varchar AS record_code,
               CASE WHEN d.effective_to IS NULL THEN 1 ELSE 2 END AS holder_status,
               COALESCE(d.title, cat.name) AS detail, d.category_id, d.effective_from, d.effective_to
        FROM security.staff_duties d
        JOIN security.id_code_categories cat ON cat.id = d.category_id
        LEFT JOIN teachers.teachers t ON t.id = d.teacher_id
        LEFT JOIN hr.employees e ON e.id = d.employee_id
        LEFT JOIN public.users u ON u.id = d.user_id
        WHERE d.school_id = :school";

    private const STATE_CTE = "),
        a AS (
            SELECT c.holder_id, c.id, c.code, c.valid_from, c.valid_until, c.issued_at, cat.prefix
            FROM security.id_codes c JOIN security.id_code_categories cat ON cat.id = c.category_id
            WHERE c.holder_type = :kind AND c.status = 1 AND c.holder_id IN (SELECT id FROM h)
        ),
        l AS (
            SELECT DISTINCT ON (c.holder_id) c.holder_id, c.code, c.status, c.end_reason, c.ended_at
            FROM security.id_codes c
            WHERE c.holder_type = :kind2 AND c.status <> 1 AND c.holder_id IN (SELECT id FROM h)
            ORDER BY c.holder_id, c.ended_at DESC, c.id DESC
        ),
        x AS (
            SELECT h.*, a.code AS code, a.valid_from, a.valid_until, a.issued_at, a.prefix AS code_prefix,
                   l.code AS ended_code, l.end_reason, l.ended_at,
                   CASE
                       WHEN a.id IS NOT NULL AND (a.valid_until IS NULL OR a.valid_until >= CAST(:today AS date)) THEN 'current'
                       WHEN a.id IS NOT NULL THEN 'expired'
                       WHEN l.holder_id IS NOT NULL THEN 'ended'
                       WHEN NULLIF(btrim(h.record_code), '') IS NOT NULL THEN 'legacy'
                       ELSE 'none'
                   END AS state
            FROM h LEFT JOIN a ON a.holder_id = h.id LEFT JOIN l ON l.holder_id = h.id
        )";

    private const SEARCH = "(CAST(:search AS text) = '' OR x.name ILIKE :like OR x.record_code ILIKE :like2 OR x.code ILIKE :like3)";

    private const PAGE_TAIL = " SELECT x.* FROM x WHERE (CAST(:state AS text) = 'all' OR x.state = :state2) AND ".self::SEARCH.' ORDER BY x.name, x.id LIMIT :limit OFFSET :offset';

    private const COUNT_TAIL = ' SELECT x.state, COUNT(*) AS n FROM x WHERE '.self::SEARCH.' GROUP BY x.state';

    private const PAGE_STUDENTS = 'WITH h AS ('.self::BASE_STUDENTS.self::STATE_CTE.self::PAGE_TAIL;

    private const PAGE_TEACHERS = 'WITH h AS ('.self::BASE_TEACHERS.self::STATE_CTE.self::PAGE_TAIL;

    private const PAGE_DUTIES = 'WITH h AS ('.self::BASE_DUTIES.self::STATE_CTE.self::PAGE_TAIL;

    private const COUNT_STUDENTS = 'WITH h AS ('.self::BASE_STUDENTS.self::STATE_CTE.self::COUNT_TAIL;

    private const COUNT_TEACHERS = 'WITH h AS ('.self::BASE_TEACHERS.self::STATE_CTE.self::COUNT_TAIL;

    private const COUNT_DUTIES = 'WITH h AS ('.self::BASE_DUTIES.self::STATE_CTE.self::COUNT_TAIL;

    public function categories(int $schoolId): array
    {
        $this->bindSchool($schoolId);
        $rows = DB::select('
            SELECT cat.id, cat.kind, cat.name, cat.prefix, cat.role_code, cat.validity_mode, cat.validity_value,
                   cat.renew_on_promotion, cat.status,
                   (SELECT COUNT(*) FROM security.id_codes c WHERE c.category_id = cat.id AND c.status = 1) AS active_codes,
                   (SELECT COUNT(*) FROM security.staff_duties d WHERE d.category_id = cat.id AND d.effective_to IS NULL) AS open_duties
            FROM security.id_code_categories cat
            WHERE cat.school_id = ?
            ORDER BY cat.status, cat.kind, cat.name, cat.id
        ', [$schoolId]);

        return array_map(static fn (object $r): array => [
            'id' => (int) $r->id,
            'kind' => (int) $r->kind,
            'name' => (string) $r->name,
            'prefix' => (string) $r->prefix,
            'role_code' => $r->role_code !== null ? (string) $r->role_code : null,
            'validity_mode' => (int) $r->validity_mode,
            'validity_value' => $r->validity_value !== null ? (int) $r->validity_value : null,
            'renew_on_promotion' => (bool) $r->renew_on_promotion,
            'active' => (int) $r->status === 1,
            'active_codes' => (int) $r->active_codes,
            'open_duties' => (int) $r->open_duties,
        ], $rows);
    }

    public function holders(int $schoolId, int $kind, string $state, string $search, int $page, int $perPage, string $today): array
    {
        $this->bindSchool($schoolId);
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
        $common = ['school' => $schoolId, 'kind' => $kind, 'kind2' => $kind, 'today' => $today, 'search' => $search, 'like' => $like, 'like2' => $like, 'like3' => $like];
        $holderKind = IdCodeKind::from($kind);

        $counts = ['current' => 0, 'expired' => 0, 'ended' => 0, 'legacy' => 0, 'none' => 0];
        foreach (DB::select(match ($holderKind) {
            IdCodeKind::Student => self::COUNT_STUDENTS,
            IdCodeKind::Teacher => self::COUNT_TEACHERS,
            IdCodeKind::Duty => self::COUNT_DUTIES,
        }, $common) as $r) {
            $counts[(string) $r->state] = (int) $r->n;
        }
        $total = $state === 'all' ? array_sum($counts) : ($counts[$state] ?? 0);

        $rows = DB::select(match ($holderKind) {
            IdCodeKind::Student => self::PAGE_STUDENTS,
            IdCodeKind::Teacher => self::PAGE_TEACHERS,
            IdCodeKind::Duty => self::PAGE_DUTIES,
        }, $common + ['state' => $state, 'state2' => $state, 'limit' => $perPage, 'offset' => ($page - 1) * $perPage]);

        return ['rows' => array_map(fn (object $r): array => $this->holderRow($r), $rows), 'total' => $total, 'counts' => $counts];
    }

    public function people(int $schoolId): array
    {
        $this->bindSchool($schoolId);
        $rows = DB::select("
            SELECT 'teacher' AS type, t.id, t.full_name AS name FROM teachers.teachers t
            WHERE t.status = 1 AND EXISTS (SELECT 1 FROM teachers.teacher_schools ts WHERE ts.teacher_id = t.id AND ts.school_id = ? AND ts.left_at IS NULL)
            UNION ALL
            SELECT 'employee', e.id, e.full_name FROM hr.employees e
            WHERE e.status = 1 AND e.teacher_id IS NULL AND EXISTS (SELECT 1 FROM hr.employee_schools es WHERE es.employee_id = e.id AND es.school_id = ?)
            UNION ALL
            SELECT 'user', u.id, u.name FROM public.users u
            WHERE u.status = 1 AND NOT EXISTS (SELECT 1 FROM teachers.teachers t2 WHERE t2.user_id = u.id)
              AND EXISTS (SELECT 1 FROM security.user_roles ur WHERE ur.user_id = u.id AND ur.school_id = ? AND (ur.effective_to IS NULL OR ur.effective_to >= CURRENT_DATE))
            ORDER BY 3, 1, 2
        ", [$schoolId, $schoolId, $schoolId]);

        return array_map(static fn (object $r): array => ['type' => (string) $r->type, 'id' => (int) $r->id, 'name' => (string) $r->name], $rows);
    }

    public function history(int $schoolId, int $kind, int $holderId): array
    {
        $this->bindSchool($schoolId);
        $rows = DB::select('
            SELECT c.id, c.code, c.previous_code, c.status, c.end_reason, c.valid_from, c.valid_until, c.issued_at, c.ended_at,
                   cat.name AS category, iu.name AS issued_by, eu.name AS ended_by
            FROM security.id_codes c
            JOIN security.id_code_categories cat ON cat.id = c.category_id
            LEFT JOIN public.users iu ON iu.id = c.issued_by
            LEFT JOIN public.users eu ON eu.id = c.ended_by
            WHERE c.school_id = ? AND c.holder_type = ? AND c.holder_id = ?
            ORDER BY c.issued_at DESC, c.id DESC
            LIMIT 50
        ', [$schoolId, $kind, $holderId]);

        return array_map(static fn (object $r): array => [
            'id' => (int) $r->id,
            'code' => (string) $r->code,
            'previous_code' => $r->previous_code !== null ? (string) $r->previous_code : null,
            'status' => (int) $r->status,
            'end_reason' => $r->end_reason !== null ? (int) $r->end_reason : null,
            'valid_from' => (string) $r->valid_from,
            'valid_until' => $r->valid_until !== null ? (string) $r->valid_until : null,
            'issued_at' => (string) $r->issued_at,
            'ended_at' => $r->ended_at !== null ? (string) $r->ended_at : null,
            'category' => (string) $r->category,
            'issued_by' => $r->issued_by !== null ? (string) $r->issued_by : null,
            'ended_by' => $r->ended_by !== null ? (string) $r->ended_by : null,
        ], $rows);
    }

    /** @return array<string, mixed> */
    private function holderRow(object $r): array
    {
        $shown = $r->code ?? $r->record_code ?? $r->ended_code;

        return [
            'id' => (int) $r->id,
            'name' => (string) $r->name,
            'detail' => $r->detail !== null ? (string) $r->detail : null,
            'holder_status' => (int) $r->holder_status,
            'state' => (string) $r->state,
            'code' => $shown !== null ? (string) $shown : null,
            // Whether the shown code follows its category's present letter and shape (an older one is kept as is).
            'follows_rule' => $r->code !== null && IdCodeGenerator::follows((string) $r->code, (string) $r->code_prefix),
            'valid_from' => $r->valid_from !== null ? (string) $r->valid_from : null,
            'valid_until' => $r->valid_until !== null ? (string) $r->valid_until : null,
            'issued_at' => $r->issued_at !== null ? (string) $r->issued_at : null,
            'end_reason' => $r->end_reason !== null ? (int) $r->end_reason : null,
            'ended_at' => $r->ended_at !== null ? (string) $r->ended_at : null,
            'category_id' => $r->category_id !== null ? (int) $r->category_id : null,
            'effective_from' => $r->effective_from !== null ? (string) $r->effective_from : null,
            'effective_to' => $r->effective_to !== null ? (string) $r->effective_to : null,
        ];
    }

    private function bindSchool(int $schoolId): void
    {
        DB::statement("SELECT set_config('app.current_school_id', ?, true)", [(string) $schoolId]);
    }
}
