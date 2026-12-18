<?php

namespace App\Infrastructure\Organization;

use App\Application\Organization\Contracts\PageHeadingAuthorityPort;
use App\Models\User;
use App\Security\Authorization\Contracts\AuthorizationServiceInterface;
use App\Security\Authorization\PermissionCatalog;
use App\Security\Authorization\SchoolScopeService;
use App\Security\Context\SchoolContext;

/** «ترويسة الصفحات»: `organization.heading.manage` in the request's school, which must be inside the user's school scope. */
final class PermissionPageHeadingAuthority implements PageHeadingAuthorityPort
{
    public function __construct(
        private readonly SchoolContext $schoolContext,
        private readonly AuthorizationServiceInterface $authorization,
        private readonly SchoolScopeService $schoolScope,
    ) {}

    public function canEdit(int $userId, int $schoolId): bool
    {
        if ($this->schoolContext->id() !== $schoolId) {
            return false;
        }
        // The signed-in user is already loaded by the guard (18-page-speed.mdc); anyone else is read.
        $current = auth()->user();
        $user = $current instanceof User && $current->id === $userId ? $current : User::query()->find($userId);

        return $user !== null
            && in_array($schoolId, $this->schoolScope->allowedSchoolIds($user), true)
            && $this->authorization->userHasPermission($user, PermissionCatalog::PAGE_HEADING_MANAGE);
    }
}
