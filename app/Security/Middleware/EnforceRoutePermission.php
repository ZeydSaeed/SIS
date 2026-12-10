<?php

namespace App\Security\Middleware;

use App\Database\SchemaHelper;
use App\Models\User;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use App\Security\Authorization\Contracts\AuthorizationServiceInterface;
use App\Security\Authorization\PermissionCatalog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The fine permission of each action (PermissionCatalog::ROUTES), checked before the route's own checks — which still
 * run: this only ever takes an action away. A guest passes (the route's `auth` decides); a route outside the map
 * passes unchanged.
 */
final class EnforceRoutePermission
{
    /** The permission codes in the database (cached briefly; the seeder clears it when it adds codes). */
    public const SEEDED_CACHE_KEY = 'security.permissions.seeded_codes';

    public function __construct(
        private readonly AuthorizationServiceInterface $authorization,
        private readonly SecurityAuditLoggerInterface $securityAudit,
    ) {}

    /** @return list<string> */
    private static function seededCodes(): array
    {
        return Cache::remember(self::SEEDED_CACHE_KEY, now()->addMinutes(5), static function (): array {
            $table = SchemaHelper::qualified('security', 'permissions');

            /** @var list<string> */
            return DB::getSchemaBuilder()->hasTable($table) ? DB::table($table)->pluck('code')->all() : [];
        });
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('security.fine_permissions', true)) {
            return $next($request);
        }
        $permission = PermissionCatalog::routePermission($request->route()?->getName());
        // A permission not seeded yet (the catalog is newer than the database) cannot have been granted to anyone:
        // the route keeps its own checks until `db:seed --class=SecurityPermissionSeeder` runs.
        if ($permission === null || ! in_array($permission, self::seededCodes(), true)) {
            return $next($request);
        }
        $user = $request->user() ?? ($request->is('api/*') ? $request->user('sanctum') : null);
        if (! $user instanceof User || $this->authorization->userHasPermission($user, $permission)) {
            return $next($request);
        }

        $this->securityAudit->record(
            SecurityEventType::PolicyBlock,
            'security.route_permission',
            'denied',
            $user,
            $request->route()?->getName(),
            ['permission' => $permission],
        );
        $name = collect(PermissionCatalog::definitions())->firstWhere('code', $permission)['name'] ?? $permission;

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'message' => 'ليست لديك صلاحية: '.$name,
                'error_code' => 'security.permission_denied',
                'permission' => $permission,
            ], 403);
        }
        if ($request->header('X-Inertia') && ! $request->isMethod('GET')) {
            // A form or button: back to the page with the reason (the page shows its error bar).
            return back()->withErrors(['permission' => 'ليست لديك صلاحية: '.$name])->setStatusCode(303);
        }

        return Inertia::render('errors/school-context', [
            'message' => 'ليست لديك صلاحية «'.$name.'». اطلب من مدير النظام إضافتها إلى أحد أدوارك.',
        ])->toResponse($request)->setStatusCode(403);
    }
}
