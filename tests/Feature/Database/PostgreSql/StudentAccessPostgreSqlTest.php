<?php

namespace Tests\Feature\Database\PostgreSql;

use App\Database\SchemaHelper;
use App\Models\User;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use App\Security\Authorization\PortalScopeType;
use Database\Seeders\SecurityPermissionSeeder;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSecurity;
use Tests\Support\Database\PostgreSqlIntegrationTestCase;

/**
 * «دخول الطلاب وعرض النتائج» (owner's request, 2026-12-07): every web sign-in is audited with «تذكّرني», a known
 * account's failure too; the page counts who signed in, who opened their results, IDs saved or forgotten, students
 * without an account — and lists them.
 */
final class StudentAccessPostgreSqlTest extends PostgreSqlIntegrationTestCase
{
    use InteractsWithSecurity;

    /** @return array{school: int, year: int, enrollments: list<int>, students: list<int>} */
    private function scene(): array
    {
        $school = $this->createSchool('SCH-SA', 'Student access');
        $year = $this->createAcademicYear('AY-SA');
        $class = (int) $this->createClassForSchool($school, $year)->id;
        $section = (int) $this->createSectionForClass($class)->id;
        $enrollments = [];
        $students = [];
        foreach (range(1, 3) as $i) {
            $e = $this->createActiveEnrollmentForSchool($school, $year);
            DB::table(SchemaHelper::qualified('enrollment', 'enrollments'))->where('id', $e->id)->update(['class_id' => $class, 'section_id' => $section]);
            $enrollments[] = (int) $e->id;
            $students[] = (int) DB::table(SchemaHelper::qualified('enrollment', 'enrollments'))->where('id', $e->id)->value('student_id');
        }

        return compact('school', 'year', 'enrollments', 'students');
    }

    /** A sign-in account of the student (portal student scope). */
    private function account(int $studentId): User
    {
        $user = User::factory()->create(['password' => bcrypt('secret-pass')]);
        DB::table(SchemaHelper::qualified('security', 'scopes'))->insert([
            'user_id' => $user->id, 'scope_type' => PortalScopeType::STUDENT, 'scope_id' => $studentId, 'created_at' => now(),
        ]);

        return $user;
    }

    private function viewer(int $school): User
    {
        $user = User::factory()->create();
        $seeder = app(SecurityPermissionSeeder::class);
        $seeder->grantResultsViewer($user, $school);
        $seeder->grantEnrollmentViewer($user, $school);

        return $user;
    }

    #[Test]
    public function sign_ins_and_result_views_make_the_figures_and_the_list(): void
    {
        $s = $this->scene();
        [$a, $b] = [$this->account($s['students'][0]), $this->account($s['students'][1])];

        // A: «تذكّرني» ticked, then opens the results. B: signed in without it, then a failed attempt. C: no account.
        event(new Login('web', $a, true));
        app(SecurityAuditLoggerInterface::class)->record(SecurityEventType::ResultsDataAccess, 'portal.results.web.show', 'viewed', $a, 'published_results');
        event(new Login('web', $b, false));
        $this->travel(1)->minutes();
        event(new Failed('web', $b, ['email' => $b->email, 'password' => 'wrong']));

        // The entered password is never stored.
        $this->assertSame(0, DB::table(SchemaHelper::qualified('security', 'security_audit_logs'))->where('metadata', 'like', '%wrong%')->count());

        $viewer = $this->viewer($s['school']);
        $this->actingAs($viewer)->withSession(['current_school_id' => $s['school']])
            ->get('/results/student-access?academic_year_id='.$s['year'])->assertOk()->assertInertia(fn ($p) => $p
            ->component('results/student-access')
            ->where('summary', ['students' => 3, 'accounts' => 2, 'signed_in' => 2, 'viewed' => 1, 'saved' => 1, 'forgotten' => 1]));

        $this->actingAs($viewer)->withSession(['current_school_id' => $s['school']])
            ->get('/results/student-access/students?academic_year_id='.$s['year'])->assertOk()->assertInertia(fn ($p) => $p
            ->component('results/student-access-list')
            ->has('students', 3)
            ->where('students', fn ($rows) => collect($rows)->keyBy('enrollment_id')->map(fn ($r) => $r['state'])->all() === [
                $s['enrollments'][0] => 'saved', $s['enrollments'][1] => 'forgotten', $s['enrollments'][2] => 'none',
            ] && collect($rows)->firstWhere('enrollment_id', $s['enrollments'][0])['views'] === 1));
        $this->actingAs($viewer)->withSession(['current_school_id' => $s['school']])
            ->get('/results/student-access/students?state=forgotten&academic_year_id='.$s['year'])->assertOk()
            ->assertInertia(fn ($p) => $p->has('students', 1)->where('students.0.enrollment_id', $s['enrollments'][1]));
    }

    #[Test]
    public function the_sign_in_form_records_whether_remember_me_was_ticked(): void
    {
        $s = $this->scene();
        $a = $this->account($s['students'][0]);

        $this->post('/login', ['email' => $a->email, 'password' => 'secret-pass', 'remember' => 'on']);
        $row = DB::table(SchemaHelper::qualified('security', 'security_audit_logs'))->where('actor_id', $a->id)->where('action', 'auth.web.sign_in')->first();
        $this->assertNotNull($row);
        $this->assertSame('success', $row->result);
        $this->assertTrue(json_decode((string) $row->metadata, true)['remembered']);
    }

    #[Test]
    public function names_need_the_results_and_the_enrollments_rights(): void
    {
        $s = $this->scene();
        $only = User::factory()->create();
        app(SecurityPermissionSeeder::class)->grantResultsViewer($only, $s['school']);

        $this->actingAs($only)->withSession(['current_school_id' => $s['school']])->get('/results/student-access/students')->assertForbidden();
        $this->actingAs(User::factory()->create())->withSession(['current_school_id' => $s['school']])->get('/results/student-access')->assertForbidden();
    }
}
