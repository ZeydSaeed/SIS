<?php

namespace App\Infrastructure\Users;

use App\Database\SchemaHelper;
use App\Domain\Users\Repositories\UserAccountRepositoryInterface;
use App\Models\User;
use App\Security\Authorization\Contracts\DepartmentScopeReaderInterface;
use Illuminate\Support\Facades\DB;

final class DbUserAccountRepository implements UserAccountRepositoryInterface
{
    private const FIELDS = ['username' => 'LOWER(username) = ?', 'email' => 'LOWER(email) = ?', 'staff_code' => 'UPPER(staff_code) = ?'];

    public function find(int $userId): ?array
    {
        $row = DB::table('users')->where('id', $userId)->first(['id', 'name', 'email', 'username', 'phone', 'staff_code', 'status']);

        return $row === null ? null : [
            'id' => (int) $row->id,
            'name' => (string) $row->name,
            'email' => $row->email,
            'username' => $row->username,
            'phone' => $row->phone,
            'staff_code' => $row->staff_code,
            'status' => (int) $row->status,
        ];
    }

    public function isTaken(string $field, string $value, ?int $exceptUserId): bool
    {
        $sql = self::FIELDS[$field] ?? throw new \InvalidArgumentException($field);
        $value = $field === 'staff_code' ? mb_strtoupper($value) : mb_strtolower($value);

        return DB::table('users')
            ->whereRaw($sql, [$value])
            ->when($exceptUserId !== null, fn ($q) => $q->where('id', '!=', $exceptUserId))
            ->exists();
    }

    public function create(array $fields): int
    {
        return (int) DB::table('users')->insertGetId($fields);
    }

    public function update(int $userId, array $fields): void
    {
        DB::table('users')->where('id', $userId)->update($fields);
    }

    public function setStatus(array $userIds, int $status, int $actorId): void
    {
        DB::table('users')->whereIn('id', $userIds)->update(['status' => $status, 'updated_by' => $actorId, 'updated_at' => now()]);
    }

    public function setPassword(int $userId, string $hash, bool $mustChange, int $actorId): void
    {
        DB::table('users')->where('id', $userId)->update([
            'password' => $hash,
            'must_change_password' => $mustChange,
            'remember_token' => null,
            'updated_by' => $actorId,
            'updated_at' => now(),
        ]);
    }

    public function endSessions(int $userId): void
    {
        DB::table('sessions')->where('user_id', $userId)->delete();
        if (DB::getSchemaBuilder()->hasTable('personal_access_tokens')) {
            DB::table('personal_access_tokens')->where('tokenable_type', User::class)->where('tokenable_id', $userId)->delete();
        }
    }

    public function departmentsInSchool(array $departmentIds, int $schoolId): array
    {
        if ($departmentIds === []) {
            return [];
        }

        return DB::table(SchemaHelper::qualified('organization', 'departments').' as d')
            ->where('d.school_id', $schoolId)
            ->whereIn('d.id', $departmentIds)
            ->orderBy('d.id')
            ->pluck('d.id')
            ->map(static fn ($id): int => (int) $id)
            ->pipe(static fn ($c): array => array_values($c->all()));
    }

    public function replaceDepartments(int $userId, int $schoolId, array $departmentIds): void
    {
        $scopes = SchemaHelper::qualified('security', 'scopes');
        $ofSchool = DB::table(SchemaHelper::qualified('organization', 'departments').' as d')
            ->where('d.school_id', $schoolId)
            ->select('d.id');
        DB::table($scopes)->where('user_id', $userId)->where('scope_type', DepartmentScopeReaderInterface::SCOPE_TYPE)
            ->whereIn('scope_id', $ofSchool)->whereNotIn('scope_id', $departmentIds === [] ? [0] : $departmentIds)->delete();
        foreach ($departmentIds as $id) {
            DB::table($scopes)->insertOrIgnore(['user_id' => $userId, 'scope_type' => DepartmentScopeReaderInterface::SCOPE_TYPE, 'scope_id' => $id, 'created_at' => now()]);
        }
    }

    public function allInSchool(array $userIds, int $schoolId): bool
    {
        if ($userIds === []) {
            return false;
        }
        $found = DB::table('users as u')
            ->whereIn('u.id', $userIds)
            ->where(function ($q) use ($schoolId): void {
                $q->whereExists(fn ($s) => $s->selectRaw('1')->from(SchemaHelper::qualified('security', 'user_roles').' as ur')
                    ->whereColumn('ur.user_id', 'u.id')->where('ur.school_id', $schoolId))
                    ->orWhereExists(fn ($s) => $s->selectRaw('1')->from(SchemaHelper::qualified('teachers', 'teachers').' as t')
                        ->join(SchemaHelper::qualified('teachers', 'teacher_schools').' as ts', 'ts.teacher_id', '=', 't.id')
                        ->whereColumn('t.user_id', 'u.id')->where('ts.school_id', $schoolId))
                    // A new account not placed in any school yet (no role at all, no teacher record).
                    ->orWhere(fn ($n) => $n
                        ->whereNotExists(fn ($s) => $s->selectRaw('1')->from(SchemaHelper::qualified('security', 'user_roles').' as ur2')->whereColumn('ur2.user_id', 'u.id'))
                        ->whereNotExists(fn ($s) => $s->selectRaw('1')->from(SchemaHelper::qualified('teachers', 'teachers').' as t2')->whereColumn('t2.user_id', 'u.id')));
            })
            ->count();

        return $found === count(array_unique($userIds));
    }

    public function activeAdminIds(string $adminRoleCode): array
    {
        $today = now()->toDateString();

        return DB::table(SchemaHelper::qualified('security', 'user_roles').' as ur')
            ->join(SchemaHelper::qualified('security', 'roles').' as r', 'r.id', '=', 'ur.role_id')
            ->join('users as u', 'u.id', '=', 'ur.user_id')
            ->where('r.code', $adminRoleCode)
            ->where('r.is_active', true)
            ->where('u.status', 1)
            ->where('ur.effective_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('ur.effective_to')->orWhere('ur.effective_to', '>=', $today))
            ->distinct()
            ->pluck('ur.user_id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->pipe(static fn ($c): array => array_values($c->all()));
    }

    public function teacherLinkError(int $teacherId, int $userId, int $schoolId): ?string
    {
        $teacher = DB::table(SchemaHelper::qualified('teachers', 'teachers').' as t')
            ->where('t.id', $teacherId)
            ->whereExists(fn ($s) => $s->selectRaw('1')->from(SchemaHelper::qualified('teachers', 'teacher_schools').' as ts')
                ->whereColumn('ts.teacher_id', 't.id')->where('ts.school_id', $schoolId))
            ->first(['t.id', 't.user_id']);
        if ($teacher === null) {
            return 'users.errors.teacher_not_found';
        }

        return $teacher->user_id !== null && (int) $teacher->user_id !== $userId ? 'users.errors.teacher_taken' : null;
    }

    public function linkTeacher(int $userId, ?int $teacherId): void
    {
        $table = SchemaHelper::qualified('teachers', 'teachers');
        DB::table($table)->where('user_id', $userId)->when($teacherId !== null, fn ($q) => $q->where('id', '!=', $teacherId))->update(['user_id' => null]);
        if ($teacherId !== null) {
            DB::table($table)->where('id', $teacherId)->update(['user_id' => $userId]);
        }
    }

    public function teachersWithoutAccount(int $schoolId, ?array $teacherIds): array
    {
        return DB::table(SchemaHelper::qualified('teachers', 'teachers').' as t')
            ->whereNull('t.user_id')
            ->whereNotNull('t.employee_code')
            ->whereExists(fn ($s) => $s->selectRaw('1')->from(SchemaHelper::qualified('teachers', 'teacher_schools').' as ts')
                ->whereColumn('ts.teacher_id', 't.id')->where('ts.school_id', $schoolId))
            ->when($teacherIds !== null, fn ($q) => $q->whereIn('t.id', $teacherIds ?? []))
            ->orderBy('t.id')
            ->get(['t.id', 't.employee_code', 't.full_name', 't.first_name', 't.last_name'])
            ->map(static fn ($t): array => [
                'id' => (int) $t->id,
                'code' => (string) $t->employee_code,
                'name' => trim((string) ($t->full_name ?: trim($t->first_name.' '.$t->last_name))),
            ])
            ->pipe(static fn ($c): array => array_values($c->all()));
    }

    public function codedTeachersWithoutAccount(int $schoolId): array
    {
        return array_map(static fn (object $t): array => ['id' => (int) $t->id, 'code' => (string) $t->code, 'name' => (string) $t->name], DB::select("
            SELECT t.id, c.code, COALESCE(NULLIF(btrim(t.full_name), ''), btrim(t.first_name || ' ' || t.last_name)) AS name
            FROM security.id_codes c
            JOIN teachers.teachers t ON t.id = c.holder_id AND t.status = 1 AND t.user_id IS NULL
            WHERE c.school_id = ? AND c.holder_type = 2 AND c.status = 1
              AND EXISTS (SELECT 1 FROM teachers.teacher_schools ts WHERE ts.teacher_id = t.id AND ts.school_id = c.school_id)
            ORDER BY t.id", [$schoolId]));
    }
}
