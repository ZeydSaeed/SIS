<?php

namespace App\Infrastructure\Users;

use App\Application\Users\Contracts\AccountSecurityPort;
use App\Application\Users\Contracts\PermissionCatalogPort;
use App\Security\Authorization\PermissionCatalog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

/** Laravel's hasher and the per-user access caches (DatabaseAuthorizationService, SchoolScopeService); the catalog. */
final class LaravelAccountSecurity implements AccountSecurityPort, PermissionCatalogPort
{
    public function hash(string $password): string
    {
        return Hash::make($password);
    }

    public function forgetAccess(array $userIds): void
    {
        foreach (array_unique($userIds) as $id) {
            Cache::forget("security.permissions.user.{$id}");
            Cache::forget("security.schools.user.{$id}");
        }
    }

    public function codes(): array
    {
        return PermissionCatalog::codes();
    }

    public function withBases(array $codes): array
    {
        return PermissionCatalog::withBases($codes);
    }
}
