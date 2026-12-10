<?php

namespace Tests\Feature\Database\PostgreSql;

use App\Database\SchemaHelper;
use App\Models\User;
use Database\Seeders\SecurityPermissionSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSecurity;
use Tests\Support\Database\PostgreSqlIntegrationTestCase;

/** «المستخدمون والصلاحيات» (owner's request, 2026-12-09 — PD-013..PD-017). */
final class UsersPagesPostgreSqlTest extends PostgreSqlIntegrationTestCase
{
    use InteractsWithSecurity;

    private int $key = 0;

    /** @return array{school: int, year: int, admin: User} */
    private function scene(string $tag): array
    {
        $school = $this->createSchool('SCH-USR-'.$tag, 'Users School '.$tag);
        $year = $this->createAcademicYear('AY-USR-'.$tag);
        $admin = User::factory()->create(['name' => 'Admin '.$tag]);
        $seeder = app(SecurityPermissionSeeder::class);
        $seeder->run();
        $seeder->assignRole($admin, 'system_admin', $school);

        return ['school' => $school, 'year' => $year, 'admin' => $admin];
    }

    private function as(User $user, int $school): self
    {
        return $this->actingAs($user)->withSession(['current_school_id' => $school]);
    }

    /** @param  array<string, mixed>  $data */
    private function write(User $user, int $school, string $url, array $data): \Illuminate\Testing\TestResponse
    {
        return $this->as($user, $school)->from('/users/list')->post($url, $data, ['X-Idempotency-Key' => 'usr-'.(++$this->key)]);
    }

    private function teacher(int $school, int $year, string $code, string $name): int
    {
        $id = (int) DB::table(SchemaHelper::qualified('teachers', 'teachers'))->insertGetId([
            'employee_code' => $code, 'first_name' => $name, 'last_name' => 'T', 'full_name' => $name, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::statement("SELECT set_config('app.current_school_id', ?, true)", [(string) $school]);
        DB::table(SchemaHelper::qualified('teachers', 'teacher_schools'))->insert([
            'teacher_id' => $id, 'school_id' => $school, 'academic_year_id' => $year, 'is_primary' => true, 'created_at' => now(),
        ]);

        return $id;
    }

    #[Test]
    public function every_page_opens_for_the_administrator_and_is_refused_without_the_permission(): void
    {
        ['school' => $school, 'admin' => $admin] = $this->scene('A');

        $this->as($admin, $school)->get('/users')->assertOk()->assertInertia(fn (Assert $p) => $p->component('users/index')->where('usersShell.abilities.create', true)->has('usersShell.counts.users'));
        $this->as($admin, $school)->get('/users/list')->assertOk()->assertInertia(fn (Assert $p) => $p->component('users/list')->where('paging.total', 1)->where('users.0.id', $admin->id));
        $this->as($admin, $school)->get('/users/roles')->assertOk()->assertInertia(fn (Assert $p) => $p->component('users/roles')->has('catalog.permissions'));
        $this->as($admin, $school)->get('/users/permissions')->assertOk()->assertInertia(fn (Assert $p) => $p->component('users/permissions'));
        $this->as($admin, $school)->get('/users/teachers')->assertOk()->assertInertia(fn (Assert $p) => $p->component('users/teachers'));
        $this->as($admin, $school)->get('/users/activity')->assertOk()->assertInertia(fn (Assert $p) => $p->component('users/activity'));

        $teacherManager = User::factory()->create();
        app(SecurityPermissionSeeder::class)->grantTeachersManager($teacherManager, $school);
        $this->as($teacherManager, $school)->get('/users/list')->assertForbidden();
        $this->as($teacherManager, $school)->from('/users/list')->post('/users/accounts', ['name' => 'X', 'username' => 'xx1', 'password' => 'Secret123'], ['X-Idempotency-Key' => 'k-x'])
            ->assertForbidden();
    }

    #[Test]
    public function an_account_is_created_signs_in_by_username_and_a_stopped_account_cannot(): void
    {
        ['school' => $school, 'admin' => $admin] = $this->scene('B');
        $teacherRole = (int) DB::table(SchemaHelper::qualified('security', 'roles'))->where('code', 'teacher')->value('id');

        $this->write($admin, $school, '/users/accounts', [
            'name' => 'سعاد الكاتبة', 'username' => 'Suad.K', 'email' => 'suad@example.test', 'phone' => '0770 123 4567',
            'staff_code' => 'u-100', 'password' => 'Secret123', 'must_change_password' => false, 'role_ids' => [$teacherRole],
        ])->assertSessionHas('success');
        $user = User::query()->where('username', 'suad.k')->firstOrFail();
        $this->assertSame('07701234567', $user->phone);
        $this->assertSame('U-100', $user->staff_code);
        $this->assertTrue(DB::table(SchemaHelper::qualified('security', 'user_roles'))->where(['user_id' => $user->id, 'role_id' => $teacherRole, 'school_id' => $school])->exists());

        // The same username in other letters is taken; a weak password is refused.
        $this->write($admin, $school, '/users/accounts', ['name' => 'Other', 'username' => 'SUAD.K', 'password' => 'Secret123'])->assertSessionHas('error', 'users.errors.username_taken');
        $this->write($admin, $school, '/users/accounts', ['name' => 'Other', 'username' => 'other1', 'password' => 'short'])->assertSessionHas('error', 'users.errors.password_weak');

        Auth::logout();
        $this->post('/login', ['email' => 'SUAD.K', 'password' => 'Secret123'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
        Auth::logout();

        $this->write($admin, $school, '/users/accounts/status', ['user_ids' => [$user->id], 'status' => 2])->assertSessionHas('success');
        Auth::logout();
        $this->post('/login', ['email' => 'suad.k', 'password' => 'Secret123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    #[Test]
    public function the_administrator_cannot_stop_themself_nor_end_the_last_administrator_role(): void
    {
        ['school' => $school, 'admin' => $admin] = $this->scene('C');
        $adminRole = (int) DB::table(SchemaHelper::qualified('security', 'roles'))->where('code', 'system_admin')->value('id');

        $this->write($admin, $school, '/users/accounts/status', ['user_ids' => [$admin->id], 'status' => 2])->assertSessionHas('error', 'users.errors.self_stop');
        $this->write($admin, $school, '/users/accounts/roles', ['user_ids' => [$admin->id], 'remove_role_ids' => [$adminRole]])->assertSessionHas('error', 'users.errors.self_admin');
        $this->write($admin, $school, '/users/roles/status', ['role_ids' => [$adminRole], 'active' => false])->assertSessionHas('error', 'users.errors.admin_role_fixed');
        $this->write($admin, $school, "/users/roles/{$adminRole}/permissions", ['codes' => []])->assertSessionHas('error', 'users.errors.admin_role_fixed');
        $this->assertSame(1, (int) DB::table('users')->where('id', $admin->id)->value('status'));
    }

    #[Test]
    public function the_teachers_get_stopped_accounts_with_their_code_and_the_teacher_role(): void
    {
        ['school' => $school, 'year' => $year, 'admin' => $admin] = $this->scene('D');
        $first = $this->teacher($school, $year, 'T7SY-VU78', 'أحمد');
        $second = $this->teacher($school, $year, 'TWA5-B8G8', 'سالم');

        $this->write($admin, $school, '/users/teacher-accounts', [])->assertSessionHas('success', 'users.flash.teacher_accounts?count=2');
        $userId = (int) DB::table(SchemaHelper::qualified('teachers', 'teachers'))->where('id', $first)->value('user_id');
        $account = DB::table('users')->where('id', $userId)->first(['username', 'staff_code', 'status', 'must_change_password', 'email']);
        $this->assertSame('t7sy-vu78', $account->username);
        $this->assertSame('T7SY-VU78', $account->staff_code);
        $this->assertSame(2, (int) $account->status);
        $this->assertTrue((bool) $account->must_change_password);
        $this->assertNull($account->email);
        $this->assertNotNull(DB::table(SchemaHelper::qualified('teachers', 'teachers'))->where('id', $second)->value('user_id'));
        // Again: nothing left to create.
        $this->write($admin, $school, '/users/teacher-accounts', [])->assertSessionHas('error', 'users.errors.no_teachers_without_account');

        // The administrator activates one and gives it a temporary password, shown once; it must be changed first.
        $this->write($admin, $school, '/users/accounts/status', ['user_ids' => [$userId], 'status' => 1])->assertSessionHas('success');
        $response = $this->write($admin, $school, '/users/accounts/password', ['user_ids' => [$userId], 'must_change_password' => true])->assertSessionHas('usersSecrets');
        $secret = $response->getSession()->get('usersSecrets')[0];
        $this->assertSame('t7sy-vu78', $secret['username']);
        $this->assertTrue(Hash::check($secret['password'], (string) DB::table('users')->where('id', $userId)->value('password')));

        Auth::logout();
        $this->post('/login', ['email' => 'T7SY-VU78', 'password' => $secret['password']])->assertRedirect();
        $this->get('/users')->assertRedirect(route('security.edit'));
        $confirm = $this->get(route('security.edit'));
        $this->assertNotSame(route('security.edit'), $confirm->headers->get('Location'));
    }

    #[Test]
    public function a_custom_role_gives_its_permissions_and_a_stopped_role_gives_nothing(): void
    {
        ['school' => $school, 'admin' => $admin] = $this->scene('E');
        $this->write($admin, $school, '/users/roles', ['name' => 'مراقب الحسابات'])->assertSessionHas('success');
        $roleId = (int) DB::table(SchemaHelper::qualified('security', 'roles'))->where('name', 'مراقب الحسابات')->value('id');
        $this->write($admin, $school, "/users/roles/{$roleId}/permissions", ['codes' => ['security.users.view', 'nope.unknown']])->assertSessionHas('error', 'users.errors.permission_unknown');
        $this->write($admin, $school, "/users/roles/{$roleId}/permissions", ['codes' => ['security.users.view']])->assertSessionHas('success');

        $viewer = User::factory()->create();
        $this->write($admin, $school, '/users/accounts/roles', ['user_ids' => [$viewer->id], 'add_role_ids' => [$roleId]])->assertSessionHas('success');
        $this->as($viewer, $school)->get('/users/list')->assertOk();
        $this->as($viewer, $school)->get('/users/roles')->assertForbidden();

        $this->write($admin, $school, '/users/roles/status', ['role_ids' => [$roleId], 'active' => false])->assertSessionHas('success');
        $this->as($viewer, $school)->get('/users/list')->assertForbidden();

        // The ended role stays in the history with its end date.
        $this->write($admin, $school, '/users/accounts/roles', ['user_ids' => [$viewer->id], 'remove_role_ids' => [$roleId]])->assertSessionHas('success');
        $this->assertNotNull(DB::table(SchemaHelper::qualified('security', 'user_roles'))->where(['user_id' => $viewer->id, 'role_id' => $roleId])->value('effective_to'));
        $this->as($admin, $school)->get('/users/activity')->assertOk()->assertInertia(fn (Assert $p) => $p->where('events.0.actor', $admin->name));
    }
}
