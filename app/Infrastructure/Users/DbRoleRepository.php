<?php

namespace App\Infrastructure\Users;

use App\Database\SchemaHelper;
use App\Domain\Users\Repositories\RoleRepositoryInterface;
use Illuminate\Support\Facades\DB;

final class DbRoleRepository implements RoleRepositoryInterface
{
    private function roles(): string
    {
        return SchemaHelper::qualified('security', 'roles');
    }

    private function userRoles(): string
    {
        return SchemaHelper::qualified('security', 'user_roles');
    }

    public function find(int $roleId): ?array
    {
        $row = DB::table($this->roles())->where('id', $roleId)->first(['id', 'code', 'name', 'description', 'is_system', 'is_active']);

        return $row === null ? null : [
            'id' => (int) $row->id,
            'code' => (string) $row->code,
            'name' => (string) $row->name,
            'description' => $row->description,
            'is_system' => (bool) $row->is_system,
            'is_active' => (bool) $row->is_active,
        ];
    }

    public function idByCode(string $code): ?int
    {
        $id = DB::table($this->roles())->where('code', $code)->value('id');

        return $id === null ? null : (int) $id;
    }

    public function nameTaken(string $name, ?int $exceptRoleId): bool
    {
        return DB::table($this->roles())
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($exceptRoleId !== null, fn ($q) => $q->where('id', '!=', $exceptRoleId))
            ->exists();
    }

    public function create(string $code, string $name, ?string $description): int
    {
        return (int) DB::table($this->roles())->insertGetId([
            'code' => $code, 'name' => $name, 'description' => $description, 'is_system' => false, 'is_active' => true, 'updated_at' => now(),
        ]);
    }

    public function update(int $roleId, string $name, ?string $description): void
    {
        DB::table($this->roles())->where('id', $roleId)->update(['name' => $name, 'description' => $description, 'updated_at' => now()]);
    }

    public function setActive(array $roleIds, bool $active): void
    {
        DB::table($this->roles())->whereIn('id', $roleIds)->update(['is_active' => $active, 'updated_at' => now()]);
    }

    public function permissionCodes(int $roleId): array
    {
        return DB::table(SchemaHelper::qualified('security', 'role_permissions').' as rp')
            ->join(SchemaHelper::qualified('security', 'permissions').' as p', 'p.id', '=', 'rp.permission_id')
            ->where('rp.role_id', $roleId)
            ->orderBy('p.code')
            ->pluck('p.code')
            ->map(static fn ($c): string => (string) $c)
            ->pipe(static fn ($c): array => array_values($c->all()));
    }

    public function replacePermissions(int $roleId, array $codes): void
    {
        $table = SchemaHelper::qualified('security', 'role_permissions');
        $ids = DB::table(SchemaHelper::qualified('security', 'permissions'))->whereIn('code', $codes)->pluck('id')->map(static fn ($id): int => (int) $id)->pipe(static fn ($c): array => array_values($c->all()));
        DB::table($table)->where('role_id', $roleId)->when($ids !== [], fn ($q) => $q->whereNotIn('permission_id', $ids))->delete();
        if ($ids !== []) {
            DB::table($table)->insertOrIgnore(array_map(static fn (int $id): array => ['role_id' => $roleId, 'permission_id' => $id], $ids));
        }
        DB::table($this->roles())->where('id', $roleId)->update(['updated_at' => now()]);
    }

    public function activeAssignments(int $userId, int $schoolId): array
    {
        $today = now()->toDateString();

        return DB::table($this->userRoles().' as ur')
            ->join($this->roles().' as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)
            ->where(fn ($q) => $q->where('ur.school_id', $schoolId)->orWhereNull('ur.school_id'))
            ->where('ur.effective_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('ur.effective_to')->orWhere('ur.effective_to', '>=', $today))
            ->orderBy('ur.id')
            ->get(['ur.id', 'ur.role_id', 'r.code', 'ur.school_id'])
            ->map(static fn ($row): array => [
                'id' => (int) $row->id,
                'role_id' => (int) $row->role_id,
                'role_code' => (string) $row->code,
                'school_id' => $row->school_id === null ? null : (int) $row->school_id,
            ])
            ->pipe(static fn ($c): array => array_values($c->all()));
    }

    public function assign(int $userId, int $roleId, int $schoolId, string $from, int $actorId): void
    {
        DB::table($this->userRoles())->insert([
            'user_id' => $userId,
            'role_id' => $roleId,
            'school_id' => $schoolId,
            'directorate_id' => null,
            'effective_from' => $from,
            'effective_to' => null,
            'assigned_by' => $actorId,
            'created_at' => now(),
        ]);
    }

    /** A role given today and ended today keeps from = today, to = yesterday: never in force. */
    public function end(int $assignmentId, string $to, int $actorId): void
    {
        DB::table($this->userRoles())->where('id', $assignmentId)->whereNull('effective_to')->update(['effective_to' => $to, 'ended_by' => $actorId]);
        DB::table($this->userRoles())->where('id', $assignmentId)->where('effective_to', '>', $to)->update(['effective_to' => $to, 'ended_by' => $actorId]);
    }

    public function usersOfRoles(array $roleIds): array
    {
        return DB::table($this->userRoles())
            ->whereIn('role_id', $roleIds)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', now()->toDateString()))
            ->distinct()
            ->pluck('user_id')
            ->map(static fn ($id): int => (int) $id)
            ->pipe(static fn ($c): array => array_values($c->all()));
    }
}
