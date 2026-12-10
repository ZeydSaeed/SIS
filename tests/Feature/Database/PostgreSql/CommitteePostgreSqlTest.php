<?php

namespace Tests\Feature\Database\PostgreSql;

use App\Database\SchemaHelper;
use App\Database\StudentGradesPartitionManager;
use App\Models\User;
use Database\Seeders\SecurityPermissionSeeder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSecurity;
use Tests\Support\Database\PostgreSqlIntegrationTestCase;
use Tests\Support\Exams\SeedsApplicationExamGradeGraph;

/**
 * «اللجنة الامتحانية» (owner's request, 2026-12-09 — PD-013, PD-016): committees and members, deadlines and their
 * enforcement on a teacher's marks, extensions, audits, notices and the teacher's inbox. The gradebook scene is the
 * one of ResultsSheetMarksPostgreSqlTest (a section of three students, one period of theory and practice).
 */
final class CommitteePostgreSqlTest extends PostgreSqlIntegrationTestCase
{
    use InteractsWithSecurity;
    use SeedsApplicationExamGradeGraph;

    private int $key = 0;

    /** @return array<string, mixed> */
    private function scene(): array
    {
        $school = $this->createSchool('SCH-CMT', 'Committee school');
        $year = $this->createAcademicYear('AY-CMT');
        StudentGradesPartitionManager::ensurePartitionForAcademicYear($year);
        DB::statement("SELECT set_config('app.current_school_id', ?, false)", [(string) $school]);
        $branch = (int) DB::table(SchemaHelper::qualified('organization', 'branches'))->insertGetId([
            'school_id' => $school, 'code' => 'BR-CMT', 'name' => 'صناعي', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $subject = (int) DB::table(SchemaHelper::qualified('curriculum', 'subjects'))->insertGetId([
            'code' => 'CMT'.substr(uniqid(), -4), 'name' => 'كهرباء', 'subject_type' => 3, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $class = (int) $this->createClassForSchool($school, $year)->id;
        $section = (int) $this->createSectionForClass($class)->id;
        $students = [];
        foreach (range(1, 3) as $i) {
            $e = $this->createActiveEnrollmentForSchool($school, $year);
            DB::table(SchemaHelper::qualified('enrollment', 'enrollments'))->where('id', $e->id)
                ->update(['class_id' => $class, 'section_id' => $section, 'branch_id' => $branch]);
            $students[] = (int) $e->id;
        }
        $plan = (int) DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))->insertGetId([
            'school_id' => $school, 'academic_year_id' => $year, 'code' => 'CMT', 'name' => 'مهني', 'status' => 1, 'version_no' => 1,
            'pass_score' => '50.00', 'decimals' => 2,
        ]);
        $items = SchemaHelper::qualified('exams', 'assessment_plan_items');
        $month = (int) DB::table($items)->insertGetId(['plan_id' => $plan, 'school_id' => $school, 'kind' => 2, 'title' => 'الشهر الأول', 'delivery_mode' => 1, 'max_score' => '100.00', 'sort_order' => 1]);
        $theory = (int) DB::table($items)->insertGetId(['plan_id' => $plan, 'school_id' => $school, 'parent_id' => $month, 'kind' => 3, 'title' => 'نظري', 'max_score' => '20.00', 'sort_order' => 1, 'component_type' => 1]);
        $practical = (int) DB::table($items)->insertGetId(['plan_id' => $plan, 'school_id' => $school, 'parent_id' => $month, 'kind' => 3, 'title' => 'عملي', 'max_score' => '80.00', 'sort_order' => 2, 'component_type' => 2, 'pass_score' => '40.00']);
        DB::table(SchemaHelper::qualified('exams', 'assessment_plan_scopes'))->insert(['plan_id' => $plan, 'school_id' => $school]);
        DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))->where('id', $plan)->update(['status' => 2, 'effective_from' => '2026-09-01']);

        $admin = User::factory()->create(['name' => 'رئيس اللجنة']);
        $seeder = app(SecurityPermissionSeeder::class);
        $seeder->run();
        $seeder->assignRole($admin, 'system_admin', $school);
        $teacherUser = User::factory()->create(['name' => 'المدرس']);
        $seeder->grantGradesTeacher($teacherUser, $school);
        $teacher = $this->teacher($school, $year, $teacherUser);
        DB::table(SchemaHelper::qualified('teachers', 'teaching_assignments'))->insert([
            'teacher_id' => $teacher, 'school_id' => $school, 'academic_year_id' => $year, 'subject_id' => $subject, 'branch_id' => $branch,
            'class_id' => $class, 'role' => 1, 'status' => 1, 'effective_from' => '2026-01-01', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return compact('school', 'year', 'subject', 'class', 'section', 'students', 'month', 'theory', 'practical', 'admin', 'teacherUser', 'teacher');
    }

    private function teacher(int $school, int $year, User $user): int
    {
        $teacher = (int) DB::table(SchemaHelper::qualified('teachers', 'teachers'))->insertGetId([
            'user_id' => $user->id, 'employee_code' => 'T'.uniqid(), 'first_name' => 'م', 'last_name' => 'ع', 'full_name' => 'مدرس الكهرباء', 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table(SchemaHelper::qualified('teachers', 'teacher_schools'))->insert(['teacher_id' => $teacher, 'school_id' => $school, 'academic_year_id' => $year, 'created_at' => now()]);

        return $teacher;
    }

    /** @param  array<string, mixed>  $s  @param  array<string, mixed>  $data */
    private function write(array $s, User $as, string $url, array $data): TestResponse
    {
        return $this->actingAs($as)->withSession(['current_school_id' => $s['school']])->from('/committee/deadlines')
            ->post($url, ['academic_year_id' => $s['year']] + $data, ['X-Idempotency-Key' => 'cmt-'.(++$this->key)]);
    }

    /** @param  array<string, mixed>  $s */
    private function enter(array $s, User $as, string $value): TestResponse
    {
        return $this->actingAs($as)->withSession(['current_school_id' => $s['school']])->from('/results/sheet')
            ->post('/results/sheet/marks', [
                'academic_year_id' => $s['year'], 'section_id' => $s['section'], 'subject_id' => $s['subject'], 'period_id' => $s['month'],
                'rows' => [['enrollment_id' => $s['students'][0], 'item_id' => $s['practical'], 'value' => $value]],
            ], ['X-Idempotency-Key' => 'cmt-mark-'.(++$this->key)]);
    }

    /** @param  array<string, mixed>  $s */
    private function marks(array $s): Builder
    {
        return DB::table(SchemaHelper::qualified('exams', 'student_grades'))->where('school_id', $s['school'])->where('is_current', true)->where('assessment_item_id', $s['practical']);
    }

    #[Test]
    public function a_passed_deadline_refuses_the_teacher_until_the_committee_extends_them(): void
    {
        $s = $this->scene();
        $this->enter($s, $s['teacherUser'], '60')->assertSessionDoesntHaveErrors();
        $this->assertSame('60.00', (string) $this->marks($s)->value('score'));

        // The deadline closed an hour ago for this subject.
        $this->write($s, $s['admin'], '/committee/deadlines', [
            'title' => 'إدخال الشهر الأول', 'subject_id' => $s['subject'], 'item_id' => $s['month'],
            'closes_at' => now()->subHour()->toIso8601String(),
        ])->assertSessionHas('success');
        $deadline = (int) DB::table(SchemaHelper::qualified('grading', 'entry_deadlines'))->where('school_id', $s['school'])->value('id');

        $this->enter($s, $s['teacherUser'], '65')->assertSessionHas('error', 'grading.deadline_passed');
        $this->assertSame('60.00', (string) $this->marks($s)->value('score'));

        // Staff who may enter any mark are not bound by the teachers' deadline.
        $manager = User::factory()->create();
        app(SecurityPermissionSeeder::class)->grantGradesManager($manager, $s['school']);
        $this->enter($s, $manager, '66')->assertSessionDoesntHaveErrors();
        $this->assertSame('66.00', (string) $this->marks($s)->value('score'));

        // An extension before the closing is refused; after it, the teacher may enter again.
        $this->write($s, $s['admin'], '/committee/extensions', ['deadline_id' => $deadline, 'teacher_ids' => [$s['teacher']], 'until' => now()->subDays(2)->toIso8601String(), 'reason' => 'مرض'])
            ->assertSessionHas('error', 'committee.errors.extension_not_later');
        $this->write($s, $s['admin'], '/committee/extensions', ['deadline_id' => $deadline, 'teacher_ids' => [$s['teacher']], 'until' => now()->addDay()->toIso8601String(), 'reason' => 'إجازة مرضية'])
            ->assertSessionHas('success');
        $this->enter($s, $s['teacherUser'], '70')->assertSessionDoesntHaveErrors();
        $this->assertSame('70.00', (string) $this->marks($s)->value('score'));

        // Revoked: closed again; the deadline cancelled: open again (both kept in the history).
        $extension = (int) DB::table(SchemaHelper::qualified('grading', 'deadline_extensions'))->where('school_id', $s['school'])->value('id');
        $this->write($s, $s['admin'], '/committee/extensions/revoke', ['extension_ids' => [$extension]])->assertSessionHas('success');
        $this->enter($s, $s['teacherUser'], '71')->assertSessionHas('error', 'grading.deadline_passed');
        $this->write($s, $s['admin'], '/committee/deadlines/cancel', ['deadline_ids' => [$deadline]])->assertSessionHas('success');
        $this->enter($s, $s['teacherUser'], '72')->assertSessionDoesntHaveErrors();
        $this->assertSame(2, (int) DB::table(SchemaHelper::qualified('grading', 'entry_deadlines'))->where('id', $deadline)->value('status'));
    }

    #[Test]
    public function a_window_not_open_yet_refuses_the_teacher_and_a_deadline_elsewhere_does_not(): void
    {
        $s = $this->scene();
        $other = (int) DB::table(SchemaHelper::qualified('curriculum', 'subjects'))->insertGetId([
            'code' => 'OTH'.substr(uniqid(), -4), 'name' => 'رياضيات', 'subject_type' => 1, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        // Another subject's passed deadline does not touch this sheet.
        $this->write($s, $s['admin'], '/committee/deadlines', ['title' => 'رياضيات', 'subject_id' => $other, 'closes_at' => now()->subHour()->toIso8601String()])->assertSessionHas('success');
        $this->enter($s, $s['teacherUser'], '50')->assertSessionDoesntHaveErrors();

        $this->write($s, $s['admin'], '/committee/deadlines', [
            'title' => 'الشهر الأول لاحقًا', 'section_id' => $s['section'], 'opens_at' => now()->addDay()->toIso8601String(), 'closes_at' => now()->addDays(3)->toIso8601String(),
        ])->assertSessionHas('success');
        $this->enter($s, $s['teacherUser'], '55')->assertSessionHas('error', 'grading.entry_not_open');

        // The window's rules: closes after it opens; the hand-in day not before the closing.
        $this->write($s, $s['admin'], '/committee/deadlines', ['title' => 'خطأ', 'opens_at' => now()->addDays(2)->toIso8601String(), 'closes_at' => now()->addDay()->toIso8601String()])
            ->assertSessionHas('error', 'committee.errors.window_invalid');
        $this->write($s, $s['admin'], '/committee/deadlines', ['title' => 'خطأ ثان', 'closes_at' => now()->addDays(2)->toIso8601String(), 'submit_by' => now()->addDay()->toIso8601String()])
            ->assertSessionHas('error', 'committee.errors.submit_before_close');
    }

    #[Test]
    public function the_committee_is_formed_audits_notifies_and_the_teacher_reads_it(): void
    {
        $s = $this->scene();
        $this->enter($s, $s['teacherUser'], '60');
        $sheet = (int) DB::table(SchemaHelper::qualified('grading', 'gradebook_sheets'))->where('school_id', $s['school'])->value('id');

        $this->write($s, $s['admin'], '/committee/committees', ['name' => 'اللجنة الامتحانية للصف الأول', 'kind' => 1, 'decree_no' => '45/2026'])->assertSessionHas('success');
        $committee = (int) DB::table(SchemaHelper::qualified('grading', 'committees'))->where('school_id', $s['school'])->value('id');
        $this->write($s, $s['admin'], '/committee/members', ['committee_id' => $committee, 'teacher_ids' => [$s['teacher']], 'role' => 1])->assertSessionHas('success');
        $this->write($s, $s['admin'], '/committee/members', ['committee_id' => $committee, 'teacher_ids' => [$s['teacher']], 'role' => 3])->assertSessionHas('error', 'committee.errors.already_members');

        // A correction asked needs its note; the audit is kept, the sheet's state is untouched.
        $this->write($s, $s['admin'], '/committee/audits', ['sheet_ids' => [$sheet], 'verdict' => 2])->assertSessionHas('error', 'committee.errors.note_required');
        $this->write($s, $s['admin'], '/committee/audits', ['sheet_ids' => [$sheet], 'verdict' => 2, 'note' => 'درجة الطالب الأول تتجاوز المعدل', 'committee_id' => $committee])->assertSessionHas('success');
        $this->assertSame(1, (int) DB::table(SchemaHelper::qualified('grading', 'gradebook_sheets'))->where('id', $sheet)->value('status'));

        $this->actingAs($s['admin'])->withSession(['current_school_id' => $s['school']])->get('/committee/review?academic_year_id='.$s['year'])->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('committee/review')->where('sheets.0.audit.verdict', 2)->where('sheets.0.students', 3)->where('sheets.0.entered', 1)->where('sheets.0.expected', 6));
        foreach (['', '/dashboard', '/committees', '/deadlines', '/monitor', '/notices', '/reports', '/minutes'] as $page) {
            $this->actingAs($s['admin'])->withSession(['current_school_id' => $s['school']])->get('/committee'.$page.'?academic_year_id='.$s['year'])->assertOk();
        }

        // «محضر اللجنة»: the committee, its members in service (chair first) and the sheet sent back for correction.
        $this->actingAs($s['admin'])->withSession(['current_school_id' => $s['school']])->get('/committee/minutes?academic_year_id='.$s['year'].'&committee_id='.$committee)->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('committee/minutes')->where('committee.id', $committee)->where('members.0.role', 1)
                ->where('corrections.0.id', $sheet)->has('heading.school')->has('teachers', 1));
        $this->actingAs($s['teacherUser'])->withSession(['current_school_id' => $s['school']])->get('/committee/minutes?academic_year_id='.$s['year'])->assertForbidden();

        $this->write($s, $s['admin'], '/committee/notices', ['kind' => 2, 'title' => 'تذكير بالموعد', 'body' => 'ينتهي الإدخال يوم الخميس.', 'committee_id' => $committee])
            ->assertSessionHas('success', 'committee.flash.notice_sent?count=1');
        $notice = (int) DB::table(SchemaHelper::qualified('grading', 'committee_notices'))->where('school_id', $s['school'])->value('id');

        // The teacher: no committee pages, but their own notices.
        $this->actingAs($s['teacherUser'])->withSession(['current_school_id' => $s['school']])->get('/committee/dashboard?academic_year_id='.$s['year'])->assertForbidden();
        $this->actingAs($s['teacherUser'])->withSession(['current_school_id' => $s['school']])->get('/committee/inbox?academic_year_id='.$s['year'])->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('committee/inbox')->where('inbox.notices.0.id', $notice)->where('inbox.notices.0.read', false));
        $this->actingAs($s['teacherUser'])->withSession(['current_school_id' => $s['school']])->post('/committee/inbox/read', ['notice_ids' => [$notice]])->assertRedirect();
        $this->assertNotNull(DB::table(SchemaHelper::qualified('grading', 'committee_notice_recipients'))->where('notice_id', $notice)->value('read_at'));

        // Dissolved, never deleted.
        $this->write($s, $s['admin'], '/committee/committees/status', ['committee_ids' => [$committee], 'status' => 2])->assertSessionHas('success');
        $this->assertSame(2, (int) DB::table(SchemaHelper::qualified('grading', 'committees'))->where('id', $committee)->value('status'));
    }
}
