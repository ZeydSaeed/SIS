<?php

namespace App\Application\Grading\Queries;

use App\Application\Grading\Contracts\DepartmentViewPort;
use App\Application\Grading\Contracts\GradebookStorePort;
use App\Application\Grading\Contracts\GradingAuthorityPort;
use App\Application\Grading\Contracts\GradingReadPort;
use App\Application\Grading\Contracts\TeachingAssignmentsPort;
use App\Application\Grading\Support\ApprovedPeriodMarks;
use App\Application\Grading\Support\DecisionMarksService;
use App\Application\Grading\Support\GradebookService;
use App\Application\Grading\Support\GradingPlans;
use App\Application\Grading\Support\ResultsService;
use App\Domain\Exams\Data\PlanItemSnapshot;
use App\Domain\Exams\ValueObjects\AssessmentPlanStatus;
use App\Domain\Exams\ValueObjects\PlanItemKind;
use App\Domain\Grading\Data\ScoredSubject;
use App\Domain\Grading\Data\StudentPlace;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\Services\DecisionEffect;
use App\Domain\Grading\Services\ExamExemption;
use App\Domain\Grading\Services\GradebookWorkflow;
use App\Domain\Grading\Services\GradingCoverage;
use App\Domain\Grading\Services\ResultTrace;
use App\Domain\Grading\Services\StudentStanding;
use App\Domain\Grading\ValueObjects\DecisionStatus;
use App\Domain\Grading\ValueObjects\ExemptionMethod;
use App\Domain\Grading\ValueObjects\GradebookSheetStatus;
use App\Domain\Grading\ValueObjects\GradingAbility;
use App\Domain\Grading\ValueObjects\SheetAction;
use App\Domain\Grading\ValueObjects\StudentVerdict;
use App\Domain\Grading\ValueObjects\SubjectResultStatus;

/** Page read models of «نظام الدرجات» (the controllers stay thin: they call these and render). */
final class GradingQueries
{
    public function __construct(
        private readonly GradingReadPort $reads,
        private readonly GradebookStorePort $store,
        private readonly GradingPlans $plans,
        private readonly GradebookService $gradebook,
        private readonly ResultsService $results,
        private readonly GradingAuthorityPort $authority,
        private readonly TeachingAssignmentsPort $assignments,
        private readonly DecisionMarksService $decisionMarks,
        private readonly DepartmentViewPort $departments,
    ) {}

    /** @return array<string, bool> */
    public function abilities(int $userId, int $schoolId): array
    {
        return $this->authority->abilities($userId, $schoolId);
    }

    /**
     * The gradebook picker: sections and subjects (a teacher sees only those of their assignments) and, once both
     * are chosen, the entry periods of the plans that apply there.
     *
     * @return array<string, mixed>
     */
    public function picker(int $schoolId, int $academicYearId, int $userId, ?int $sectionId, ?int $subjectId): array
    {
        $lookups = $this->reads->lookups($schoolId, $academicYearId);
        $any = $this->authority->allows($userId, $schoolId, GradingAbility::EnterAny)
            || $this->authority->allows($userId, $schoolId, GradingAbility::Approve);
        $sections = $lookups['sections'];
        $subjects = $lookups['subjects'];
        // «رئيس القسم» bound to departments (PD-018, owner's request 2026-12-11): every section holding a student of
        // his departments and the subjects of their curricula, read only (entry is checked on saving, as before).
        $view = $any ? null : $this->departments->places($schoolId, $academicYearId);
        if ($view !== null) {
            $inView = array_flip($view['sections']);
            $taught = [];
            foreach ($lookups['curricula'] ?? [] as $c) {
                if ($c['department_id'] === null || in_array((int) $c['department_id'], $view['departments'], true)) {
                    foreach ($c['subject_ids'] as $id) {
                        $taught[(int) $id] = true;
                    }
                }
            }
            // A section «بلا دخول» for its teacher is hidden, as if not theirs (DEC-087).
            $mine = $this->gradebook->openAssignments($schoolId, $academicYearId, $this->assignments->of($userId, $schoolId, $academicYearId));
            foreach ($mine as $a) {
                $taught[$a->subjectId] = true;
            }
            $subjects = array_values(array_filter($subjects, static fn (array $s): bool => isset($taught[$s['id']])));
            $sections = array_values(array_filter($sections, static function (array $s) use ($inView, $mine): bool {
                if (isset($inView[$s['id']])) {
                    return true;
                }
                foreach ($mine as $a) {
                    if (GradingCoverage::coversSection([$a], $a->subjectId, $s['id'], $s['class_id'])) {
                        return true;
                    }
                }

                return false;
            }));
        } elseif (! $any) {
            // A section «بلا دخول» for its teacher is hidden, as if not theirs (DEC-087).
            $mine = $this->gradebook->openAssignments($schoolId, $academicYearId, $this->assignments->of($userId, $schoolId, $academicYearId));
            $subjectIds = array_unique(array_map(static fn ($a): int => $a->subjectId, $mine));
            $subjects = array_values(array_filter($subjects, static fn (array $s): bool => in_array($s['id'], $subjectIds, true)));
            $sections = array_values(array_filter($sections, static function (array $s) use ($mine): bool {
                foreach ($mine as $a) {
                    if (GradingCoverage::coversSection([$a], $a->subjectId, $s['id'], $s['class_id'])) {
                        return true;
                    }
                }

                return false;
            }));
        }

        $periods = [];
        if ($sectionId !== null && $subjectId !== null) {
            $roster = $this->store->sectionRoster($schoolId, $academicYearId, $sectionId);
            $planIds = array_values(array_unique(array_filter($this->plans->resolve($schoolId, $academicYearId, $subjectId, $roster))));
            foreach ($planIds as $planId) {
                $plan = $this->plans->plan($planId, $schoolId);
                if ($plan === null || $plan->status !== AssessmentPlanStatus::Active) {
                    continue;
                }
                $items = $this->plans->items($planId);
                foreach (GradingPlans::periods($items) as $period) {
                    $periods[] = [
                        'id' => $period->id,
                        'plan_id' => $planId,
                        'plan_name' => $plan->name,
                        'title' => GradingPlans::path($items, $period->id),
                        'max' => $period->maxScore,
                        'sheet_id' => $this->reads->sheetIdFor($schoolId, $academicYearId, $period->id, $subjectId, $sectionId),
                    ];
                }
            }
            foreach ($periods as &$p) {
                $p['status'] = $p['sheet_id'] === null ? GradebookSheetStatus::Draft->value : ($this->reads->sheet($schoolId, $p['sheet_id'])['status'] ?? 1);
            }
            unset($p);
        }

        return ['sections' => $sections, 'subjects' => $subjects, 'periods' => $periods];
    }

    /**
     * One gradebook sheet: columns (the period's leaves), one row per student with its cells, the sheet, its log and
     * the steps this user may take.
     *
     * @return array<string, mixed>
     */
    public function gradebook(int $schoolId, int $academicYearId, int $sectionId, int $subjectId, int $itemId, int $userId): array
    {
        $ctx = $this->gradebook->context($schoolId, $academicYearId, $sectionId, $subjectId, $itemId, $userId);
        $leafIds = array_map(static fn (PlanItemSnapshot $l): int => $l->id, $ctx->leaves);
        $marks = $this->store->currentMarks($schoolId, $academicYearId, $subjectId, array_map(static fn (StudentPlace $s): int => $s->enrollmentId, $ctx->students), $leafIds);
        $sheetId = $this->reads->sheetIdFor($schoolId, $academicYearId, $itemId, $subjectId, $sectionId);
        $sheet = $sheetId === null ? null : $this->reads->sheet($schoolId, $sheetId);
        $status = $sheet === null ? GradebookSheetStatus::Draft : GradebookSheetStatus::from($sheet['status']);
        $abilities = $this->authority->abilities($userId, $schoolId);

        $columns = array_map(fn (PlanItemSnapshot $l): array => [
            'id' => $l->id,
            'title' => $l->id === $itemId ? $l->title : $this->relativePath($ctx->items, $itemId, $l->id),
            'title_en' => $l->titleEn,
            'max' => $l->maxScore,
            'pass' => $l->passScore,
            'required' => $l->isRequired,
            'component' => GradingPlans::componentOf($ctx->items, $l->id)?->value,
        ], $ctx->leaves);

        $missing = 0;
        $rows = [];
        foreach ($ctx->students as $student) {
            $cells = [];
            foreach ($ctx->leaves as $leaf) {
                $m = $marks[$student->enrollmentId][$leaf->id] ?? null;
                if ($m === null && $leaf->isRequired) {
                    $missing++;
                }
                $cells[(string) $leaf->id] = [
                    'value' => GradebookService::display($m?->mark),
                    'finalized' => $m?->finalized ?? false,
                    'editable' => $status->isEditable() && $ctx->canEnter($student, $leaf),
                    'grade_id' => $m?->id,
                ];
            }
            $rows[] = [
                'enrollment_id' => $student->enrollmentId,
                'name' => $student->name,
                'code' => $student->number,
                'cells' => $cells,
            ];
        }

        $steps = array_values(array_filter(
            array_map(static fn (SheetAction $a): string => match ($a) {
                SheetAction::Submitted => 'submit', SheetAction::Taken => 'take', SheetAction::Approved => 'approve',
                SheetAction::Returned => 'return', SheetAction::Locked => 'lock', SheetAction::Reopened => 'reopen', default => '',
            }, GradebookWorkflow::available($status)),
            static fn (string $step): bool => match ($step) {
                'submit' => ($abilities['enter_any'] ?? false) || ($abilities['enter_own'] ?? false),
                'take', 'approve', 'return', 'lock' => $abilities['approve'] ?? false,
                'reopen' => $abilities['correct'] ?? false,
                default => false,
            },
        ));

        return [
            'plan' => ['id' => $ctx->plan->id, 'name' => $ctx->plan->name, 'version' => $ctx->plan->versionNo, 'decimals' => $ctx->plan->decimals],
            'period' => ['id' => $ctx->period->id, 'title' => GradingPlans::path($ctx->items, $itemId), 'max' => $ctx->period->maxScore],
            'columns' => $columns,
            'rows' => $rows,
            'sheet' => $sheet,
            'status' => $status->value,
            'lock_version' => $sheet['lock_version'] ?? null,
            'events' => $sheetId === null ? [] : $this->reads->sheetEvents($schoolId, $sheetId),
            'steps' => $steps,
            'can_correct' => $status->isFinal() && ($abilities['correct'] ?? false),
            // DEC-087: the acting teacher's entry rules on this sheet, read beforehand (save and submit check them again).
            'entry' => $this->gradebook->entryState($ctx),
            'stats' => ['students' => count($rows), 'columns' => count($columns), 'missing' => $missing],
        ];
    }

    /**
     * A calculation preview of one section and subject — nothing is written.
     *
     * @return array<string, mixed>
     */
    public function preview(int $schoolId, int $academicYearId, int $sectionId, int $subjectId): array
    {
        $out = $this->results->calculate($schoolId, $academicYearId, $sectionId, $subjectId);
        $titles = [];
        foreach ($out['plans'] as $planId) {
            foreach ($this->plans->items($planId) as $item) {
                $titles[$item->id] = $item->title;
            }
        }

        return [
            'rows' => array_map(static fn (array $r): array => [
                'enrollment_id' => $r['student']->enrollmentId,
                'name' => $r['student']->name,
                'code' => $r['student']->number,
                'raw_score' => $r['calc']->rawScore,
                'adjustment_total' => $r['calc']->adjustmentTotal,
                'final_score' => $r['calc']->finalScore,
                'max_score' => $r['calc']->maxScore,
                'pass_score' => $r['calc']->passScore,
                'status' => $r['calc']->status->value,
                'failed_components' => array_map(static fn (int $id): string => $titles[$id] ?? (string) $id, $r['calc']->failedComponents),
            ], $out['rows']),
            'counts' => $out['counts'],
            'not_final' => $out['not_final'],
        ];
    }

    /**
     * «سجل الدرجات» preview (owner's request, 2026-12-05): the students of the chosen place (a section, a class or all
     * the user may see, narrowed by branch / specialization) in a subject, with a column per chosen part of the scheme
     * — an entered mark as stored, a computed item as calculated. Read only: entry stays on one period's sheet.
     *
     * @param  array{branch_id?: ?int, department_id?: ?int, class_id?: ?int, section_id?: ?int}  $place
     * @param  list<int>  $itemIds  chosen items (a heading brings the items under it); empty = the whole scheme
     * @return array{tree: list<array<string, mixed>>, columns: list<array<string, mixed>>, rows: list<array<string, mixed>>, decimals: int}
     */
    public function register(int $schoolId, int $academicYearId, int $userId, array $place, int $subjectId, array $itemIds, ?int $historyOf = null): array
    {
        $allowed = $this->picker($schoolId, $academicYearId, $userId, null, null)['sections'];
        $lookups = $this->reads->lookups($schoolId, $academicYearId);
        // A class with a single section is named by the class alone («الاول», not «الاول — A»).
        $perClass = [];
        foreach ($lookups['sections'] as $s) {
            $perClass[$s['class_id']] = ($perClass[$s['class_id']] ?? 0) + 1;
        }
        $sectionLabel = static fn (array $s): string => ($perClass[$s['class_id']] ?? 0) > 1 ? $s['class_name'].' — '.$s['name'] : $s['class_name'];
        // Each place one or several (owner's request, 2026-12-05).
        $only = static fn (mixed $v): array => $v === null ? [] : array_map('intval', (array) $v);
        $sectionIds = $only($place['section_id'] ?? null);
        $classIds = $only($place['class_id'] ?? null);
        $branchIds = $only($place['branch_id'] ?? null);
        $departmentIds = $only($place['department_id'] ?? null);
        $planIds = $only($place['plan_id'] ?? null);
        $sections = array_values(array_filter($allowed, static fn (array $s): bool => $sectionIds !== []
            ? in_array($s['id'], $sectionIds, true)
            : ($classIds === [] || in_array($s['class_id'], $classIds, true))));

        $tree = [];
        $columns = [];
        $rows = [];
        $decimals = 2;
        $planItems = null;
        foreach ($sections as $section) {
            try {
                $out = $this->results->calculate($schoolId, $academicYearId, $section['id'], $subjectId);
            } catch (GradingException) {
                continue;
            }
            // «المخطط»: only the sections whose scheme is one of the chosen.
            if ($planIds !== [] && array_intersect($out['plans'], $planIds) === []) {
                continue;
            }
            if ($planItems === null && $out['plans'] !== []) {
                $plan = $this->plans->plan($out['plans'][0], $schoolId);
                $decimals = $plan?->decimals ?? 2;
                $planItems = $this->plans->items($out['plans'][0]);
                [$tree, $columns] = self::registerColumns($planItems, $itemIds);
            }
            foreach ($out['rows'] as $r) {
                $student = $r['student'];
                if (($branchIds !== [] && ! in_array($student->branchId, $branchIds, true))
                    || ($departmentIds !== [] && ! in_array($student->departmentId, $departmentIds, true))) {
                    continue;
                }
                $nodes = [];
                foreach ($r['calc']->trace['nodes'] ?? [] as $node) {
                    $nodes[(int) $node['id']] = $node;
                }
                $cells = [];
                foreach ($columns as $c) {
                    $node = $nodes[$c['id']] ?? null;
                    $cells[(string) $c['id']] = $node === null ? ''
                        : match ($node['state']) {
                            'absent' => 'غ',
                            'excused' => 'م',
                            'missing', 'heading' => '',
                            default => $node['score'] === null ? '' : number_format((float) $node['score'], $decimals, '.', ''),
                        };
                }
                $rows[] = ['enrollment_id' => $student->enrollmentId, 'name' => $student->name, 'code' => $student->number, 'section_id' => $section['id'], 'section' => $sectionLabel($section), 'section_letter' => $section['name'], 'cells' => $cells,
                    // «القرار»: the subject's result with the decision marks applied (passed / failed / incomplete …).
                    'status' => $r['calc']->status->value, 'final' => $r['calc']->finalScore === null ? null : number_format((float) $r['calc']->finalScore, $decimals, '.', ''),
                    // «سجل الدرجات» from start to end (owner's request, 2026-12-08): the approved decision marks and
                    // exemption as soon as they are approved (the same calculation), beside the marks entered — which
                    // never change. `final` is then the mark after the decision and the exemption.
                    'adjustment' => bccomp((string) $r['calc']->adjustmentTotal, '0', 2) === 0 ? null : number_format((float) $r['calc']->adjustmentTotal, 2, '.', ''),
                    'exemption' => ($r['calc']->trace['exemption'] ?? null) === null ? null : [
                        'method' => (int) $r['calc']->trace['exemption']['method'],
                        'score' => $r['calc']->trace['exemption']['score'] === null ? null : number_format((float) $r['calc']->trace['exemption']['score'], $decimals, '.', ''),
                    ]];
            }
        }

        // The heading above the table (owner's request, 2026-12-05): school, place, subject, its teachers and the year.
        // The names of the chosen places (several joined with «، »; none = all).
        $namesOf = static function (array $list, array $ids): ?string {
            $names = array_values(array_map(static fn (array $x): string => $x['name'], array_filter($list, static fn (array $x): bool => in_array($x['id'], $ids, true))));

            return $names === [] ? null : implode('، ', $names);
        };
        $chosenSections = array_values(array_filter($lookups['sections'], static fn (array $s): bool => in_array($s['id'], $sectionIds, true)));
        $headClassIds = $classIds !== [] ? $classIds : array_values(array_unique(array_map(static fn (array $s): int => $s['class_id'], $chosenSections)));
        $singleSection = $headClassIds !== [] && array_reduce($headClassIds, static fn (bool $all, int $c): bool => $all && ($perClass[$c] ?? 0) === 1, true);
        $heading = [
            ...$this->reads->registerHeading($schoolId, $academicYearId, [...$place, 'class_id' => $headClassIds === [] ? null : $headClassIds], $subjectId),
            'branch' => $namesOf($lookups['branches'], $branchIds),
            'department' => $namesOf($lookups['departments'], $departmentIds),
            'class' => $namesOf($lookups['classes'], $headClassIds),
            'section' => $chosenSections === [] || $singleSection ? null : implode('، ', array_map(static fn (array $s): string => count($headClassIds) > 1 ? $sectionLabel($s) : $s['name'], $chosenSections)),
            'single_section' => $singleSection,
        ];

        // One student's mark history («تاريخ الدرجة»): only for a student listed here (same access as the table).
        $history = null;
        if ($historyOf !== null && in_array($historyOf, array_column($rows, 'enrollment_id'), true)) {
            $history = $this->reads->gradeHistory($schoolId, $academicYearId, $historyOf, $subjectId);
        }

        return ['tree' => $tree, 'columns' => $columns, 'rows' => $rows, 'decimals' => $decimals, 'heading' => $heading, 'history' => $history, 'history_of' => $history === null ? null : $historyOf];
    }

    /**
     * The scheme as a list in tree order (for choosing its parts) and the columns of the chosen parts.
     *
     * @param  list<PlanItemSnapshot>  $items
     * @param  list<int>  $chosen
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private static function registerColumns(array $items, array $chosen): array
    {
        $children = GradingPlans::children($items);
        $tree = [];
        $walk = static function (int $parent, int $depth) use (&$walk, &$tree, $children): void {
            foreach ($children[$parent] ?? [] as $item) {
                $tree[] = ['id' => $item->id, 'parent_id' => $item->parentId, 'depth' => $depth, 'title' => $item->title, 'abbreviation' => $item->abbreviation,
                    'kind' => $item->kind->value, 'heading' => $item->isHeading(), 'max' => $item->maxScore];
                $walk($item->id, $depth + 1);
            }
        };
        $walk(0, 0);
        $inside = static function (int $id) use (&$inside, $children): array {
            $out = [$id];
            foreach ($children[$id] ?? [] as $kid) {
                $out = [...$out, ...$inside($kid->id)];
            }

            return $out;
        };
        $wanted = [];
        foreach ($chosen === [] ? array_map(static fn (array $t): int => $t['id'], $tree) : $chosen as $id) {
            foreach ($inside($id) as $x) {
                $wanted[$x] = true;
            }
        }
        // An entered mark (a leaf that is not a calculated item) is typed on its entry period's sheet.
        $byId = [];
        foreach ($items as $i) {
            $byId[$i->id] = $i;
        }
        // The heading a column sits under (its nearest one) — the table's group row.
        $groupOf = static function (int $id) use ($byId): ?string {
            for ($x = ($byId[$id] ?? null)?->parentId === null ? null : ($byId[$byId[$id]->parentId] ?? null); $x !== null; $x = $x->parentId === null ? null : ($byId[$x->parentId] ?? null)) {
                if ($x->isHeading()) {
                    return $x->title;
                }
            }

            return null;
        };
        $periodOf = static function (int $id) use ($byId): ?int {
            for ($x = $byId[$id] ?? null; $x !== null; $x = $x->parentId === null ? null : ($byId[$x->parentId] ?? null)) {
                if ($x->kind === PlanItemKind::Exam) {
                    return $x->id;
                }
            }

            return null;
        };
        $columns = array_values(array_map(
            static fn (array $t): array => ['id' => $t['id'], 'title' => $t['title'], 'abbreviation' => $t['abbreviation'], 'kind' => $t['kind'], 'max' => $t['max'],
                'leaf' => $t['kind'] !== 1 && ($children[$t['id']] ?? []) === [], 'period_id' => $periodOf($t['id']), 'group' => $groupOf($t['id'])],
            array_filter($tree, static fn (array $t): bool => isset($wanted[$t['id']]) && ! $t['heading']),
        ));

        return [$tree, $columns];
    }

    /**
     * «القرارات والإضافات»: each decision with the subject mark before it and after it (owner's request, 2026-12-05).
     *
     * @param  array<string, mixed>  $place
     * @return list<array<string, mixed>>
     */
    public function decisions(string $table, int $schoolId, int $academicYearId, int|array|null $status, array $place = []): array
    {
        $num = static fn (mixed $v): ?string => $v === null ? null : (string) $v;

        return array_map(static function (array $r) use ($table, $num): array {
            $status = DecisionStatus::from($r['status']);
            $effect = $table === 'exemptions'
                ? DecisionEffect::exemption($num($r['result_raw']), $num($r['result_final']), $num($r['result_max']), ExemptionMethod::from((int) $r['method']), $num($r['score']), $status, $r['applied'])
                : DecisionEffect::adjustment($num($r['result_final']), $num($r['result_max']), (string) $r['amount'], $status, $r['applied']);
            unset($r['result_raw'], $r['result_final']);

            return [...$r, 'mark_before' => $effect['before'], 'mark_after' => $effect['after'], 'mark_expected' => $effect['expected'], 'mark_excluded' => $effect['excluded'], 'mark_max' => $num($r['result_max'])];
        }, $this->reads->decisions($table, $schoolId, $academicYearId, $status, $place));
    }

    /** The most students on one page of «النتائج النهائية» (narrow the filters for the rest). */
    public const FINAL_RESULTS_LIMIT = 600;

    /** The most approved period marks read for one page (600 students × their subjects × a few periods). */
    private const APPROVED_MARKS_LIMIT = 60000;

    /**
     * «النتائج النهائية ومعالجتها» (owner's request, 2026-12-07 — DEC-078): one row per student with every subject's
     * mark before the decisions (raw) and after them (final), the verdict (ناجح / مكمل / راسب / غير مكتمل), the
     * subjects not passed with their marks, and who approved the marks («المدقق»).
     *
     * @param  array<string, mixed>  $filters  `verdict` = the chosen verdicts (none = all)
     * @return array{students: list<array<string, mixed>>, more: bool}
     */
    public function finalResults(int $schoolId, int $academicYearId, array $filters, int $limit = self::FINAL_RESULTS_LIMIT): array
    {
        // The periods chosen in «الفترة» (owner's request, 2026-12-08): each subject shows its mark in each of them.
        $periodKeys = array_values(array_filter(
            $this->periodViews($schoolId, $academicYearId, array_map('intval', (array) ($filters['period_id'] ?? []))),
            static fn (string $k): bool => $k !== GetStudentResultHandler::FINAL,
        ));
        // Without chosen periods only the coursework node is read (QA-D-005: a whole school's traces exhausted memory).
        $out = $this->reads->finalResults($schoolId, $academicYearId, $filters, $limit, $periodKeys !== []);
        // A chosen entry period shows its approved marks before any calculation (owner's request, 2026-12-14).
        $keyOf = $this->entryPeriodKeys($schoolId, $academicYearId, array_map('intval', (array) ($filters['period_id'] ?? [])));
        if ($keyOf !== []) {
            $marks = $this->reads->approvedPeriodMarks($schoolId, $academicYearId, $filters, array_keys($keyOf), self::APPROVED_MARKS_LIMIT);
            $out['students'] = ApprovedPeriodMarks::merge($out['students'], $marks, $keyOf, $limit);
        }
        $verdicts = array_map('intval', (array) ($filters['verdict'] ?? []));
        $rows = [];
        foreach ($out['students'] as $student) {
            $failed = [];
            $incomplete = false;
            $names = [];
            $scored = [];
            $counted = [];
            $individual = [];
            foreach ($student['subjects'] as $i => $r) {
                $nodes = $r['nodes'] ?? [];
                $marks = ResultTrace::periods($nodes);
                $approved = $r['approved'] ?? [];
                $student['subjects'][$i]['periods'] = array_combine($periodKeys, array_map(static fn (string $k): ?string => $marks[$k]['score'] ?? $approved[$k] ?? null, $periodKeys)) ?: [];
                unset($student['subjects'][$i]['approved']);
                // «إعفاء فردي»: the subject's yearly coursework above 89 (DEC-080).
                $coursework = null;
                foreach ($nodes as $node) {
                    if (trim((string) ($node['title'] ?? '')) === ExamExemption::COURSEWORK_TITLE) {
                        $coursework = ['score' => $node['score'] ?? null, 'max' => (string) ($node['max'] ?? '100')];
                        break;
                    }
                }
                $student['subjects'][$i]['coursework'] = $coursework['score'] ?? null;
                $student['subjects'][$i]['individual'] = $coursework !== null && ExamExemption::individual($coursework['score'] === null ? null : (string) $coursework['score'], $coursework['max']);
                if ($student['subjects'][$i]['individual']) {
                    $individual[] = ['subject_id' => $r['subject_id'], 'name' => $r['subject_name'], 'coursework' => $coursework['score']];
                }
                unset($student['subjects'][$i]['nodes']);
                $scored[] = new ScoredSubject((int) $r['subject_id'], $r['final_score'], (string) $r['max_score'], SubjectResultStatus::from((int) $r['status']));
                if ($r['final_score'] !== null) {
                    $counted[] = ['final' => (string) $r['final_score'], 'max' => (string) $r['max_score']];
                }
                $status = SubjectResultStatus::tryFrom((int) $r['status']);
                if ($status === SubjectResultStatus::Failed || $status === SubjectResultStatus::Absent) {
                    $failed[] = ['subject_id' => $r['subject_id'], 'name' => $r['subject_name'], 'final' => $r['final_score'], 'max' => $r['max_score']];
                }
                $incomplete = $incomplete || $status === SubjectResultStatus::Incomplete;
                foreach ($out['approvers'][$student['section_id']][$r['subject_id']] ?? [] as $name) {
                    $names[$name] = true;
                }
            }
            $verdict = StudentVerdict::of(count($failed), $incomplete);
            $standing = StudentStanding::summarize($scored);
            // «إعفاء عام» on the scheme's final marks (DEC-080).
            $general = ! $incomplete && ExamExemption::general($counted, $standing['average']);
            // The verdict filter: 1–4 the verdicts, 5 = a general exemption, 6 = at least one individual exemption.
            $matches = $verdicts === [] || in_array($verdict->value, $verdicts, true)
                || (in_array(5, $verdicts, true) && $general) || (in_array(6, $verdicts, true) && $individual !== []);
            if (! $matches) {
                continue;
            }
            $rows[] = [...$student, 'verdict' => $verdict->value, 'failed' => $failed, 'approvers' => array_keys($names),
                'total' => $standing['total'], 'max_total' => $standing['max_total'], 'average' => $standing['average'],
                'general_exemption' => $general, 'individual_exemptions' => $individual];
        }
        // Each chosen period's column: its key (title path), its own title and the heading it is under.
        $periods = array_map(static function (string $key): array {
            $parts = explode(ResultTrace::SEPARATOR, $key);

            return ['key' => $key, 'label' => (string) end($parts), 'group' => count($parts) > 1 ? implode(ResultTrace::SEPARATOR, array_slice($parts, 0, -1)) : null];
        }, $periodKeys);

        return ['students' => $rows, 'more' => $out['more'], 'periods' => $periods];
    }

    /**
     * «توزيع درجات القرار» — the window's preview: what the budget and priorities would give, written nowhere.
     *
     * @param  list<array{kind: string, id: int}>|null  $priorities
     * @return array<string, mixed>
     */
    public function decisionPreview(int $schoolId, int $academicYearId, int $sectionId, int $userId, ?string $budget, ?array $priorities): array
    {
        return $this->decisionMarks->preview($schoolId, $academicYearId, $sectionId, $userId, $budget, $priorities);
    }

    /**
     * The periods chosen in the side panel («الفترة», by item id) as the student result's views (by title path), the
     * final result first (owner's request, 2026-12-08: the periods chosen on the list open with the student).
     *
     * @param  list<int>  $periodIds
     * @return list<string>
     */
    public function periodViews(int $schoolId, int $academicYearId, array $periodIds): array
    {
        $views = [GetStudentResultHandler::FINAL];
        foreach ($this->reads->lookups($schoolId, $academicYearId)['periods'] ?? [] as $p) {
            if (in_array((int) $p['id'], $periodIds, true)) {
                $views[] = GradingPlans::path($this->plans->items((int) $p['plan_id']), (int) $p['id']);
            }
        }

        return $views;
    }

    /**
     * The chosen periods that are entry periods (exam items, where marks are typed) => their key (title path); a
     * heading or a calculated item shows only from the calculation.
     *
     * @param  list<int>  $periodIds
     * @return array<int, string>
     */
    private function entryPeriodKeys(int $schoolId, int $academicYearId, array $periodIds): array
    {
        if ($periodIds === []) {
            return [];
        }
        $out = [];
        foreach ($this->reads->lookups($schoolId, $academicYearId)['periods'] ?? [] as $p) {
            $id = (int) $p['id'];
            if (! in_array($id, $periodIds, true)) {
                continue;
            }
            $items = $this->plans->items((int) $p['plan_id']);
            if ((GradingPlans::byId($items)[$id] ?? null)?->kind === PlanItemKind::Exam) {
                $out[$id] = GradingPlans::path($items, $id);
            }
        }

        return $out;
    }

    /** @return array{budget: ?string, priorities: list<array{kind: string, id: int}>} */
    public function decisionSettings(int $schoolId, int $academicYearId): array
    {
        return $this->decisionMarks->settings($schoolId, $academicYearId);
    }

    public function reads(): GradingReadPort
    {
        return $this->reads;
    }

    /** @param  list<PlanItemSnapshot>  $items */
    private function relativePath(array $items, int $fromId, int $itemId): string
    {
        $full = GradingPlans::path($items, $itemId);
        $prefix = GradingPlans::path($items, $fromId).' › ';

        return str_starts_with($full, $prefix) ? substr($full, strlen($prefix)) : $full;
    }

    /** @throws GradingException */
    public function assertCan(int $userId, int $schoolId, GradingAbility $ability): void
    {
        if (! $this->authority->allows($userId, $schoolId, $ability)) {
            throw GradingException::forbidden();
        }
    }
}
