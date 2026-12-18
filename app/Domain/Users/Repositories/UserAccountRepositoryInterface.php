<?php

namespace App\Domain\Users\Repositories;

/** The user accounts (public.users) and their link to a teacher record — writes and the checks the writes need. */
interface UserAccountRepositoryInterface
{
    /** @return array{id: int, name: string, email: ?string, username: ?string, phone: ?string, staff_code: ?string, status: int}|null */
    public function find(int $userId): ?array;

    /** Whether another account already uses this value (`username`, `email` or `staff_code`; case-insensitive). */
    public function isTaken(string $field, string $value, ?int $exceptUserId): bool;

    /** @param  array<string, mixed>  $fields */
    public function create(array $fields): int;

    /** @param  array<string, mixed>  $fields */
    public function update(int $userId, array $fields): void;

    /** @param  list<int>  $userIds */
    public function setStatus(array $userIds, int $status, int $actorId): void;

    public function setPassword(int $userId, string $hash, bool $mustChange, int $actorId): void;

    /** Signs the account out everywhere (its sessions and API tokens). */
    public function endSessions(int $userId): void;

    /**
     * Whether every account belongs to the school: a role in it, a teacher record in it, or no role and no teacher
     * at all (a new account not placed yet).
     *
     * @param  list<int>  $userIds
     */
    public function allInSchool(array $userIds, int $schoolId): bool;

    /**
     * The departments («الاختصاص / القسم») of the school among the given ids (PD-018).
     *
     * @param  list<int>  $departmentIds
     * @return list<int>
     */
    public function departmentsInSchool(array $departmentIds, int $schoolId): array;

    /**
     * Binds the account to these departments of the school (PD-018): its other departments of the school are
     * dropped, its departments of other schools kept. An empty list frees it (the whole school again).
     *
     * @param  list<int>  $departmentIds
     */
    public function replaceDepartments(int $userId, int $schoolId, array $departmentIds): void;

    /** @return list<int> the active accounts holding the administrator role today */
    public function activeAdminIds(string $adminRoleCode): array;

    /** Why the teacher cannot be linked to the account (another account has it, or not in the school), or null. */
    public function teacherLinkError(int $teacherId, int $userId, int $schoolId): ?string;

    /** Links the account to the teacher record (null: the account's link is removed). */
    public function linkTeacher(int $userId, ?int $teacherId): void;

    /**
     * The school's teachers without an account (all of them, or only the given ones).
     *
     * @param  list<int>|null  $teacherIds
     * @return list<array{id: int, code: string, name: string}>
     */
    public function teachersWithoutAccount(int $schoolId, ?array $teacherIds): array;

    /**
     * «البوابات الأكاديمية» (DEC-086): the school's active teachers holding an active teacher ID code and no linked
     * account — the code is the registry's active one.
     *
     * @return list<array{id: int, code: string, name: string}>
     */
    public function codedTeachersWithoutAccount(int $schoolId): array;

}
