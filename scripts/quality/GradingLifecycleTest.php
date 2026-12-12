<?php

namespace Tests\Scratch;

use App\Application\Grading\Commands\PublishGradingResultsCommand;
use App\Application\Grading\Commands\PublishGradingResultsHandler;
use App\Application\Grading\Support\GradebookService;
use App\Application\Grading\Support\ResultsService;
use App\Application\Results\Commands\WithdrawResultPublicationCommand;
use App\Application\Results\Commands\WithdrawResultPublicationHandler;
use App\Domain\Grading\ValueObjects\GradebookSheetStatus;
use App\Domain\Grading\ValueObjects\SheetAction;
use App\Security\Context\SchoolContext;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * QA GATE 2 — grading lifecycle after approval: publish → correct (VOID + INSERT) → stale publication → withdraw →
 * recalculate → republish, and the sheet workflow refusals. Each step has an expected outcome written BEFORE the run.
 * Writes to a sis_e2e_qa_grading* copy (restore it from sis_e2e_qa_grading_base to repeat). Never sis.
 *
 * DB_DATABASE=sis_e2e_qa_grading SIS_PGSQL_TEST_DATABASE=sis_e2e_qa_grading SIS_DESTRUCTIVE_ALLOWED_DATABASES=sis_e2e_qa_grading \
 * LIFECYCLE_OUT=<file.json> php -d memory_limit=2G vendor/bin/phpunit -c phpunit.database-pgsql.xml scripts/quality/GradingLifecycleTest.php
 */
final class GradingLifecycleTest extends TestCase
{
    private const SCHOOL = 1;

    private const ADMIN = 1;      // enters, corrects, publishes

    private const APPROVER = 3;   // the second pair of eyes

    private const TEACHER = 4;    // no grading rights

    /** @var list<array<string, mixed>> */
    private array $log = [];

    #[Test]
    public function lifecycle(): void
    {
        $db = DB::connection()->getDatabaseName();
        $this->assertStringStartsWith('sis_e2e_qa_grading', $db, 'isolation: refusing to run on '.$db);
        $year = (int) DB::table('academic.academic_years')->where('is_current', true)->value('id');
        app(SchoolContext::class)->set(self::SCHOOL);
        DB::statement("SELECT set_config('app.current_school_id', ?, false)", [(string) self::SCHOOL]);

        $gradebook = app(GradebookService::class);
        $results = app(ResultsService::class);

        // Target: a failed subject (40–49) of a student whose other subjects all pass and who has no decision marks.
        $target = DB::selectOne('SELECT r.enrollment_id, r.subject_id, r.section_id, r.plan_id, r.id AS result_id, r.final_score
            FROM grading.subject_results r
            WHERE r.is_current AND r.status = 2 AND r.final_score BETWEEN 40 AND 49.99
              AND NOT EXISTS (SELECT 1 FROM grading.subject_results o WHERE o.is_current AND o.enrollment_id = r.enrollment_id AND o.id <> r.id AND o.status <> 1)
              AND NOT EXISTS (SELECT 1 FROM grading.adjustments a WHERE a.enrollment_id = r.enrollment_id)
            ORDER BY r.id LIMIT 1');
        $this->assertNotNull($target, 'no suitable target result in the data');
        $section = (int) $target->section_id;
        $subject = (int) $target->subject_id;
        $enrollment = (int) $target->enrollment_id;
        $final = DB::selectOne('SELECT id, sources FROM exams.assessment_plan_items WHERE plan_id = ? AND is_final', [$target->plan_id]);
        $finItem = (int) json_decode($final->sources, true)[1];
        $this->log[] = ['target' => compact('section', 'subject', 'enrollment', 'finItem') + ['final_before' => $target->final_score]];

        $publish = static fn (string $key, int $actor = self::ADMIN) => app(PublishGradingResultsHandler::class)
            ->handle(new PublishGradingResultsCommand(self::SCHOOL, $year, $section, null, $actor, $key));
        $ctx = static fn (int $actor = self::ADMIN) => $gradebook->context(self::SCHOOL, $year, $section, $subject, $finItem, $actor);

        // 1. Publication.
        $first = $this->step('publish the section', 'ok', fn () => $publish('qa-pub-1'));
        $publicationId = is_object($first) ? (int) ($first->data['publication_id'] ?? 0) : 0;
        $this->step('publish again (active publication)', 'grading.publish.already', fn () => $publish('qa-pub-2'));
        $replay = $this->step('replay the first request (same key)', 'ok', fn () => $publish('qa-pub-1'));
        $this->log[] = ['replay' => ['same_publication' => is_object($replay) && (int) ($replay->data['publication_id'] ?? 0) === $publicationId, 'from_cache' => is_object($replay) && $replay->fromIdempotencyCache]];
        $this->assertSame(1, DB::table('results.result_publications')->where('section_id', $section)->where('kind', 'grading')->where('status', 'published')->count(), 'a replay must not publish twice');
        $this->step('publish by a user without the right', 'grading.forbidden', fn () => $publish('qa-pub-3', self::TEACHER));

        // 2. Correction after approval (VOID + INSERT).
        $sheet = $gradebook->sheetFor($ctx());
        $this->log[] = ['sheet' => ['id' => $sheet->id, 'status' => $sheet->status->name]];
        $before = DB::selectOne('SELECT id, score FROM exams.student_grades WHERE enrollment_id = ? AND subject_id = ? AND assessment_item_id = ? AND is_current', [$enrollment, $subject, $finItem]);
        $this->step('correct by a teacher without grades.correct', 'grading.forbidden', fn () => $gradebook->correct($ctx(self::TEACHER), $sheet, $enrollment, $finItem, '100', 'QA', self::TEACHER));
        $this->step('correct without a reason', 'grading.reason_required', fn () => $gradebook->correct($ctx(), $sheet, $enrollment, $finItem, '100', '   ', self::ADMIN));
        $this->step('correct above the maximum', 'grading.mark_above_max|grading.mark_invalid', fn () => $gradebook->correct($ctx(), $sheet, $enrollment, $finItem, '150', 'QA', self::ADMIN));
        $this->step('correct to 100 with a reason', 'ok', fn () => $gradebook->correct($ctx(), $sheet, $enrollment, $finItem, '100', 'QA: تصحيح بعد الاعتماد', self::ADMIN));
        $again = $this->step('the same correction again (no change)', 'ok', fn () => $gradebook->correct($ctx(), $gradebook->sheetFor($ctx()), $enrollment, $finItem, '100', 'QA again', self::ADMIN));
        $this->assertFalse($again['changed'] ?? true, 'an identical correction must not insert a row');

        $after = DB::selectOne('SELECT id, score, status, correction_of_grade_id FROM exams.student_grades WHERE enrollment_id = ? AND subject_id = ? AND assessment_item_id = ? AND is_current', [$enrollment, $subject, $finItem]);
        $old = DB::selectOne('SELECT is_current FROM exams.student_grades WHERE id = ?', [$before->id]);
        $chain = ['old_id' => $before->id, 'old_score' => $before->score, 'old_still_current' => (bool) $old->is_current, 'new_id' => $after->id, 'new_score' => $after->score, 'new_links_old' => (int) $after->correction_of_grade_id === (int) $before->id];
        $this->log[] = ['void_insert' => $chain];
        $this->assertFalse($chain['old_still_current']);
        $this->assertTrue($chain['new_links_old']);
        $this->assertSame('100.00', (string) $after->score);

        // 3. The publication is now stale: withdraw → refused republish until recalculated.
        $drift = (int) DB::selectOne('SELECT count(*) n FROM grading.subject_results r WHERE r.id = ? AND r.is_current', [$target->result_id])->n;
        $this->log[] = ['result_still_current_before_recalc' => $drift === 1];
        $withdraw = static fn (string $reason, string $key) => app(WithdrawResultPublicationHandler::class)
            ->handle(new WithdrawResultPublicationCommand(self::SCHOOL, $publicationId, $reason, self::ADMIN, $key));
        $this->step('withdraw without a reason', 'results.publish.reason_required', fn () => $withdraw('  ', 'qa-wd-1'));
        $this->step('withdraw with a reason', 'ok', fn () => $withdraw('QA: درجة صُحّحت بعد النشر', 'qa-wd-2'));
        $this->step('republish before recalculation (stale result)', 'grading.publish.not_ready', fn () => $publish('qa-pub-4'));

        $this->step('recalculate and commit the subject', 'ok', fn () => DB::transaction(fn () => $results->commit(self::SCHOOL, $year, $section, $subject, self::ADMIN)));
        $new = DB::selectOne('SELECT id, final_score, status FROM grading.subject_results WHERE enrollment_id = ? AND subject_id = ? AND is_current', [$enrollment, $subject]);
        $oldResult = DB::selectOne('SELECT is_current, final_score FROM grading.subject_results WHERE id = ?', [$target->result_id]);
        $this->log[] = ['recalculated' => ['old_result_kept' => $oldResult !== null, 'old_current' => (bool) $oldResult->is_current, 'old_final' => $oldResult->final_score, 'new_id' => $new->id, 'new_final' => $new->final_score, 'new_status' => $new->status]];
        $this->assertFalse((bool) $oldResult->is_current, 'the old result must stop being current');
        $this->assertNotSame((int) $target->result_id, (int) $new->id);

        $republished = $this->step('republish after recalculation', 'ok', fn () => $publish('qa-pub-5'));
        $snapshotHasNew = DB::table('results.result_publications')->where('section_id', $section)->where('kind', 'grading')->where('status', 'published')
            ->get(['id', 'published_snapshot as snapshot'])->contains(static fn ($p): bool => str_contains((string) ($p->snapshot ?? ''), '"result_id": '.$new->id) || str_contains((string) ($p->snapshot ?? ''), '"result_id":'.$new->id));
        $this->log[] = ['republished_snapshot_has_new_result' => $snapshotHasNew];

        // 4. Sheet workflow refusals.
        $sheet = $gradebook->sheetFor($ctx());
        $this->step('reopen without a note', 'grading.note_required', fn () => $gradebook->transition($ctx(), $sheet, SheetAction::Reopened, null, null, self::ADMIN));
        $this->step('reopen with a stale lock version', 'grading.sheet.stale', fn () => $gradebook->transition($ctx(), $sheet, SheetAction::Reopened, 'QA', $sheet->lockVersion - 1, self::ADMIN));
        $this->step('reopen with a note', 'ok', fn () => $gradebook->transition($ctx(), $sheet, SheetAction::Reopened, 'QA: إعادة فتح', null, self::ADMIN));
        $draft = $gradebook->sheetFor($ctx());
        $this->assertSame(GradebookSheetStatus::Draft, $draft->status);
        $this->step('correct on a draft sheet', 'grading.sheet.not_final', fn () => $gradebook->correct($ctx(), $draft, $enrollment, $finItem, '90', 'QA', self::ADMIN));
        $this->step('approve a draft directly', 'grading.sheet.transition_invalid', fn () => $gradebook->transition($ctx(), $draft, SheetAction::Approved, null, null, self::APPROVER));
        // Reopening alone keeps the approved marks: recalculating from them changes nothing (expected ok, no new row).
        $this->step('commit right after reopening (marks unchanged)', 'ok', fn () => DB::transaction(fn () => $results->commit(self::SCHOOL, $year, $section, $subject, self::ADMIN)));
        $this->step('edit a mark in the draft', 'ok', fn () => $gradebook->save($ctx(), [['enrollment_id' => $enrollment, 'item_id' => $finItem, 'value' => '90']], null, self::ADMIN));
        $this->step('commit results with an unapproved edited mark', 'grading.results.not_approved', fn () => DB::transaction(fn () => $results->commit(self::SCHOOL, $year, $section, $subject, self::ADMIN)));
        $this->step('publish while the sheet is a draft', 'grading.publish.already|grading.publish.not_ready', fn () => $publish('qa-pub-6'));
        $this->step('submit', 'ok', fn () => $gradebook->transition($ctx(), $draft, SheetAction::Submitted, null, null, self::ADMIN));
        $this->step('approve by the submitter (four eyes)', 'grading.sheet.own_approval', fn () => $gradebook->transition($ctx(self::ADMIN), $gradebook->sheetFor($ctx()), SheetAction::Approved, null, null, self::ADMIN));
        $this->step('approve by another user', 'ok', fn () => $gradebook->transition($ctx(self::APPROVER), $gradebook->sheetFor($ctx()), SheetAction::Approved, null, null, self::APPROVER));
        $this->step('approve an approved sheet', 'grading.sheet.transition_invalid', fn () => $gradebook->transition($ctx(self::APPROVER), $gradebook->sheetFor($ctx()), SheetAction::Approved, null, null, self::APPROVER));
        $this->step('commit after re-approval', 'ok', fn () => DB::transaction(fn () => $results->commit(self::SCHOOL, $year, $section, $subject, self::ADMIN)));
        $last = DB::selectOne('SELECT final_score, status FROM grading.subject_results WHERE enrollment_id = ? AND subject_id = ? AND is_current', [$enrollment, $subject]);
        $this->log[] = ['after_draft_edit' => ['final' => $last->final_score, 'status' => $last->status]];

        $events = DB::table('grading.gradebook_sheet_events')->where('sheet_id', $sheet->id)->orderBy('id')->pluck('action')->map(static fn ($a): string => SheetAction::from((int) $a)->name)->all();
        $this->log[] = ['sheet_events' => $events];

        file_put_contents((string) getenv('LIFECYCLE_OUT'), json_encode($this->log, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $unexpected = array_values(array_filter($this->log, static fn (array $l): bool => isset($l['step']) && ! $l['as_expected']));
        $this->assertSame([], $unexpected, count($unexpected).' steps did not behave as expected');
    }

    /** Runs one step and records whether its outcome (ok, or the error code) is the expected one. */
    private function step(string $name, string $expected, callable $fn): mixed
    {
        try {
            $out = $fn();
            $actual = 'ok';
        } catch (\Throwable $e) {
            $out = null;
            $actual = method_exists($e, 'errorCode') ? $e->errorCode() : $e->getMessage();
            $class = (new \ReflectionClass($e))->getShortName();
        }
        $ok = in_array($actual, explode('|', $expected), true)
            || ($actual !== 'ok' && array_filter(explode('|', $expected), static fn (string $x): bool => $x !== 'ok' && str_contains($actual, $x)) !== []);
        $this->log[] = ['step' => $name, 'expected' => $expected, 'actual' => $actual, 'class' => $class ?? null, 'as_expected' => $ok];

        return $out;
    }
}
