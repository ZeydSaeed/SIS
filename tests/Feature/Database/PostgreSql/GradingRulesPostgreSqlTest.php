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

        $apply('ap-1')->assertSessionHas('success', 'grading.flash.decisions_applied?helped=1&given=1&marks=4.00');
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
