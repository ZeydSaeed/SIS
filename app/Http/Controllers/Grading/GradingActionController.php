<?php

namespace App\Http\Controllers\Grading;

use App\Application\Grading\Commands\ApplyDecisionMarksCommand;
use App\Application\Grading\Commands\ApplyDecisionMarksHandler;
use App\Application\Grading\Commands\CommitSubjectResultsCommand;
use App\Application\Grading\Commands\QueueYearCalculationCommand;
use App\Application\Grading\Commands\QueueYearCalculationHandler;
use App\Application\Grading\Commands\CommitSubjectResultsHandler;
use App\Application\Grading\Commands\CorrectGradebookMarkCommand;
use App\Application\Grading\Commands\CorrectGradebookMarkHandler;
use App\Application\Grading\Commands\DecideGradingDecisionCommand;
use App\Application\Grading\Commands\DecideGradingDecisionHandler;
use App\Application\Grading\Commands\ProposeGradingDecisionCommand;
use App\Application\Grading\Commands\ProposeGradingDecisionHandler;
use App\Application\Grading\Commands\SaveGradebookMarksCommand;
use App\Application\Grading\Commands\SaveGradebookMarksHandler;
use App\Application\Grading\Commands\TransitionGradebookSheetCommand;
use App\Application\Grading\Commands\TransitionGradebookSheetHandler;
use App\Domain\Grading\Exceptions\GradingException;
use App\Http\Requests\Grading\AdjustmentRequest;
use App\Http\Requests\Grading\CalculateYearRequest;
use App\Http\Requests\Grading\ApplyDecisionsRequest;
use App\Http\Requests\Grading\CommitResultsRequest;
use App\Http\Requests\Grading\CorrectMarkRequest;
use App\Http\Requests\Grading\DecideRequest;
use App\Http\Requests\Grading\ExemptionRequest;
use App\Http\Requests\Grading\SaveMarksRequest;
use App\Http\Requests\Grading\SheetTransitionRequest;
use App\Security\Audit\Contracts\SecurityAuditLoggerInterface;
use App\Security\Audit\SecurityEventType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** «نظام الدرجات» writes and exports. Thin: validate (FormRequest) → command → flash; the handlers own the rules. */
final class GradingActionController extends GradingController
{
    public function saveMarks(SaveMarksRequest $request, SaveGradebookMarksHandler $handler, SecurityAuditLoggerInterface $audit): RedirectResponse
    {
        $out = $handler->handle(new SaveGradebookMarksCommand(
            schoolId: $this->schoolId(),
            academicYearId: (int) $request->validated('academic_year_id'),
            sectionId: (int) $request->validated('section_id'),
            subjectId: (int) $request->validated('subject_id'),
            itemId: (int) $request->validated('item_id'),
            rows: array_map(static fn (array $r): array => [
                'enrollment_id' => (int) $r['enrollment_id'],
                'item_id' => (int) $r['item_id'],
                'value' => isset($r['value']) ? (string) $r['value'] : null,
            ], (array) $request->validated('rows')),
            lockVersion: $request->validated('lock_version') === null ? null : (int) $request->validated('lock_version'),
            actorUserId: $this->userId($request),
            idempotencyKey: (string) $request->header('X-Idempotency-Key'),
        ))->data;
        $audit->record(SecurityEventType::GradeDataAccess, 'grading.web.save', 'allowed', $request->user(), 'gradebook_sheet:'.$out['sheet_id'],
            ['saved' => $out['saved'], 'cleared' => $out['cleared'], 'errors' => count($out['errors'])]);

        $params = 'saved='.$out['saved'].'&cleared='.$out['cleared'].'&failed='.count($out['errors']);
        $redirect = back()->with('grading_errors', $out['errors']);

        return $out['errors'] === []
            ? $redirect->with('success', 'grading.flash.saved?'.$params)
            : $redirect->with('error', 'grading.flash.partial?'.$params);
    }

    public function transition(SheetTransitionRequest $request, int $sheet, TransitionGradebookSheetHandler $handler, SecurityAuditLoggerInterface $audit): RedirectResponse
    {
        $action = (string) $request->validated('action');
        $out = $handler->handle(new TransitionGradebookSheetCommand(
            schoolId: $this->schoolId(),
            sheetId: $sheet,
            action: $action,
            note: $request->validated('note'),
            lockVersion: $request->validated('lock_version') === null ? null : (int) $request->validated('lock_version'),
            actorUserId: $this->userId($request),
            idempotencyKey: (string) $request->header('X-Idempotency-Key'),
        ))->data;
        $audit->record(SecurityEventType::GradeDataAccess, 'grading.web.'.$action, 'allowed', $request->user(), 'gradebook_sheet:'.$sheet,
            ['status' => $out['status'] ?? null, 'affected' => $out['affected'] ?? 0]);

        return back()->with('success', 'grading.flash.'.$action);
    }

    /** «تطبيق الإجراء» on the review list: the step on every chosen sheet; the refused ones are counted, not hidden. */
    public function applySheets(\App\Http\Requests\Grading\ApplySheetActionRequest $request, \App\Application\Grading\Commands\ApplySheetActionHandler $handler, SecurityAuditLoggerInterface $audit): RedirectResponse
    {
        $target = (int) $request->validated('target');
        $action = 'to_'.$target;
        $out = $handler->handle(new \App\Application\Grading\Commands\ApplySheetActionCommand(
            schoolId: $this->schoolId(),
            sheetIds: array_map('intval', (array) $request->validated('sheet_ids')),
            target: $target,
            note: $request->validated('note'),
            actorUserId: $this->userId($request),
            idempotencyKey: (string) $request->header('X-Idempotency-Key'),
        ))->data;
        $audit->record(SecurityEventType::GradeDataAccess, 'grading.web.bulk_'.$action, 'allowed', $request->user(), 'gradebook_sheets:'.count($out['done']),
            ['done' => count($out['done']), 'refused' => count($out['refused'])]);
        $query = 'done='.count($out['done']).'&refused='.count($out['refused']);

        return $out['refused'] === []
            ? back()->with('success', 'grading.flash.applied?'.$query)
            : back()->with('error', 'grading.flash.applied_partly?'.$query);
    }

    public function correct(CorrectMarkRequest $request, int $sheet, CorrectGradebookMarkHandler $handler, SecurityAuditLoggerInterface $audit): RedirectResponse
    {
        $out = $handler->handle(new CorrectGradebookMarkCommand(
            schoolId: $this->schoolId(),
            sheetId: $sheet,
            enrollmentId: (int) $request->validated('enrollment_id'),
            itemId: (int) $request->validated('item_id'),
            value: (string) $request->validated('value'),
            reason: (string) $request->validated('reason'),
            actorUserId: $this->userId($request),
            idempotencyKey: (string) $request->header('X-Idempotency-Key'),
        ))->data;
        $audit->record(SecurityEventType::GradeDataAccess, 'grading.web.correct', 'allowed', $request->user(), 'gradebook_sheet:'.$sheet,
            ['grade_id' => $out['grade_id'] ?? null, 'changed' => $out['changed'] ?? false]);

        return back()->with('success', 'grading.flash.corrected');
    }

    public function commitResults(CommitResultsRequest $request, CommitSubjectResultsHandler $handler, SecurityAuditLoggerInterface $audit): RedirectResponse
    {
        $out = $handler->handle(new CommitSubjectResultsCommand(
            schoolId: $this->schoolId(),
            academicYearId: (int) $request->validated('academic_year_id'),
            sectionId: (int) $request->validated('section_id'),
            subjectId: (int) $request->validated('subject_id'),
            actorUserId: $this->userId($request),
            idempotencyKey: (string) $request->header('X-Idempotency-Key'),
        ))->data;
        $audit->record(SecurityEventType::GradeDataAccess, 'grading.web.commit_results', 'allowed', $request->user(), 'calculation_run:'.($out['run_id'] ?? 0),
            ['written' => $out['written'] ?? 0]);

        return back()->with('success', 'grading.flash.committed?written='.($out['written'] ?? 0).'&unchanged='.($out['unchanged'] ?? 0));
    }

    /** «توزيع درجات القرار» on a section (step 6): the decision marks again from the approved marks, then the results. */
    public function applyDecisions(ApplyDecisionsRequest $request, ApplyDecisionMarksHandler $handler, SecurityAuditLoggerInterface $audit): RedirectResponse
    {
        $out = $handler->handle(new ApplyDecisionMarksCommand(
            schoolId: $this->schoolId(),
            academicYearId: (int) $request->validated('academic_year_id'),
            sectionId: (int) $request->validated('section_id'),
            actorUserId: $this->userId($request),
            idempotencyKey: (string) $request->header('X-Idempotency-Key'),
            budget: $request->validated('budget') === null ? null : (string) $request->validated('budget'),
            priorities: $request->validated('priorities') === null
                ? null
                : array_values(array_map(static fn (array $p): array => ['kind' => (string) $p['kind'], 'id' => (int) $p['id']], (array) $request->validated('priorities'))),
            commit: true,
        ))->data;
        $audit->record(SecurityEventType::GradeDataAccess, 'grading.web.apply_decisions', 'allowed', $request->user(), 'section:'.$request->validated('section_id'),
            ['given' => $out['given'] ?? 0, 'marks' => $out['marks'] ?? '0']);

        $flash = ($out['written'] ?? null) === null ? 'grading.flash.decisions_applied' : 'grading.flash.decisions_committed';

        return back()->with('success', $flash.'?helped='.($out['helped'] ?? 0).'&given='.($out['given'] ?? 0).'&marks='.($out['marks'] ?? 0).'&written='.($out['written'] ?? 0));
    }

    /** «التنسيق الشرطي»: the colour rules of the marks, stored for the school and year (whoever configures grading). */
    public function saveFormat(\App\Http\Requests\Grading\GradingFormatRequest $request, \App\Application\Grading\Commands\SaveGradingFormatHandler $handler): RedirectResponse
    {
        $handler->handle(new \App\Application\Grading\Commands\SaveGradingFormatCommand(
            $this->schoolId(), (int) $request->validated('academic_year_id'), (array) $request->validated('settings'), $this->userId($request), (string) $request->header('X-Idempotency-Key'),
        ));

        return back()->with('success', 'grading.flash.format_saved');
    }

    /** «ترويسة سجل الدرجات»: the register's editable heading (text boxes, fonts, margins) of the school and year. */
    public function saveRegisterHeading(\App\Http\Requests\Grading\RegisterHeadingRequest $request, \App\Application\Grading\Commands\SaveRegisterHeadingHandler $handler): RedirectResponse
    {
        $template = (array) $request->validated('template');
        $template['boxes'] = array_map(static fn (array $b): array => [...$b, 'text' => (string) ($b['text'] ?? '')], (array) ($template['boxes'] ?? []));
        $handler->handle(new \App\Application\Grading\Commands\SaveRegisterHeadingCommand(
            $this->schoolId(), (int) $request->validated('academic_year_id'), $template, $this->userId($request), (string) $request->header('X-Idempotency-Key'),
        ));

        return back()->with('success', 'grading.flash.heading_saved');
    }

    /** «احتساب الكل»: the year's decisions and results for every section, on the queue (never in this request). */
    public function calculateYear(CalculateYearRequest $request, QueueYearCalculationHandler $handler, SecurityAuditLoggerInterface $audit): RedirectResponse
    {
        $handler->handle(new QueueYearCalculationCommand($this->schoolId(), (int) $request->validated('academic_year_id'), $this->userId($request), (string) $request->header('X-Idempotency-Key')));
        $audit->record(SecurityEventType::GradeDataAccess, 'grading.web.calculate_year', 'allowed', $request->user(), 'academic_year:'.$request->validated('academic_year_id'));

        return back()->with('success', 'grading.flash.year_queued');
    }

    public function proposeAdjustment(AdjustmentRequest $request, ProposeGradingDecisionHandler $handler): RedirectResponse
    {
        return $this->propose('adjustments', $request->validated(), $request, $handler);
    }

    public function proposeExemption(ExemptionRequest $request, ProposeGradingDecisionHandler $handler): RedirectResponse
    {
        return $this->propose('exemptions', $request->validated(), $request, $handler);
    }

    public function decide(DecideRequest $request, string $kind, int $id, DecideGradingDecisionHandler $handler, SecurityAuditLoggerInterface $audit): RedirectResponse
    {
        $out = $handler->handle(new DecideGradingDecisionCommand(
            kind: $kind,
            schoolId: $this->schoolId(),
            id: $id,
            status: (int) $request->validated('decision'),
            note: $request->validated('note'),
            actorUserId: $this->userId($request),
            idempotencyKey: (string) $request->header('X-Idempotency-Key'),
        ))->data;
        $audit->record(SecurityEventType::GradeDataAccess, 'grading.web.decide', 'allowed', $request->user(), $kind.':'.$id, ['status' => $out['status'] ?? null]);

        return back()->with('success', 'grading.flash.decided');
    }

    /** CSV (UTF-8 with BOM, opens in Excel) of one gradebook sheet as the page shows it. */
    public function exportGradebook(Request $request): StreamedResponse
    {
        $this->assertView($request);
        $yearId = $this->yearId($request);
        $sheet = $this->queries->gradebook(
            $this->schoolId(), $yearId,
            (int) $request->query('section_id'), (int) $request->query('subject_id'), (int) $request->query('item_id'),
            $this->userId($request),
        );
        $header = ['#', 'الطالب', 'الرقم'];
        foreach ($sheet['columns'] as $c) {
            $header[] = $c['title'].' ('.$c['max'].')';
        }
        $rows = [];
        foreach ($sheet['rows'] as $i => $r) {
            $line = [$i + 1, $r['name'], $r['code'] ?? ''];
            foreach ($sheet['columns'] as $c) {
                $line[] = $r['cells'][(string) $c['id']]['value'] ?? '';
            }
            $rows[] = $line;
        }

        return self::csv('gradebook-'.$sheet['period']['id'].'.csv', $header, $rows);
    }

    /** CSV of the current subject results with the page's filters. */
    public function exportResults(Request $request): StreamedResponse
    {
        $this->assertView($request);
        $yearId = $this->yearId($request);
        // The same filters as the page (each one value or several).
        $filters = [];
        foreach (['branch_id', 'department_id', 'class_id', 'section_id', 'subject_id', 'status', 'plan_id'] as $key) {
            $filters[$key] = self::idList($request, $key);
        }
        $rows = $this->queries->reads()->results($this->schoolId(), $yearId, $filters);
        $status = [1 => 'ناجح', 2 => 'راسب', 3 => 'معفى', 4 => 'غير مكتمل', 5 => 'غائب'];

        return self::csv('results.csv', ['الطالب', 'الرقم', 'الصف', 'الشعبة', 'المادة', 'الدرجة', 'القرارات', 'النهائية', 'من', 'النجاح', 'الحالة'],
            array_map(static fn (array $r): array => [
                $r['student_name'], $r['student_code'] ?? '', $r['class_name'], $r['section_name'], $r['subject_name'],
                $r['raw_score'] ?? '', $r['adjustment_total'] ?? '', $r['final_score'] ?? '', $r['max_score'], $r['pass_score'], $status[$r['status']] ?? '',
            ], $rows));
    }

    /** @param  array<string, mixed>  $input */
    private function propose(string $kind, array $input, Request $request, ProposeGradingDecisionHandler $handler): RedirectResponse
    {
        $handler->handle(new ProposeGradingDecisionCommand(
            kind: $kind,
            schoolId: $this->schoolId(),
            input: $input,
            actorUserId: $this->userId($request),
            idempotencyKey: (string) $request->header('X-Idempotency-Key'),
        ));

        return back()->with('success', 'grading.flash.proposed');
    }

    /**
     * @param  list<string>  $header
     * @param  list<list<mixed>>  $rows
     */
    private static function csv(string $name, array $header, array $rows): StreamedResponse
    {
        return response()->streamDownload(static function () use ($header, $rows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                throw GradingException::invalidInput();
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header);
            foreach ($rows as $row) {
                // A leading = + - @ would run as a formula in Excel: prefix it (CSV injection).
                fputcsv($out, array_map(static fn (mixed $v): string => preg_match('/^[=+\-@]/', (string) $v) === 1 && ! is_numeric($v) ? "'".$v : (string) $v, $row));
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
