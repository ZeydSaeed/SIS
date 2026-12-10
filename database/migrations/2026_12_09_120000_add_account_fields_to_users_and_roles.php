<?php

use App\Database\SchemaHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «المستخدمون والصلاحيات» (owner's request, 2026-12-09 — PD-013..PD-015): the account fields of a user and the
 * state of a role. Additive: every existing user stays active and keeps its email.
 *
 *  - users: username (case-insensitive unique), mobile, staff code (الرقم التعريفي, unique), status (1 active /
 *    2 inactive), must_change_password, last_login_at, updated_by; email may be empty (a teacher account has none).
 *  - security.roles: is_active (a role is stopped, never deleted — its history stays), updated_at.
 *  - security.user_roles: assigned_by / ended_by (who gave and who ended a role; the dates already exist).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('username', 50)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('staff_code', 30)->nullable();
            $table->smallInteger('status')->default(1);
            $table->boolean('must_change_password')->default(false);
            $table->timestamp('last_login_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('email')->nullable()->change();
        });

        $roles = SchemaHelper::qualified('security', 'roles');
        Schema::table($roles, function (Blueprint $table): void {
            $table->boolean('is_active')->default(true);
            $table->timestamp('updated_at')->nullable();
        });

        $userRoles = SchemaHelper::qualified('security', 'user_roles');
        Schema::table($userRoles, function (Blueprint $table): void {
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
        });

        if (SchemaHelper::isPostgreSql()) {
            // Sign-in and the uniqueness checks compare usernames without case («T7SY-VU78» = «t7sy-vu78»).
            DB::statement('CREATE UNIQUE INDEX users_username_lower_unique ON users (LOWER(username)) WHERE username IS NOT NULL');
            DB::statement('CREATE UNIQUE INDEX users_staff_code_upper_unique ON users (UPPER(staff_code)) WHERE staff_code IS NOT NULL');
            DB::statement('ALTER TABLE users ADD CONSTRAINT users_status_check CHECK (status IN (1, 2))');
            // The users page filters by state.
            DB::statement('CREATE INDEX users_status_index ON users (status)');
        } else {
            Schema::table('users', function (Blueprint $table): void {
                $table->unique('username');
                $table->unique('staff_code');
                $table->index('status');
            });
        }
    }

    public function down(): void
    {
        if (SchemaHelper::isPostgreSql()) {
            DB::statement('DROP INDEX IF EXISTS users_username_lower_unique');
            DB::statement('DROP INDEX IF EXISTS users_staff_code_upper_unique');
            DB::statement('DROP INDEX IF EXISTS users_status_index');
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_status_check');
        }
        $userRoles = SchemaHelper::qualified('security', 'user_roles');
        Schema::table($userRoles, function (Blueprint $table): void {
            $table->dropConstrainedForeignId('assigned_by');
            $table->dropConstrainedForeignId('ended_by');
        });
        $roles = SchemaHelper::qualified('security', 'roles');
        Schema::table($roles, function (Blueprint $table): void {
            $table->dropColumn(['is_active', 'updated_at']);
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('updated_by');
            $table->dropColumn(['username', 'phone', 'staff_code', 'status', 'must_change_password', 'last_login_at']);
        });
    }
};
