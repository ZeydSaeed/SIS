<?php

namespace Tests\Feature\Database\PostgreSql;

use App\Database\SchemaHelper;
use App\Database\StudentGradesPartitionManager;
use App\Models\User;
use Database\Seeders\SecurityPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSecurity;
use Tests\Support\Database\PostgreSqlIntegrationTestCase;
use Tests\Support\Exams\SeedsApplicationExamGradeGraph;

/**
 * «رئيس القسم» sees his department only (PD-018, owner's approval 2026-12-10): an account bound to departments from
 * «المستخدمون» sees, in «نظام الدرجات» and «اللجنة الامتحانية», the sheets and students of those departments; the pages
 * that do not narrow their data yet are refused to it; freed, it sees the whole school again.
 */
final class DepartmentScopePostgreSqlTest extends PostgreSqlIntegrationTestCase
{
    use InteractsWithSecurity;
    use SeedsApplicationExamGradeGraph;

    private int $key = 0;

    /** @return array<string, mixed> two sections of one class: «A» holds the electricity students, «B» the mechanics */
    private function scene(): array
    {
        $school = $this->createSchool('SCH-DEP', 'Department school');
        $year = $this->createAcademicYear('AY-DEP');
        StudentGradesPartitionManager::ensurePartitionForAcademicYear($year);
        DB::statement("SELECT set_config('app.current_school_id', ?, false)", [(string) $school]);
        $branch = (int) DB::table(SchemaHelper::qualified('organization', 'branches'))->insertGetId([
            'school_id' => $school, 'code' => 'BR-DEP', 'name' => 'صناعي', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $electric = $this->createDepartmentForSchool($school, 'كهرباء', $branch);
        $mechanic = $this->createDepartmentForSchool($school, 'ميكانيك', $branch);
        $subject = (int) DB::table(SchemaHelper::qualified('curriculum', 'subjects'))->insertGetId([
            'code' => 'DEP'.substr(uniqid(), -4), 'name' => 'رسم صناعي', 'subject_type' => 3, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $class = (int) $this->createClassForSchool($school, $year)->id;
        $sectionA = (int) $this->createSectionForClass($class)->id;
        $sectionB = (int) $this->createSectionForClass($class)->id;
        $students = [];
        foreach ([[$sectionA, $electric], [$sectionA, $electric], [$sectionB, $mechanic]] as [$section, $department]) {
            $e = $this->createActiveEnrollmentForSchool($school, $year);
            DB::table(SchemaHelper::qualified('enrollment', 'enrollments'))->where('id', $e->id)
                ->update(['class_id' => $class, 'section_id' => $section, 'branch_id' => $branch, 'department_id' => $department]);
            $students[] = (int) $e->id;
        }
        $plan = (int) DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))->insertGetId([
            'school_id' => $school, 'academic_year_id' => $year, 'code' => 'DEP', 'name' => 'مهني', 'status' => 1, 'version_no' => 1,
            'pass_score' => '50.00', 'decimals' => 2,
        ]);
        $items = SchemaHelper::qualified('exams', 'assessment_plan_items');
        $month = (int) DB::table($items)->insertGetId(['plan_id' => $plan, 'school_id' => $school, 'kind' => 2, 'title' => 'الشهر الأول', 'delivery_mode' => 1, 'max_score' => '100.00', 'sort_order' => 1]);
        $practical = (int) DB::table($items)->insertGetId(['plan_id' => $plan, 'school_id' => $school, 'parent_id' => $month, 'kind' => 3, 'title' => 'عملي', 'max_score' => '100.00', 'sort_order' => 1, 'component_type' => 2]);
        DB::table(SchemaHelper::qualified('exams', 'assessment_plan_scopes'))->insert(['plan_id' => $plan, 'school_id' => $school]);
        DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))->where('id', $plan)->update(['status' => 2, 'effective_from' => '2026-09-01']);

        $seeder = app(SecurityPermissionSeeder::class);
        $seeder->run();
        $admin = User::factory()->create(['name' => 'المدير']);
        $seeder->assignRole($admin, 'system_admin', $school);
        $teacherUser = User::factory()->create(['name' => 'المدرس']);
        $seeder->grantGradesTeacher($teacherUser, $school);
        $teacher = (int) DB::table(SchemaHelper::qualified('teachers', 'teachers'))->insertGetId([
            'user_id' => $teacherUser->id, 'employee_code' => 'T'.uniqid(), 'first_name' => 'م', 'last_name' => 'ع', 'full_name' => 'مدرس الرسم', 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table(SchemaHelper::qualified('teachers', 'teacher_schools'))->insert(['teacher_id' => $teacher, 'school_id' => $school, 'academic_year_id' => $year, 'created_at' => now()]);
        DB::table(SchemaHelper::qualified('teachers', 'teaching_assignments'))->insert([
            'teacher_id' => $teacher, 'school_id' => $school, 'academic_year_id' => $year, 'subject_id' => $subject, 'branch_id' => $branch,
            'class_id' => $class, 'role' => 1, 'status' => 1, 'effective_from' => '2026-01-01', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $head = User::factory()->create(['name' => 'رئيس قسم الكهرباء']);
        $seeder->assignRole($head, 'department_head', $school);

        return compact('school', 'year', 'electric', 'mechanic', 'subject', 'class', 'sectionA', 'sectionB', 'students', 'month', 'practical', 'admin', 'teacherUser', 'head');
    }

    /** @param  array<string, mixed>  $s */
    private function enter(array $s, int $section, int $student): void
    {
        $this->actingAs($s['teacherUser'])->withSession(['current_school_id' => $s['school']])->from('/results/sheet')
            ->post('/results/sheet/marks', [
                'academic_year_id' => $s['year'], 'section_id' => $section, 'subject_id' => $s['subject'], 'period_id' => $s['month'],
                'rows' => [['enrollment_id' => $student, 'item_id' => $s['practical'], 'value' => '70']],
            ], ['X-Idempotency-Key' => 'dep-mark-'.(++$this->key)])->assertSessionDoesntHaveErrors();
    }

    /** @param  array<string, mixed>  $s  @param  list<int>  $departments */
    private function bind(array $s, array $departments): TestResponse
    {
        return $this->actingAs($s['admin'])->withSession(['current_school_id' => $s['school']])->from('/users/list')
            ->post('/users/accounts/departments', ['user_ids' => [$s['head']->id], 'department_ids' => $departments], ['X-Idempotency-Key' => 'dep-bind-'.(++$this->key)]);
    }

    /** @param  array<string, mixed>  $s */
    private function asHead(array $s, string $url): TestResponse
    {
        return $this->actingAs($s['head'])->withSession(['current_school_id' => $s['school']])->get($url.(str_contains($url, '?') ? '&' : '?').'academic_year_id='.$s['year']);
    }

    #[Test]
    public function a_bound_head_sees_his_department_only_and_freed_sees_the_school(): void
    {
        $s = $this->scene();
        $this->enter($s, $s['sectionA'], $s['students'][0]);
        $this->enter($s, $s['sectionB'], $s['students'][2]);

        // Not bound yet: the whole school, as before.
        $this->asHead($s, '/committee/monitor')->assertOk()->assertInertia(fn (Assert $p) => $p->has('sheets', 2));

        $this->bind($s, [$s['electric']])->assertSessionHas('success');
        $this->assertSame([$s['electric']], DB::table(SchemaHelper::qualified('security', 'scopes'))
            ->where('user_id', $s['head']->id)->where('scope_type', 'department')->pluck('scope_id')->map(fn ($v) => (int) $v)->all());
        $this->actingAs($s['admin'])->withSession(['current_school_id' => $s['school']])->get('/users/list')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('users', fn ($rows) => collect($rows)->firstWhere('id', $s['head']->id)['departments'][0]['id'] === $s['electric']));

        // The committee: the electricity section's sheet only; the figures are his too.
        $this->asHead($s, '/committee/monitor')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('sheets', 1)->where('sheets.0.section_id', $s['sectionA'])->where('committeeShell.counts.sheets', 1));

        // «سجل الدرجات»: the panel offers his department only; the register lists his students only — read only, with
        // no teaching and no approval of his own (owner's request, 2026-12-11).
        $this->asHead($s, '/exams/gradebook?subject_id='.$s['subject'].'&class_id='.$s['class'])->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('gradingShell.lookups.departments', 1)->where('gradingShell.lookups.departments.0.id', $s['electric'])
                ->where('filters.department_id', [$s['electric']])
                ->where('register.rows', fn ($rows) => collect($rows)->pluck('enrollment_id')->map(fn ($v) => (int) $v)->sort()->values()->all() === [$s['students'][0], $s['students'][1]]));
        // Asking for another department keeps him in his.
        $this->asHead($s, '/exams/gradebook?subject_id='.$s['subject'].'&department_id='.$s['mechanic'])->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('filters.department_id', [$s['electric']]));

        // Stage 2: «المراجعة والاعتماد» lists his sections' sheets only; the dashboard, the reports, the assignments open narrowed («الإعفاءات» and
        // «تقارير الطلاب» are not the head role's: refused by their own permissions).
        $this->asHead($s, '/exams/review')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('sheets', 1)->where('sheets.0.section_id', $s['sectionA'])->where('filters.department_id', [$s['electric']]));
        $this->asHead($s, '/exams/dashboard')->assertOk()->assertInertia(fn (Assert $p) => $p->where('filters.department_id', [$s['electric']]));
        $this->asHead($s, '/exams/reports')->assertOk();
        $this->asHead($s, '/exams/assignments')->assertOk();

        // A page that does not narrow yet is refused; a student of another department too.
        $this->asHead($s, '/results')->assertOk();
        $this->asHead($s, '/results/entry-progress')->assertForbidden();
        $this->asHead($s, '/exams/transcript/'.$s['students'][2])->assertForbidden();

        // Freed: the school again.
        $this->bind($s, [])->assertSessionHas('success');
        $this->asHead($s, '/committee/monitor')->assertOk()->assertInertia(fn (Assert $p) => $p->has('sheets', 2));
        $this->asHead($s, '/committee/monitor')->assertOk();
        $this->asHead($s, '/results')->assertOk();
    }

    #[Test]
    public function only_the_schools_departments_bind_and_the_administrator_is_never_narrowed(): void
    {
        $s = $this->scene();
        $other = $this->createSchool('SCH-DEP2', 'Other school');
        $foreign = $this->createDepartmentForSchool($other, 'خارجي');
        $this->bind($s, [$foreign])->assertSessionHas('error', 'users.errors.department_not_found');

        // «مدير النظام» bound by mistake still sees the school.
        $this->actingAs($s['admin'])->withSession(['current_school_id' => $s['school']])->from('/users/list')
            ->post('/users/accounts/departments', ['user_ids' => [$s['admin']->id], 'department_ids' => [$s['electric']]], ['X-Idempotency-Key' => 'dep-admin'])
            ->assertSessionHas('success');
        $this->actingAs($s['admin'])->withSession(['current_school_id' => $s['school']])->get('/exams/review?academic_year_id='.$s['year'])->assertOk();

        // Only who may give roles binds departments.
        $this->actingAs($s['head'])->withSession(['current_school_id' => $s['school']])->from('/users/list')
            ->post('/users/accounts/departments', ['user_ids' => [$s['head']->id], 'department_ids' => []], ['X-Idempotency-Key' => 'dep-self'])
            ->assertStatus(403);
    }
}
