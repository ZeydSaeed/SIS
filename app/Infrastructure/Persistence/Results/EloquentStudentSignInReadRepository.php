<?php

namespace App\Infrastructure\Persistence\Results;

use App\Application\Results\Contracts\StudentSignInReadPort;
use App\Domain\Enrollment\ValueObjects\EnrollmentStatus;
use App\Domain\Portal\ValueObjects\PortalScopeType;
use Illuminate\Support\Facades\DB;

/**
 * The students' sign-ins and result views (2026-12-07): the year's active enrollments, their portal accounts
 * (`security.scopes`, student scope), and the security audit — sign-ins (`auth.web.sign_in`, with «تذكّرني» in the
 * metadata) and the portal results pages (`portal.results.*`). Bounded by the school and the year; one query.
 */
final class EloquentStudentSignInReadRepository implements StudentSignInReadPort
{
    private const SQL = <<<'SQL'
        WITH st AS (
            SELECT e.id AS enrollment_id, e.student_id, s.full_name, s.student_code, c.name AS class_name, sec.name AS section_name
            FROM enrollment.enrollments e
            JOIN students.students s ON s.id = e.student_id
            JOIN enrollment.classes c ON c.id = e.class_id
            JOIN enrollment.sections sec ON sec.id = e.section_id
            WHERE e.school_id = ? AND e.academic_year_id = ? AND e.status = ? AND e.effective_to IS NULL
        ),
        acc AS (
            SELECT DISTINCT sc.scope_id AS student_id, sc.user_id
            FROM security.scopes sc
            WHERE sc.scope_type = ? AND sc.scope_id IN (SELECT student_id FROM st)
        ),
        ev AS (
            SELECT acc.student_id, l.action, l.result, l.occurred_at, (l.metadata->>'remembered') AS remembered
            FROM acc
            JOIN security.security_audit_logs l ON l.actor_id = acc.user_id
            WHERE l.action = ? OR l.action LIKE 'portal.results%'
        ),
        agg AS (
            SELECT student_id,
                COUNT(*) FILTER (WHERE action = ? AND result = 'success') AS sign_ins,
                MAX(occurred_at) FILTER (WHERE action = ? AND result = 'success') AS last_sign_in,
                COUNT(*) FILTER (WHERE action LIKE 'portal.results%') AS views,
                MAX(occurred_at) FILTER (WHERE action LIKE 'portal.results%') AS last_view
            FROM ev GROUP BY student_id
        )
        SELECT st.enrollment_id, st.full_name, st.student_code, st.class_name, st.section_name,
            EXISTS (SELECT 1 FROM acc WHERE acc.student_id = st.student_id) AS has_account,
            COALESCE(agg.sign_ins, 0) AS sign_ins, agg.last_sign_in,
            COALESCE((SELECT ev.remembered = 'true' FROM ev
                WHERE ev.student_id = st.student_id AND ev.action = ? AND ev.result = 'success'
                ORDER BY ev.occurred_at DESC LIMIT 1), false) AS remembered,
            (SELECT COUNT(*) FROM ev
                WHERE ev.student_id = st.student_id AND ev.action = ? AND ev.result = 'failed'
                AND (agg.last_sign_in IS NULL OR ev.occurred_at > agg.last_sign_in)) AS failed_since,
            COALESCE(agg.views, 0) AS views, agg.last_view
        FROM st LEFT JOIN agg ON agg.student_id = st.student_id
        ORDER BY st.class_name, st.section_name, st.full_name, st.enrollment_id
        SQL;

    public function students(int $schoolId, int $academicYearId): array
    {
        $action = self::SIGN_IN_ACTION;
        $rows = DB::select(self::SQL, [
            $schoolId, $academicYearId, EnrollmentStatus::ACTIVE, PortalScopeType::STUDENT,
            $action, $action, $action, $action, $action,
        ]);

        return array_values(array_map(static fn (\stdClass $r): array => [
            'enrollment_id' => (int) $r->enrollment_id,
            'name' => (string) $r->full_name,
            'code' => $r->student_code !== null ? (string) $r->student_code : null,
            'class' => (string) $r->class_name,
            'section' => (string) $r->section_name,
            'has_account' => (bool) $r->has_account,
            'sign_ins' => (int) $r->sign_ins,
            'last_sign_in' => $r->last_sign_in !== null ? (string) $r->last_sign_in : null,
            'remembered' => (bool) $r->remembered,
            'failed_since' => (int) $r->failed_since,
            'views' => (int) $r->views,
            'last_view' => $r->last_view !== null ? (string) $r->last_view : null,
        ], $rows));
    }
}
