<?php

namespace App\Console\Commands;

use App\Database\SchemaHelper;
use App\Models\User;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use Database\Seeders\SecurityPermissionSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Gives a user a role from the command line (2026-12-09) — how the first system administrator is made, before
 * anyone can open «المستخدمون». Seeds the permission catalog first; additive (an existing grant stays as it is).
 *
 * php artisan sis:grant-role {user : id or email} {role=system_admin} [--school=]
 */
class GrantRoleCommand extends Command
{
    protected $signature = 'sis:grant-role
                            {user : The user id or email}
                            {role=system_admin : The role code}
                            {--school= : Limit the role to one school id (default: every school)}';

    protected $description = 'Grant a security role to a user (the permission catalog is seeded first)';

    public function handle(SecurityPermissionSeeder $seeder, SecurityAuditLoggerInterface $audit): int
    {
        $key = (string) $this->argument('user');
        $user = ctype_digit($key) ? User::query()->find((int) $key) : User::query()->where('email', $key)->first();
        if ($user === null) {
            $this->error("No user «{$key}».");

            return self::FAILURE;
        }
        $role = (string) $this->argument('role');
        $seeder->run();
        if (! DB::table(SchemaHelper::qualified('security', 'roles'))->where('code', $role)->exists()) {
            $this->error("No role «{$role}».");

            return self::FAILURE;
        }
        $school = $this->option('school');
        $seeder->assignRole($user, $role, is_numeric($school) ? (int) $school : null);
        Cache::forget("security.permissions.user.{$user->id}");
        $audit->record(SecurityEventType::PrivilegeChanged, 'security.role.grant', 'success', null, "user:{$user->id}", ['role' => $role, 'via' => 'console']);
        $this->info("«{$role}» granted to {$user->name} (#{$user->id}).");

        return self::SUCCESS;
    }
}
