<?php

namespace App\Infrastructure\Persistence\IdCodes;

use App\Domain\Enrollment\ValueObjects\EnrollmentStatus;
use App\Domain\IdCodes\Repositories\IdCodeRepositoryInterface;
use App\Domain\IdCodes\ValueObjects\IdCodeEndReason;
use App\Domain\IdCodes\ValueObjects\IdCodeKind;
use App\Domain\IdCodes\ValueObjects\IdCodeStatus;
use App\Domain\IdCodes\ValueObjects\ValidityMode;
use App\Domain\Student\ValueObjects\StudentStatus;
use App\Domain\Teachers\ValueObjects\TeacherStatus;
use Illuminate\Support\Facades\DB;

/**
 * «الأرقام التعريفية» writes (PostgreSQL; the tables are FORCE RLS on app.current_school_id, which is bound here
 * as the teachers' repository does). Every statement also filters by the school.
 */
final class PostgresIdCodeRepository implements IdCodeRepositoryInterface
{
    private const CATEGORY_COLUMNS = ['id', 'kind', 'name', 'prefix', 'validity_mode', 'validity_value', 'renew_on_promotion', 'status'];

    /*
     * The holders a run covers. Constant SQL; the run's choices are parameters: `any` (a picked holder — any status;
     * otherwise students not graduated / withdrawn, active teachers), `selected` + `ids`, `missing` (no code at all:
     * none ever issued here and no older code on the record — older codes stay as they are, PD-028), `expired` (an
     * active code past its date, or none left after an earlier one). Duties: open ones only.
     */
    private const TARGET_FILTER = '
        AND (NOT CAST(:selected AS boolean) OR h.id = ANY(CAST(:ids AS bigint[])))
        AND (NOT CAST(:missing AS boolean) OR NOT EXISTS (
            SELECT 1 FROM security.id_codes c WHERE c.holder_type = :kind AND c.holder_id = h.id))
        AND (NOT CAST(:expired AS boolean)
            OR EXISTS (SELECT 1 FROM security.id_codes c WHERE c.holder_type = :kind2 AND c.holder_id = h.id AND c.status = 1 AND c.valid_until < CAST(:today AS date))
            OR (NOT EXISTS (SELECT 1 FROM security.id_codes c WHERE c.holder_type = :kind3 AND c.holder_id = h.id AND c.status = 1)
                AND EXISTS (SELECT 1 FROM security.id_codes c WHERE c.holder_type = :kind4 AND c.holder_id = h.id)))
        ORDER BY h.id';

    private const STUDENT_IDS = '
        SELECT h.id FROM students.students h
        WHERE h.school_id = :school AND (CAST(:any AS boolean) OR h.status NOT IN (:graduated, :withdrawn))
          AND (NOT CAST(:missing_record AS boolean) OR NULLIF(btrim(h.student_code), \'\') IS NULL)'.self::TARGET_FILTER;

    private const TEACHER_IDS = '
        SELECT h.id FROM teachers.teachers h
        WHERE EXISTS (SELECT 1 FROM teachers.teacher_schools ts WHERE ts.teacher_id = h.id AND ts.school_id = :school AND ts.left_at IS NULL)
          AND (CAST(:any AS boolean) OR h.status = :teacher_active)
          AND (NOT CAST(:missing_record AS boolean) OR NULLIF(btrim(h.employee_code), \'\') IS NULL)'.self::TARGET_FILTER;

    private const DUTY_IDS = '
        SELECT h.id FROM security.staff_duties h
        WHERE h.school_id = :school AND h.effective_to IS NULL'.self::TARGET_FILTER;

    /** One holder of the school, locked; a duty that ended takes no code. */
    private const LOCK_STUDENT = '
        SELECT h.id, h.student_code AS record_code, NULL::bigint AS category_id FROM students.students h
        WHERE h.school_id = :school AND h.id = :holder FOR UPDATE OF h';

    private const LOCK_TEACHER = '
        SELECT h.id, h.employee_code AS record_code, NULL::bigint AS category_id FROM teachers.teachers h
        WHERE EXISTS (SELECT 1 FROM teachers.teacher_schools ts WHERE ts.teacher_id = h.id AND ts.school_id = :school AND ts.left_at IS NULL)
          AND h.id = :holder FOR UPDATE OF h';

    private const LOCK_DUTY = '
        SELECT h.id, NULL::varchar AS record_code, h.category_id FROM security.staff_duties h
        WHERE h.school_id = :school AND h.effective_to IS NULL AND h.id = :holder FOR UPDATE OF h';

    public function category(int $schoolId, int $categoryId): ?array
    {
        $this->bindSchool($schoolId);
        $row = DB::table('security.id_code_categories')->where('school_id', $schoolId)->where('id', $categoryId)->first(self::CATEGORY_COLUMNS);

        return $row !== null ? $this->categoryRow($row) : null;
    }

    public function activeCategoryForKind(int $schoolId, IdCodeKind $kind): ?array
    {
        $this->bindSchool($schoolId);
        $row = DB::table('security.id_code_categories')
            ->where('school_id', $schoolId)->where('kind', $kind->value)->where('status', 1)
            ->orderBy('id')->first(self::CATEGORY_COLUMNS);

        return $row !== null ? $this->categoryRow($row) : null;
    }

    public function prefixTaken(int $schoolId, string $prefix, ?int $exceptCategoryId): bool
    {
        $this->bindSchool($schoolId);

        return DB::table('security.id_code_categories')
            ->where('school_id', $schoolId)->where('prefix', $prefix)->where('status', 1)
            ->when($exceptCategoryId !== null, fn ($q) => $q->where('id', '<>', $exceptCategoryId))
            ->exists();
    }

    public function kindTaken(int $schoolId, IdCodeKind $kind, ?int $exceptCategoryId): bool
    {
        $this->bindSchool($schoolId);

        return DB::table('security.id_code_categories')
            ->where('school_id', $schoolId)->where('kind', $kind->value)->where('status', 1)
            ->when($exceptCategoryId !== null, fn ($q) => $q->where('id', '<>', $exceptCategoryId))
            ->exists();
    }

    public function saveCategory(int $schoolId, ?int $categoryId, array $fields, int $actorId): int
    {
        $this->bindSchool($schoolId);
        $now = now()->format('Y-m-d H:i:s');
        if ($categoryId !== null) {
            unset($fields['kind']);
            DB::table('security.id_code_categories')->where('school_id', $schoolId)->where('id', $categoryId)
                ->update($fields + ['updated_by' => $actorId, 'updated_at' => $now]);

            return $categoryId;
        }

        return (int) DB::table('security.id_code_categories')->insertGetId($fields + [
            'school_id' => $schoolId,
            'created_by' => $actorId,
            'updated_by' => $actorId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function holderIds(int $schoolId, IdCodeKind $kind, string $target, array $ids, string $today): array
    {
        $this->bindSchool($schoolId);
        $selected = $target === 'selected';
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($selected && $ids === []) {
            return [];
        }
        $any = $selected ? 'true' : 'false';
        $missing = $target === 'missing' ? 'true' : 'false';
        $rows = DB::select(match ($kind) {
            IdCodeKind::Student => self::STUDENT_IDS,
            IdCodeKind::Teacher => self::TEACHER_IDS,
            IdCodeKind::Duty => self::DUTY_IDS,
        }, match ($kind) {
            IdCodeKind::Student => ['any' => $any, 'missing_record' => $missing, 'graduated' => StudentStatus::Graduated->value, 'withdrawn' => StudentStatus::Withdrawn->value],
            IdCodeKind::Teacher => ['any' => $any, 'missing_record' => $missing, 'teacher_active' => TeacherStatus::Active],
            IdCodeKind::Duty => [],
        } + [
            'school' => $schoolId,
            'selected' => $selected ? 'true' : 'false',
            'ids' => '{'.implode(',', $ids).'}',
            'kind' => $kind->value,
            'kind2' => $kind->value,
            'kind3' => $kind->value,
            'kind4' => $kind->value,
            'missing' => $missing,
            'expired' => $target === 'expired' ? 'true' : 'false',
            'today' => $today,
        ]);

        return array_map(static fn (object $r): int => (int) $r->id, $rows);
    }

    public function lockHolder(int $schoolId, IdCodeKind $kind, int $holderId): ?array
    {
        $this->bindSchool($schoolId);
        $row = DB::selectOne(match ($kind) {
            IdCodeKind::Student => self::LOCK_STUDENT,
            IdCodeKind::Teacher => self::LOCK_TEACHER,
            IdCodeKind::Duty => self::LOCK_DUTY,
        }, ['school' => $schoolId, 'holder' => $holderId]);
        if ($row === null) {
            return null;
        }
        $active = DB::selectOne(
            'SELECT id, code FROM security.id_codes WHERE holder_type = ? AND holder_id = ? AND status = 1 FOR UPDATE',
            [$kind->value, $holderId],
        );

        return [
            'holder_id' => (int) $row->id,
            'record_code' => $row->record_code !== null ? (string) $row->record_code : null,
            'category_id' => $row->category_id !== null ? (int) $row->category_id : null,
            'active' => $active !== null ? ['id' => (int) $active->id, 'code' => (string) $active->code] : null,
        ];
    }

    public function codeTaken(string $code): bool
    {
        $row = DB::selectOne('
            SELECT EXISTS (SELECT 1 FROM security.id_codes WHERE code = ?)
                OR EXISTS (SELECT 1 FROM students.students WHERE UPPER(student_code) = ?)
                OR EXISTS (SELECT 1 FROM teachers.teachers WHERE UPPER(employee_code) = ?) AS taken
        ', [$code, $code, $code]);

        return (bool) $row->taken;
    }

    public function endCode(int $codeId, IdCodeEndReason $reason, ?int $actorId, string $at): void
    {
        DB::table('security.id_codes')->where('id', $codeId)->where('status', IdCodeStatus::Active->value)->update([
            'status' => $reason->status()->value,
            'end_reason' => $reason->value,
            'ended_by' => $actorId,
            'ended_at' => $at,
        ]);
    }

    public function insertCode(array $row): int
    {
        return (int) DB::table('security.id_codes')->insertGetId($row);
    }

    public function writeRecordCode(int $schoolId, IdCodeKind $kind, int $holderId, string $code, ?string $oldCode, string $at): void
    {
        $this->bindSchool($schoolId);
        if ($kind === IdCodeKind::Student) {
            DB::table('students.students')->where('id', $holderId)->where('school_id', $schoolId)
                ->update(['student_code' => $code, 'updated_at' => $at]);

            return;
        }
        DB::table('teachers.teachers')->where('id', $holderId)->update(['employee_code' => $code, 'updated_at' => $at]);
        if ($oldCode !== null) {
            // The teacher's account shows «الرقم التعريفي» too: it follows when it still held the old one. The
            // username (the sign-in name) is left as it is.
            DB::update('
                UPDATE public.users SET staff_code = ?, updated_at = ?
                WHERE id = (SELECT user_id FROM teachers.teachers WHERE id = ?) AND UPPER(staff_code) = UPPER(?)
            ', [$code, $at, $holderId, $oldCode]);
        }
    }

    public function yearEnds(?int $academicYearId): array
    {
        if ($academicYearId === null) {
            return [];
        }

        return array_map(static fn (object $r): string => (string) $r->end_date, DB::select('
            SELECT y.end_date FROM academic.academic_years y
            WHERE y.start_date >= (SELECT start_date FROM academic.academic_years WHERE id = ?)
            ORDER BY y.start_date
        ', [$academicYearId]));
    }

    public function personInSchool(int $schoolId, string $personType, int $personId): bool
    {
        $this->bindSchool($schoolId);
        $bindings = [$personId, $schoolId];

        return match ($personType) {
            'teacher' => DB::selectOne('SELECT 1 FROM teachers.teacher_schools WHERE teacher_id = ? AND school_id = ? AND left_at IS NULL LIMIT 1', $bindings),
            'employee' => DB::selectOne('SELECT 1 FROM hr.employee_schools WHERE employee_id = ? AND school_id = ? LIMIT 1', $bindings),
            'user' => DB::selectOne('SELECT 1 FROM security.user_roles WHERE user_id = ? AND school_id = ? AND (effective_to IS NULL OR effective_to >= CURRENT_DATE) LIMIT 1', $bindings),
            default => null,
        } !== null;
    }

    public function addDuty(array $row): int
    {
        $this->bindSchool($row['school_id']);
        $now = now()->format('Y-m-d H:i:s');

        return (int) DB::table('security.staff_duties')->insertGetId($row + ['created_at' => $now, 'updated_at' => $now]);
    }

    public function duty(int $schoolId, int $dutyId): ?array
    {
        $this->bindSchool($schoolId);
        $row = DB::table('security.staff_duties')->where('school_id', $schoolId)->where('id', $dutyId)->first(['id', 'category_id', 'effective_to']);

        return $row !== null ? [
            'id' => (int) $row->id,
            'category_id' => (int) $row->category_id,
            'effective_to' => $row->effective_to !== null ? (string) $row->effective_to : null,
        ] : null;
    }

    public function openDutyExists(int $categoryId, string $personType, int $personId): bool
    {
        $column = match ($personType) {
            'teacher' => 'teacher_id',
            'employee' => 'employee_id',
            default => 'user_id',
        };

        return DB::table('security.staff_duties')->where('category_id', $categoryId)->where($column, $personId)->whereNull('effective_to')->exists();
    }

    public function endDuty(int $schoolId, int $dutyId, string $date, int $actorId): void
    {
        $this->bindSchool($schoolId);
        DB::update('
            UPDATE security.staff_duties SET effective_to = GREATEST(?::date, effective_from), ended_by = ?, updated_at = NOW()
            WHERE id = ? AND school_id = ? AND effective_to IS NULL
        ', [$date, $actorId, $dutyId, $schoolId]);
    }

    public function dueForExpiry(int $schoolId, string $today): array
    {
        $this->bindSchool($schoolId);
        $rows = DB::select('
            SELECT c.id,
                CASE
                    WHEN c.valid_until IS NOT NULL AND c.valid_until < :today THEN :expired
                    WHEN c.holder_type = 3 THEN :left
                    WHEN c.holder_type = 1 AND cat.validity_mode = :until_leaving AND s.status IN (:graduated, :withdrawn) THEN :left
                    WHEN c.holder_type = 2 AND cat.validity_mode = :until_leaving AND t.status = :teacher_inactive THEN :left
                    ELSE :promotion
                END AS reason
            FROM security.id_codes c
            JOIN security.id_code_categories cat ON cat.id = c.category_id
            LEFT JOIN students.students s ON c.holder_type = 1 AND s.id = c.holder_id
            LEFT JOIN teachers.teachers t ON c.holder_type = 2 AND t.id = c.holder_id
            LEFT JOIN security.staff_duties d ON c.holder_type = 3 AND d.id = c.holder_id
            LEFT JOIN academic.academic_years cy ON cy.id = c.issued_year_id
            WHERE c.school_id = :school AND c.status = 1 AND (
                (c.valid_until IS NOT NULL AND c.valid_until < :today2)
                OR (c.holder_type = 3 AND d.effective_to IS NOT NULL AND d.effective_to < :today3)
                OR (c.holder_type = 1 AND cat.validity_mode = :until_leaving2 AND s.status IN (:graduated2, :withdrawn2))
                OR (c.holder_type = 2 AND cat.validity_mode = :until_leaving3 AND t.status = :teacher_inactive2)
                OR (c.holder_type = 1 AND cat.renew_on_promotion AND cy.id IS NOT NULL AND EXISTS (
                    SELECT 1 FROM enrollment.enrollments e
                    JOIN academic.academic_years ey ON ey.id = e.academic_year_id
                    WHERE e.student_id = c.holder_id AND e.status = :active AND e.effective_to IS NULL AND ey.start_date > cy.start_date
                ))
            )
            ORDER BY c.id
        ', [
            'today' => $today, 'today2' => $today, 'today3' => $today, 'school' => $schoolId,
            'expired' => IdCodeEndReason::Expired->value, 'left' => IdCodeEndReason::Left->value, 'promotion' => IdCodeEndReason::Promotion->value,
            'until_leaving' => ValidityMode::UntilLeaving->value, 'until_leaving2' => ValidityMode::UntilLeaving->value, 'until_leaving3' => ValidityMode::UntilLeaving->value,
            'graduated' => StudentStatus::Graduated->value, 'withdrawn' => StudentStatus::Withdrawn->value,
            'graduated2' => StudentStatus::Graduated->value, 'withdrawn2' => StudentStatus::Withdrawn->value,
            'teacher_inactive' => TeacherStatus::Inactive, 'teacher_inactive2' => TeacherStatus::Inactive,
            'active' => EnrollmentStatus::ACTIVE,
        ]);

        return array_map(static fn (object $r): array => ['id' => (int) $r->id, 'reason' => IdCodeEndReason::from((int) $r->reason)], $rows);
    }

    public function schoolIds(): array
    {
        return array_map(static fn (object $r): int => (int) $r->id, DB::select('SELECT DISTINCT school_id AS id FROM security.id_code_categories ORDER BY 1'));
    }

    /** @return array{id: int, kind: int, name: string, prefix: string, validity_mode: int, validity_value: ?int, renew_on_promotion: bool, status: int} */
    private function categoryRow(object $row): array
    {
        return [
            'id' => (int) $row->id,
            'kind' => (int) $row->kind,
            'name' => (string) $row->name,
            'prefix' => (string) $row->prefix,
            'validity_mode' => (int) $row->validity_mode,
            'validity_value' => $row->validity_value !== null ? (int) $row->validity_value : null,
            'renew_on_promotion' => (bool) $row->renew_on_promotion,
            'status' => (int) $row->status,
        ];
    }

    private function bindSchool(int $schoolId): void
    {
        DB::statement("SELECT set_config('app.current_school_id', ?, true)", [(string) $schoolId]);
    }
}
