<?php

namespace App\Security\Authorization;

use App\Database\SchemaHelper;
use App\Models\User;
use App\Security\Authorization\Contracts\AuthorizationServiceInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class DatabaseAuthorizationService implements AuthorizationServiceInterface
{
    public const CACHE_PREFIX = 'security.permissions.user.';

    /**
     * Performance (2026-12-17): the user's permission codes held for the request. Every `can()` used to read the cache
     * store again — with the database cache, one query per check (26–35 per page measured). Cleared when the cache key
     * is written, forgotten or flushed (SecurityServiceProvider listens) and before every queued job.
     *
     * @var array<int, list<string>>
     */
    private array $memo = [];

    public function userHasPermission(User $user, string $permissionCode): bool
    {
        return in_array($permissionCode, $this->permissionsFor($user), true);
    }

    /**
     * @return list<string>
     */
    public function permissionsFor(User $user): array
    {
        if (isset($this->memo[$user->id])) {
            return $this->memo[$user->id];
        }
        $codes = Cache::remember(
            self::CACHE_PREFIX.$user->id,
            now()->addMinutes(5),
            fn (): array => $this->loadPermissions($user),
        );

        return $this->memo[$user->id] = $codes;
    }

    /** Drops the request memo: of one user, or of everyone (null). */
    public function forgetMemo(?int $userId = null): void
    {
        if ($userId === null) {
            $this->memo = [];

            return;
        }
        unset($this->memo[$userId]);
    }

    /**
     * @return list<string>
     */
    private function loadPermissions(User $user): array
    {
        $rolesTable = SchemaHelper::qualified('security', 'roles');
        $permissionsTable = SchemaHelper::qualified('security', 'permissions');
        $rolePermissionsTable = SchemaHelper::qualified('security', 'role_permissions');
        $userRolesTable = SchemaHelper::qualified('security', 'user_roles');

        if (! $this->tablesExist([$rolesTable, $permissionsTable, $rolePermissionsTable, $userRolesTable])) {
            return [];
        }

        $today = now()->toDateString();
        // «المستخدمون والصلاحيات» (2026-12-09): an inactive account holds nothing, and a stopped role gives nothing.
        $accountState = DB::getSchemaBuilder()->hasColumn($rolesTable, 'is_active');
        if ($accountState && (int) (DB::table('users')->where('id', $user->id)->value('status') ?? 1) !== 1) {
            return [];
        }

        /** @var list<string> */
        return DB::table($permissionsTable.' as p')
            ->join($rolePermissionsTable.' as rp', 'rp.permission_id', '=', 'p.id')
            ->join($userRolesTable.' as ur', 'ur.role_id', '=', 'rp.role_id')
            ->when($accountState, fn ($q) => $q->join($rolesTable.' as r', 'r.id', '=', 'ur.role_id')->where('r.is_active', true))
            ->where('ur.user_id', $user->id)
            ->where('ur.effective_from', '<=', $today)
            ->where(function ($query) use ($today): void {
                $query->whereNull('ur.effective_to')
                    ->orWhere('ur.effective_to', '>=', $today);
            })
            ->distinct()
            ->orderBy('p.code')
            ->pluck('p.code')
            ->all();
    }

    /**
     * @param  list<string>  $tables
     */
    private function tablesExist(array $tables): bool
    {
        foreach ($tables as $table) {
            if (! DB::getSchemaBuilder()->hasTable($table)) {
                return false;
            }
        }

        return true;
    }
}
