<?php

namespace App\Console\Commands;

use App\Application\Exams\Commands\ActivateAssessmentPlanCommand;
use App\Application\Exams\Commands\ActivateAssessmentPlanHandler;
use App\Application\Exams\Commands\CreateAssessmentPlanCommand;
use App\Application\Exams\Commands\CreateAssessmentPlanHandler;
use App\Application\Exams\Commands\SetAssessmentPlanScopesCommand;
use App\Application\Exams\Commands\SetAssessmentPlanScopesHandler;
use App\Application\Exams\Commands\SetAssessmentPlanSettingsCommand;
use App\Application\Exams\Commands\SetAssessmentPlanSettingsHandler;
use App\Application\Grading\Contracts\GradebookStorePort;
use App\Application\Grading\Support\DecisionMarksService;
use App\Application\Grading\Support\DecisionService;
use App\Application\Grading\Support\GradebookService;
use App\Application\Grading\Support\GradingPlans;
use App\Application\Grading\Support\ResultsService;
use App\Database\SchemaHelper;
use App\Domain\Exams\Data\PlanScope;
use App\Domain\Exams\ValueObjects\PlanItemKind;
use App\Domain\Grading\ValueObjects\DecisionStatus;
use App\Domain\Grading\ValueObjects\SheetAction;
use App\Domain\Shared\Exceptions\SisDomainException;
use App\Security\Context\SchoolContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * «نظام الدرجات» demo data (owner's request, 2026-12-02) — ONLY the grading page's own data; students, teachers,
 * subjects, curricula and the «النتائج» marks are never changed.
 *
 *   --reset   clears every «نظام الدرجات» record of the school (schemes, sheets, assessment-path marks, decisions,
 *             exemptions, runs, results). The no-delete triggers are switched off for this one transaction only.
 *
 * Then, through the real services (the same checks as the pages):
 *   1. the scheme from the vocational template (term averages of two months, mid-year, coursework = mean of the
 *      three, final exam, final mark = (coursework + final) ÷ 2), pass 50, decision cap 5, whole school, activated;
 *   2. every section × curriculum subject × period: marks entered — term 1 month 1 copies the student's existing
 *      «النتائج» mark when there is one, every other mark is synthetic (seeded) — submitted, approved by another user;
 *   3. «تطبيق قرار الدرجات» per section; 4. the subject results committed.
 *
 * php artisan sis:grading-demo --reset --force
 *
 *   --fill    (owner's request, 2026-12-08) nothing is cleared and no scheme is made: the ACTIVE scheme that applies to
 *             each section's subject gets synthetic marks only where its period has no sheet and no mark yet, then the
 *             same steps (submit, approve by another user, decision marks — budget 5 when the scheme has no cap —,
 *             results). A section with marks still to approve keeps its results as they are. Then a few demo
 *             exemptions («تجريبي»), proposed by one user and approved by the other, and their results again.
 */
final class GradingDemoCommand extends Command
{
    protected $signature = 'sis:grading-demo
                            {--school=1 : School id}
                            {--entry-user=1 : User who enters and submits the marks}
                            {--approve-user=3 : Another user who approves (four eyes) and applies the decisions}
                            {--seed=2026 : Random seed of the synthetic marks}
                            {--reset : Clear the grading page data of the school first}
                            {--fill : Only fill the empty periods of the active scheme (no clearing, no new scheme)}
                            {--force : Required: this writes to the configured database}
                            {--subjects-from=curriculum : Source of each section subjects: curriculum (curricula of the class) or enrollments (subjects its students are registered in; sis:e2e-seed curricula have no class)}';

    protected $description = 'Clear and seed the «نظام الدرجات» demo data (grading page only)';

    private int $seed = 1;

    public function handle(
        SchoolContext $schoolContext,
        GradebookService $gradebook,
        GradebookStorePort $store,
        GradingPlans $plans,
        DecisionMarksService $decisions,
        ResultsService $results,
    ): int {
        if (! $this->option('force')) {
            $this->error('Add --force: this writes to the configured database ('.DB::connection()->getDatabaseName().').');

            return self::FAILURE;
        }
        $school = (int) $this->option('school');
        $entry = (int) $this->option('entry-user');
        $approver = (int) $this->option('approve-user');
        if ($entry === $approver) {
            $this->error('The approving user must differ from the entering user (four eyes).');

            return self::FAILURE;
        }
        if (! in_array($this->option('subjects-from'), ['curriculum', 'enrollments'], true)) {
            $this->error('--subjects-from must be curriculum or enrollments.');

            return self::FAILURE;
        }
        $this->seed = max(1, (int) $this->option('seed'));
        $year = (int) DB::table(SchemaHelper::qualified('academic', 'academic_years'))->where('is_current', true)->value('id');
        $schoolContext->set($school);
        DB::statement("SELECT set_config('app.current_school_id', ?, false)", [(string) $school]);

        if ($this->option('fill')) {
            DB::transaction(fn () => $this->fill($school, $year, $entry, $approver, $gradebook, $store, $plans, $decisions, $results));

            return self::SUCCESS;
        }

        DB::transaction(function () use ($school, $year, $entry, $approver, $gradebook, $store, $plans, $decisions, $results): void {
            if ($this->option('reset')) {
                $this->reset($school);
            }
            $planId = $this->scheme($school, $year, $entry);
            $items = $plans->items($planId);
            $periods = array_values(array_filter($items, static fn ($i): bool => $i->kind === PlanItemKind::Exam));
            $existing = $this->existingMarks($school, $year);

            $sections = DB::table(SchemaHelper::qualified('enrollment', 'sections').' as s')
                ->join(SchemaHelper::qualified('enrollment', 'classes').' as c', 'c.id', '=', 's.class_id')
                ->where('c.school_id', $school)->where('c.academic_year_id', $year)
                ->orderBy('c.grade_level_id')->orderBy('s.name')
                ->get(['s.id', 's.name', 'c.id as class_id', 'c.name as class_name']);
            foreach ($sections as $section) {
                $subjects = $this->sectionSubjects($school, $year, $section);
                $roster = $store->sectionRoster($school, $year, (int) $section->id);
                if ($roster === [] || $subjects === []) {
                    if ($roster !== []) {
                        $this->warn("{$section->class_name} {$section->name}: ".count($roster).' طالباً بلا مواد (--subjects-from='.$this->option('subjects-from').') — تُخطّى');
                    }

                    continue;
                }
                $this->line("{$section->class_name} {$section->name}: ".count($roster).' طالباً × '.count($subjects).' مادة × '.count($periods).' فترات');
                foreach ($subjects as $subjectId) {
                    foreach ($periods as $p => $period) {
                        $ctx = $gradebook->context($school, $year, (int) $section->id, $subjectId, $period->id, $entry);
                        $rows = [];
                        foreach ($ctx->students as $student) {
                            $value = $p === 0 && isset($existing[$student->enrollmentId][$subjectId])
                                ? $existing[$student->enrollmentId][$subjectId]
                                : $this->mark($student->enrollmentId, $subjectId, $p);
                            $rows[] = ['enrollment_id' => $student->enrollmentId, 'item_id' => $period->id, 'value' => $value];
                        }
                        $saved = $gradebook->save($ctx, $rows, null, $entry);
                        if ($saved['errors'] !== []) {
                            throw new \RuntimeException('marks refused: '.json_encode($saved['errors']));
                        }
                        $sheet = $gradebook->sheetFor($ctx);
                        $gradebook->transition($ctx, $sheet, SheetAction::Submitted, null, null, $entry);
                        $gradebook->transition($ctx, $gradebook->sheetFor($ctx), SheetAction::Approved, null, null, $approver);
                    }
                }
                $applied = $decisions->apply($school, $year, (int) $section->id, $approver);
                $this->line("  القرار: {$applied['helped']} طالباً، {$applied['given']} مادة، {$applied['marks']} درجة");
                foreach ($subjects as $subjectId) {
                    $results->commit($school, $year, (int) $section->id, $subjectId, $entry);
                }
            }
        });

        $counts = DB::table(SchemaHelper::qualified('grading', 'subject_results'))->where('school_id', $school)->where('is_current', true)
            ->selectRaw('count(*) n, count(*) filter (where status = 1) passed, count(*) filter (where status in (2,5)) failed')->first();
        $this->info("تم: {$counts->n} نتيجة مادة — ناجح {$counts->passed}، راسب {$counts->failed}.");

        return self::SUCCESS;
    }

    /**
     * «--fill»: synthetic marks in the active scheme's empty periods only, through the real services; then decisions,
     * results and a few demo exemptions. Returns nothing; reports what it did.
     */
    private function fill(int $school, int $year, int $entry, int $approver, GradebookService $gradebook, GradebookStorePort $store, GradingPlans $plans, DecisionMarksService $decisions, ResultsService $results): void
    {
        $sections = DB::table(SchemaHelper::qualified('enrollment', 'sections').' as s')
            ->join(SchemaHelper::qualified('enrollment', 'classes').' as c', 'c.id', '=', 's.class_id')
            ->where('c.school_id', $school)->where('c.academic_year_id', $year)
            ->orderBy('c.grade_level_id')->orderBy('s.name')
            ->get(['s.id', 's.name', 'c.id as class_id', 'c.name as class_name']);
        $entered = 0;
        $touched = [];
        foreach ($sections as $section) {
            $roster = $store->sectionRoster($school, $year, (int) $section->id);
            $subjects = $this->sectionSubjects($school, $year, $section);
            if ($roster === [] || $subjects === []) {
                continue;
            }
            foreach ($subjects as $subjectId) {
                // The active scheme most of the section's students take in this subject.
                $planOf = array_count_values(array_filter($plans->resolve($school, $year, $subjectId, $roster)));
                arsort($planOf);
                $planId = array_key_first($planOf);
                if ($planId === null) {
                    continue;
                }
                $periods = array_values(array_filter($plans->items((int) $planId), static fn ($i): bool => $i->kind === PlanItemKind::Exam));
                foreach ($periods as $p => $period) {
                    $ctx = $gradebook->context($school, $year, (int) $section->id, $subjectId, $period->id, $entry);
                    if ($gradebook->sheetFor($ctx) !== null) {
                        continue; // a sheet already there: entered (or started) by the school — left alone
                    }
                    $ids = array_map(static fn ($s): int => $s->enrollmentId, $ctx->students);
                    if ($store->currentMarks($school, $year, $subjectId, $ids, [$period->id]) !== []) {
                        continue;
                    }
                    $rows = array_map(fn ($s): array => ['enrollment_id' => $s->enrollmentId, 'item_id' => $period->id, 'value' => $this->mark($s->enrollmentId, $subjectId, $p)], $ctx->students);
                    $saved = $gradebook->save($ctx, $rows, null, $entry);
                    if ($saved['errors'] !== []) {
                        throw new \RuntimeException('marks refused: '.json_encode($saved['errors']));
                    }
                    $gradebook->transition($ctx, $gradebook->sheetFor($ctx), SheetAction::Submitted, null, null, $entry);
                    $gradebook->transition($ctx, $gradebook->sheetFor($ctx), SheetAction::Approved, null, null, $approver);
                    $entered += count($rows);
                    $touched[(int) $section->id][$subjectId] = true;
                }
            }
        }
        $this->line("الدرجات التجريبية: {$entered} درجة في ".count($touched).' شعبة.');

        foreach ($touched as $sectionId => $subjectIds) {
            try {
                $applied = $decisions->apply($school, $year, $sectionId, $approver, '5');
                $this->line("  القرار (الشعبة {$sectionId}): {$applied['helped']} طالباً، {$applied['given']} مادة، {$applied['marks']} درجة");
            } catch (SisDomainException $e) {
                $this->warn("  القرار (الشعبة {$sectionId}) لم يُطبّق: {$e->errorCode()}");
            }
            foreach (array_keys($subjectIds) as $subjectId) {
                try {
                    $results->commit($school, $year, $sectionId, $subjectId, $entry);
                } catch (SisDomainException $e) {
                    $this->warn("  نتائج المادة {$subjectId} (الشعبة {$sectionId}) لم تُحتسب: {$e->errorCode()}");
                }
            }
        }

        // A few demo exemptions: students who failed a subject of a filled section — a fixed mark equal to the pass mark.
        $failed = DB::table(SchemaHelper::qualified('grading', 'subject_results'))
            ->where('school_id', $school)->where('academic_year_id', $year)->where('is_current', true)->where('status', 2)
            ->whereIn('section_id', array_keys($touched))
            ->orderBy('enrollment_id')->limit(3)
            ->get(['enrollment_id', 'subject_id', 'section_id', 'pass_score']);
        $service = app(DecisionService::class);
        foreach ($failed as $row) {
            $id = (int) $service->proposeExemption($school, [
                'academic_year_id' => $year, 'enrollment_id' => (int) $row->enrollment_id, 'subject_id' => (int) $row->subject_id,
                'method' => 2, 'score' => (string) $row->pass_score, 'reason' => 'تجريبي — إعفاء للعرض', 'reference' => 'تجريبي',
            ], $entry)['id'];
            $service->decide('exemptions', $school, $id, DecisionStatus::Approved, 'تجريبي', $approver);
            $results->commit($school, $year, (int) $row->section_id, (int) $row->subject_id, $entry);
        }
        $this->line('الإعفاءات التجريبية: '.count($failed).'.');
        $counts = DB::table(SchemaHelper::qualified('grading', 'subject_results'))->where('school_id', $school)->where('is_current', true)
            ->selectRaw('count(*) n, count(*) filter (where status = 1) passed, count(*) filter (where status in (2,5)) failed')->first();
        $this->info("تم: {$counts->n} نتيجة مادة — ناجح {$counts->passed}، راسب {$counts->failed}.");
    }

    /** Clears the grading page data of one school (never the «النتائج» marks, students or teachers). */
    private function reset(int $school): void
    {
        $guards = [
            'exams.student_grades' => 'student_grades_reject_delete',
            'exams.assessment_plans' => 'assessment_plans_guard',
            'exams.assessment_plan_items' => 'assessment_plan_items_guard',
            'exams.assessment_plan_scopes' => 'assessment_plan_scopes_guard',
            'grading.subject_results' => 'subject_results_no_delete',
            'grading.calculation_runs' => 'calculation_runs_no_delete',
            'grading.adjustments' => 'adjustments_no_delete',
            'grading.exemptions' => 'exemptions_no_delete',
            'grading.gradebook_sheet_events' => 'gradebook_sheet_events_no_delete',
            'grading.gradebook_sheets' => 'gradebook_sheets_no_delete',
        ];
        foreach ($guards as $table => $trigger) {
            DB::statement("ALTER TABLE {$table} DISABLE TRIGGER {$trigger}");
        }
        foreach (['subject_results', 'calculation_runs', 'adjustments', 'exemptions', 'gradebook_sheet_events', 'gradebook_sheets'] as $table) {
            DB::table("grading.{$table}")->where('school_id', $school)->delete();
        }
        // Assessment-path marks only; a correction chain is removed from its newest row back.
        do {
            $n = DB::delete('
                DELETE FROM exams.student_grades g
                 WHERE g.school_id = ? AND g.assessment_item_id IS NOT NULL
                   AND NOT EXISTS (SELECT 1 FROM exams.student_grades c WHERE c.correction_of_grade_id = g.id AND c.academic_year_id = g.academic_year_id)
            ', [$school]);
        } while ($n > 0);
        DB::table('exams.assessment_plan_scopes')->where('school_id', $school)->delete();
        DB::table('exams.assessment_plan_items')->where('school_id', $school)->delete();
        do {
            $n = DB::delete('
                DELETE FROM exams.assessment_plans p WHERE p.school_id = ?
                   AND NOT EXISTS (SELECT 1 FROM exams.assessment_plans v WHERE v.based_on_plan_id = p.id)
            ', [$school]);
        } while ($n > 0);
        foreach ($guards as $table => $trigger) {
            $mode = $trigger === 'student_grades_reject_delete' ? 'ENABLE' : 'ENABLE ALWAYS';
            DB::statement("ALTER TABLE {$table} {$mode} TRIGGER {$trigger}");
        }
        $this->info('صُفّرت بيانات «نظام الدرجات» للمدرسة.');
    }

    private function scheme(int $school, int $year, int $actor): int
    {
        $key = 'demo-'.uniqid();
        $plan = app(CreateAssessmentPlanHandler::class)->handle(new CreateAssessmentPlanCommand(
            $school, $year, 'VOC', 'المخطط المهني — السعي والنهائي', 'template', null, 2, 1, $actor, $key.'-create',
        ))->planId;
        app(SetAssessmentPlanSettingsHandler::class)->handle(new SetAssessmentPlanSettingsCommand($school, $plan, '50', 2, null, '5', $actor, $key.'-settings'));
        app(SetAssessmentPlanScopesHandler::class)->handle(new SetAssessmentPlanScopesCommand($school, $plan, [new PlanScope(null, null, null, null, null)], $actor, $key.'-scopes'));
        app(ActivateAssessmentPlanHandler::class)->handle(new ActivateAssessmentPlanCommand($school, $plan, $actor, $key.'-activate'));
        $this->info("المخطط #{$plan} فُعّل.");

        return $plan;
    }

    /**
     * The section's subjects: from the class's active curricula (default), or — with --subjects-from=enrollments — the
     * active subjects its active students are registered in.
     *
     * @return list<int>
     */
    private function sectionSubjects(int $school, int $year, object $section): array
    {
        if ($this->option('subjects-from') !== 'enrollments') {
            return $this->curriculumSubjects($school, $year, (int) $section->class_id);
        }

        return DB::table(SchemaHelper::qualified('enrollment', 'enrollment_subjects').' as es')
            ->join(SchemaHelper::qualified('enrollment', 'enrollments').' as e', 'e.id', '=', 'es.enrollment_id')
            ->where('e.school_id', $school)->where('e.academic_year_id', $year)->where('e.section_id', (int) $section->id)
            ->where('e.status', 1)->where('es.status', 1)
            ->distinct()->orderBy('es.subject_id')->pluck('es.subject_id')->map(static fn ($v): int => (int) $v)->values()->all();
    }

    /** @return list<int> the subjects of the class's active curricula, in curriculum order */
    private function curriculumSubjects(int $school, int $year, int $classId): array
    {
        return DB::table(SchemaHelper::qualified('curriculum', 'curricula').' as cu')
            ->join(SchemaHelper::qualified('curriculum', 'curriculum_subjects').' as cs', 'cs.curriculum_id', '=', 'cu.id')
            ->where('cu.school_id', $school)->where('cu.academic_year_id', $year)->where('cu.class_id', $classId)
            ->where('cu.status', 1)->where('cs.status', 1)
            ->orderBy('cs.subject_order')->pluck('cs.subject_id')->map(static fn ($v): int => (int) $v)->unique()->values()->all();
    }

    /**
     * The «النتائج» marks of term 1 month 1 (current, exam path), copied as they are into the same period here.
     *
     * @return array<int, array<int, string>> enrollment → subject → value
     */
    private function existingMarks(int $school, int $year): array
    {
        $out = [];
        DB::table(SchemaHelper::qualified('exams', 'student_grades').' as g')
            ->join(SchemaHelper::qualified('exams', 'exam_sessions').' as es', 'es.id', '=', 'g.exam_session_id')
            ->join(SchemaHelper::qualified('exams', 'exams').' as ex', 'ex.id', '=', 'es.exam_id')
            ->join(SchemaHelper::qualified('academic', 'terms').' as t', 't.id', '=', 'ex.term_id')
            ->join(SchemaHelper::qualified('exams', 'exam_types').' as ty', 'ty.id', '=', 'ex.exam_type_id')
            ->where('g.school_id', $school)->where('g.academic_year_id', $year)->where('g.is_current', true)
            ->whereNull('g.assessment_item_id')->where('t.term_order', 1)->where('ty.name', 'like', '%الشهر الأول%')
            ->get(['g.enrollment_id', 'g.subject_id', 'g.score', 'g.max_score', 'g.is_absent'])
            ->each(static function (object $r) use (&$out): void {
                $out[(int) $r->enrollment_id][(int) $r->subject_id] = (bool) $r->is_absent
                    ? 'غ'
                    : bcdiv(bcmul((string) $r->score, '100', 4), (string) $r->max_score, 2);
            });

        return $out;
    }

    /**
     * A synthetic mark: each student has a level (15 % weak around 40–50, 60 % middle, 25 % strong), each subject a
     * small offset, each period some noise; now and then absent («غ») or excused («م»). Deterministic per seed.
     */
    private function mark(int $enrollmentId, int $subjectId, int $period): string
    {
        $r = $this->rand($enrollmentId * 7919 + $this->seed);
        $level = $r < 0.15 ? 38 + 12 * $this->rand($enrollmentId + 17) : ($r < 0.75 ? 55 + 25 * $this->rand($enrollmentId + 29) : 80 + 17 * $this->rand($enrollmentId + 41));
        $offset = 10 * $this->rand($enrollmentId * 31 + $subjectId * 101) - 5;
        $noise = 14 * $this->rand($enrollmentId * 131 + $subjectId * 17 + $period * 7 + $this->seed) - 7;
        $event = $this->rand($enrollmentId * 977 + $subjectId * 53 + $period * 13);
        if ($period < 5 && $event < 0.015) {
            return 'غ';
        }
        if ($period < 5 && $event < 0.025) {
            return 'م';
        }

        return (string) max(0, min(100, (int) round($level + $offset + $noise)));
    }

    /** A seeded value in [0, 1). */
    private function rand(int $n): float
    {
        $x = sin($n * 12.9898 + $this->seed * 78.233) * 43758.5453;

        return $x - floor($x);
    }
}
