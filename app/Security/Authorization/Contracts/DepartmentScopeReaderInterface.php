<?php

namespace App\Security\Authorization\Contracts;

/** Which departments bind a user in a school (`security.scopes`, scope_type `department`) — PD-018. */
interface DepartmentScopeReaderInterface
{
    public const SCOPE_TYPE = 'department';

    /**
     * null = not bound (no department scope, or «مدير النظام»); a list (possibly empty) = only these departments of the
     * school — a user bound to departments of another school only sees nothing here.
     *
     * @return list<int>|null
     */
    public function departmentsOf(int $userId, int $schoolId): ?array;
}
