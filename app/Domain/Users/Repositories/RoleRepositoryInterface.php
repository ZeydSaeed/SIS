<?php

namespace App\Domain\Users\Repositories;

/** The roles (security.roles), their permissions and the users' dated role assignments (security.user_roles). */
interface RoleRepositoryInterface
{
    /** @return array{id: int, code: string, name: string, description: ?string, is_system: bool, is_active: bool}|null */
    public function find(int $roleId): ?array;

    public function idByCode(string $code): ?int;

    public function nameTaken(string $name, ?int $exceptRoleId): bool;

    public function create(string $code, string $name, ?string $description): int;

    public function update(int $roleId, string $name, ?string $description): void;

    /** @param  list<int>  $roleIds */
    public function setActive(array $roleIds, bool $active): void;

    /** @return list<string> */
    public function permissionCodes(int $roleId): array;

    /**
     * The role's permissions become exactly these (unknown codes are ignored).
     *
     * @param  list<string>  $codes
     */
    public function replacePermissions(int $roleId, array $codes): void;

    /**
     * The user's roles in force today in the school (or in every school: school_id empty).
     *
     * @return list<array{id: int, role_id: int, role_code: string, school_id: ?int}>
     */
    public function activeAssignments(int $userId, int $schoolId): array;

    public function assign(int $userId, int $roleId, int $schoolId, string $from, int $actorId): void;

    /** Ends an assignment on that day (kept for the history, never deleted). */
    public function end(int $assignmentId, string $to, int $actorId): void;

    /**
     * Every user holding one of the roles today (their permission caches are cleared after a role changes).
     *
     * @param  list<int>  $roleIds
     * @return list<int>
     */
    public function usersOfRoles(array $roleIds): array;
}
