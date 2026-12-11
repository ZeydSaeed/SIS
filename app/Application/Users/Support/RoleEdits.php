<?php

namespace App\Application\Users\Support;

use App\Domain\Users\Repositories\RoleRepositoryInterface;
use App\Domain\Users\Services\AdministratorGuard;

/**
 * Creating and renaming roles: the name rules, the administrator role kept as it is, and a new role that copies the
 * permissions of another one.
 */
final class RoleEdits
{
    public function __construct(
        private readonly RoleRepositoryInterface $roles,
    ) {}

    /** Why the role cannot be saved, or null. */
    public function error(?int $roleId, string $name, string $description, ?int $copyFromRoleId): ?string
    {
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100 || mb_strlen($description) > 500) {
            return 'users.errors.role_name_invalid';
        }
        $existing = $roleId === null ? null : $this->roles->find($roleId);
        if ($roleId !== null) {
            return $this->existingRoleError($existing)
                ?? ($this->roles->nameTaken($name, $roleId) ? 'users.errors.role_name_taken' : null);
        }
        if ($this->roles->nameTaken($name, null)) {
            return 'users.errors.role_name_taken';
        }

        return $copyFromRoleId !== null && $this->roles->find($copyFromRoleId) === null ? 'users.errors.role_not_found' : null;
    }

    /** Creates the role (copying permissions when asked) or renames it; returns its id. Inside the caller's transaction. */
    public function save(?int $roleId, string $name, string $description, ?int $copyFromRoleId): int
    {
        $text = $description === '' ? null : $description;
        if ($roleId !== null) {
            $this->roles->update($roleId, $name, $text);

            return $roleId;
        }
        $copy = $copyFromRoleId === null ? [] : $this->roles->permissionCodes($copyFromRoleId);
        $newId = $this->roles->create('custom_'.bin2hex(random_bytes(5)), $name, $text);
        if ($copy !== []) {
            $this->roles->replacePermissions($newId, $copy);
        }

        return $newId;
    }

    /** @param  array<string, mixed>|null  $role */
    private function existingRoleError(?array $role): ?string
    {
        if ($role === null) {
            return 'users.errors.role_not_found';
        }

        return $role['code'] === AdministratorGuard::ADMIN_ROLE ? 'users.errors.admin_role_fixed' : null;
    }
}
