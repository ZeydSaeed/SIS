<?php

namespace App\Http\Controllers\Committee;

use App\Application\Committee\Contracts\CommitteeReadPort;
use App\Http\Controllers\Controller;
use App\Http\Support\AcademicYearContextResolver;
use App\Models\User;
use App\Security\Authorization\Contracts\AuthorizationServiceInterface;
use App\Security\Context\DepartmentScope;
use App\Security\Context\SchoolContext;
use Illuminate\Http\Request;

/** The shared part of the «اللجنة الامتحانية» controllers: the school, the year, the actor, the abilities and the shell. */
abstract class CommitteeController extends Controller
{
    /** The page abilities (catalog permissions); the UI hides what the user may not do, the server re-checks. */
    private const ABILITIES = [
        'view' => 'committee.view',
        'manage' => 'committee.manage',
        'monitor' => 'committee.monitor',
        'audit' => 'committee.audit',
        'approve' => 'committee.approve',
        'return' => 'committee.return',
        'deadlines' => 'committee.deadlines',
        'extensions' => 'committee.extensions',
        'notify' => 'committee.notify',
        'reports' => 'committee.reports',
        // «نظام الدرجات» approves and returns the sheets (its own check: grades.finalize).
        'finalize' => 'grades.finalize',
    ];

    public function __construct(
        protected readonly CommitteeReadPort $reads,
        protected readonly SchoolContext $schoolContext,
        protected readonly AcademicYearContextResolver $years,
        protected readonly AuthorizationServiceInterface $authorization,
    ) {}

    protected function schoolId(): int
    {
        return $this->schoolContext->requireId();
    }

    protected function yearId(Request $request): int
    {
        $year = $this->years->resolve($request->filled('academic_year_id') ? (int) $request->input('academic_year_id') : null, $request);
        abort_if($year === null, 404);

        return $year;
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

    /** @return array{counts: array<string, int>, abilities: array<string, bool>, yearId: int} */
    protected function shell(Request $request, int $yearId): array
    {
        return ['counts' => $this->reads->overview($this->schoolId(), $yearId, $this->departments()), 'abilities' => $this->abilities($request), 'yearId' => $yearId];
    }

    /** @return list<int>|null a department-bound user's departments (PD-018); null = the whole school */
    protected function departments(): ?array
    {
        return app(DepartmentScope::class)->ids();
    }

    /** @return list<int>|null */
    protected static function idList(Request $request, string $key): ?array
    {
        $raw = $request->query($key);
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);
        $ids = array_values(array_unique(array_filter(array_map(static fn ($v): int => is_numeric($v) ? (int) $v : 0, $parts), static fn (int $v): bool => $v > 0)));

        return $ids === [] ? null : array_slice($ids, 0, 200);
    }

    protected static function perPage(Request $request, int $default = 25): int
    {
        return max(5, min(100, is_numeric($request->query('per_page')) ? (int) $request->query('per_page') : $default));
    }
}
