<?php

namespace App\Infrastructure\Results;

use App\Application\Results\Contracts\ResultsSettingsAuthorityPort;
use App\Models\User;
use App\Security\Authorization\Contracts\AuthorizationServiceInterface;
use App\Security\Authorization\Permission;
use App\Security\Authorization\SchoolScopeService;
use App\Security\Context\SchoolContext;

/** The results settings follow results.finalize, in the request's school and inside the user's school scope. */
final class PermissionCatalogResultsSettingsAuthority implements ResultsSettingsAuthorityPort
{
    public function __construct(
        private readonly SchoolContext $schoolContext,
        private readonly AuthorizationServiceInterface $authorization,
        private readonly SchoolScopeService $schoolScope,
    ) {}

    public function mayChange(int $userId, int $schoolId): bool
    {
        $user = User::query()->find($userId);

        return $user !== null
            && $this->schoolContext->id() === $schoolId
            && in_array($schoolId, $this->schoolScope->allowedSchoolIds($user), true)
            && $this->authorization->userHasPermission($user, Permission::RESULTS_FINALIZE);
    }
}
