<?php

namespace App\Http\Controllers\Grading;

use App\Application\Grading\Commands\SaveRegisterHeadingHandler;
use App\Application\Grading\Contracts\GradingSettingsStorePort;
use App\Application\Grading\Contracts\GradingStatusStore;
use App\Application\Grading\Contracts\SectionEntryReadPort;
use App\Application\Grading\Queries\GetStudentProfileHandler;
use App\Application\Grading\Queries\GetStudentResultDetailsHandler;
use App\Application\Grading\Queries\GetStudentResultHandler;
use App\Application\Grading\Queries\GetStudentResultQuery;
use App\Application\Grading\Support\DecisionMarksService;
use App\Application\Results\Queries\GetStudentSignInsHandler;
use App\Domain\Grading\Exceptions\GradingException;
use App\Security\Context\DepartmentScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** «نظام الدرجات» pages (/exams/*): read only; every page checks grades.view; the data is built in the Application layer. */
final class GradingPageController extends GradingController
{
    /** «نظام الدرجات» home (/exams, 2026-12-07): the section cards only — the counts come from the shell. */
    public function index(Request $request): Response
    {
        $this->assertView($request);

        return Inertia::render('exams/index', ['gradingShell' => $this->shell($request, $this->yearId($request))]);
    }

    public function dashboard(Request $request): Response
    {
        $this->assertView($request);
        $yearId = $this->yearId($request);

        // «لوحة الدرجات» with the side panel of the other pages (owner's request, 2026-12-05): the counts and the
        // progress at the chosen places, subjects, schemes, periods, teachers and result states. Its own page again
        // at /exams/dashboard, opened from the home's card (owner's request, 2026-12-08).
        $filters = self::lists($request, ['section_id', 'subject_id', 'plan_id', 'period_id', 'teacher_id', 'status']);

        return Inertia::render('exams/dashboard', [
            'gradingShell' => $this->shell($request, $yearId),
            'yearId' => $yearId,
            'filters' => $filters,
            'dashboard' => $this->queries->reads()->dashboard($this->schoolId(), $yearId, $filters),
            'reports' => ['progress' => $this->queries->reads()->progress($this->schoolId(), $yearId, $filters)],
        ]);
    }

    /** Several subjects' registers at once: at most this many (the rest by choosing fewer). */
    private const MAX_REGISTERS = 30;

    public function gradebook(Request $request): Response
    {
        $this->assertView($request);
        $yearId = $this->yearId($request);
        $userId = $this->userId($request);
        // The register is one subject's; the sections (and the other places) may be several.
        $sectionIds = self::idList($request, 'section_id');
        $sectionId = $sectionIds !== null && count($sectionIds) === 1 ? $sectionIds[0] : null;
        // «المادة» one, several or all (owner's request, 2026-12-07): one subject opens its register and its entry;
        // several are each shown as their own register (read only).
        $subjectIds = self::idList($request, 'subject_id') ?? [];
        $subjectId = count($subjectIds) === 1 ? $subjectIds[0] : null;
        $itemId = self::optionalInt($request, 'item_id');
        // «أجزاء المخطط» is gone (owner's request, 2026-12-08): one period chosen in «الفترة» for one section and one
        // subject opens that period's sheet, as choosing it there did.
        $onePeriod = self::idList($request, 'period_id');
        if ($itemId === null && $onePeriod !== null && count($onePeriod) === 1 && $sectionId !== null && $subjectId !== null) {
            $itemId = $onePeriod[0];
        }

        $sheet = null;
        $sheetError = null;
        // A user bound to departments (PD-018) reads the register (narrowed to them), not a whole section's entry sheet.
        if ($sectionId !== null && $subjectId !== null && $itemId !== null && ! app(DepartmentScope::class)->restricted()) {
            try {
                $sheet = $this->queries->gradebook($this->schoolId(), $yearId, $sectionId, $subjectId, $itemId, $userId);
            } catch (GradingException $e) {
                $sheetError = $e->errorCode();
            }
        }

        // «سجل الدرجات» preview (owner's request, 2026-12-05): the chosen place and subject with the chosen parts of the
        // scheme (`items`, comma-separated; none = all) — whenever one period's sheet is not open for entry.
        $items = array_values(array_filter(array_map('intval', explode(',', (string) $request->query('items', ''))), static fn (int $i): bool => $i > 0));
        $place = [...self::place($request), 'section_id' => $sectionIds, 'plan_id' => self::idList($request, 'plan_id')];
        // «الفترة»: the chosen entry periods are parts of the scheme like any other (each brings what is under it).
        $periods = self::idList($request, 'period_id') ?? [];
        $register = $subjectId !== null
            ? $this->queries->register($this->schoolId(), $yearId, $userId, $place, $subjectId, array_values(array_unique([...$items, ...$periods])), self::optionalInt($request, 'history'))
            : null;

        // Several subjects: each one's register as a sheet of the workbook (owner's request, 2026-12-07) — the same
        // register as one subject's; a student's mark history on the sheet that asks for it (`history_subject`).
        $registers = [];
        if (count($subjectIds) > 1) {
            $historySubject = self::optionalInt($request, 'history_subject');
            foreach (array_slice($subjectIds, 0, self::MAX_REGISTERS) as $one) {
                $registers[] = ['subject_id' => $one, 'register' => $this->queries->register($this->schoolId(), $yearId, $userId, $place, $one,
                    array_values(array_unique([...$items, ...$periods])), $historySubject === $one ? self::optionalInt($request, 'history') : null)];
            }
        }

        return Inertia::render('exams/gradebook', [
            'gradingShell' => $this->shell($request, $yearId),
            'yearId' => $yearId,
            'filters' => ['section_id' => $sectionIds, 'subject_id' => $subjectId, 'item_id' => $itemId, 'items' => $items, 'plan_id' => self::idList($request, 'plan_id'), 'period_id' => self::idList($request, 'period_id'), ...self::place($request)],
            'picker' => $this->queries->picker($this->schoolId(), $yearId, $userId, $sectionId, $subjectId),
            'register' => $register,
            'registers' => $registers,
            'subject_ids' => $subjectIds,
            // «ترويسة سجل الدرجات»: the school's edited heading for the year (null = the default layout).
            'registerHeading' => app(GradingSettingsStorePort::class)->find($this->schoolId(), $yearId, SaveRegisterHeadingHandler::KEY)['settings'] ?? null,
            'sheet' => $sheet,
            'sheetError' => $sheetError,
            'rowErrors' => $request->session()->get('grading_errors', []),
        ]);
    }

    public function review(Request $request): Response
    {
        $this->assertView($request);
        $yearId = $this->yearId($request);
        // Each filter one value or several; «المخطط», «الفترة» and «اسم المدرس» too (owner's request, 2026-12-05).
        $filters = self::lists($request, ['status', 'section_id', 'subject_id', 'plan_id', 'period_id', 'teacher_id']);

        return Inertia::render('exams/review', [
            'gradingShell' => $this->shell($request, $yearId),
            'yearId' => $yearId,
            'filters' => $filters,
            'sheets' => $this->queries->reads()->sheets($this->schoolId(), $yearId, $filters),
            'lookups' => $this->queries->reads()->lookups($this->schoolId(), $yearId),
        ]);
    }

    /** The sheets of «النتائج النهائية ومعالجتها» (DEC-078), under its table. */
    private const RESULT_SHEETS = ['students', 'subjects', 'decisions'];

    /**
     * «النتائج النهائية ومعالجتها» (owner's request, 2026-12-07 — DEC-078): «النتائج والاحتساب» and «القرارات
     * والإضافات» in one page. Three sheets: the students with every subject's mark before and after the decisions and
     * their verdict; the subject results (preview, commit, trace); the decisions (propose, decide). Only the shown
     * sheet's data is read.
     */
    public function results(Request $request, GradingStatusStore $status, GetStudentResultHandler $studentResult, GetStudentResultDetailsHandler $studentDetails, GetStudentProfileHandler $studentProfile): Response
    {
        $this->assertView($request);
        $yearId = $this->yearId($request);
        // A link of the old page (a preview or a result's trace) opens the subjects' sheet.
        $sheet = in_array($request->query('sheet'), self::RESULT_SHEETS, true)
            ? (string) $request->query('sheet')
            : ($request->has('preview') || $request->has('result') ? 'subjects' : 'students');
        $filters = self::lists($request, ['status', 'section_id', 'subject_id', 'plan_id', 'verdict', 'period_id']);
        $school = $this->schoolId();
        // «معاينة الاحتساب» is one section's subject: only when exactly one of each is chosen.
        $sectionId = $filters['section_id'] !== null && count($filters['section_id']) === 1 ? $filters['section_id'][0] : null;
        $subjectId = $filters['subject_id'] !== null && count($filters['subject_id']) === 1 ? $filters['subject_id'][0] : null;
        $preview = null;
        $previewError = null;
        if ($sheet === 'subjects' && $sectionId !== null && $subjectId !== null && $request->boolean('preview')) {
            try {
                $preview = $this->queries->preview($school, $yearId, $sectionId, $subjectId);
            } catch (GradingException $e) {
                $previewError = $e->errorCode();
            }
        }
        $resultId = self::optionalInt($request, 'result');
        $place = ['branch_id' => $filters['branch_id'], 'department_id' => $filters['department_id'], 'class_id' => $filters['class_id'],
            'section_id' => $filters['section_id'], 'subject_id' => $filters['subject_id'], 'plan_id' => $filters['plan_id']];
        $lookups = $this->queries->reads()->lookups($school, $yearId);
        // «النتائج النهائية» shows its table once the place is chosen (owner's request, 2026-12-08): the branch and the
        // specialization (where the school has them), the class and the section. Its students are not narrowed by subject.
        $placeMissing = array_values(array_filter([
            ($lookups['branches'] ?? []) !== [] && $filters['branch_id'] === null ? 'branch' : null,
            ($lookups['departments'] ?? []) !== [] && $filters['department_id'] === null ? 'department' : null,
            $filters['class_id'] === null ? 'class' : null,
            $filters['section_id'] === null ? 'section' : null,
        ]));

        return Inertia::render('exams/results', [
            'gradingShell' => $this->shell($request, $yearId),
            'yearId' => $yearId,
            'sheet' => $sheet,
            'filters' => $filters,
            'final' => $sheet === 'students' && $placeMissing === [] ? $this->queries->finalResults($school, $yearId, [...$filters, 'subject_id' => null]) : null,
            'placeMissing' => $sheet === 'students' ? $placeMissing : [],
            'results' => $sheet === 'subjects' ? $this->queries->reads()->results($school, $yearId, $filters) : [],
            'preview' => $preview,
            'previewError' => $previewError,
            'detail' => $sheet === 'subjects' && $resultId !== null ? $this->queries->reads()->result($school, $resultId) : null,
            'decisions' => $sheet === 'decisions' ? $this->queries->decisions('adjustments', $school, $yearId, $filters['status'], $place) : [],
            'lookups' => $lookups,
            // The students of the proposal form: read when the form opens (a partial reload), not with every page.
            'students' => Inertia::optional(fn (): array => $this->queries->reads()->students($school, $yearId, '', 2000)),
            'decisionSettings' => $this->queries->decisionSettings($school, $yearId),
            'decisionPreview' => Inertia::optional(fn (): array => $this->decisionPreview($request, $school, $yearId)),
            'yearCalculation' => $status->yearCalculation($school, $yearId),
            // A student opened from «النتائج النهائية» (double-click, owner's request 2026-12-08): their result in this
            // page — the same sheet as «نتيجة الطالب» with the verdict, the resit subjects, the approver and the decisions.
            'student' => $this->openedStudent($request, $school, $yearId, $sheet, $studentResult, $studentDetails, $studentProfile),
        ]);
    }

    /**
     * The opened student: the result in the chosen views (`period[]=…` — the final result and / or the scheme's
     * periods, as on «نتيجة الطالب»), its details, and the attendance and guardians (owner's request, 2026-12-08).
     *
     * @return array{result: array<string, mixed>, details: array<string, mixed>, profile: array<string, mixed>}|null
     */
    private function openedStudent(Request $request, int $schoolId, int $yearId, string $sheet, GetStudentResultHandler $results, GetStudentResultDetailsHandler $details, GetStudentProfileHandler $profile): ?array
    {
        $enrollmentId = self::optionalInt($request, 'student');
        if ($sheet !== 'students' || $enrollmentId === null) {
            return null;
        }
        $raw = $request->query('period');
        $periods = array_slice(array_values(array_filter(
            array_map(static fn (mixed $v): string => is_string($v) ? mb_substr($v, 0, 500) : '', is_array($raw) ? $raw : [$raw]),
            static fn (string $v): bool => $v !== '',
        )), 0, 30);
        // None chosen on the result itself: the periods chosen in the list's «الفترة» (2026-12-08).
        $listPeriods = self::idList($request, 'period_id');
        if ($periods === [] && $listPeriods !== null) {
            $periods = $this->queries->periodViews($schoolId, $yearId, $listPeriods);
        }
        $result = $results->handle(new GetStudentResultQuery($schoolId, $yearId, $enrollmentId, $periods));
        if ($result === null) {
            return null;
        }

        return [
            'result' => $result,
            'details' => $details->handle($schoolId, $yearId, $result),
            'profile' => $profile->handle($schoolId, $yearId, $result['student']),
        ];
    }

    /**
     * «توزيع درجات القرار» › «معاينة»: dp_section, dp_budget and dp_priorities (JSON) of the window; nothing is written.
     *
     * @return array<string, mixed>
     */
    private function decisionPreview(Request $request, int $schoolId, int $yearId): array
    {
        $sectionId = self::optionalInt($request, 'dp_section');
        $budget = trim((string) $request->query('dp_budget', ''));
        $raw = json_decode((string) $request->query('dp_priorities', ''), true);
        if ($sectionId === null || ($budget !== '' && preg_match('/^\d{1,3}(\.\d{1,2})?$/', $budget) !== 1)) {
            return ['error' => 'grading.invalid_input'];
        }
        $priorities = $raw === null ? null : DecisionMarksService::normalizePriorities($raw);
        if ($raw !== null && $priorities === null) {
            return ['error' => 'grading.invalid_input'];
        }
        try {
            return $this->queries->decisionPreview($schoolId, $yearId, $sectionId, $this->userId($request), $budget === '' ? null : $budget, $priorities);
        } catch (GradingException $e) {
            return ['error' => $e->errorCode()];
        }
    }

    /**
     * «نتائج الطلاب» is gone (owner's request, 2026-12-08: merged, then its sheet removed): the old address leads to
     * «النتائج النهائية للطلاب» with its place filters; an old link naming a student opens «نتيجة الطالب».
     */
    public function transcript(Request $request): RedirectResponse
    {
        $this->assertView($request);
        $enrollmentId = self::optionalInt($request, 'enrollment_id');
        if ($enrollmentId !== null) {
            return redirect('/exams/transcript/'.$enrollmentId.'?academic_year_id='.$this->yearId($request));
        }
        $query = $request->query();
        unset($query['enrollment_id'], $query['q']);

        return redirect()->route('exams.results', $query);
    }

    public function decisions(Request $request, string $kind): Response|RedirectResponse
    {
        // «القرارات والإضافات» is a sheet of «النتائج النهائية ومعالجتها» now (DEC-078); «الإعفاءات» stays as it is.
        if ($kind === 'adjustments') {
            return redirect()->route('exams.results', [...$request->query(), 'sheet' => 'decisions']);
        }
        $this->assertView($request);
        $yearId = $this->yearId($request);
        $table = $kind === 'exemptions' ? 'exemptions' : 'adjustments';

        return Inertia::render('exams/decisions', [
            'gradingShell' => $this->shell($request, $yearId),
            'yearId' => $yearId,
            'kind' => $table,
            'filters' => self::lists($request, ['status', 'section_id', 'subject_id', 'plan_id', 'period_id']),
            'rows' => $this->queries->decisions($table, $this->schoolId(), $yearId, self::idList($request, 'status'), self::lists($request, ['section_id', 'subject_id', 'plan_id'])),
            'lookups' => $this->queries->reads()->lookups($this->schoolId(), $yearId),
            // The proposal form's students are the whole school's: none for a department-bound user (PD-018).
            'students' => app(DepartmentScope::class)->restricted() ? [] : $this->queries->reads()->students($this->schoolId(), $yearId, '', 2000),
        ]);
    }

    /**
     * «التقارير الأكاديمية» (owner's request, 2026-12-08): the teachers' reports — each teacher over their subjects, by
     * subject, the marks' bands, the entry progress and activity — at the side panel's filters.
     */
    public function reports(Request $request): Response
    {
        $this->assertView($request);
        $yearId = $this->yearId($request);
        $filters = self::lists($request, ['section_id', 'subject_id', 'plan_id', 'period_id', 'teacher_id', 'status']);

        return Inertia::render('exams/reports', [
            'gradingShell' => $this->shell($request, $yearId),
            'yearId' => $yearId,
            'mode' => 'teachers',
            'filters' => $filters,
            'reports' => $this->queries->reads()->reports($this->schoolId(), $yearId, $filters),
            'academic' => null,
            'students' => null,
        ]);
    }

    /**
     * «تقارير الطلاب» (owner's request, 2026-12-08; served at /results/reports in the «النتائج» shell only, 2026-12-09): the students' reports
     * that were on «التقارير» — the year's summary, the results by subject, section, class and branch, the marks' bands,
     * the ranking, the failing students, the marks entered and what to follow up — and the exemptions from the final
     * exams (DEC-080), the students' sign-ins and their objections to their marks.
     */
    public function studentReports(Request $request, SectionEntryReadPort $entryReads, GetStudentSignInsHandler $signIns): Response
    {
        $this->assertView($request);
        $yearId = $this->yearId($request);
        $school = $this->schoolId();
        $filters = self::lists($request, ['section_id', 'subject_id', 'plan_id', 'period_id', 'teacher_id', 'status']);
        $final = $this->queries->finalResults($school, $yearId, [...$filters, 'period_id' => null, 'subject_id' => null], 3000);
        $access = $signIns->handle($school, $yearId);
        $academic = $entryReads->figures($school, $yearId);
        // A department-bound user (PD-018): the sign-ins and the entry figures of his students' sections only (the
        // final results above are narrowed by `department_id` already).
        if (app(DepartmentScope::class)->restricted()) {
            $mine = array_flip(array_map(static fn (array $s): int => (int) $s['enrollment_id'], $final['students']));
            $sections = array_flip(array_map(static fn (array $s): int => (int) $s['section_id'], $final['students']));
            $access['students'] = array_values(array_filter($access['students'], static fn (array $s): bool => isset($mine[(int) $s['enrollment_id']])));
            $count = static fn (callable $test): int => count(array_filter($access['students'], $test));
            $access['summary'] = [
                'students' => count($access['students']),
                'accounts' => $count(static fn (array $s): bool => (bool) $s['has_account']),
                'signed_in' => $count(static fn (array $s): bool => $s['sign_ins'] > 0),
                'viewed' => $count(static fn (array $s): bool => $s['views'] > 0),
                'saved' => $count(static fn (array $s): bool => $s['state'] === 'saved'),
                'forgotten' => $count(static fn (array $s): bool => $s['state'] === 'forgotten'),
            ];
            foreach (['sections', 'marks'] as $part) {
                $academic[$part] = array_values(array_filter($academic[$part] ?? [], static fn (array $r): bool => isset($sections[(int) ($r['section_id'] ?? 0)])));
            }
            $academic['subjects'] = [];
            $academic['teachers'] = [];
        }

        return Inertia::render('exams/reports', [
            'gradingShell' => $this->shell($request, $yearId),
            'yearId' => $yearId,
            'mode' => 'students',
            'filters' => $filters,
            'reports' => $this->queries->reads()->reports($school, $yearId, $filters),
            'academic' => $academic,
            'students' => [
                'exemptions' => array_values(array_map(static fn (array $s): array => [
                    'id' => $s['enrollment_id'],
                    'name' => $s['student_name'],
                    'code' => $s['student_code'],
                    'class_name' => $s['class_name'],
                    'section_name' => $s['section_name'],
                    'average' => $s['average'],
                    'general' => $s['general_exemption'],
                    'individual' => count($s['individual_exemptions']),
                    'individual_subjects' => implode('، ', array_column($s['individual_exemptions'], 'name')),
                ], array_filter($final['students'], static fn (array $s): bool => $s['general_exemption'] || $s['individual_exemptions'] !== []))),
                'sign_ins' => array_values(array_map(static fn (array $s): array => [
                    'id' => $s['enrollment_id'],
                    'name' => $s['name'],
                    'code' => $s['code'],
                    'class_name' => $s['class'],
                    'section_name' => $s['section'],
                    'sign_ins' => $s['sign_ins'],
                    'last_sign_in' => $s['last_sign_in'],
                    'views' => $s['views'],
                    'state' => $s['state'],
                ], $access['students'])),
                'sign_in_summary' => $access['summary'],
                'objections' => $this->queries->reads()->objections($school, $yearId, $filters),
            ],
        ]);
    }

    /**
     * The side panel's place filters (owner's request, 2026-12-04): branch, specialization, class.
     *
     * @return array{branch_id: ?int, department_id: ?int, class_id: ?int}
     */
    private static function place(Request $request): array
    {
        return ['branch_id' => self::idList($request, 'branch_id'), 'department_id' => self::idList($request, 'department_id'), 'class_id' => self::idList($request, 'class_id')];
    }

    /**
     * Every side-panel filter of a page, each one value or several (owner's request, 2026-12-05).
     *
     * @param  list<string>  $keys
     * @return array<string, list<int>|null>
     */
    private static function lists(Request $request, array $keys): array
    {
        $out = self::place($request);
        foreach ($keys as $key) {
            $out[$key] = self::idList($request, $key);
        }

        return $out;
    }

    public function assignments(Request $request): Response
    {
        $this->assertView($request);
        $yearId = $this->yearId($request);
        $abilities = $this->queries->abilities($this->userId($request), $this->schoolId());
        // A teacher sees their own assignments; whoever enters / approves school-wide sees all.
        $mineOnly = ! ($abilities['enter_any'] || $abilities['approve'] || $abilities['configure']);

        $parts = array_values(array_filter(explode(',', (string) $request->query('part', '')), static fn (string $p): bool => $p === 'whole' || ctype_digit($p)));
        $filters = [
            ...self::lists($request, ['section_id', 'subject_id', 'role', 'status', 'plan_id']),
            'part' => $parts === [] ? null : $parts,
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
