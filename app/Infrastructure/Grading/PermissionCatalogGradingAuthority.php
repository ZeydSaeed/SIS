<?php

namespace App\Infrastructure\Grading;

use App\Application\Grading\Contracts\GradingAuthorityPort;
use App\Database\SchemaHelper;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\ValueObjects\GradingAbility;
use App\Models\User;
use App\Security\Authorization\Contracts\AuthorizationServiceInterface;
use App\Security\Authorization\Permission;
use App\Security\Authorization\SchoolScopeService;
use App\Security\Context\SchoolContext;
use Illuminate\Support\Facades\DB;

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
        $user = $this->user($userId);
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
        $user = $this->user($userId);
        if ($user === null || $this->schoolContext->id() !== $schoolId
            || ! in_array($schoolId, $this->schoolScope->allowedSchoolIds($user), true)) {
            return [...array_fill_keys(array_keys(self::MAP), false), GradingAbility::ApproveOwn->value => false];
        }
        $out = [];
        foreach (self::MAP as $ability => $permission) {
            $out[$ability] = $this->authorization->userHasPermission($user, $permission);
        }
        // Results staff see «نظام الدرجات» too (they calculate from it), without entering marks.
        $out['view'] = $out['view'] || $this->authorization->userHasPermission($user, Permission::RESULTS_VIEW);
        // «مدير النظام» approves the sheets he submits himself (owner's request, 2026-12-14, PD-031): the role, not a
        // permission — a permission would also be derived for every holder of the module's older grades.* codes.
        $out[GradingAbility::ApproveOwn->value] = $out['approve'] && $this->isSystemAdministrator($userId, $schoolId);

        return $out;
    }

    /** An active «مدير النظام» role of the user, for every school or for this one. */
    /**
     * The signed-in user is already loaded by the guard — reuse it rather than read `users` again on every check
     * (3–4 reads per «نظام الدرجات» request, 18-page-speed.mdc). Anyone else is read as before.
     */
    private function user(int $userId): ?User
    {
        $current = auth()->user();

        return $current instanceof User && $current->id === $userId ? $current : User::query()->find($userId);
    }

    private function isSystemAdministrator(int $userId, int $schoolId): bool
    {
        $today = now()->toDateString();

        return DB::table(SchemaHelper::qualified('security', 'user_roles').' as ur')
            ->join(SchemaHelper::qualified('security', 'roles').' as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)
            ->where('r.code', 'system_admin')
            ->where('r.is_active', true)
            ->where(static fn ($q) => $q->whereNull('ur.school_id')->orWhere('ur.school_id', $schoolId))
            ->where('ur.effective_from', '<=', $today)
            ->where(static fn ($q) => $q->whereNull('ur.effective_to')->orWhere('ur.effective_to', '>=', $today))
            ->exists();
    }
}
