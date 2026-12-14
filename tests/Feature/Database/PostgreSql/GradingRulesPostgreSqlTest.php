<?php

namespace Tests\Feature\Database\PostgreSql;

use App\Database\SchemaHelper;
use App\Database\StudentGradesPartitionManager;
use App\Models\User;
use Database\Seeders\SecurityPermissionSeeder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSecurity;
use Tests\Support\Database\PostgreSqlIntegrationTestCase;
use Tests\Support\Database\PostgreSqlRlsActor;

/**
 * «نظام الدرجات» rules on PostgreSQL (ADR-026): schemes from the web (template, new fields, settings, scopes,
 * activation), decisions and exemptions with four eyes applied by the calculation, correction after approval, and
 * FORCE RLS / no-delete on the grading tables.
 */
final class GradingRulesPostgreSqlTest extends PostgreSqlIntegrationTestCase
{
    use InteractsWithSecurity;

    /** @return array<string, int|list<int>> */
    private function place(): array
    {
        $school = $this->createSchool('SCH-GRR', 'Grading rules');
        $year = $this->createAcademicYear('AY-GRR');
        StudentGradesPartitionManager::ensurePartitionForAcademicYear($year);
        DB::statement("SELECT set_config('app.current_school_id', ?, false)", [(string) $school]);
        foreach ([1, 2] as $order) {
            DB::table(SchemaHelper::qualified('academic', 'terms'))->insert([
                'academic_year_id' => $year, 'code' => 'T'.$order.substr(uniqid(), -6), 'name' => 'الفصل '.$order,
                'start_date' => $order === 1 ? '2026-09-01' : '2027-02-01', 'end_date' => $order === 1 ? '2027-01-15' : '2027-06-15',
                'term_order' => $order, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $subject = (int) DB::table(SchemaHelper::qualified('curriculum', 'subjects'))->insertGetId([
            'code' => 'GRR'.substr(uniqid(), -4), 'name' => 'رياضيات', 'subject_type' => 1, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $class = (int) $this->createClassForSchool($school, $year)->id;
        $section = (int) $this->createSectionForClass($class)->id;
        $students = [];
        foreach (range(1, 2) as $i) {
            $e = $this->createActiveEnrollmentForSchool($school, $year);
            DB::table(SchemaHelper::qualified('enrollment', 'enrollments'))->where('id', $e->id)->update(['class_id' => $class, 'section_id' => $section]);
            $students[] = (int) $e->id;
        }

        return compact('school', 'year', 'subject', 'class', 'section', 'students');
    }

    private function user(string $role, int $school): User
    {
        $user = User::factory()->create();
        app(SecurityPermissionSeeder::class)->{'grant'.$role}($user, $school);

        return $user;
    }

    private function send(User $as, int $school, string $url, array $body, string $key, string $from = '/exams'): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($as)->withSession(['current_school_id' => $school])->from($from)->post($url, $body, ['X-Idempotency-Key' => $key]);
    }

    /** A single-period active scheme on the whole school: one assessment of 100 (pass 50). */
    private function simpleScheme(array $p): array
    {
        $plan = (int) DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))->insertGetId([
            'school_id' => $p['school'], 'academic_year_id' => $p['year'], 'code' => 'S1', 'name' => 'بسيط', 'status' => 1, 'version_no' => 1, 'decision_cap' => '5.00',
        ]);
        $item = (int) DB::table(SchemaHelper::qualified('exams', 'assessment_plan_items'))->insertGetId([
            'plan_id' => $plan, 'school_id' => $p['school'], 'kind' => 2, 'title' => 'النهائي', 'delivery_mode' => 1, 'max_score' => '100.00', 'sort_order' => 1,
        ]);
        DB::table(SchemaHelper::qualified('exams', 'assessment_plan_scopes'))->insert(['plan_id' => $plan, 'school_id' => $p['school']]);
        DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))->where('id', $plan)->update(['status' => 2, 'effective_from' => '2026-09-01']);

        return ['plan' => $plan, 'item' => $item];
    }

    #[Test]
    public function a_scheme_is_built_from_the_web_and_activated_without_exam_types(): void
    {
        $p = $this->place();
        $manager = $this->user('GradesManager', $p['school']);
        $types = DB::table(SchemaHelper::qualified('exams', 'exam_types'))->count();

        $this->send($manager, $p['school'], '/exams/schemes', [
            'academic_year_id' => $p['year'], 'code' => 'VOC-1', 'name' => 'المخطط المهني', 'source' => 'template', 'months_per_term' => 2, 'delivery_mode' => 2,
        ], 'scheme-create')->assertSessionHas('success', 'grading.flash.scheme_created');
        $plan = (int) DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))->where('code', 'VOC-1')->value('id');
        $this->assertSame($types, DB::table(SchemaHelper::qualified('exams', 'exam_types'))->count(), 'the template creates no exam types');
        $this->assertGreaterThan(5, DB::table(SchemaHelper::qualified('exams', 'assessment_plan_items'))->where('plan_id', $plan)->count());

        $period = (int) DB::table(SchemaHelper::qualified('exams', 'assessment_plan_items'))->where('plan_id', $plan)->where('kind', 2)->orderBy('id')->value('id');
        $this->send($manager, $p['school'], "/exams/schemes/{$plan}/items", [
            'parent_id' => $period, 'kind' => 3, 'titles' => ['سلامة مهنية'], 'max' => '5', 'title_en' => 'Safety', 'pass' => '2', 'is_required' => false, 'component_type' => 12,
        ], 'scheme-item')->assertSessionHas('success');
        $added = DB::table(SchemaHelper::qualified('exams', 'assessment_plan_items'))->where('plan_id', $plan)->where('title', 'سلامة مهنية')->first();
        $this->assertSame('Safety', $added->title_en);
        $this->assertSame('2.00', (string) $added->pass_score);
        $this->assertFalse((bool) $added->is_required);
        $this->assertSame(12, (int) $added->component_type);

        $this->send($manager, $p['school'], "/exams/schemes/{$plan}/settings", ['pass' => '60', 'decimals' => 1, 'max_failed_subjects' => null, 'decision_cap' => '5'], 'scheme-settings')
            ->assertSessionHas('success');
        $this->send($manager, $p['school'], "/exams/schemes/{$plan}/items", ['parent_id' => $period, 'kind' => 3, 'titles' => ['x'], 'max' => '5', 'pass' => '9'], 'scheme-bad-pass')
            ->assertSessionHas('error', 'exams.plans.score_invalid');

        // Activation needs a scope and sums that add up (the added component breaks the period's sum).
        $this->send($manager, $p['school'], "/exams/schemes/{$plan}/activate", [], 'scheme-activate-early')->assertSessionHas('error', 'exams.plans.not_ready');
        $this->send($manager, $p['school'], "/exams/schemes/{$plan}/items/{$added->id}/remove", [], 'scheme-remove')->assertSessionHas('success');
        $this->send($manager, $p['school'], "/exams/schemes/{$plan}/scopes", ['scopes' => [['branch_id' => null, 'department_id' => null, 'class_id' => null, 'section_id' => null, 'subject_id' => null]]], 'scheme-scopes')
            ->assertSessionHas('success');
        $this->send($manager, $p['school'], "/exams/schemes/{$plan}/activate", [], 'scheme-activate')->assertSessionHas('success', 'grading.flash.scheme_activated');

        $row = DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))->where('id', $plan)->first();
        $this->assertSame(2, (int) $row->status);
        $this->assertSame('60.00', (string) $row->pass_score);
        $this->assertSame(1, (int) $row->decimals);
        // Frozen: settings of an active scheme cannot change; a new version copies them.
        $this->send($manager, $p['school'], "/exams/schemes/{$plan}/settings", ['pass' => '50', 'decimals' => 2], 'scheme-settings-frozen')->assertSessionHas('error', 'exams.plans.not_draft');
        $this->send($manager, $p['school'], "/exams/schemes/{$plan}/version", [], 'scheme-version')->assertSessionHas('success', 'grading.flash.scheme_versioned');
        $v2 = DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))->where('code', 'VOC-1')->where('version_no', 2)->first();
        $this->assertSame('60.00', (string) $v2->pass_score);

        $teacher = $this->user('GradesTeacher', $p['school']);
        $this->send($teacher, $p['school'], '/exams/schemes', ['academic_year_id' => $p['year'], 'code' => 'T', 'name' => 'x', 'source' => 'blank'], 'scheme-teacher')->assertForbidden();
    }

    #[Test]
    public function decisions_need_four_eyes_and_are_applied_by_the_calculation_without_touching_the_grade(): void
    {
        $p = $this->place();
        $s = $this->simpleScheme($p);
        $teacherLike = $this->user('GradesManager', $p['school']);
        $approver = $this->user('GradesManager', $p['school']);
        $results = $this->user('ResultsManager', $p['school']);
        [$a, $b] = $p['students'];

        $save = fn (array $rows, string $key) => $this->send($teacherLike, $p['school'], '/exams/gradebook/save', [
            'academic_year_id' => $p['year'], 'section_id' => $p['section'], 'subject_id' => $p['subject'], 'item_id' => $s['item'], 'rows' => $rows,
        ], $key);
        $save([['enrollment_id' => $a, 'item_id' => $s['item'], 'value' => '46'], ['enrollment_id' => $b, 'item_id' => $s['item'], 'value' => '30']], 'd-save')->assertSessionHas('success');
        $sheet = (int) DB::table(SchemaHelper::qualified('grading', 'gradebook_sheets'))->value('id');
        $this->send($teacherLike, $p['school'], "/exams/gradebook/sheets/{$sheet}/transition", ['action' => 'submit'], 'd-submit')->assertSessionHas('success');
        $this->send($teacherLike, $p['school'], "/exams/gradebook/sheets/{$sheet}/transition", ['action' => 'approve'], 'd-own')->assertSessionHas('error', 'grading.sheet.own_approval');
        $this->send($approver, $p['school'], "/exams/gradebook/sheets/{$sheet}/transition", ['action' => 'approve'], 'd-approve')->assertSessionHas('success');

        // Decision marks: 3 + 4 proposed, the cap is 5.
        foreach (['3', '4'] as $i => $amount) {
            $this->send($teacherLike, $p['school'], '/exams/adjustments', [
                'enrollment_id' => $a, 'subject_id' => $p['subject'], 'adjustment_type' => 1, 'amount' => $amount, 'reason' => 'قرار لجنة', 'reference' => 'ق/'.$i,
            ], 'adj-'.$i)->assertSessionHas('success', 'grading.flash.proposed');
        }
        $ids = DB::table(SchemaHelper::qualified('grading', 'adjustments'))->orderBy('id')->pluck('id')->all();
        $this->send($teacherLike, $p['school'], "/exams/adjustments/{$ids[0]}/decide", ['decision' => 2], 'adj-own')->assertSessionHas('error', 'grading.own_decision');
        foreach ($ids as $i => $id) {
            $this->send($approver, $p['school'], "/exams/adjustments/{$id}/decide", ['decision' => 2, 'note' => 'موافق'], 'adj-ok-'.$i)->assertSessionHas('success');
        }
        // Exemption (fixed score 55) for student b, proposed and approved.
        $this->send($teacherLike, $p['school'], '/exams/exemptions', [
            'academic_year_id' => $p['year'], 'enrollment_id' => $b, 'subject_id' => $p['subject'], 'method' => 2, 'score' => '55', 'reason' => 'إعفاء صحي',
        ], 'ex-1')->assertSessionHas('success');
        $exemption = (int) DB::table(SchemaHelper::qualified('grading', 'exemptions'))->value('id');
        $this->send($approver, $p['school'], "/exams/exemptions/{$exemption}/decide", ['decision' => 2], 'ex-ok')->assertSessionHas('success');

        $this->send($results, $p['school'], '/exams/results/commit', ['academic_year_id' => $p['year'], 'section_id' => $p['section'], 'subject_id' => $p['subject']], 'd-commit')
            ->assertSessionHas('success');
        $r = DB::table(SchemaHelper::qualified('grading', 'subject_results'))->where('is_current', true)->get()->keyBy('enrollment_id');
        $this->assertSame('46.00', (string) $r[$a]->raw_score);
        $this->assertSame('5.00', (string) $r[$a]->adjustment_total, 'decision marks capped at 5');
        $this->assertSame('51.00', (string) $r[$a]->final_score);
        $this->assertSame(1, (int) $r[$a]->status);
        $this->assertSame(3, (int) $r[$b]->status, 'exempt');
        $this->assertSame('55.00', (string) $r[$b]->final_score);
        $this->assertSame('46.00', (string) DB::table(SchemaHelper::qualified('exams', 'student_grades'))->where('enrollment_id', $a)->where('is_current', true)->value('score'), 'the grade itself never changes');

        // «القرارات والإضافات»: each decision with the mark before and after it, read from the current result.
        $page = fn (string $kind) => $this->actingAs($approver)->withSession(['current_school_id' => $p['school']])->get("/exams/{$kind}?academic_year_id={$p['year']}");
        // «القرارات والإضافات» is a sheet of «النتائج النهائية ومعالجتها» now (DEC-078): the old link leads there.
        $page('adjustments')->assertRedirect("/exams/results?academic_year_id={$p['year']}&sheet=decisions");
        $this->actingAs($approver)->withSession(['current_school_id' => $p['school']])->get("/exams/results?academic_year_id={$p['year']}&sheet=decisions")->assertOk()->assertInertia(fn ($x) => $x
            ->where('sheet', 'decisions')
            ->where('decisions', fn ($rows) => collect($rows)->every(fn ($r) => $r['mark_after'] === '51.00' && $r['mark_expected'] === false))
            ->where('decisions', fn ($rows) => collect($rows)->pluck('mark_before')->sort()->values()->all() === ['47.00', '48.00']));
        $page('exemptions')->assertOk()->assertInertia(fn ($x) => $x
            ->where('rows.0.mark_before', '30.00')->where('rows.0.mark_after', '55.00')->where('rows.0.mark_expected', false));

        // A correction after approval keeps the old row and changes the next calculation.
        $this->send($approver, $p['school'], "/exams/gradebook/sheets/{$sheet}/correct", ['enrollment_id' => $a, 'item_id' => $s['item'], 'value' => '40', 'reason' => 'خطأ نقل'], 'corr-1')
            ->assertSessionHas('success', 'grading.flash.corrected');
        $chain = DB::table(SchemaHelper::qualified('exams', 'student_grades'))->where('enrollment_id', $a)->orderBy('id')->get();
        $this->assertCount(2, $chain);
        $this->assertSame(5, (int) $chain[0]->status);
        $this->assertSame(4, (int) $chain[1]->status);
        $this->assertSame('خطأ نقل', $chain[1]->entry_note);
        $this->send($results, $p['school'], '/exams/results/commit', ['academic_year_id' => $p['year'], 'section_id' => $p['section'], 'subject_id' => $p['subject']], 'd-commit-2')
            ->assertSessionHas('success', 'grading.flash.committed?written=1&unchanged=1');
        $this->assertSame(2, (int) DB::table(SchemaHelper::qualified('grading', 'subject_results'))->where('enrollment_id', $a)->where('is_current', true)->value('status'), '40 + 5 < 50');
        $this->assertSame(2, DB::table(SchemaHelper::qualified('grading', 'subject_results'))->where('enrollment_id', $a)->count(), 'the old result is kept, not current');
    }

    #[Test]
    public function only_the_system_administrator_approves_the_sheet_he_submitted(): void
    {
        $p = $this->place();
        $s = $this->simpleScheme($p);
        $manager = $this->user('GradesManager', $p['school']);
        $admin = User::factory()->create();
        app(SecurityPermissionSeeder::class)->assignRole($admin, 'system_admin', $p['school']);
        [$a, $b] = $p['students'];
        $sheets = SchemaHelper::qualified('grading', 'gradebook_sheets');
        $entry = fn (User $as, string $key) => $this->send($as, $p['school'], '/exams/gradebook/save', [
            'academic_year_id' => $p['year'], 'section_id' => $p['section'], 'subject_id' => $p['subject'], 'item_id' => $s['item'],
            'rows' => [['enrollment_id' => $a, 'item_id' => $s['item'], 'value' => '70'], ['enrollment_id' => $b, 'item_id' => $s['item'], 'value' => 'غ']],
        ], $key);
        $go = fn (User $as, int $sheet, string $action, string $key) => $this->send($as, $p['school'], "/exams/gradebook/sheets/{$sheet}/transition", ['action' => $action] + (in_array($action, ['return', 'reopen'], true) ? ['note' => 'مراجعة'] : []), $key);

        // A grades manager who submitted is still refused (four eyes).
        $entry($manager, 'sa-save-m')->assertSessionHas('success');
        $sheet = (int) DB::table($sheets)->value('id');
        $go($manager, $sheet, 'submit', 'sa-submit-m')->assertSessionHas('success');
        $go($manager, $sheet, 'approve', 'sa-own-m')->assertSessionHas('error', 'grading.sheet.own_approval');
        $go($admin, $sheet, 'approve', 'sa-other')->assertSessionHas('success');
        $row = DB::table($sheets)->where('id', $sheet)->first();
        $this->assertSame([4, false], [(int) $row->status, (bool) $row->self_approved]);

        // Back to draft, then «مدير النظام» submits and approves it himself — marked on the sheet.
        $go($admin, $sheet, 'reopen', 'sa-reopen')->assertSessionHas('success');
        $this->assertFalse((bool) DB::table($sheets)->where('id', $sheet)->value('self_approved'));
        $go($admin, $sheet, 'submit', 'sa-submit-a')->assertSessionHas('success');
        $go($admin, $sheet, 'approve', 'sa-own-a')->assertSessionHas('success');
        $row = DB::table($sheets)->where('id', $sheet)->first();
        $this->assertSame([4, true, (int) $admin->id, (int) $admin->id], [(int) $row->status, (bool) $row->self_approved, (int) $row->submitted_by, (int) $row->approved_by]);

        // The database keeps four eyes for anyone not flagged.
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table($sheets)->where('id', $sheet)->update(['self_approved' => false]);
    }

    #[Test]
    public function the_students_results_show_a_chosen_periods_approved_marks_before_any_calculation(): void
    {
        $p = $this->place();
        $s = $this->simpleScheme($p);
        $entrant = $this->user('GradesManager', $p['school']);
        $approver = $this->user('GradesManager', $p['school']);
        [$a, $b] = $p['students'];
        $this->send($entrant, $p['school'], '/exams/gradebook/save', [
            'academic_year_id' => $p['year'], 'section_id' => $p['section'], 'subject_id' => $p['subject'], 'item_id' => $s['item'],
            'rows' => [['enrollment_id' => $a, 'item_id' => $s['item'], 'value' => '70'], ['enrollment_id' => $b, 'item_id' => $s['item'], 'value' => 'غ']],
        ], 'pm-save')->assertSessionHas('success');
        $sheet = (int) DB::table(SchemaHelper::qualified('grading', 'gradebook_sheets'))->value('id');
        $page = fn () => $this->actingAs($approver)->withSession(['current_school_id' => $p['school']])
            ->get('/exams/results?'.http_build_query(['academic_year_id' => $p['year'], 'class_id' => [$p['class']], 'section_id' => [$p['section']], 'period_id' => [$s['item']]]));

        // Draft marks are not results.
        $page()->assertOk()->assertInertia(fn ($v) => $v->component('exams/results')->where('final.students', []));

        $this->send($entrant, $p['school'], "/exams/gradebook/sheets/{$sheet}/transition", ['action' => 'submit'], 'pm-submit')->assertSessionHas('success');
        $this->send($approver, $p['school'], "/exams/gradebook/sheets/{$sheet}/transition", ['action' => 'approve'], 'pm-approve')->assertSessionHas('success');
        $this->assertSame(0, DB::table(SchemaHelper::qualified('grading', 'subject_results'))->count());

        // Approved: the period's marks per student, the subject «غير مكتمل» until the calculation.
        $page()->assertOk()->assertInertia(fn ($v) => $v->has('final.periods', 1)->has('final.students', 2)
            ->where('final.students', function ($rows) use ($a, $b): bool {
                $marks = collect($rows)->mapWithKeys(fn ($row): array => [$row['enrollment_id'] => [array_values($row['subjects'][0]['periods'])[0], $row['subjects'][0]['status'], $row['verdict']]]);

                return $marks[$a] === ['70.00', 4, 4] && $marks[$b] === ['غ', 4, 4];
            }));
    }

    #[Test]
    public function applying_the_decision_gives_the_nearest_failing_subject_what_it_needs_within_the_cap(): void
    {
        $p = $this->place();
        $s = $this->simpleScheme($p);
        $entry = $this->user('GradesManager', $p['school']);
        $approver = $this->user('GradesManager', $p['school']);
        [$a, $b] = $p['students'];
        $this->send($entry, $p['school'], '/exams/gradebook/save', [
            'academic_year_id' => $p['year'], 'section_id' => $p['section'], 'subject_id' => $p['subject'], 'item_id' => $s['item'],
            'rows' => [['enrollment_id' => $a, 'item_id' => $s['item'], 'value' => '46'], ['enrollment_id' => $b, 'item_id' => $s['item'], 'value' => '44']],
        ], 'ap-save')->assertSessionHas('success');
        $sheet = (int) DB::table(SchemaHelper::qualified('grading', 'gradebook_sheets'))->value('id');
        $apply = fn (string $key) => $this->send($approver, $p['school'], '/exams/adjustments/apply', ['academic_year_id' => $p['year'], 'section_id' => $p['section']], $key);
        $apply('ap-early')->assertSessionHas('error', 'grading.results.not_approved');
        $this->send($entry, $p['school'], "/exams/gradebook/sheets/{$sheet}/transition", ['action' => 'submit'], 'ap-submit')->assertSessionHas('success');
        $this->send($approver, $p['school'], "/exams/gradebook/sheets/{$sheet}/transition", ['action' => 'approve'], 'ap-approve')->assertSessionHas('success');

        $apply('ap-1')->assertSessionHas('success', fn (string $v): bool => str_starts_with($v, 'grading.flash.decisions_') && str_contains($v, '?helped=1&given=1&marks=4.00&written='));
        $rows = DB::table(SchemaHelper::qualified('grading', 'adjustments'))->where('status', 2)->get();
        $this->assertCount(1, $rows, '44 needs 6 > 5: nothing');
        $this->assertSame($a, (int) $rows[0]->enrollment_id);
        $this->assertSame('4.00', (string) $rows[0]->amount);
        $this->assertNull($rows[0]->requested_by);

        // Applied again: the old automatic decision is cancelled and one new one recorded (no double counting).
        $apply('ap-2')->assertSessionHas('success');
        $this->assertSame(1, DB::table(SchemaHelper::qualified('grading', 'adjustments'))->where('status', 2)->count());
        $this->assertSame(1, DB::table(SchemaHelper::qualified('grading', 'adjustments'))->where('status', 4)->count());
        $this->send($this->user('ResultsManager', $p['school']), $p['school'], '/exams/results/commit', ['academic_year_id' => $p['year'], 'section_id' => $p['section'], 'subject_id' => $p['subject']], 'ap-commit')->assertSessionHas('success');
        $this->assertSame('50.00', (string) DB::table(SchemaHelper::qualified('grading', 'subject_results'))->where('enrollment_id', $a)->where('is_current', true)->value('final_score'));
        $this->assertSame(1, (int) DB::table(SchemaHelper::qualified('grading', 'subject_results'))->where('enrollment_id', $a)->where('is_current', true)->value('status'));
    }

    #[Test]
    public function final_results_distribute_decision_marks_by_priority_and_show_each_students_verdict(): void
    {
        // DEC-078: three subjects (أساسي، اختصاص، أساسي); student a fails three, b fails one.
        $p = $this->place();
        $s = $this->simpleScheme($p);
        $entry = $this->user('GradesManager', $p['school']);
        $approver = $this->user('GradesManager', $p['school']);
        [$a, $b] = $p['students'];
        $math = $p['subject'];
        $spec = (int) DB::table(SchemaHelper::qualified('curriculum', 'subjects'))->insertGetId([
            'code' => 'GRS'.substr(uniqid(), -4), 'name' => 'تخصص', 'subject_type' => 2, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $arabic = (int) DB::table(SchemaHelper::qualified('curriculum', 'subjects'))->insertGetId([
            'code' => 'GRA'.substr(uniqid(), -4), 'name' => 'عربي', 'subject_type' => 1, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $marks = [$math => [$a => '47', $b => '60'], $spec => [$a => '46', $b => '60'], $arabic => [$a => '30', $b => '40']];
        foreach ($marks as $subject => $values) {
            $this->send($entry, $p['school'], '/exams/gradebook/save', [
                'academic_year_id' => $p['year'], 'section_id' => $p['section'], 'subject_id' => $subject, 'item_id' => $s['item'],
                'rows' => array_map(fn (int $e): array => ['enrollment_id' => $e, 'item_id' => $s['item'], 'value' => $values[$e]], [$a, $b]),
            ], 'fr-save-'.$subject)->assertSessionHas('success');
            $sheet = (int) DB::table(SchemaHelper::qualified('grading', 'gradebook_sheets'))->where('subject_id', $subject)->value('id');
            $this->send($entry, $p['school'], "/exams/gradebook/sheets/{$sheet}/transition", ['action' => 'submit'], 'fr-submit-'.$subject)->assertSessionHas('success');
            $this->send($approver, $p['school'], "/exams/gradebook/sheets/{$sheet}/transition", ['action' => 'approve'], 'fr-approve-'.$subject)->assertSessionHas('success');
        }
        $priorities = [['kind' => 'type', 'id' => 2], ['kind' => 'type', 'id' => 1]];
        $view = fn (string $query) => $this->actingAs($approver)->withSession(['current_school_id' => $p['school']])->get("/exams/results?academic_year_id={$p['year']}{$query}");

        // The preview writes nothing: a (راسب in three) — the specialization first gets 4 (47 → still failed
        // in maths and arabic → مكمل); b needs 10 in arabic > 5: nothing.
        $view('&dp_section='.$p['section'].'&dp_budget=5&dp_priorities='.urlencode((string) json_encode($priorities)))->assertOk()
            ->assertInertia(fn ($x) => $x->reloadOnly('decisionPreview', fn ($r) => $r
                ->where('decisionPreview.helped', 1)->where('decisionPreview.given', 1)->where('decisionPreview.marks', '4.00')
                ->where('decisionPreview.before.3', 1)->where('decisionPreview.after.2', 2)));
        $this->assertSame(0, DB::table(SchemaHelper::qualified('grading', 'adjustments'))->count(), 'a preview writes nothing');

        // A budget above the scheme's cap (5) is held to it; a bad priority list is refused.
        $apply = fn (array $body, string $key) => $this->send($approver, $p['school'], '/exams/adjustments/apply', ['academic_year_id' => $p['year'], 'section_id' => $p['section'], ...$body], $key);
        $apply(['budget' => '9', 'priorities' => [['kind' => 'type', 'id' => 7]]], 'fr-bad')->assertSessionHas('error');
        $apply(['budget' => '9', 'priorities' => $priorities], 'fr-apply')->assertSessionHas('success', fn (string $v): bool => str_contains($v, '?helped=1&given=1&marks=4.00'));
        $given = DB::table(SchemaHelper::qualified('grading', 'adjustments'))->where('status', 2)->get();
        $this->assertCount(1, $given);
        $this->assertSame($spec, (int) $given[0]->subject_id, 'the first priority (specialization) before the nearer maths');
        $this->assertSame('4.00', (string) $given[0]->amount);
        $this->assertStringContainsString('الأولوية 1 (اختصاص)', (string) $given[0]->reason);
        $kept = json_decode((string) DB::table(SchemaHelper::qualified('grading', 'page_settings'))->where('key', 'decision_marks')->value('settings'), true);
        $this->assertEquals(['budget' => '9.00', 'priorities' => $priorities], $kept, 'the window\'s budget and priorities are kept for the year');

        // The results are committed at once (whoever may calculate) — or by hand here when the role may not.
        if (DB::table(SchemaHelper::qualified('grading', 'subject_results'))->where('is_current', true)->count() === 0) {
            foreach (array_keys($marks) as $subject) {
                $this->send($this->user('ResultsManager', $p['school']), $p['school'], '/exams/results/commit', ['academic_year_id' => $p['year'], 'section_id' => $p['section'], 'subject_id' => $subject], 'fr-commit-'.$subject)->assertSessionHas('success');
            }
        }

        // «النتائج النهائية»: a row per student, every subject before → after, the verdict, the subjects not passed, the approver.
        $approverName = (string) $approver->name;
        // The table shows once the place is chosen (2026-12-08): the class and the section here (no branches here).
        $view('&sheet=students')->assertOk()->assertInertia(fn ($x) => $x->where('final', null)->where('placeMissing', fn ($m) => in_array('section', collect($m)->all(), true)));
        $at = "&class_id={$p['class']}&section_id={$p['section']}";
        $view("&sheet=students{$at}")->assertOk()->assertInertia(fn ($x) => $x
            ->where('sheet', 'students')
            ->where('final.students', function ($rows) use ($a, $b, $spec, $approverName): bool {
                $rows = collect($rows)->keyBy('enrollment_id');
                $specOfA = collect($rows[$a]['subjects'])->firstWhere('subject_id', $spec);

                return count($rows) === 2
                    && $rows[$a]['verdict'] === 2 && count($rows[$a]['failed']) === 2
                    && collect($rows[$a]['failed'])->pluck('name')->sort()->values()->all() === ['رياضيات', 'عربي']
                    && $specOfA['raw_score'] === '46.00' && $specOfA['final_score'] === '50.00' && $specOfA['adjustment_total'] === '4.00'
                    && $rows[$b]['verdict'] === 2 && $rows[$b]['failed'][0]['final'] === '40.00'
                    && $rows[$a]['approvers'] === [$approverName];
            }));
        $view("&sheet=students{$at}&verdict=1")->assertOk()->assertInertia(fn ($x) => $x->where('final.students', []));

        // Double-click → the student's result in this page, with the verdict, the resit subjects, the approver and the
        // decision's details; «نتيجة الطالب» itself is not changed.
        $view("&sheet=students{$at}&student={$a}")->assertOk()->assertInertia(fn ($x) => $x
            ->where('student.result.student.enrollment_id', $a)
            ->where('student.details.verdict', 2)
            ->where('student.details.failed', fn ($f) => collect($f)->pluck('subject_name')->sort()->values()->all() === ['رياضيات', 'عربي'])
            ->where('student.details.approver_names', [$approverName])
            ->where("student.details.approvers.{$spec}", [$approverName])
            ->where('student.details.decisions', fn ($d) => count($d) === 1 && $d[0]['subject_id'] === $spec && $d[0]['amount'] === '4.00'
                && $d[0]['status'] === 2 && $d[0]['applied'] === true && $d[0]['requested_name'] === null && $d[0]['decided_name'] === $approverName)
            ->where('final.students', fn ($rows) => count($rows) === 2)
            // Attendance and guardians beside the marks (2026-12-08): none recorded here; the final view by default.
            ->where('student.profile.attendance.decided', 0)->where('student.profile.open_alerts', 0)->has('student.profile.guardians', 0)
            ->where('student.result.views.0.key', 'final'));
        $view("&sheet=students&student={$a}&period[]=final&period[]=unknown")->assertOk()
            ->assertInertia(fn ($x) => $x->has('student.result.views', 1)->where('student.result.views.0.key', 'final'));
        // The list with a period chosen: each subject's mark in it; the total, the average and the exemptions (DEC-080).
        $view("&sheet=students{$at}&period_id={$s['item']}")->assertOk()->assertInertia(fn ($x) => $x
            ->has('final.periods', 1)->where('final.periods.0.key', 'النهائي')
            ->where('final.students', fn ($rows) => collect($rows)->every(fn ($r) => array_key_exists('total', $r) && array_key_exists('average', $r)
                && $r['general_exemption'] === false && is_array($r['individual_exemptions'])
                && collect($r['subjects'])->every(fn ($sub) => array_key_exists('النهائي', $sub['periods'])))));
        // «التقارير الأكاديمية» = the teachers' reports; «تقارير الطلاب» from «النتائج» (2026-12-08).
        $view = fn (string $q) => $this->actingAs($approver)->withSession(['current_school_id' => $p['school']])->get($q);
        $view("/exams/reports?academic_year_id={$p['year']}")->assertOk()->assertInertia(fn ($x) => $x->where('mode', 'teachers')
            ->has('reports.teacher_summary')->has('reports.teacher_progress')->where('students', null));
        // «تقارير الطلاب» are in «النتائج» only (2026-12-09): the old address leads there, in the results shell.
        $this->actingAs($approver)->withSession(['current_school_id' => $p['school']])->get("/exams/student-reports?academic_year_id={$p['year']}")
            ->assertRedirect("/results/reports?academic_year_id={$p['year']}");
        $view("/results/reports?academic_year_id={$p['year']}")->assertOk()->assertInertia(fn ($x) => $x->where('mode', 'students')
            ->has('resultsShell')->has('students.sign_ins')->has('students.objections')->has('students.exemptions')->has('reports.ranking'));
        $view = fn (string $query) => $this->actingAs($approver)->withSession(['current_school_id' => $p['school']])->get("/exams/results?academic_year_id={$p['year']}{$query}");
        // A period chosen in the list's «الفترة» opens with the student's result beside the final one (2026-12-08).
        $view("&sheet=students{$at}&student={$a}&period_id={$s['item']}")->assertOk()
            ->assertInertia(fn ($x) => $x->has('student.result.views', 2)->where('student.result.views.0.key', 'final')->where('student.result.views.1.key', 'النهائي'));
        $view("&sheet=subjects&student={$a}")->assertOk()->assertInertia(fn ($x) => $x->where('student', null));
    }

    #[Test]
    public function templates_are_saved_reused_and_only_unused_drafts_are_deleted(): void
    {
        $p = $this->place();
        $m = $this->user('GradesManager', $p['school']);
        $plans = SchemaHelper::qualified('exams', 'assessment_plans');
        $items = SchemaHelper::qualified('exams', 'assessment_plan_items');

        $this->send($m, $p['school'], '/exams/schemes', ['academic_year_id' => $p['year'], 'code' => 'EIGHT', 'name' => 'ثمانية أشهر', 'source' => 'template', 'months_per_term' => 8, 'delivery_mode' => 1], 't-create')
            ->assertSessionHas('success');
        $source = (int) DB::table($plans)->where('code', 'EIGHT')->value('id');
        $this->assertSame(18, DB::table($items)->where('plan_id', $source)->where('kind', 2)->count(), '8 + 8 months, mid-year, final');

        $this->send($m, $p['school'], '/exams/schemes/templates', ['plan_id' => $source, 'name' => 'قالب الثمانية', 'description' => 'تجربة'], 't-save')->assertSessionHas('success', 'grading.flash.template_saved');
        $this->send($m, $p['school'], '/exams/schemes/templates', ['plan_id' => $source, 'name' => 'قالب الثمانية'], 't-dup')->assertSessionHas('error', 'grading.template_name_taken');
        $template = (int) DB::table(SchemaHelper::qualified('grading', 'scheme_templates'))->value('id');

        $this->send($m, $p['school'], '/exams/schemes', ['academic_year_id' => $p['year'], 'code' => 'COPY8', 'name' => 'من القالب', 'source' => 'saved', 'template_id' => $template], 't-use')
            ->assertSessionHas('success', 'grading.flash.scheme_created');
        $copy = (int) DB::table($plans)->where('code', 'COPY8')->value('id');
        $this->assertSame(DB::table($items)->where('plan_id', $source)->count(), DB::table($items)->where('plan_id', $copy)->count());
        $this->assertSame(
            DB::table($items)->where('plan_id', $source)->whereNotNull('term_id')->count(),
            DB::table($items)->where('plan_id', $copy)->whereNotNull('term_id')->count(),
            'terms matched by order',
        );

        // Activate the source; delete both: the draft goes, the active one stays.
        $this->send($m, $p['school'], "/exams/schemes/{$source}/scopes", ['scopes' => [['branch_id' => null, 'department_id' => null, 'class_id' => null, 'section_id' => null, 'subject_id' => null]]], 't-scope')->assertSessionHas('success');
        $this->send($m, $p['school'], "/exams/schemes/{$source}/activate", [], 't-act')->assertSessionHas('success');
        $this->send($m, $p['school'], '/exams/schemes/delete', ['ids' => [$source, $copy]], 't-del')->assertSessionHas('success', 'grading.flash.schemes_deleted?deleted=1&refused=1');
        $this->assertFalse(DB::table($plans)->where('id', $copy)->exists());
        $this->assertSame(0, DB::table($items)->where('plan_id', $copy)->count());
        $this->assertTrue(DB::table($plans)->where('id', $source)->exists());

        $this->send($m, $p['school'], '/exams/schemes/templates/delete', ['ids' => [$template]], 't-tdel')->assertSessionHas('success', 'grading.flash.templates_deleted?count=1');
        $this->assertSame(2, (int) DB::table(SchemaHelper::qualified('grading', 'scheme_templates'))->value('status'), 'archived, never deleted');
    }

    #[Test]
    public function a_scheme_is_active_or_inactive_and_edited_in_place_while_inactive(): void
    {
        $p = $this->place();
        $m = $this->user('GradesManager', $p['school']);
        $plans = SchemaHelper::qualified('exams', 'assessment_plans');
        $items = SchemaHelper::qualified('exams', 'assessment_plan_items');

        // Created with its scope (per class) and its type in the same form.
        $this->send($m, $p['school'], '/exams/schemes', [
            'academic_year_id' => $p['year'], 'code' => 'ST', 'name' => 'حالات', 'source' => 'template', 'months_per_term' => 2, 'delivery_mode' => 6,
            'scheme_type' => 'ورش ميدانية', 'scopes' => [['class_id' => $p['class']]],
        ], 's-create')->assertRedirectContains('/exams/schemes?scheme=');
        $plan = DB::table($plans)->where('code', 'ST')->first();
        $this->assertSame('ورش ميدانية', $plan->scheme_type);
        $this->assertSame($p['class'], (int) DB::table(SchemaHelper::qualified('exams', 'assessment_plan_scopes'))->where('plan_id', $plan->id)->value('class_id'));

        $this->send($m, $p['school'], "/exams/schemes/{$plan->id}/activate", [], 's-act')->assertSessionHas('success');
        $this->send($m, $p['school'], "/exams/schemes/{$plan->id}/rename", ['name' => 'جديد'], 's-frozen')->assertSessionHas('error', 'exams.plans.not_draft');

        // Deactivate → edit the same scheme (no new version) → activate again.
        $this->send($m, $p['school'], "/exams/schemes/{$plan->id}/retire", [], 's-off')->assertSessionHas('success');
        $this->assertSame(1, (int) DB::table($plans)->where('id', $plan->id)->value('status'));
        $this->send($m, $p['school'], "/exams/schemes/{$plan->id}/rename", ['name' => 'المعدَّل', 'scheme_type' => 'نظري'], 's-rename')->assertSessionHas('success');
        $period = (int) DB::table($items)->where('plan_id', $plan->id)->where('kind', 2)->orderBy('id')->value('id');
        $this->send($m, $p['school'], "/exams/schemes/{$plan->id}/activate", [], 's-on')->assertSessionHas('success');
        $this->assertSame(1, DB::table($plans)->where('code', 'ST')->count(), 'no new version');
        $this->assertSame('المعدَّل', DB::table($plans)->where('id', $plan->id)->value('name'));

        // A mark on the first period: its maximum and the scheme itself are protected.
        $this->send($m, $p['school'], '/exams/gradebook/save', [
            'academic_year_id' => $p['year'], 'section_id' => $p['section'], 'subject_id' => $p['subject'], 'item_id' => $period,
            'rows' => [['enrollment_id' => $p['students'][0], 'item_id' => $period, 'value' => '70']],
        ], 's-mark')->assertSessionHas('success');
        $this->send($m, $p['school'], "/exams/schemes/{$plan->id}/retire", [], 's-off2')->assertSessionHas('success');
        $this->send($m, $p['school'], "/exams/schemes/{$plan->id}/items/{$period}/update", ['kind' => 2, 'title' => 'الشهر', 'max' => '50', 'delivery_mode' => 1], 's-max')
            ->assertSessionHas('error', 'exams.plans.item_in_use');
        $this->send($m, $p['school'], "/exams/schemes/{$plan->id}/items/{$period}/remove", [], 's-rm')->assertSessionHas('error', 'exams.plans.item_in_use');
        $this->send($m, $p['school'], '/exams/schemes/delete', ['ids' => [$plan->id]], 's-del')->assertSessionHas('error', 'grading.flash.schemes_not_deleted');
        $this->assertTrue(DB::table($plans)->where('id', $plan->id)->exists());
    }

    #[Test]
    public function calculating_the_whole_year_runs_on_the_queue_and_skips_sections_not_yet_approved(): void
    {
        $p = $this->place();
        $s = $this->simpleScheme($p);
        $entry = $this->user('GradesManager', $p['school']);
        $approver = $this->user('GradesManager', $p['school']);
        $results = $this->user('ResultsManager', $p['school']);
        [$a, $b] = $p['students'];
        $this->send($entry, $p['school'], '/exams/gradebook/save', [
            'academic_year_id' => $p['year'], 'section_id' => $p['section'], 'subject_id' => $p['subject'], 'item_id' => $s['item'],
            'rows' => [['enrollment_id' => $a, 'item_id' => $s['item'], 'value' => '70'], ['enrollment_id' => $b, 'item_id' => $s['item'], 'value' => '40']],
        ], 'y-save')->assertSessionHas('success');
        $all = fn (string $key) => $this->send($results, $p['school'], '/exams/results/calculate-all', ['academic_year_id' => $p['year']], $key, '/exams/results');

        $all('y-1')->assertSessionHas('success', 'grading.flash.year_queued');
        $state = app(\App\Application\Grading\Contracts\GradingStatusStore::class)->yearCalculation($p['school'], $p['year']);
        $this->assertSame(['done', 1, 0, 1], [$state['status'], $state['sections'], $state['done'], $state['skipped']], 'marks not approved: the section is skipped');
        $this->assertSame(0, DB::table(SchemaHelper::qualified('grading', 'subject_results'))->count());

        $sheet = (int) DB::table(SchemaHelper::qualified('grading', 'gradebook_sheets'))->value('id');
        $this->send($entry, $p['school'], "/exams/gradebook/sheets/{$sheet}/transition", ['action' => 'submit'], 'y-submit')->assertSessionHas('success');
        $this->send($approver, $p['school'], "/exams/gradebook/sheets/{$sheet}/transition", ['action' => 'approve'], 'y-approve')->assertSessionHas('success');
        $all('y-2')->assertSessionHas('success');
        $state = app(\App\Application\Grading\Contracts\GradingStatusStore::class)->yearCalculation($p['school'], $p['year']);
        $this->assertSame(['done', 1, 0, 2], [$state['status'], $state['done'], $state['skipped'], $state['written']]);
        $this->assertSame(2, DB::table(SchemaHelper::qualified('grading', 'subject_results'))->where('is_current', true)->count());

        $this->send($entry, $p['school'], '/exams/results/calculate-all', ['academic_year_id' => $p['year']], 'y-forbidden', '/exams/results')->assertSessionHas('error', 'grading.forbidden');
    }

    #[Test]
    public function an_item_may_use_a_function_and_the_school_types(): void
    {
        $p = $this->place();
        $m = $this->user('GradesManager', $p['school']);
        $items = SchemaHelper::qualified('exams', 'assessment_plan_items');
        $types = SchemaHelper::qualified('grading', 'item_types');

        $this->send($m, $p['school'], '/exams/schemes', ['academic_year_id' => $p['year'], 'code' => 'FN', 'name' => 'دوال', 'source' => 'blank'], 'fn-create')->assertSessionHas('success');
        $plan = (int) DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))->where('code', 'FN')->value('id');

        // The school's own types: codes from 100, names unique per category, archived not deleted.
        $this->send($m, $p['school'], '/exams/schemes/types', ['category' => 1, 'name' => 'ميداني'], 'fn-type-1')->assertSessionHas('success', 'grading.flash.type_saved');
        $this->send($m, $p['school'], '/exams/schemes/types', ['category' => 2, 'name' => 'تقويم أداء'], 'fn-type-2')->assertSessionHas('success');
        $this->send($m, $p['school'], '/exams/schemes/types', ['category' => 1, 'name' => 'ميداني'], 'fn-type-dup')->assertSessionHas('error', 'grading.type_name_taken');
        $this->assertSame([100, 100], DB::table($types)->orderBy('category')->pluck('code')->map(fn ($c) => (int) $c)->all());

        // «دالة»: a group of two periods with «متوسط أفضل n» (n = 1).
        $this->send($m, $p['school'], "/exams/schemes/{$plan}/items", ['kind' => 1, 'titles' => ['الأفضل'], 'aggregation' => 4, 'function_code' => 'best_of', 'function_arg' => '1'], 'fn-group')->assertSessionHas('success');
        $group = DB::table($items)->where('plan_id', $plan)->where('title', 'الأفضل')->first();
        $this->assertSame(4, (int) $group->aggregation);
        $this->assertSame('best_of', $group->function_code);
        $this->assertSame('1.00', (string) $group->function_arg);
        $this->send($m, $p['school'], "/exams/schemes/{$plan}/items", ['kind' => 1, 'titles' => ['بلا دالة'], 'aggregation' => 4], 'fn-missing')->assertSessionHas('error');
        $this->send($m, $p['school'], "/exams/schemes/{$plan}/items", [
            'parent_id' => $group->id, 'kind' => 2, 'titles' => ['أ', 'ب'], 'max' => '100', 'delivery_mode' => 1, 'component_type' => 100, 'evaluation_type' => 100,
        ], 'fn-periods')->assertSessionHas('success');
        $period = DB::table($items)->where('plan_id', $plan)->where('title', 'أ')->first();
        $this->assertSame(100, (int) $period->component_type);
        $this->assertSame(100, (int) $period->evaluation_type);
        $this->send($m, $p['school'], "/exams/schemes/{$plan}/items", ['parent_id' => $group->id, 'kind' => 2, 'titles' => ['ج'], 'max' => '100', 'delivery_mode' => 1, 'component_type' => 150], 'fn-unknown-type')
            ->assertSessionHasErrors('component_type');

        // A plain aggregation never keeps a function; the database refuses the mismatch too.
        $this->send($m, $p['school'], "/exams/schemes/{$plan}/items/{$group->id}/update", ['kind' => 1, 'title' => 'الأفضل', 'aggregation' => 1, 'function_code' => 'max'], 'fn-plain')->assertSessionHas('success');
        $this->assertNull(DB::table($items)->where('id', $group->id)->value('function_code'));
        try {
            DB::transaction(fn () => DB::table($items)->where('id', $group->id)->update(['function_code' => 'max']));
            $this->fail('aggregation 1 with a function must be refused');
        } catch (\Illuminate\Database\QueryException) {
            $this->addToAssertionCount(1);
        }

        $type = (int) DB::table($types)->where('category', 1)->value('id');
        $this->send($m, $p['school'], '/exams/schemes/types', ['category' => 1, 'type_id' => $type, 'archive' => true], 'fn-type-archive')->assertSessionHas('success');
        $this->assertSame(2, (int) DB::table($types)->where('id', $type)->value('status'));
        $flags = DB::selectOne("SELECT relrowsecurity, relforcerowsecurity FROM pg_class WHERE oid = 'grading.item_types'::regclass");
        $this->assertTrue((bool) $flags->relrowsecurity && (bool) $flags->relforcerowsecurity);

        $teacher = $this->user('GradesTeacher', $p['school']);
        $this->send($teacher, $p['school'], '/exams/schemes/types', ['category' => 1, 'name' => 'x'], 'fn-teacher')->assertForbidden();
    }

    #[Test]
    public function templates_are_edited_and_copied_types_overridden_and_terms_saved(): void
    {
        $p = $this->place();
        $m = $this->user('GradesManager', $p['school']);
        $tpl = SchemaHelper::qualified('grading', 'scheme_templates');
        $terms = SchemaHelper::qualified('academic', 'terms');

        $this->send($m, $p['school'], '/exams/schemes', ['academic_year_id' => $p['year'], 'code' => 'SRC', 'name' => 'مصدر', 'source' => 'template', 'months_per_term' => 1, 'delivery_mode' => 1, 'scheme_type' => 'نظري',
            'settings' => ['pass' => '45', 'decimals' => 1]], 'e-create')->assertSessionHas('success');
        $plan = DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))->where('code', 'SRC')->first();
        $this->assertSame('45.00', (string) $plan->pass_score, 'the new form\'s settings are applied');
        $this->send($m, $p['school'], '/exams/schemes/templates', ['plan_id' => $plan->id, 'name' => 'قالب'], 'e-save')->assertSessionHas('success');
        $template = DB::table($tpl)->first();
        $this->assertSame('نظري', json_decode((string) $template->settings, true)['scheme_type']);

        // «تحرير القالب»: a new tree with a conditional function; a bad node is refused.
        $tree = [['kind' => 1, 'title' => 'النهائية', 'aggregation' => 4, 'function' => 'if', 'function_params' => ['op' => '>=', 'value' => '50', 'then' => 'average', 'else' => 'min'], 'children' => [
            ['kind' => 2, 'title' => 'أ', 'max' => '100', 'delivery_mode' => 1, 'term_order' => 1],
            ['kind' => 2, 'title' => 'ب', 'max' => '100', 'delivery_mode' => 1, 'term_order' => 2],
        ]]];
        $this->send($m, $p['school'], '/exams/schemes/templates', ['template_id' => $template->id, 'name' => 'قالب معدّل', 'tree' => $tree, 'settings' => ['decimals' => 0, 'scheme_type' => 'عملي']], 'e-edit')->assertSessionHas('success');
        $saved = DB::table($tpl)->where('id', $template->id)->first();
        $this->assertSame('قالب معدّل', $saved->name);
        $this->assertSame('if', json_decode((string) $saved->tree, true)[0]['function']);
        $this->send($m, $p['school'], '/exams/schemes/templates', ['template_id' => $template->id, 'name' => 'x', 'tree' => [['kind' => 3, 'title' => 'جذر خطأ', 'max' => '5']]], 'e-bad')->assertSessionHas('error');

        // «نسخ القالب» ×2, then a scheme from a copy keeps the function and its condition.
        $this->send($m, $p['school'], '/exams/schemes/templates/copy', ['template_id' => $template->id, 'copies' => 2], 'e-copy')->assertSessionHas('success', 'grading.flash.templates_copied?count=2');
        $this->assertSame(3, DB::table($tpl)->where('status', 1)->count());
        $copy = (int) DB::table($tpl)->where('name', 'قالب معدّل (نسخة 2)')->value('id');
        $this->send($m, $p['school'], '/exams/schemes', ['academic_year_id' => $p['year'], 'code' => 'FROMCOPY', 'name' => 'من النسخة', 'source' => 'saved', 'template_id' => $copy], 'e-use')->assertSessionHas('success');
        $root = DB::table(SchemaHelper::qualified('exams', 'assessment_plan_items'))->where('plan_id', DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))->where('code', 'FROMCOPY')->value('id'))->whereNull('parent_id')->first();
        $this->assertSame('if', $root->function_code);
        $this->assertSame('>=', json_decode((string) $root->function_params, true)['op']);

        // A built-in type renamed, then hidden; «أخرى» is not offered (code 6 refused).
        $this->send($m, $p['school'], '/exams/schemes/types', ['category' => 2, 'built_in_code' => 2, 'name' => 'عملي ميداني'], 't-rename')->assertSessionHas('success');
        $this->send($m, $p['school'], '/exams/schemes/types', ['category' => 2, 'built_in_code' => 2, 'archive' => true], 't-hide')->assertSessionHas('success');
        $this->assertSame(2, (int) DB::table(SchemaHelper::qualified('grading', 'item_types'))->where('code', 2)->value('status'));
        $this->send($m, $p['school'], '/exams/schemes/types', ['category' => 2, 'built_in_code' => 6, 'name' => 'أخرى'], 't-other')->assertSessionHas('error', 'grading.input_invalid');

        // «الفصول الدراسية» (shared): needs the academic permission; a used term cannot be removed; a pattern saves.
        $this->send($m, $p['school'], '/exams/schemes/terms', ['academic_year_id' => $p['year'], 'terms' => [['code' => 'C1', 'name' => 'الكورس الأول', 'order' => 1, 'start' => '2026-09-01', 'end' => '2027-01-31']]], 'tm-noright')->assertForbidden();
        $academic = $this->user('GradesManager', $p['school']);
        app(SecurityPermissionSeeder::class)->grantEnrollmentManager($academic, $p['school']);
        $ids = DB::table($terms)->where('academic_year_id', $p['year'])->orderBy('term_order')->pluck('id')->all();
        $this->send($academic, $p['school'], '/exams/schemes/terms', ['academic_year_id' => $p['year'], 'terms' => [['id' => $ids[0], 'code' => 'C1', 'name' => 'الكورس الأول', 'order' => 1, 'start' => '2026-09-01', 'end' => '2027-01-15']]], 'tm-used')
            ->assertSessionHas('error', 'academic.terms.in_use');
        $this->send($academic, $p['school'], '/exams/schemes/terms', ['academic_year_id' => $p['year'], 'terms' => [
            ['id' => $ids[0], 'code' => 'C1', 'name' => 'الكورس الأول', 'order' => 1, 'start' => '2026-09-01', 'end' => '2027-01-15'],
            ['id' => $ids[1], 'code' => 'C2', 'name' => 'الكورس الثاني', 'order' => 2, 'start' => '2027-02-01', 'end' => '2027-06-15'],
            ['code' => 'C3', 'name' => 'الكورس الصيفي', 'order' => 3, 'start' => '2027-06-16', 'end' => '2027-06-30'],
        ]], 'tm-save')->assertSessionHas('success');
        $this->assertSame(['C1', 'C2', 'C3'], DB::table($terms)->where('academic_year_id', $p['year'])->where('status', 1)->orderBy('term_order')->pluck('code')->all());
        $this->send($academic, $p['school'], '/exams/schemes/terms', ['academic_year_id' => $p['year'], 'terms' => [
            ['id' => $ids[0], 'code' => 'C1', 'name' => 'أ', 'order' => 1, 'start' => '2026-09-01', 'end' => '2027-03-01'],
            ['id' => $ids[1], 'code' => 'C2', 'name' => 'ب', 'order' => 2, 'start' => '2027-02-01', 'end' => '2027-06-15'],
        ]], 'tm-overlap')->assertSessionHas('error', 'academic.terms.overlap');
    }

    #[Test]
    public function marks_formatting_is_saved_and_pages_filter_by_place(): void
    {
        $p = $this->place();
        $m = $this->user('GradesManager', $p['school']);
        $teacher = $this->user('GradesTeacher', $p['school']);
        $settings = ['enabled' => true, 'rules' => [['from' => 0, 'to' => 50, 'color' => 'red', 'bold' => true], ['from' => 50, 'to' => 100, 'color' => 'green']]];

        $this->send($m, $p['school'], '/exams/format', ['academic_year_id' => $p['year'], 'settings' => $settings], 'fmt-save')->assertSessionHas('success', 'grading.flash.format_saved');
        $this->send($m, $p['school'], '/exams/format', ['academic_year_id' => $p['year'], 'settings' => ['enabled' => true, 'rules' => [['from' => 60, 'to' => 10, 'color' => 'red']]]], 'fmt-bad')->assertSessionHasErrors();
        $this->send($teacher, $p['school'], '/exams/format', ['academic_year_id' => $p['year'], 'settings' => $settings], 'fmt-teacher')->assertSessionHas('error', 'grading.forbidden');

        $page = $this->actingAs($m)->withSession(['current_school_id' => $p['school']])
            ->get('/exams/results?academic_year_id='.$p['year'].'&branch_id=999999&class_id='.$p['class']);
        $page->assertOk()->assertInertia(fn ($a) => $a
            ->where('filters.branch_id', [999999])
            ->where('filters.class_id', [$p['class']])
            ->where('gradingShell.formatting.settings.rules.0.color', 'red')
            ->has('gradingShell.lookups.classes'));
        // «نتائج الطلاب» removed (2026-12-08): the old address leads to «النتائج النهائية للطلاب» with its filters.
        $this->actingAs($m)->withSession(['current_school_id' => $p['school']])
            ->get('/exams/transcript?academic_year_id='.$p['year'].'&class_id='.$p['class'].'&q=x')
            ->assertRedirect('/exams/results?academic_year_id='.$p['year'].'&class_id='.$p['class']);
        $this->actingAs($m)->withSession(['current_school_id' => $p['school']])
            ->get('/exams/results?academic_year_id='.$p['year'].'&sheet=transcript')
            ->assertOk()->assertInertia(fn ($a) => $a->where('sheet', 'students')->missing('roster'));
        $this->actingAs($m)->withSession(['current_school_id' => $p['school']])
            ->get('/exams/review?academic_year_id='.$p['year'].'&department_id=999999')->assertOk();
    }

    #[Test]
    public function headings_sources_and_the_final_item_build_the_owners_layout(): void
    {
        $p = $this->place();
        $m = $this->user('GradesManager', $p['school']);
        $items = SchemaHelper::qualified('exams', 'assessment_plan_items');

        // A scheme code may be Arabic, with symbols.
        $this->send($m, $p['school'], '/exams/schemes', ['academic_year_id' => $p['year'], 'code' => 'مهني #١', 'name' => 'رمز عربي', 'source' => 'blank'], 'h-code')->assertSessionHas('success');
        $this->assertTrue(DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))->where('code', 'مهني #١')->exists());

        // The default template is the owner's layout: headings, «يُحسب من», one final item.
        $this->send($m, $p['school'], '/exams/schemes', ['academic_year_id' => $p['year'], 'code' => 'LAY', 'name' => 'التخطيط', 'source' => 'template', 'months_per_term' => 2, 'delivery_mode' => 1], 'h-create')->assertSessionHas('success');
        $plan = (int) DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))->where('code', 'LAY')->value('id');
        $byTitle = fn (string $t) => DB::table($items)->where('plan_id', $plan)->where('title', $t)->first();
        $this->assertNull($byTitle('الفصل الأول')->aggregation, 'a heading');
        $avg1 = $byTitle('معدل الفصل الأول');
        $this->assertCount(2, json_decode((string) $avg1->sources, true));
        $coursework = $byTitle('السعي السنوي');
        $this->assertSame([(int) $avg1->id, (int) $byTitle('امتحان نصف السنة')->id, (int) $byTitle('معدل الفصل الثاني')->id], json_decode((string) $coursework->sources, true));
        $this->assertTrue((bool) $byTitle('الدرجة النهائية')->is_final);

        // A loop or a heading as a source is refused; a second final item takes over the first.
        $this->send($m, $p['school'], "/exams/schemes/{$plan}/items/{$avg1->id}/update", ['kind' => 1, 'title' => 'معدل الفصل الأول', 'aggregation' => 1, 'sources' => [$coursework->id]], 'h-loop')
            ->assertSessionHas('error', 'exams.plans.sources_invalid');
        $this->send($m, $p['school'], "/exams/schemes/{$plan}/items/{$coursework->id}/update", ['kind' => 1, 'title' => 'السعي السنوي', 'aggregation' => 1, 'sources' => [$byTitle('الفصل الأول')->id]], 'h-heading')
            ->assertSessionHas('error', 'exams.plans.sources_invalid');
        $this->send($m, $p['school'], "/exams/schemes/{$plan}/items/{$coursework->id}/update", ['kind' => 1, 'title' => 'السعي السنوي', 'aggregation' => 1, 'sources' => json_decode((string) $coursework->sources, true), 'is_final' => true], 'h-final')
            ->assertSessionHas('success');
        $this->assertSame(1, DB::table($items)->where('plan_id', $plan)->where('is_final', true)->count());
        $this->assertTrue((bool) DB::table($items)->where('id', $coursework->id)->value('is_final'));

        // A new heading added from the form, and an item placed under it by «البند الرئيسي».
        $this->send($m, $p['school'], "/exams/schemes/{$plan}/items", ['kind' => 1, 'titles' => ['الفصل الثالث']], 'h-new')->assertSessionHas('success');
        $heading = $byTitle('الفصل الثالث');
        $this->assertNull($heading->aggregation);
        $this->send($m, $p['school'], "/exams/schemes/{$plan}/items", ['parent_id' => $heading->id, 'kind' => 2, 'titles' => ['شهر'], 'max' => '100', 'delivery_mode' => 1], 'h-child')->assertSessionHas('success');
        $this->assertSame((int) $heading->id, (int) $byTitle('شهر')->parent_id);

        // Removing a source leaves the lists that named it.
        $mid = (int) $byTitle('امتحان نصف السنة')->id;
        $this->send($m, $p['school'], "/exams/schemes/{$plan}/items/{$mid}/remove", [], 'h-remove')->assertSessionHas('success');
        $this->assertNotContains($mid, json_decode((string) DB::table($items)->where('id', $coursework->id)->value('sources'), true));

        // Saved as a template and used again: sources follow the new ids.
        $this->send($m, $p['school'], '/exams/schemes/templates', ['plan_id' => $plan, 'name' => 'تخطيط'], 'h-tpl')->assertSessionHas('success');
        $tpl = (int) DB::table(SchemaHelper::qualified('grading', 'scheme_templates'))->value('id');
        $this->send($m, $p['school'], '/exams/schemes', ['academic_year_id' => $p['year'], 'code' => 'LAY2', 'name' => 'من القالب', 'source' => 'saved', 'template_id' => $tpl], 'h-use')->assertSessionHas('success');
        $plan2 = (int) DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))->where('code', 'LAY2')->value('id');
        $cw2 = DB::table($items)->where('plan_id', $plan2)->where('title', 'السعي السنوي')->first();
        $ids2 = DB::table($items)->where('plan_id', $plan2)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $this->assertNotEmpty(json_decode((string) $cw2->sources, true));
        $this->assertSame([], array_diff(json_decode((string) $cw2->sources, true), $ids2), 'sources point at the new plan');
        $this->assertTrue((bool) $cw2->is_final);
    }

    #[Test]
    public function schemes_filter_by_place_and_carry_their_scopes(): void
    {
        $p = $this->place();
        $m = $this->user('GradesManager', $p['school']);
        $whole = $this->simpleScheme($p)['plan'];
        $classOnly = (int) DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))->insertGetId([
            'school_id' => $p['school'], 'academic_year_id' => $p['year'], 'code' => 'CLS', 'name' => 'للصف', 'status' => 1, 'version_no' => 1,
        ]);
        DB::table(SchemaHelper::qualified('exams', 'assessment_plan_scopes'))->insert(['plan_id' => $classOnly, 'school_id' => $p['school'], 'class_id' => $p['class']]);
        $get = fn (string $q) => $this->actingAs($m)->withSession(['current_school_id' => $p['school']])->get('/exams/schemes?academic_year_id='.$p['year'].$q);

        $get('&whole_school=1')->assertOk()->assertInertia(fn ($a) => $a->has('list.rows', 1)->where('list.rows.0.id', $whole)->where('filters.whole_school', true));
        // Strict: a place shows only the schemes whose scope names it (not the whole-school one).
        $get('&class_id='.$p['class'])->assertOk()->assertInertia(fn ($a) => $a->has('list.rows', 1)->where('list.rows.0.id', $classOnly));
        $get('&class_id=999999')->assertOk()->assertInertia(fn ($a) => $a->has('list.rows', 0));
        $get('&class_id='.$p['class'].'&subject_id='.$p['subject'])->assertOk()->assertInertia(fn ($a) => $a->has('list.rows', 0));
        // Each class carries the branches / specializations of its students (the panel narrows classes by them).
        $get('')->assertOk()->assertInertia(fn ($a) => $a->has('gradingShell.lookups.classes.0.branch_ids'));
        $get('')->assertOk()->assertInertia(fn ($a) => $a->where('list.rows', fn ($rows) => collect($rows)->firstWhere('id', $classOnly)['scope_list'][0]['class_id'] === $p['class']));
    }

    #[Test]
    public function items_move_up_and_down_and_change_their_type(): void
    {
        $p = $this->place();
        $m = $this->user('GradesManager', $p['school']);
        $items = SchemaHelper::qualified('exams', 'assessment_plan_items');
        $this->send($m, $p['school'], '/exams/schemes', ['academic_year_id' => $p['year'], 'code' => 'MV', 'name' => 'تحريك', 'source' => 'blank'], 'mv-create')->assertSessionHas('success');
        $plan = (int) DB::table(SchemaHelper::qualified('exams', 'assessment_plans'))->where('code', 'MV')->value('id');
        $this->send($m, $p['school'], "/exams/schemes/{$plan}/items", ['kind' => 2, 'titles' => ['أ', 'ب', 'ج'], 'max' => '100', 'delivery_mode' => 1], 'mv-add')->assertSessionHas('success');
        $order = fn () => DB::table($items)->where('plan_id', $plan)->whereNull('parent_id')->orderBy('sort_order')->pluck('title')->all();
        $id = fn (string $t) => (int) DB::table($items)->where('plan_id', $plan)->where('title', $t)->value('id');
        $this->assertSame(['أ', 'ب', 'ج'], $order());

        // «↑» on ب (2nd → 1st), «↓» on ب (1st → 2nd), «↓» on ب again (2nd → 3rd).
        $this->send($m, $p['school'], "/exams/schemes/{$plan}/items/{$id('ب')}/move", ['parent_id' => null, 'position' => 1], 'mv-up')->assertSessionHas('success');
        $this->assertSame(['ب', 'أ', 'ج'], $order());
        $this->send($m, $p['school'], "/exams/schemes/{$plan}/items/{$id('ب')}/move", ['parent_id' => null, 'position' => 2], 'mv-down')->assertSessionHas('success');
        $this->assertSame(['أ', 'ب', 'ج'], $order());
        $this->send($m, $p['school'], "/exams/schemes/{$plan}/items/{$id('ب')}/move", ['parent_id' => null, 'position' => 3], 'mv-down2')->assertSessionHas('success');
        $this->assertSame(['أ', 'ج', 'ب'], $order());

        // «تعديل بند» changes its type: an entered mark becomes a heading, then a computed item.
        $this->send($m, $p['school'], "/exams/schemes/{$plan}/items/{$id('أ')}/update", ['kind' => 1, 'title' => 'أ'], 'mv-kind-h')->assertSessionHas('success');
        $row = DB::table($items)->where('id', $id('أ'))->first();
        $this->assertSame(1, (int) $row->kind);
        $this->assertNull($row->aggregation);
        $this->send($m, $p['school'], "/exams/schemes/{$plan}/items", ['parent_id' => $id('أ'), 'kind' => 2, 'titles' => ['تحت أ'], 'max' => '100', 'delivery_mode' => 1], 'mv-child')->assertSessionHas('success');
        // A heading with an entered mark under it cannot become an entered mark (it would hold a mark under a mark).
        $this->send($m, $p['school'], "/exams/schemes/{$plan}/items/{$id('أ')}/update", ['kind' => 2, 'title' => 'أ', 'max' => '100', 'delivery_mode' => 1], 'mv-kind-bad')
            ->assertSessionHas('error', 'exams.plans.parent_invalid');
        $this->send($m, $p['school'], "/exams/schemes/{$plan}/items/{$id('أ')}/update", ['kind' => 1, 'title' => 'أ', 'aggregation' => 1], 'mv-kind-c')->assertSessionHas('success');
        $this->assertSame(1, (int) DB::table($items)->where('id', $id('أ'))->value('aggregation'));
    }

    #[Test]
    public function grading_tables_force_rls_and_refuse_deletes(): void
    {
        $p = $this->place();
        $s = $this->simpleScheme($p);
        $other = $this->createSchool('SCH-GRR2', 'Other');
        DB::table(SchemaHelper::qualified('grading', 'gradebook_sheets'))->insert([
            'school_id' => $p['school'], 'academic_year_id' => $p['year'], 'plan_id' => $s['plan'], 'item_id' => $s['item'], 'subject_id' => $p['subject'], 'section_id' => $p['section'],
        ]);

        foreach (['gradebook_sheets', 'gradebook_sheet_events', 'adjustments', 'exemptions', 'calculation_runs', 'subject_results'] as $table) {
            $flags = DB::selectOne("SELECT relrowsecurity, relforcerowsecurity FROM pg_class WHERE oid = 'grading.{$table}'::regclass");
            $this->assertTrue((bool) $flags->relrowsecurity && (bool) $flags->relforcerowsecurity, $table);
        }

        PostgreSqlRlsActor::become();
        DB::statement("SELECT set_config('app.current_school_id', ?, true)", [(string) $other]);
        $this->assertSame(0, DB::table(SchemaHelper::qualified('grading', 'gradebook_sheets'))->count(), 'another school sees nothing');
        DB::statement("SELECT set_config('app.current_school_id', ?, true)", [(string) $p['school']]);
        $this->assertSame(1, DB::table(SchemaHelper::qualified('grading', 'gradebook_sheets'))->count());
        PostgreSqlRlsActor::reset();

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table(SchemaHelper::qualified('grading', 'gradebook_sheets'))->delete();
    }
}
