<?php

namespace App\Application\Users\Contracts;

/** What the «المستخدمون والصلاحيات» pages show (read only; filtered and paged on the server). */
interface UsersReadPort
{
    /** @return array<string, int> the home's and the rail's counts */
    public function overview(int $schoolId): array;

    /**
     * @param  array{status?: list<int>|null, role_id?: list<int>|null, kind?: list<int>|null, search?: string|null}  $filters
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function users(int $schoolId, array $filters, int $page, int $perPage): array;

    /** @return list<array<string, mixed>> every role with its holders and permission counts */
    public function roles(int $schoolId): array;

    /** @return list<array{id: int, name: string, branch_id: int, branch: string}> the school's active departments (PD-018) */
    public function departments(int $schoolId): array;

    /** @return list<string> */
    public function rolePermissions(int $roleId): array;

    /** @return array{modules: list<array<string, mixed>>, permissions: list<array<string, mixed>>} the catalog with how many roles hold each */
    public function catalog(): array;

    /**
     * @param  array{account?: list<int>|null, search?: string|null}  $filters
     * @return list<array<string, mixed>> the school's teachers with their account, if any
     */
    public function teachers(int $schoolId, array $filters): array;

    /**
     * @param  array{kind?: list<int>|null, search?: string|null}  $filters
     * @return array{rows: list<array<string, mixed>>, total: int} the security events of accounts, roles and permissions
     */
    public function activity(int $schoolId, array $filters, int $page, int $perPage): array;
}
