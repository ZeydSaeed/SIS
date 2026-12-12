<?php

namespace Tests\Feature\Database\PostgreSql;

use App\Application\Results\Contracts\ResultPublicationRepositoryInterface;
use App\Database\SchemaHelper;
use App\Database\StudentGradesPartitionManager;
use App\Models\User;
use App\Security\Authorization\PortalScopeType;
use Database\Seeders\SecurityPermissionSeeder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSecurity;
use Tests\Support\Database\PostgreSqlIntegrationTestCase;
use Tests\Support\Exams\SeedsApplicationExamGradeGraph;

/**
 * «النتائج» sheet on the gradebook's source (DEC-077, owner's request 2026-12-06): the teachers enter on /results, the
 * gradebook on /exams collects, approves and calculates — the same rows (the assessment path of exams.student_grades),
 * never a hidden exam. The scheme's entry period and components replace the old term and mark type; «إرسال للاعتماد»
 * is the gradebook's submit; a sent sheet is closed here; the retired exam-path correction answers 410.
 */
final class ResultsSheetMarksPostgreSqlTest extends PostgreSqlIntegrationTestCase
{
    use InteractsWithSecurity;
    use SeedsApplicationExamGradeGraph;

    /**
     * A section of three students, a subject taught in the class, and an active scheme: one monthly period of theory
     * (20) and practical (80) — the «نظام الدرجات» end-to-end scene.
     *
     * @return array<string, mixed>
     */
    private function scene(): array
    {
        $school = $this->createSchool('SCH-RSG', 'Results sheet on the gradebook');
        $year = $this->createAcademicYear('AY-RSG');
        StudentGradesPartitionManager::ensurePartitionForAcademicYear($year);
        DB::statement("SELECT set_config('app.current_school_id', ?, false)", [(string) $school]);
        $branch = (int) DB::table(SchemaHelper::qualified('organization', 'branches'))->insertGetId([
            'school_id' => $school, 'code' => 'BR-RSG', 'name' => 'صناعي', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $subject = (int) DB::table(SchemaHelper::qualified('curriculum', 'subjects'))->insertGetId([
            'code' => 'RSG'.substr(uniqid(), -4), 'name' => 'كهرباء', 'subject_type' => 3, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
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
            'school_id' => $school, 'academic_year_id' => $year, 'code' => 'RSG', 'name' => 'مهني', 'status' => 1, 'version_no' => 1,
            'pass_score' => '50.00', 'decimals' => 2,
        ]);
        $items = SchemaHelper::qualified('exams', 'assessment_plan_items');
        $month = (int) DB::table($items)->insertGetId(['plan_id' => $plan, 'school_id' => $school, 'kind' => 2, 'title' => 'الشهر الأول', 'delivery_mode' => 1, 'max_score' => '100.00', 'sort_order' => 1]);
        $theory = (int) DB::table($items)->insertGetId(['plan_id' => $plan, 'school_id' => $school, 'parent_id' => $month, 'kind' => 3, 'title' => 'نظري', 'max_score' => '20.00', 'sort_order' => 1, 'component_type' => 1]);
        $practical = (int) DB::table($items)->insertGetId(['plan_id' => $plan, 'school_id' => $school, 'parent_id' => $month, 'kind' => 3, 'title' => 'عملي', 'max_score' => '80.00', 'sort_order' => 2, 'component_type' => 2, 'pass_score' => '40.00']);
        DB::table(SchemaHelper::qualified('exams', 'assessment_plan_scopes'))->insert(['plan_id' => $plan, 'school_id' => $school]);
        DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))->where('id', $plan)->update(['status' => 2, 'effective_from' => '2026-09-01']);

        $s = compact('school', 'year', 'branch', 'subject', 'class', 'section', 'students', 'plan', 'month', 'theory', 'practical');
        // The subject's main teacher of the class: the sheet's column.
        $this->assign($s, $this->teacher($s, User::factory()->create()), ['class_id' => $class]);

        return $s;
    }

    /** A teacher record of the school-year for the user. */
    private function teacher(array $s, User $user): int
    {
        $teacher = (int) DB::table(SchemaHelper::qualified('teachers', 'teachers'))->insertGetId([
            'user_id' => $user->id, 'employee_code' => 'T'.uniqid(), 'first_name' => 'م', 'last_name' => 'ع', 'full_name' => 'مدرس '.$user->id, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table(SchemaHelper::qualified('teachers', 'teacher_schools'))->insert([
            'teacher_id' => $teacher, 'school_id' => $s['school'], 'academic_year_id' => $s['year'], 'created_at' => now(),
        ]);

        return $teacher;
    }

    /** @param  array<string, mixed>  $extra */
    private function assign(array $s, int $teacher, array $extra): void
    {
        DB::table(SchemaHelper::qualified('teachers', 'teaching_assignments'))->insert([
            'teacher_id' => $teacher, 'school_id' => $s['school'], 'academic_year_id' => $s['year'], 'subject_id' => $s['subject'],
            'branch_id' => $s['branch'], 'role' => 1, 'status' => 1, 'effective_from' => '2026-01-01',
            'created_at' => now(), 'updated_at' => now(),
        ] + $extra);
    }

    private function manager(int $school): User
    {
        $user = User::factory()->create();
        $seeder = app(SecurityPermissionSeeder::class);
        // Every role before the first request (permissions are cached per user).
        $seeder->grantResultsViewer($user, $school);
        $seeder->grantEnrollmentViewer($user, $school);
        $seeder->grantGradesManager($user, $school);

        return $user;
    }

    /** @param  list<array{enrollment_id: int, item_id: int, value: ?string}>  $rows */
    private function enter(array $s, User $as, array $rows, string $key): TestResponse
    {
        return $this->actingAs($as)->withSession(['current_school_id' => $s['school']])->from('/results/sheet')
            ->post('/results/sheet/marks', [
                'academic_year_id' => $s['year'], 'section_id' => $s['section'], 'subject_id' => $s['subject'], 'period_id' => $s['month'],
                'rows' => $rows,
            ], ['X-Idempotency-Key' => $key]);
    }

    private function sheet(array $s, User $as, string $query = ''): TestResponse
    {
        return $this->actingAs($as)->withSession(['current_school_id' => $s['school']])
            ->get('/exams/transcript/sheet?academic_year_id='.$s['year'].'&section_id='.$s['section'].$query);
    }

    private function grades(array $s): Builder
    {
        return DB::table(SchemaHelper::qualified('exams', 'student_grades'))->where('school_id', $s['school'])->where('academic_year_id', $s['year']);
    }

    #[Test]
    public function marks_entered_on_the_sheet_are_the_gradebooks_marks_and_show_on_exams(): void
    {
        $s = $this->scene();
        $manager = $this->manager($s['school']);
        [$a, $b] = $s['students'];

        // The scheme's period and components are the sheet's choices (no term, no mark type, no exam).
        $this->sheet($s, $manager)->assertOk()->assertInertia(fn ($p) => $p
            ->component('results/sheet')
            ->where('plan.id', $s['plan'])
            ->where('terms.0.id', $s['month'])
            ->where('term_id', $s['month'])
            ->where('exam_types', fn ($types) => collect($types)->pluck('id')->sort()->values()->all() === collect([$s['theory'], $s['practical']])->sort()->values()->all())
            ->where('subjects.0.id', $s['subject'])
            ->where('can_enter_grades', true));

        $this->enter($s, $manager, [
            ['enrollment_id' => $a, 'item_id' => $s['theory'], 'value' => '15'],
            ['enrollment_id' => $b, 'item_id' => $s['practical'], 'value' => 'غ'],
        ], 'rs-enter-1')->assertRedirect()->assertSessionHas('success');

        // The gradebook's rows: plan and item, no seat, no session, no exam.
        $rows = $this->grades($s)->where('is_current', true)->orderBy('id')->get();
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertNull($row->exam_enrollment_id);
            $this->assertNull($row->exam_session_id);
            $this->assertSame($s['plan'], (int) $row->assessment_plan_id);
        }
        $this->assertSame(0, DB::table(SchemaHelper::qualified('exams', 'exams'))->where('school_id', $s['school'])->count());
        $this->assertSame(1, DB::table(SchemaHelper::qualified('grading', 'gradebook_sheets'))
            ->where('section_id', $s['section'])->where('subject_id', $s['subject'])->where('item_id', $s['month'])->where('status', 1)->count());

        // The sheet shows them …
        $this->sheet($s, $manager, '&item_id=0&view=all')->assertOk()->assertInertia(fn ($p) => $p
            ->has('marks', 2)
            ->where('marks', fn ($marks) => collect($marks)->contains(fn ($m) => $m['enrollment_id'] === $a && $m['exam_type_id'] === $s['theory'] && (float) $m['score'] === 15.0)
                && collect($marks)->contains(fn ($m) => $m['enrollment_id'] === $b && $m['exam_type_id'] === $s['practical'] && $m['is_absent'] === true)));
        // … and so does the gradebook on /exams: the same row.
        $this->actingAs($manager)->withSession(['current_school_id' => $s['school']])
            ->get('/exams/gradebook?academic_year_id='.$s['year'].'&section_id='.$s['section'].'&subject_id='.$s['subject'].'&item_id='.$s['month'])
            ->assertOk()->assertInertia(fn ($p) => $p
            ->where('sheet.rows', fn ($r) => (float) collect($r)->firstWhere('enrollment_id', $a)['cells'][(string) $s['theory']]['value'] === 15.0));
    }

    #[Test]
    public function a_changed_draft_mark_keeps_its_versions_in_the_history(): void
    {
        $s = $this->scene();
        $manager = $this->manager($s['school']);
        $a = $s['students'][0];

        $this->enter($s, $manager, [['enrollment_id' => $a, 'item_id' => $s['theory'], 'value' => '12']], 'rs-hist-1')->assertSessionHas('success');
        $this->enter($s, $manager, [['enrollment_id' => $a, 'item_id' => $s['theory'], 'value' => '18']], 'rs-hist-2')->assertSessionHas('success');

        // VOID + INSERT, nothing erased; a draft change needs no reason.
        $versions = $this->grades($s)->where('enrollment_id', $a)->where('assessment_item_id', $s['theory'])->orderBy('id')->get();
        $this->assertCount(2, $versions);
        $this->assertFalse((bool) $versions[0]->is_current);
        $this->assertTrue((bool) $versions[1]->is_current);

        $this->sheet($s, $manager, '&history='.$versions[1]->id)->assertOk()->assertInertia(fn ($p) => $p
            ->where('history.mark.grade_id', (int) $versions[1]->id)
            ->has('history.versions', 2)
            ->where('history.versions.1.is_current', true));
        // A grade of another school-year / path is no history here.
        $this->sheet($s, $manager, '&history=999999')->assertOk()->assertInertia(fn ($p) => $p->where('history', null));
    }

    #[Test]
    public function a_complete_sheet_is_sent_for_approval_and_closes_for_entry(): void
    {
        $s = $this->scene();
        $manager = $this->manager($s['school']);
        $submit = fn (string $key) => $this->actingAs($manager)->withSession(['current_school_id' => $s['school']])->from('/results/sheet')
            ->post('/results/sheet/submit', [
                'academic_year_id' => $s['year'], 'section_id' => $s['section'], 'subject_id' => $s['subject'], 'period_id' => $s['month'],
            ], ['X-Idempotency-Key' => $key]);

        // Nothing entered: no sheet to send.
        $submit('rs-submit-0')->assertRedirect()->assertSessionHas('error', 'grading.sheet.incomplete');

        $rows = [];
        foreach ($s['students'] as $e) {
            $rows[] = ['enrollment_id' => $e, 'item_id' => $s['theory'], 'value' => '14'];
            $rows[] = ['enrollment_id' => $e, 'item_id' => $s['practical'], 'value' => '60'];
        }
        $this->enter($s, $manager, $rows, 'rs-submit-fill')->assertSessionHas('success');
        $submit('rs-submit-1')->assertRedirect()->assertSessionHas('success', 'grading.flash.submit');
        $this->assertSame(2, (int) DB::table(SchemaHelper::qualified('grading', 'gradebook_sheets'))
            ->where('section_id', $s['section'])->where('item_id', $s['month'])->value('status'));

        // Sent: read-only here (corrected on /exams), and a save is refused without touching the marks.
        $this->sheet($s, $manager)->assertOk()->assertInertia(fn ($p) => $p->where('sheets.0.status', 2)->where('sheets.0.editable', false));
        $before = $this->grades($s)->where('is_current', true)->count();
        $this->enter($s, $manager, [['enrollment_id' => $s['students'][0], 'item_id' => $s['theory'], 'value' => '1']], 'rs-submit-late')
            ->assertRedirect()->assertSessionHas('error', 'grading.sheet.not_editable');
        $this->assertSame($before, $this->grades($s)->where('is_current', true)->count());
        $this->assertSame(0, $this->grades($s)->where('is_current', true)->where('score', 1)->count());
    }

    #[Test]
    public function a_teacher_opens_the_sheet_and_enters_only_their_own_part(): void
    {
        $s = $this->scene();
        $user = User::factory()->create();
        app(SecurityPermissionSeeder::class)->grantGradesTeacher($user, $s['school']);
        // The practical part of the subject in the branch (subject_type 3), not the theory.
        $this->assign($s, $this->teacher($s, $user), ['subject_type' => 3]);
        [$a] = $s['students'];

        // Without the results pages' own right: the sheet is the gradebook's view.
        $this->sheet($s, $user)->assertOk()->assertInertia(fn ($p) => $p->where('can_enter_grades', true));

        $this->enter($s, $user, [
            ['enrollment_id' => $a, 'item_id' => $s['practical'], 'value' => '70'],
            ['enrollment_id' => $a, 'item_id' => $s['theory'], 'value' => '10'],
        ], 'rs-teacher-1')->assertRedirect()->assertSessionHas('error')
            ->assertSessionHas('grading_errors', fn ($errors) => collect($errors)->contains(fn ($e) => $e['item_id'] === $s['theory'] && $e['code'] === 'grading.not_assigned'));
        $this->assertSame(1, $this->grades($s)->where('is_current', true)->where('assessment_item_id', $s['practical'])->count());
        $this->assertSame(0, $this->grades($s)->where('is_current', true)->where('assessment_item_id', $s['theory'])->count());
    }

    #[Test]
    public function without_any_grades_or_results_right_the_sheet_and_entry_are_refused(): void
    {
        $s = $this->scene();
        $nobody = User::factory()->create();

        $this->sheet($s, $nobody)->assertForbidden();
        $this->enter($s, $nobody, [['enrollment_id' => $s['students'][0], 'item_id' => $s['theory'], 'value' => '10']], 'rs-nobody')->assertForbidden();
        $this->assertSame(0, $this->grades($s)->count());
    }

    #[Test]
    public function the_retired_exam_path_correction_answers_gone(): void
    {
        $s = $this->scene();
        $this->actingAs($this->manager($s['school']))->withSession(['current_school_id' => $s['school']])
            ->post('/results/sheet/marks/1/correct', ['academic_year_id' => $s['year'], 'score' => 1, 'is_absent' => false, 'reason' => 'xyz'])
            ->assertStatus(410);
    }

    /** A teacher assigned to the whole subject in the branch (DEC-077, phase 2). */
    private function wholeTeacher(array $s): User
    {
        $user = User::factory()->create();
        app(SecurityPermissionSeeder::class)->grantGradesTeacher($user, $s['school']);
        $this->assign($s, $this->teacher($s, $user), []);

        return $user;
    }

    /** @param  array<string, mixed>  $settings */
    private function storeSettings(array $s, string $page, array $settings): void
    {
        DB::table(SchemaHelper::qualified('results', 'page_settings'))->insert([
            'school_id' => $s['school'], 'academic_year_id' => $s['year'], 'page' => $page, 'settings' => json_encode($settings, JSON_UNESCAPED_UNICODE),
        ]);
    }

    /** The scene section's key as «إدخال الدرجات» stores it: branch · specialization · class · section name. */
    private function placeKey(array $s): string
    {
        $name = (string) DB::table(SchemaHelper::qualified('enrollment', 'sections'))->where('id', $s['section'])->value('name');

        return $s['branch'].':0:'.$s['class'].':'.$name;
    }

    #[Test]
    public function nothing_stored_leaves_entry_open_and_a_closed_place_refuses_the_teacher_only(): void
    {
        $s = $this->scene();
        $teacher = $this->wholeTeacher($s);
        $manager = $this->manager($s['school']);
        [$a, $b] = $s['students'];

        // No «إدخال الدرجات» stored: every place open.
        $this->enter($s, $teacher, [['enrollment_id' => $a, 'item_id' => $s['theory'], 'value' => '11']], 'rs-win-1')->assertSessionHas('success');

        // Stored with another place open only: the teacher's rows are refused, staff (enter any) are not held.
        $this->storeSettings($s, 'entry-window', ['open' => ['999:0:999:Z'], 'published' => []]);
        $this->enter($s, $teacher, [['enrollment_id' => $b, 'item_id' => $s['theory'], 'value' => '12']], 'rs-win-2')
            ->assertSessionHas('error')
            ->assertSessionHas('grading_errors', fn ($e) => collect($e)->contains(fn ($x) => $x['code'] === 'grading.entry_closed'));
        $this->assertSame(0, $this->grades($s)->where('is_current', true)->where('enrollment_id', $b)->count());
        $this->enter($s, $manager, [['enrollment_id' => $b, 'item_id' => $s['theory'], 'value' => '12']], 'rs-win-3')->assertSessionHas('success');
    }

    #[Test]
    public function the_sections_place_open_lets_the_teacher_enter(): void
    {
        $s = $this->scene();
        $teacher = $this->wholeTeacher($s);
        $this->storeSettings($s, 'entry-window', ['open' => [$this->placeKey($s)], 'published' => []]);

        $this->enter($s, $teacher, [['enrollment_id' => $s['students'][0], 'item_id' => $s['theory'], 'value' => '13']], 'rs-open-1')->assertSessionHas('success');
        $this->assertSame(1, $this->grades($s)->where('is_current', true)->count());
    }

    #[Test]
    public function view_only_or_a_past_date_closes_entry_and_blocked_refuses_the_sheet(): void
    {
        $s = $this->scene();
        $teacher = $this->wholeTeacher($s);
        $a = $s['students'][0];

        $this->storeSettings($s, 'teacher-access', ['mode' => 'view_only']);
        $this->sheet($s, $teacher)->assertOk()->assertInertia(fn ($p) => $p->where('entry_closed', true)->where('can_enter_grades', false));
        $this->enter($s, $teacher, [['enrollment_id' => $a, 'item_id' => $s['theory'], 'value' => '10']], 'rs-acc-1')
            ->assertRedirect()->assertSessionHas('error', 'grading.entry_closed');

        $settings = SchemaHelper::qualified('results', 'page_settings');
        DB::table($settings)->where('school_id', $s['school'])->where('page', 'teacher-access')
            ->update(['settings' => json_encode(['mode' => 'edit', 'until' => '2000-01-01']), 'version' => DB::raw('version + 1')]);
        $this->enter($s, $teacher, [['enrollment_id' => $a, 'item_id' => $s['theory'], 'value' => '10']], 'rs-acc-2')
            ->assertSessionHas('error', 'grading.entry_closed');

        DB::table($settings)->where('school_id', $s['school'])->where('page', 'teacher-access')
            ->update(['settings' => json_encode(['mode' => 'blocked']), 'version' => DB::raw('version + 1')]);
        $this->sheet($s, $teacher)->assertForbidden();
        // Staff are not held by the teachers' rules.
        $this->sheet($s, $this->manager($s['school']))->assertOk()->assertInertia(fn ($p) => $p->where('entry_closed', false));
        $this->assertSame(0, $this->grades($s)->count());
    }

    /**
     * The whole flow (DEC-077): the teacher enters on /results and sends, a manager approves on /exams, the results
     * manager calculates — 75 / 55 passed, 25 failed (the «نظام الدرجات» workflow test's marks).
     *
     * @return array{resultsManager: User}
     */
    private function approvedAndCalculated(array $s): array
    {
        $teacher = $this->wholeTeacher($s);
        $manager = $this->manager($s['school']);
        $resultsManager = User::factory()->create();
        app(SecurityPermissionSeeder::class)->grantResultsManager($resultsManager, $s['school']);
        [$a, $b, $c] = $s['students'];
        $rows = [];
        foreach ([[$a, '15', '60'], [$b, '5', '50'], [$c, 'م', '20']] as [$e, $t, $p]) {
            $rows[] = ['enrollment_id' => $e, 'item_id' => $s['theory'], 'value' => $t];
            $rows[] = ['enrollment_id' => $e, 'item_id' => $s['practical'], 'value' => $p];
        }
        $this->enter($s, $teacher, $rows, 'flow-enter')->assertSessionHas('success');
        $this->actingAs($teacher)->withSession(['current_school_id' => $s['school']])->from('/results/sheet')
            ->post('/results/sheet/submit', ['academic_year_id' => $s['year'], 'section_id' => $s['section'], 'subject_id' => $s['subject'], 'period_id' => $s['month']],
                ['X-Idempotency-Key' => 'flow-submit'])
            ->assertSessionHas('success');
        $sheet = (int) DB::table(SchemaHelper::qualified('grading', 'gradebook_sheets'))->where('section_id', $s['section'])->where('item_id', $s['month'])->value('id');
        $this->actingAs($manager)->withSession(['current_school_id' => $s['school']])->from('/exams/gradebook')
            ->post('/exams/gradebook/sheets/'.$sheet.'/transition', ['action' => 'approve'], ['X-Idempotency-Key' => 'flow-approve'])
            ->assertSessionHas('success', 'grading.flash.approve');
        $this->actingAs($resultsManager)->withSession(['current_school_id' => $s['school']])->from('/exams/results')
            ->post('/exams/results/commit', ['academic_year_id' => $s['year'], 'section_id' => $s['section'], 'subject_id' => $s['subject']], ['X-Idempotency-Key' => 'flow-commit'])
            ->assertSessionHas('success');

        return ['resultsManager' => $resultsManager];
    }

    #[Test]
    public function the_reports_and_entry_progress_read_the_calculated_results_of_the_gradebook(): void
    {
        $s = $this->scene();
        ['resultsManager' => $rm] = $this->approvedAndCalculated($s);

        $this->actingAs($rm)->withSession(['current_school_id' => $s['school']])
            // The year's figures are the students' reports' (owner's request, 2026-12-08: «تقارير الطلاب»).
            ->get('/results/reports?academic_year_id='.$s['year'])->assertOk()->assertInertia(fn ($p) => $p
            ->component('exams/reports')
            ->where('academic.sections.0.section_id', $s['section'])
            ->where('academic.sections.0.students', 3)
            ->where('academic.sections.0.passed_all', 2)
            ->where('academic.sections.0.failed', 1)
            ->where('academic.subjects.0.subject_id', $s['subject'])
            ->where('academic.subjects.0.results', 3)
            ->where('academic.subjects.0.passed', 2)
            ->where('academic.subjects.0.highest', fn ($v) => (float) $v === 75.0)
            ->where('academic.marks.0.marks', 6)
            ->where('academic.marks.0.students', 3));
        // The same rows as «النتائج والاحتساب» on /exams.
        $this->assertSame(3, DB::table(SchemaHelper::qualified('grading', 'subject_results'))->where('section_id', $s['section'])->where('is_current', true)->count());

        $this->actingAs($rm)->withSession(['current_school_id' => $s['school']])
            ->get('/results/entry-progress?academic_year_id='.$s['year'])->assertOk()
            ->assertInertia(fn ($p) => $p->where('entered.'.$s['subject'].':'.$s['section'], 3));
    }

    private function publisher(int $school): User
    {
        $user = User::factory()->create();
        $seeder = app(SecurityPermissionSeeder::class);
        $seeder->grantResultsViewer($user, $school);
        $seeder->grantResultsPublisher($user, $school);

        return $user;
    }

    private function publish(array $s, User $as, ?int $periodId, string $key): TestResponse
    {
        return $this->actingAs($as)->withSession(['current_school_id' => $s['school']])->from('/results/grading-publications')
            ->post('/results/grading-publications', ['academic_year_id' => $s['year'], 'section_id' => $s['section'], 'period_id' => $periodId],
                ['X-Idempotency-Key' => $key]);
    }

    /** A portal user who may see the scene's first student. */
    private function portalUserOf(array $s): User
    {
        $user = User::factory()->create();
        app(SecurityPermissionSeeder::class)->grantPortalResultsViewer($user, $s['school']);
        $studentId = (int) DB::table(SchemaHelper::qualified('enrollment', 'enrollments'))->where('id', $s['students'][0])->value('student_id');
        DB::table(SchemaHelper::qualified('security', 'scopes'))->insert([
            'user_id' => $user->id, 'scope_type' => PortalScopeType::STUDENT, 'scope_id' => $studentId, 'created_at' => now(),
        ]);

        return $user;
    }

    #[Test]
    public function results_are_published_only_once_approved_and_calculated(): void
    {
        $s = $this->scene();
        $publisher = $this->publisher($s['school']);

        // Nothing calculated: refused, nothing written.
        $this->publish($s, $publisher, null, 'pub-early')->assertSessionHas('error', 'grading.publish.not_ready');
        // Only results.publish publishes (DEC-003): a grades manager cannot.
        $this->publish($s, $this->manager($s['school']), null, 'pub-manager')->assertSessionHas('error', 'grading.forbidden');

        $this->approvedAndCalculated($s);
        $this->actingAs($publisher)->withSession(['current_school_id' => $s['school']])
            ->get('/results/grading-publications?academic_year_id='.$s['year'])->assertOk()->assertInertia(fn ($p) => $p
            ->component('results/grading-publications')
            ->where('sections.0.section_id', $s['section'])
            ->where('sections.0.ready', true)
            ->where('periods.0.id', $s['month'])
            ->where('can_publish', true));

        $this->publish($s, $publisher, null, 'pub-final')->assertSessionHas('success', 'grading.flash.published?students=3');
        $this->publish($s, $publisher, null, 'pub-again')->assertSessionHas('error', 'grading.publish.already');
        $this->publish($s, $publisher, $s['month'], 'pub-month')->assertSessionHas('success');

        $rows = DB::table(SchemaHelper::qualified('results', 'result_publications'))->where('school_id', $s['school'])->where('kind', 'grading')->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertNull($rows[0]->assessment_item_id);
        $this->assertSame($s['month'], (int) $rows[1]->assessment_item_id);
        $final = collect(json_decode((string) $rows[0]->published_snapshot, true))->keyBy('enrollment_id');
        $this->assertSame('75.00', $final[$s['students'][0]]['value']);
    }

    /**
     * QA-D-003: the drift of a «نظام الدرجات» publication is counted against grading.subject_results (the snapshot's
     * result ids), not against results.annual_results — which made every entry of every grading publication «drifted».
     */
    #[Test]
    public function a_grading_publication_drifts_only_for_the_results_that_changed(): void
    {
        $s = $this->scene();
        $publisher = $this->publisher($s['school']);
        $this->approvedAndCalculated($s);
        $this->publish($s, $publisher, null, 'drift-pub')->assertSessionHas('success');

        $publication = DB::table(SchemaHelper::qualified('results', 'result_publications'))->where('school_id', $s['school'])->where('kind', 'grading')->first();
        $drift = fn (): int => (int) collect(app(ResultPublicationRepositoryInterface::class)->activeWithDrift($s['school']))
            ->firstWhere('publication_id', (int) $publication->id)['drifted'];
        $this->assertSame(0, $drift(), 'a fresh publication has no drift');

        // One published result stops being current (as a recalculation does): exactly that entry drifts.
        $resultId = (int) json_decode((string) $publication->published_snapshot, true)[0]['result_id'];
        DB::table(SchemaHelper::qualified('grading', 'subject_results'))->where('id', $resultId)->update(['is_current' => false]);
        $this->assertSame(1, $drift());
    }

    #[Test]
    public function the_student_sees_the_published_result_until_it_is_withdrawn(): void
    {
        $s = $this->scene();
        $publisher = $this->publisher($s['school']);
        $this->approvedAndCalculated($s);
        $student = $this->portalUserOf($s);

        // Calculated but not published: the student sees nothing.
        $this->actingAs($student)->withSession(['current_school_id' => $s['school']])->get('/portal/results')
            ->assertOk()->assertInertia(fn ($p) => $p->has('rows', 0));

        $this->publish($s, $publisher, null, 'portal-pub')->assertSessionHas('success');
        $this->actingAs($student)->withSession(['current_school_id' => $s['school']])->get('/portal/results')
            ->assertOk()->assertInertia(fn ($p) => $p
            ->has('rows', 1)
            ->where('rows.0.enrollment_id', $s['students'][0])
            ->has('rows.0.terms', 1)
            ->where('rows.0.terms.0.value', '75.00'));

        // Withdrawn with a reason: gone for the student; the row stays.
        $id = (int) DB::table(SchemaHelper::qualified('results', 'result_publications'))->where('school_id', $s['school'])->value('id');
        $this->actingAs($publisher)->withSession(['current_school_id' => $s['school']])->from('/results/grading-publications')
            ->post('/results/publications/'.$id.'/withdraw', ['reason' => 'مراجعة'], ['X-Idempotency-Key' => 'portal-withdraw'])
            ->assertSessionHas('success');
        $this->actingAs($student)->withSession(['current_school_id' => $s['school']])->get('/portal/results')
            ->assertOk()->assertInertia(fn ($p) => $p->has('rows', 0));
        $this->assertSame('withdrawn', DB::table(SchemaHelper::qualified('results', 'result_publications'))->where('id', $id)->value('status'));
    }

    #[Test]
    public function the_gradebook_takes_one_several_or_all_subjects(): void
    {
        $s = $this->scene();
        $manager = $this->manager($s['school']);
        $other = (int) DB::table(SchemaHelper::qualified('curriculum', 'subjects'))->insertGetId([
            'code' => 'RSG2'.substr(uniqid(), -4), 'name' => 'رسم', 'subject_type' => 1, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $get = fn (string $subjects) => $this->actingAs($manager)->withSession(['current_school_id' => $s['school']])
            ->get('/exams/gradebook?academic_year_id='.$s['year'].'&section_id='.$s['section'].'&subject_id='.$subjects);

        // One subject: its register (and its entry), as before.
        $get((string) $s['subject'])->assertOk()->assertInertia(fn ($p) => $p
            ->where('subject_ids', [$s['subject']])->where('filters.subject_id', $s['subject'])
            ->whereNot('register', null)->where('registers', []));
        // Several (or all): each subject's register, read only; no single register, no entry.
        $get($s['subject'].','.$other)->assertOk()->assertInertia(fn ($p) => $p
            ->where('subject_ids', [$s['subject'], $other])->where('filters.subject_id', null)
            ->where('register', null)->has('registers', 2)
            ->where('registers.0.subject_id', $s['subject'])->where('registers.1.subject_id', $other));
    }

    #[Test]
    public function the_review_list_names_the_teachers_of_each_sheet(): void
    {
        $s = $this->scene();
        $manager = $this->manager($s['school']);
        $this->enter($s, $manager, [['enrollment_id' => $s['students'][0], 'item_id' => $s['theory'], 'value' => '10']], 'rv-teacher')->assertSessionHas('success');
        $first = (int) DB::table(SchemaHelper::qualified('teachers', 'teaching_assignments'))->where('subject_id', $s['subject'])->value('teacher_id');
        $firstName = (string) DB::table(SchemaHelper::qualified('teachers', 'teachers'))->where('id', $first)->value('full_name');
        $second = $this->teacher($s, User::factory()->create());
        $this->assign($s, $second, ['class_id' => $s['class']]);
        $secondName = (string) DB::table(SchemaHelper::qualified('teachers', 'teachers'))->where('id', $second)->value('full_name');
        $get = fn (string $q) => $this->actingAs($manager)->withSession(['current_school_id' => $s['school']])->get('/exams/review?academic_year_id='.$s['year'].$q);

        // «اسم المدرس» after «المادة» (owner's request, 2026-12-07): every teacher of the subject there …
        $both = collect([$firstName, $secondName])->sort()->implode('، ');
        $get('')->assertOk()->assertInertia(fn ($p) => $p
            ->component('exams/review')
            ->where('sheets.0.subject_id', $s['subject'])
            ->where('sheets.0.teacher_names', $both)
            // … and the side panel knows each teacher's subjects (subject ↔ teacher narrow each other).
            ->where('gradingShell.lookups.teachers', fn ($list) => collect($list)->firstWhere('id', $second)['subject_ids'] === [$s['subject']]));
        // … only the chosen teacher when one is chosen.
        $get('&teacher_id='.$second)->assertOk()->assertInertia(fn ($p) => $p->where('sheets.0.teacher_names', $secondName));
    }

    #[Test]
    public function the_entry_window_lists_only_the_places_that_hold_students(): void
    {
        $schoolId = $this->createSchool('SCH-RS-M', 'Results sheet marks');
        $yearId = $this->createAcademicYear();
        $g = $this->seedExamGradeGraph($schoolId, $yearId, 'RS');
        $sectionId = (int) DB::table(SchemaHelper::qualified('enrollment', 'enrollments'))->where('id', $g['enrollment_id'])->value('section_id');
        $this->actingAs($this->manager($schoolId));
        $branch = fn (string $code) => (int) DB::table(SchemaHelper::qualified('organization', 'branches'))->insertGetId([
            'school_id' => $g['school_id'], 'code' => $code, 'name' => $code, 'status' => 1,
        ]);
        $department = fn (int $branchId, string $code) => (int) DB::table(SchemaHelper::qualified('organization', 'departments'))->insertGetId([
            'school_id' => $g['school_id'], 'branch_id' => $branchId, 'code' => $code, 'name' => $code, 'department_type' => 1, 'status' => 1,
        ]);
        $used = $branch('BR-USED');
        $usedDepartment = $department($used, 'DEP-USED');
        $department($used, 'DEP-EMPTY');
        $department($branch('BR-EMPTY'), 'DEP-ELSE');
        DB::table(SchemaHelper::qualified('enrollment', 'enrollments'))->where('id', $g['enrollment_id'])
            ->update(['branch_id' => $used, 'department_id' => $usedDepartment]);

        // Owner's request (2026-11-30): no made-up branch × specialization × grade × section rows — only where students are.
        $this->withSession(['current_school_id' => $schoolId])->get('/results/entry-window')
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page
                ->component('results/entry-window')
                ->where('structure.places', [['branch_id' => $used, 'department_id' => $usedDepartment, 'section_id' => $sectionId]]));
    }
}
