<?php

namespace App\Http\Controllers\Grading;

use App\Domain\Grading\Exceptions\GradingException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** «نظام الدرجات» pages (/exams/*): read only; every page checks grades.view; the data is built in the Application layer. */
final class GradingPageController extends GradingController
{
    public function dashboard(Request $request): Response
    {
        $this->assertView($request);
        $yearId = $this->yearId($request);

        return Inertia::render('exams/index', [
            'gradingShell' => $this->shell($request, $yearId),
            'yearId' => $yearId,
            'dashboard' => $this->queries->reads()->dashboard($this->schoolId(), $yearId),
            'reports' => $this->queries->reads()->reports($this->schoolId(), $yearId),
        ]);
    }

    public function gradebook(Request $request): Response
    {
        $this->assertView($request);
        $yearId = $this->yearId($request);
        $userId = $this->userId($request);
        $sectionId = self::optionalInt($request, 'section_id');
        $subjectId = self::optionalInt($request, 'subject_id');
        $itemId = self::optionalInt($request, 'item_id');

        $sheet = null;
        $sheetError = null;
        if ($sectionId !== null && $subjectId !== null && $itemId !== null) {
            try {
                $sheet = $this->queries->gradebook($this->schoolId(), $yearId, $sectionId, $subjectId, $itemId, $userId);
            } catch (GradingException $e) {
                $sheetError = $e->errorCode();
            }
        }

        return Inertia::render('exams/gradebook', [
            'gradingShell' => $this->shell($request, $yearId),
            'yearId' => $yearId,
            'filters' => ['section_id' => $sectionId, 'subject_id' => $subjectId, 'item_id' => $itemId],
            'picker' => $this->queries->picker($this->schoolId(), $yearId, $userId, $sectionId, $subjectId),
            'sheet' => $sheet,
            'sheetError' => $sheetError,
            'rowErrors' => $request->session()->get('grading_errors', []),
        ]);
    }

    public function review(Request $request): Response
    {
        $this->assertView($request);
        $yearId = $this->yearId($request);
        $status = self::optionalInt($request, 'status');

        return Inertia::render('exams/review', [
            'gradingShell' => $this->shell($request, $yearId),
            'yearId' => $yearId,
            'filters' => ['status' => $status, 'section_id' => self::optionalInt($request, 'section_id'), 'subject_id' => self::optionalInt($request, 'subject_id')],
            'sheets' => $this->queries->reads()->sheets($this->schoolId(), $yearId, [
                'status' => $status,
                'section_id' => self::optionalInt($request, 'section_id'),
                'subject_id' => self::optionalInt($request, 'subject_id'),
            ]),
            'lookups' => $this->queries->reads()->lookups($this->schoolId(), $yearId),
        ]);
    }

    public function results(Request $request, \App\Application\Grading\Contracts\GradingStatusStore $status): Response
    {
        $this->assertView($request);
        $yearId = $this->yearId($request);
        $sectionId = self::optionalInt($request, 'section_id');
        $subjectId = self::optionalInt($request, 'subject_id');
        $preview = null;
        $previewError = null;
        if ($sectionId !== null && $subjectId !== null && $request->boolean('preview')) {
            try {
                $preview = $this->queries->preview($this->schoolId(), $yearId, $sectionId, $subjectId);
            } catch (GradingException $e) {
                $previewError = $e->errorCode();
            }
        }
        $resultId = self::optionalInt($request, 'result');

        return Inertia::render('exams/results', [
            'gradingShell' => $this->shell($request, $yearId),
            'yearId' => $yearId,
            'filters' => ['section_id' => $sectionId, 'subject_id' => $subjectId, 'status' => self::optionalInt($request, 'status')],
            'results' => $this->queries->reads()->results($this->schoolId(), $yearId, [
                'section_id' => $sectionId,
                'subject_id' => $subjectId,
                'status' => self::optionalInt($request, 'status'),
            ]),
            'preview' => $preview,
            'previewError' => $previewError,
            'detail' => $resultId === null ? null : $this->queries->reads()->result($this->schoolId(), $resultId),
            'lookups' => $this->queries->reads()->lookups($this->schoolId(), $yearId),
            'yearCalculation' => $status->yearCalculation($this->schoolId(), $yearId),
        ]);
    }

    public function transcript(Request $request): Response
    {
        $this->assertView($request);
        $yearId = $this->yearId($request);
        $enrollmentId = self::optionalInt($request, 'enrollment_id');
        $search = (string) $request->query('q', '');

        return Inertia::render('exams/transcript', [
            'gradingShell' => $this->shell($request, $yearId),
            'yearId' => $yearId,
            'filters' => ['enrollment_id' => $enrollmentId, 'q' => $search],
            'students' => $this->queries->reads()->students($this->schoolId(), $yearId, $search, 200),
            'transcript' => $enrollmentId === null ? null : $this->queries->reads()->transcript($this->schoolId(), $yearId, $enrollmentId),
        ]);
    }

    public function decisions(Request $request, string $kind): Response
    {
        $this->assertView($request);
        $yearId = $this->yearId($request);
        $table = $kind === 'exemptions' ? 'exemptions' : 'adjustments';

        return Inertia::render('exams/decisions', [
            'gradingShell' => $this->shell($request, $yearId),
            'yearId' => $yearId,
            'kind' => $table,
            'filters' => ['status' => self::optionalInt($request, 'status')],
            'rows' => $this->queries->reads()->decisions($table, $this->schoolId(), $yearId, self::optionalInt($request, 'status')),
            'lookups' => $this->queries->reads()->lookups($this->schoolId(), $yearId),
            'students' => $this->queries->reads()->students($this->schoolId(), $yearId, '', 2000),
        ]);
    }

    public function reports(Request $request): Response
    {
        $this->assertView($request);
        $yearId = $this->yearId($request);

        return Inertia::render('exams/reports', [
            'gradingShell' => $this->shell($request, $yearId),
            'yearId' => $yearId,
            'reports' => $this->queries->reads()->reports($this->schoolId(), $yearId),
        ]);
    }

    public function assignments(Request $request): Response
    {
        $this->assertView($request);
        $yearId = $this->yearId($request);
        $abilities = $this->queries->abilities($this->userId($request), $this->schoolId());
        // A teacher sees their own assignments; whoever enters / approves school-wide sees all.
        $mineOnly = ! ($abilities['enter_any'] || $abilities['approve'] || $abilities['configure']);

        return Inertia::render('exams/assignments', [
            'gradingShell' => $this->shell($request, $yearId),
            'yearId' => $yearId,
            'rows' => $this->queries->reads()->assignments($this->schoolId(), $yearId, $mineOnly ? $this->userId($request) : null),
            'mineOnly' => $mineOnly,
        ]);
    }
}
