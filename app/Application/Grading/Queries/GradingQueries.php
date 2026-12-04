<?php

namespace App\Application\Grading\Queries;

use App\Application\Grading\Contracts\GradebookStorePort;
use App\Application\Grading\Contracts\GradingAuthorityPort;
use App\Application\Grading\Contracts\GradingReadPort;
use App\Application\Grading\Contracts\TeachingAssignmentsPort;
use App\Application\Grading\Support\GradebookService;
use App\Application\Grading\Support\GradingPlans;
use App\Application\Grading\Support\ResultsService;
use App\Domain\Exams\Data\PlanItemSnapshot;
use App\Domain\Exams\ValueObjects\AssessmentPlanStatus;
use App\Domain\Grading\Data\StudentPlace;
use App\Domain\Grading\Exceptions\GradingException;
use App\Domain\Grading\Services\GradebookWorkflow;
use App\Domain\Grading\Services\GradingCoverage;
use App\Domain\Grading\ValueObjects\GradebookSheetStatus;
use App\Domain\Grading\ValueObjects\GradingAbility;
use App\Domain\Grading\ValueObjects\SheetAction;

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
        if (! $any) {
            $mine = $this->assignments->of($userId, $schoolId, $academicYearId);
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
