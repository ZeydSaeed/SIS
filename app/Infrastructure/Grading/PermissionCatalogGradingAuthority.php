<?php

namespace App\Infrastructure\Grading;

use App\Application\Grading\Contracts\GradingAuthorityPort;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\ValueObjects\GradingAbility;
use App\Models\User;
use App\Security\Authorization\Contracts\AuthorizationServiceInterface;
use App\Security\Authorization\Permission;
use App\Security\Authorization\SchoolScopeService;
use App\Security\Context\SchoolContext;

/**
 * «نظام الدرجات» abilities on the existing permission catalog (no new codes — GRADING-SYSTEM-DESIGN §E). The command's
 * school must be the request's school context and inside the user's school scope.
 */
final class PermissionCatalogGradingAuthority implements GradingAuthorityPort
{
    private const MAP = [
        'view' => Permission::GRADES_VIEW,
        'enter_own' => Permission::GRADES_CREATE,
        'enter_any' => Permission::GRADES_ENTER_ANY,
        'approve' => Permission::GRADES_FINALIZE,
        'correct' => Permission::GRADES_CORRECT,
        'configure' => Permission::EXAM_TYPE_MANAGE,
        'propose' => Permission::GRADES_REVIEW_REQUEST,
        'decide' => Permission::GRADES_REVIEW_DECIDE,
        'calculate' => Permission::RESULTS_CALCULATE,
        'publish' => Permission::RESULTS_PUBLISH,
    ];

    public function __construct(
        private readonly SchoolContext $schoolContext,
        private readonly AuthorizationServiceInterface $authorization,
        private readonly SchoolScopeService $schoolScope,
    ) {}

    public function assertSchool(int $userId, int $schoolId): void
    {
        if ($this->schoolContext->id() !== $schoolId) {
            throw GradingException::forbidden();
        }
        $user = User::query()->find($userId);
        if ($user === null || ! in_array($schoolId, $this->schoolScope->allowedSchoolIds($user), true)) {
            throw GradingException::forbidden();
        }
    }

    public function allows(int $userId, int $schoolId, GradingAbility $ability): bool
    {
        return $this->abilities($userId, $schoolId)[$ability->value] ?? false;
    }

    public function abilities(int $userId, int $schoolId): array
    {
        $user = User::query()->find($userId);
        if ($user === null || $this->schoolContext->id() !== $schoolId
            || ! in_array($schoolId, $this->schoolScope->allowedSchoolIds($user), true)) {
            return array_fill_keys(array_keys(self::MAP), false);
        }
        $out = [];
        foreach (self::MAP as $ability => $permission) {
            $out[$ability] = $this->authorization->userHasPermission($user, $permission);
        }
        // Results staff see «نظام الدرجات» too (they calculate from it), without entering marks.
        $out['view'] = $out['view'] || $this->authorization->userHasPermission($user, Permission::RESULTS_VIEW);

        return $out;
    }
}
