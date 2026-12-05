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

        // «سجل الدرجات» preview (owner's request, 2026-12-05): the chosen place and subject with the chosen parts of the
        // scheme (`items`, comma-separated; none = all) — whenever one period's sheet is not open for entry.
        $items = array_values(array_filter(array_map('intval', explode(',', (string) $request->query('items', ''))), static fn (int $i): bool => $i > 0));
        $place = [...self::place($request), 'section_id' => $sectionId];
        $register = $subjectId !== null
            ? $this->queries->register($this->schoolId(), $yearId, $userId, $place, $subjectId, $items, self::optionalInt($request, 'history'))
            : null;

        return Inertia::render('exams/gradebook', [
            'gradingShell' => $this->shell($request, $yearId),
            'yearId' => $yearId,
            'filters' => ['section_id' => $sectionId, 'subject_id' => $subjectId, 'item_id' => $itemId, 'items' => $items, ...self::place($request)],
            'picker' => $this->queries->picker($this->schoolId(), $yearId, $userId, $sectionId, $subjectId),
            'register' => $register,
            // «ترويسة سجل الدرجات»: the school's edited heading for the year (null = the default layout).
            'registerHeading' => app(\App\Application\Grading\Contracts\GradingSettingsStorePort::class)->find($this->schoolId(), $yearId, \App\Application\Grading\Commands\SaveRegisterHeadingHandler::KEY)['settings'] ?? null,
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
            'filters' => ['status' => $status, 'section_id' => self::optionalInt($request, 'section_id'), 'subject_id' => self::optionalInt($request, 'subject_id'), ...self::place($request)],
            'sheets' => $this->queries->reads()->sheets($this->schoolId(), $yearId, [
                'status' => $status,
                'section_id' => self::optionalInt($request, 'section_id'),
                'subject_id' => self::optionalInt($request, 'subject_id'),
                ...self::place($request),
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
            'filters' => ['section_id' => $sectionId, 'subject_id' => $subjectId, 'status' => self::optionalInt($request, 'status'), ...self::place($request)],
            'results' => $this->queries->reads()->results($this->schoolId(), $yearId, [
                'section_id' => $sectionId,
                'subject_id' => $subjectId,
                'status' => self::optionalInt($request, 'status'),
                ...self::place($request),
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
            'filters' => ['enrollment_id' => $enrollmentId, 'q' => $search, ...self::place($request)],
            'students' => $this->queries->reads()->students($this->schoolId(), $yearId, $search, 200, self::place($request)),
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
            'filters' => ['status' => self::optionalInt($request, 'status'), ...self::place($request)],
            'rows' => $this->queries->reads()->decisions($table, $this->schoolId(), $yearId, self::optionalInt($request, 'status'), self::place($request)),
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

    /**
     * The side panel's place filters (owner's request, 2026-12-04): branch, specialization, class.
     *
     * @return array{branch_id: ?int, department_id: ?int, class_id: ?int}
     */
    private static function place(Request $request): array
    {
        return ['branch_id' => self::optionalInt($request, 'branch_id'), 'department_id' => self::optionalInt($request, 'department_id'), 'class_id' => self::optionalInt($request, 'class_id')];
    }

    public function assignments(Request $request): Response
    {
        $this->assertView($request);
        $yearId = $this->yearId($request);
        $abilities = $this->queries->abilities($this->userId($request), $this->schoolId());
        // A teacher sees their own assignments; whoever enters / approves school-wide sees all.
        $mineOnly = ! ($abilities['enter_any'] || $abilities['approve'] || $abilities['configure']);

        $part = $request->query('part');
        $filters = [
            ...self::place($request),
            'section_id' => self::optionalInt($request, 'section_id'),
            'subject_id' => self::optionalInt($request, 'subject_id'),
            'part' => is_string($part) && ($part === 'whole' || ctype_digit($part)) ? $part : null,
            'role' => self::optionalInt($request, 'role'),
            'status' => self::optionalInt($request, 'status'),
        ];

        return Inertia::render('exams/assignments', [
            'gradingShell' => $this->shell($request, $yearId),
            'yearId' => $yearId,
            'filters' => $filters,
            'rows' => $this->queries->reads()->assignments($this->schoolId(), $yearId, $mineOnly ? $this->userId($request) : null, $filters),
            'mineOnly' => $mineOnly,
        ]);
    }
}
