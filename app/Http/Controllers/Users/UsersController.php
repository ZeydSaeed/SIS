<?php

namespace App\Http\Controllers\Users;

use App\Application\Users\Queries\UsersQueries;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Security\Authorization\Contracts\AuthorizationServiceInterface;
use App\Security\Context\SchoolContext;
use Illuminate\Http\Request;

/** The shared part of the «المستخدمون والصلاحيات» controllers: the school, the actor, the abilities and the shell. */
abstract class UsersController extends Controller
{
    /** The page abilities (each a permission of the catalog) — the UI hides what the user may not do; the server re-checks. */
    private const ABILITIES = [
        'view' => 'security.users.view',
        'create' => 'security.users.create',
        'update' => 'security.users.update',
        'status' => 'security.users.status',
        'password' => 'security.users.password',
        'roles' => 'security.users.roles',
        'link_teacher' => 'security.users.link_teacher',
        'sessions' => 'security.users.sessions',
        'export' => 'security.users.export',
        'roles_view' => 'security.roles.view',
        'roles_manage' => 'security.roles.manage',
        'roles_permissions' => 'security.roles.permissions',
        'audit' => 'security.audit.view',
    ];

    public function __construct(
        protected readonly UsersQueries $queries,
        protected readonly SchoolContext $schoolContext,
        protected readonly AuthorizationServiceInterface $authorization,
    ) {}

    protected function schoolId(): int
    {
        return $this->schoolContext->requireId();
    }

    protected function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /** @return array<string, bool> */
    protected function abilities(Request $request): array
    {
        $user = $this->actor($request);

        return array_map(fn (string $code): bool => $this->authorization->userHasPermission($user, $code), self::ABILITIES);
    }

    /** @return array{counts: array<string, int>, abilities: array<string, bool>} */
    protected function shell(Request $request): array
    {
        return ['counts' => $this->queries->reads()->overview($this->schoolId()), 'abilities' => $this->abilities($request)];
    }

    /** @return list<int>|null */
    protected static function idList(Request $request, string $key): ?array
    {
        $raw = $request->query($key);
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);
        $ids = array_values(array_unique(array_filter(array_map(static fn ($v): int => is_numeric($v) ? (int) $v : 0, $parts), static fn (int $v): bool => $v > 0)));

        return $ids === [] ? null : array_slice($ids, 0, 100);
    }
}
