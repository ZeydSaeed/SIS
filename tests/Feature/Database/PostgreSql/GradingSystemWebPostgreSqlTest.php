<?php

namespace Tests\Feature\Database\PostgreSql;

use App\Database\SchemaHelper;
use App\Database\StudentGradesPartitionManager;
use App\Models\User;
use Database\Seeders\SecurityPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSecurity;
use Tests\Support\Database\PostgreSqlIntegrationTestCase;

/**
 * «نظام الدرجات» end to end on PostgreSQL (ADR-026): a scheme (plan) with a monthly period split into theory and
 * practical components, a teacher assigned to the practical part only, a manager who approves, the official marks in
 * exams.student_grades WITHOUT any exam record, the calculation and its commit.
 */
final class GradingSystemWebPostgreSqlTest extends PostgreSqlIntegrationTestCase
{
    use InteractsWithSecurity;

    /** @return array<string, mixed> */
    private function scene(): array
    {
        $school = $this->createSchool('SCH-GRD', 'Grading');
        $year = $this->createAcademicYear('AY-GRD');
        StudentGradesPartitionManager::ensurePartitionForAcademicYear($year);
        DB::statement("SELECT set_config('app.current_school_id', ?, false)", [(string) $school]);
        $branch = (int) DB::table(SchemaHelper::qualified('organization', 'branches'))->insertGetId([
            'school_id' => $school, 'code' => 'BR-G', 'name' => 'صناعي', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $subject = (int) DB::table(SchemaHelper::qualified('curriculum', 'subjects'))->insertGetId([
            'code' => 'ELC'.substr(uniqid(), -4), 'name' => 'كهرباء', 'subject_type' => 3, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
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

        // The scheme: one weighted group of a monthly period (theory 20 + practical 80) — active, scoped to the school.
        $plan = (int) DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))->insertGetId([
            'school_id' => $school, 'academic_year_id' => $year, 'code' => 'VOC', 'name' => 'مهني', 'status' => 1, 'version_no' => 1,
            'pass_score' => '50.00', 'decimals' => 2,
        ]);
        $items = SchemaHelper::qualified('exams', 'assessment_plan_items');
        $month = (int) DB::table($items)->insertGetId(['plan_id' => $plan, 'school_id' => $school, 'kind' => 2, 'title' => 'الشهر الأول', 'delivery_mode' => 1, 'max_score' => '100.00', 'sort_order' => 1]);
        $theory = (int) DB::table($items)->insertGetId(['plan_id' => $plan, 'school_id' => $school, 'parent_id' => $month, 'kind' => 3, 'title' => 'نظري', 'max_score' => '20.00', 'sort_order' => 1, 'component_type' => 1]);
        $practical = (int) DB::table($items)->insertGetId(['plan_id' => $plan, 'school_id' => $school, 'parent_id' => $month, 'kind' => 3, 'title' => 'عملي', 'max_score' => '80.00', 'sort_order' => 2, 'component_type' => 2, 'pass_score' => '40.00']);
        DB::table(SchemaHelper::qualified('exams', 'assessment_plan_scopes'))->insert(['plan_id' => $plan, 'school_id' => $school]);
        DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))->where('id', $plan)->update(['status' => 2, 'effective_from' => '2026-09-01']);

        return compact('school', 'year', 'branch', 'subject', 'class', 'section', 'students', 'plan', 'month', 'theory', 'practical');
    }

    private function user(string $role, int $school): User
    {
        $user = User::factory()->create();
        app(SecurityPermissionSeeder::class)->{'grant'.$role}($user, $school);

        return $user;
    }

    /** A teacher of the school assigned to the subject's practical part (subject_type 3) in the branch. */
    private function practicalTeacher(array $s): User
    {
        $user = $this->user('GradesTeacher', $s['school']);
        $teacher = (int) DB::table(SchemaHelper::qualified('teachers', 'teachers'))->insertGetId([
            'user_id' => $user->id, 'employee_code' => 'T'.uniqid(), 'first_name' => 'م', 'last_name' => 'ع', 'full_name' => 'مدرس عملي', 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table(SchemaHelper::qualified('teachers', 'teacher_schools'))->insert([
            'teacher_id' => $teacher, 'school_id' => $s['school'], 'academic_year_id' => $s['year'], 'created_at' => now(),
        ]);
        DB::table(SchemaHelper::qualified('teachers', 'teaching_assignments'))->insert([
            'teacher_id' => $teacher, 'school_id' => $s['school'], 'academic_year_id' => $s['year'], 'subject_id' => $s['subject'],
            'branch_id' => $s['branch'], 'subject_type' => 3, 'role' => 1, 'status' => 1, 'effective_from' => '2026-01-01',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $user;
    }

    private function save(array $s, array $rows, string $key, ?User $as = null): \Illuminate\Testing\TestResponse
    {
        if ($as !== null) {
            $this->actingAs($as);
        }

        return $this->withSession(['current_school_id' => $s['school']])
            ->from('/exams/gradebook')
            ->post('/exams/gradebook/save', [
                'academic_year_id' => $s['year'], 'section_id' => $s['section'], 'subject_id' => $s['subject'], 'item_id' => $s['month'],
                'rows' => $rows,
            ], ['X-Idempotency-Key' => $key]);
    }

    private function sheetId(array $s): int
    {
        return (int) DB::table(SchemaHelper::qualified('grading', 'gradebook_sheets'))->where('item_id', $s['month'])->where('section_id', $s['section'])->value('id');
    }

    private function step(array $s, User $as, string $action, string $key, ?string $note = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($as)->withSession(['current_school_id' => $s['school']])->from('/exams/gradebook')
            ->post('/exams/gradebook/sheets/'.$this->sheetId($s).'/transition', ['action' => $action, 'note' => $note], ['X-Idempotency-Key' => $key]);
    }

    private function grades(array $s): \Illuminate\Database\Query\Builder
    {
        return DB::table(SchemaHelper::qualified('exams', 'student_grades'))->where('school_id', $s['school'])->where('academic_year_id', $s['year']);
    }

    #[Test]
    public function assignments_filter_by_place_subject_part_role_and_state(): void
    {
        $s = $this->scene();
        $this->practicalTeacher($s);
        $manager = $this->user('GradesManager', $s['school']);
        $get = fn (string $q) => $this->actingAs($manager)->withSession(['current_school_id' => $s['school']])->get('/exams/assignments?academic_year_id='.$s['year'].$q);

        $get('')->assertOk()->assertInertia(fn ($a) => $a->has('rows', 1));
        $get('&branch_id='.$s['branch'].'&subject_id='.$s['subject'].'&part=3&role=1&status=1')->assertOk()->assertInertia(fn ($a) => $a->has('rows', 1)->where('filters.part', '3'));
        foreach (['&part=whole', '&part=1', '&role=2', '&status=2', '&class_id=999999', '&branch_id=999999'] as $q) {
            $get($q)->assertOk()->assertInertia(fn ($a) => $a->has('rows', 0));
        }
    }

    #[Test]
    public function the_register_previews_the_chosen_parts_and_items_carry_an_abbreviation(): void
    {
        $s = $this->scene();
        $manager = $this->user('GradesManager', $s['school']);
        $this->actingAs($manager);
        $this->save($s, [['enrollment_id' => $s['students'][0], 'item_id' => $s['theory'], 'value' => '15']], 'reg-save');
        $items = SchemaHelper::qualified('exams', 'assessment_plan_items');
        $plans = SchemaHelper::qualified('exams', 'assessment_plans');
        DB::table($plans)->where('id', $s['plan'])->update(['status' => 1]);
        DB::table($items)->where('id', $s['theory'])->update(['abbreviation' => 'ن 1']);
        DB::table($plans)->where('id', $s['plan'])->update(['status' => 2]);

        $get = fn (string $q) => $this->withSession(['current_school_id' => $s['school']])->get('/exams/gradebook?academic_year_id='.$s['year'].'&subject_id='.$s['subject'].$q);
        $get('&section_id='.$s['section'])->assertOk()->assertInertia(fn ($a) => $a
            ->where('sheet', null)
            ->has('register.rows', count($s['students']))
            ->where('register.columns', fn ($cols) => collect($cols)->contains(fn ($c) => $c['id'] === $s['theory'] && $c['abbreviation'] === 'ن 1'))
            ->where('register.rows', fn ($rows) => collect($rows)->firstWhere('enrollment_id', $s['students'][0])['cells'][(string) $s['theory']] !== '')
            // Each row carries its decision and final mark; each column its heading group (null without headings).
            ->where('register.rows', fn ($rows) => collect($rows)->every(fn ($r) => is_int($r['status']) && array_key_exists('final', $r)))
            ->where('register.columns', fn ($cols) => collect($cols)->every(fn ($c) => array_key_exists('group', $c) && array_key_exists('leaf', $c))));
        // One chosen part → only it (and what is under it); the whole class when no section is chosen.
        $get('&class_id='.$s['class'].'&items='.$s['theory'])->assertOk()->assertInertia(fn ($a) => $a->has('register.columns', 1)->has('register.rows', count($s['students'])));

        // The heading names the place and subject; one student's mark history lists the stored mark and who entered it.
        $get('&section_id='.$s['section'].'&history='.$s['students'][0])->assertOk()->assertInertia(fn ($a) => $a
            ->where('register.heading.subject', fn ($v) => is_string($v) && $v !== '')
            ->where('register.heading.class', fn ($v) => is_string($v) && $v !== '')
            ->where('register.history_of', $s['students'][0])
            ->where('register.history', fn ($h) => collect($h)->contains(fn ($e) => $e['item_id'] === $s['theory'] && (float) $e['value'] === 15.0 && $e['current'] === true && $e['actor'] !== null)));
        // A student outside the listed place gets no history (same access as the table).
        $get('&section_id='.$s['section'].'&history=999999')->assertOk()->assertInertia(fn ($a) => $a->where('register.history', null));
    }

    #[Test]
    public function the_register_heading_is_saved_as_clean_data_by_whoever_configures_grading(): void
    {
        $s = $this->scene();
        $box = ['id' => 'title', 'text' => 'سجل درجات الطلبة {السنة}', 'x' => 30, 'y' => 0, 'w' => 40, 'font' => 'Tahoma', 'size' => 22, 'bold' => true, 'italic' => false, 'underline' => true, 'align' => 'center', 'color' => '#1B263B'];
        $template = ['height' => 120, 'border' => true, 'margins' => ['top' => 10, 'right' => 18, 'bottom' => 10, 'left' => 18], 'boxes' => [$box]];
        $post = fn (User $as, array $tpl, string $key) => $this->actingAs($as)->withSession(['current_school_id' => $s['school']])->from('/exams/gradebook')
            ->post('/exams/gradebook/heading', ['academic_year_id' => $s['year'], 'template' => $tpl], ['X-Idempotency-Key' => $key]);
        $stored = fn () => DB::table('grading.page_settings')->where('school_id', $s['school'])->where('academic_year_id', $s['year'])->where('key', 'register_heading')->value('settings');

        // A teacher may not change the school's heading.
        $post($this->user('GradesTeacher', $s['school']), $template, 'head-t')->assertSessionHas('error');
        $this->assertNull($stored());

        $manager = $this->user('GradesManager', $s['school']);
        $post($manager, $template, 'head-1')->assertSessionHas('success');
        $saved = json_decode((string) $stored(), true);
        $this->assertSame('سجل درجات الطلبة {السنة}', $saved['boxes'][0]['text']);
        $this->assertSame('#1b263b', $saved['boxes'][0]['color']);
        $this->assertSame('Tahoma', $saved['boxes'][0]['font']);

        // A font outside the school's set or a markup-like id is refused; nothing changes.
        $post($manager, [...$template, 'boxes' => [[...$box, 'font' => 'Comic Sans']]], 'head-2')->assertSessionHasErrors('template.boxes.0.font');
        $post($manager, [...$template, 'boxes' => [[...$box, 'id' => '<b>x</b>']]], 'head-3')->assertSessionHasErrors('template.boxes.0.id');
        $this->assertSame('Tahoma', json_decode((string) $stored(), true)['boxes'][0]['font']);

        // The page hands the stored heading to the register.
        $this->actingAs($manager)->withSession(['current_school_id' => $s['school']])->get('/exams/gradebook?academic_year_id='.$s['year'].'&subject_id='.$s['subject'].'&section_id='.$s['section'])
            ->assertOk()->assertInertia(fn ($a) => $a->where('registerHeading.boxes.0.id', 'title'));
    }

    #[Test]
    public function manual_marks_go_to_the_official_source_without_any_exam_record(): void
    {
        $s = $this->scene();
        $manager = $this->user('GradesManager', $s['school']);
        [$a, $b, $c] = $s['students'];

        $this->save($s, [
            ['enrollment_id' => $a, 'item_id' => $s['theory'], 'value' => '15'],
            ['enrollment_id' => $a, 'item_id' => $s['practical'], 'value' => '٦٠'],
            ['enrollment_id' => $b, 'item_id' => $s['theory'], 'value' => 'غ'],
            ['enrollment_id' => $b, 'item_id' => $s['practical'], 'value' => '30'],
            ['enrollment_id' => $c, 'item_id' => $s['theory'], 'value' => '21'],
        ], 'save-1', $manager)->assertRedirect('/exams/gradebook')->assertSessionHas('error', 'grading.flash.partial?saved=4&cleared=0&failed=1');

        $rows = $this->grades($s)->where('is_current', true)->orderBy('id')->get();
        $this->assertCount(4, $rows);
        foreach ($rows as $row) {
            $this->assertNull($row->exam_enrollment_id);
            $this->assertNull($row->exam_session_id);
            $this->assertSame($s['plan'], (int) $row->assessment_plan_id);
            $this->assertSame(2, (int) $row->status);
        }
        $this->assertSame(0, DB::table(SchemaHelper::qualified('exams', 'exams'))->count(), 'no exam was created');
        $this->assertSame(0, DB::table(SchemaHelper::qualified('exams', 'exam_sessions'))->count());

        // A change is VOID + INSERT: the history keeps the first value.
        $this->save($s, [['enrollment_id' => $a, 'item_id' => $s['theory'], 'value' => '16']], 'save-2')->assertSessionHas('success');
        $history = $this->grades($s)->where('enrollment_id', $a)->where('assessment_item_id', $s['theory'])->orderBy('id')->get();
        $this->assertCount(2, $history);
        $this->assertSame(5, (int) $history[0]->status);
        $this->assertSame((int) $history[0]->id, (int) $history[1]->correction_of_grade_id);

        // The same key replays (nothing new); in-place updates of the official row are still refused by the trigger.
        $this->save($s, [['enrollment_id' => $a, 'item_id' => $s['theory'], 'value' => '16']], 'save-2')->assertSessionHas('success');
        $this->assertCount(2, $this->grades($s)->where('enrollment_id', $a)->where('assessment_item_id', $s['theory'])->get());
        $this->expectException(\Illuminate\Database\QueryException::class);
        $this->grades($s)->where('id', $history[1]->id)->update(['score' => '19']);
    }

    #[Test]
    public function a_teacher_enters_only_the_component_of_their_assignment(): void
    {
        $s = $this->scene();
        $teacher = $this->practicalTeacher($s);
        [$a] = $s['students'];

        $this->save($s, [
            ['enrollment_id' => $a, 'item_id' => $s['practical'], 'value' => '70'],
            ['enrollment_id' => $a, 'item_id' => $s['theory'], 'value' => '10'],
        ], 'teacher-1', $teacher)->assertSessionHas('error', 'grading.flash.partial?saved=1&cleared=0&failed=1');
        $this->assertSame([['enrollment_id' => $a, 'item_id' => $s['theory'], 'code' => 'grading.not_assigned']], session('grading_errors'));

        // The page shows the theory cells read-only for this teacher.
        $this->actingAs($teacher)->withSession(['current_school_id' => $s['school']])
            ->get("/exams/gradebook?academic_year_id={$s['year']}&section_id={$s['section']}&subject_id={$s['subject']}&item_id={$s['month']}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('exams/gradebook')
                ->where('sheet.rows.0.cells.'.$s['practical'].'.editable', true)
                ->where('sheet.rows.0.cells.'.$s['theory'].'.editable', false)
                ->where('sheet.stats.students', 3));
    }

    #[Test]
    public function the_sheet_workflow_finalizes_marks_with_four_eyes_and_results_need_approval(): void
    {
        $s = $this->scene();
        $teacher = $this->practicalTeacher($s);
        $manager = $this->user('GradesManager', $s['school']);
        $resultsManager = $this->user('ResultsManager', $s['school']);
        [$a, $b, $c] = $s['students'];

        $rows = [];
        foreach ([[$a, '15', '60'], [$b, '5', '50'], [$c, 'م', '20']] as [$e, $t, $p]) {
            $rows[] = ['enrollment_id' => $e, 'item_id' => $s['theory'], 'value' => $t];
            $rows[] = ['enrollment_id' => $e, 'item_id' => $s['practical'], 'value' => $p];
        }
        $this->save($s, [$rows[1]], 'wf-0', $teacher)->assertSessionHas('success');
        $this->step($s, $teacher, 'submit', 'wf-submit-early')->assertSessionHas('error', 'grading.sheet.incomplete');

        $this->save($s, $rows, 'wf-1', $manager)->assertSessionHas('success');
        $this->step($s, $teacher, 'submit', 'wf-submit')->assertSessionHas('success', 'grading.flash.submit');
        $this->save($s, [$rows[0]], 'wf-locked', $manager)->assertSessionHas('error', 'grading.sheet.not_editable');
        $this->step($s, $teacher, 'approve', 'wf-teacher-approve')->assertSessionHas('error', 'grading.forbidden');
        $this->step($s, $manager, 'return', 'wf-return-no-note')->assertSessionHas('error', 'grading.note_required');

        // Preview works on entered marks; the commit needs approved ones.
        $this->actingAs($resultsManager)->withSession(['current_school_id' => $s['school']])
            ->get("/exams/results?academic_year_id={$s['year']}&section_id={$s['section']}&subject_id={$s['subject']}&preview=1")
            ->assertOk()->assertInertia(fn (Assert $page) => $page->where('preview.counts.students', 3)->where('preview.not_final', 6));
        $commit = fn (string $key) => $this->actingAs($resultsManager)->withSession(['current_school_id' => $s['school']])->from('/exams/results')
            ->post('/exams/results/commit', ['academic_year_id' => $s['year'], 'section_id' => $s['section'], 'subject_id' => $s['subject']], ['X-Idempotency-Key' => $key]);
        $commit('commit-early')->assertSessionHas('error', 'grading.results.not_approved');

        $this->step($s, $manager, 'approve', 'wf-approve')->assertSessionHas('success', 'grading.flash.approve');
        $this->assertSame(6, $this->grades($s)->where('is_current', true)->where('status', 4)->count());

        $commit('commit-1')->assertSessionHas('success', 'grading.flash.committed?written=3&unchanged=0');
        $results = DB::table(SchemaHelper::qualified('grading', 'subject_results'))->where('is_current', true)->orderBy('enrollment_id')->get()->keyBy('enrollment_id');
        $this->assertSame('75.00', (string) $results[$a]->final_score);
        $this->assertSame(1, (int) $results[$a]->status, '75 and practical 60 ≥ 40: passed');
        $this->assertSame('55.00', (string) $results[$b]->final_score);
        $this->assertSame(1, (int) $results[$b]->status, '55 with practical 50 ≥ 40: passed');
        $this->assertSame('25.00', (string) $results[$c]->final_score, 'theory excused: practical 20/80 prorated to 100');
        $this->assertSame(2, (int) $results[$c]->status);

        // Same inputs again: nothing new is written; the trace keeps every node.
        $commit('commit-2')->assertSessionHas('success', 'grading.flash.committed?written=0&unchanged=3');
        $trace = json_decode((string) $results[$a]->trace, true);
        $this->assertCount(3, $trace['nodes']);
    }

    #[Test]
    public function another_schools_user_and_a_viewer_cannot_write(): void
    {
        $s = $this->scene();
        $other = $this->createSchool('SCH-OTH', 'Other');
        $foreign = $this->user('GradesManager', $other);
        // The foreign manager's context is their own school: the section of another school does not exist for them.
        $this->save($s, [['enrollment_id' => $s['students'][0], 'item_id' => $s['theory'], 'value' => '10']], 'foreign-1', $foreign)
            ->assertNotFound();
        $this->actingAs($foreign)->withSession(['current_school_id' => $s['school']])
            ->get("/exams/gradebook?academic_year_id={$s['year']}&section_id={$s['section']}&subject_id={$s['subject']}&item_id={$s['month']}")
            ->assertOk()->assertInertia(fn (Assert $page) => $page->where('sheet', null)->where('sheetError', 'grading.not_found'));

        $viewer = $this->user('GradesViewer', $s['school']);
        $this->save($s, [['enrollment_id' => $s['students'][0], 'item_id' => $s['theory'], 'value' => '10']], 'viewer-1', $viewer)
            ->assertSessionHas('error', 'grading.forbidden');
        $this->assertSame(0, $this->grades($s)->count());
    }
}
