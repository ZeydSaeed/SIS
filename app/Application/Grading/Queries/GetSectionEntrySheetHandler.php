<?php

namespace App\Application\Grading\Queries;

use App\Application\Grading\Contracts\GradebookStorePort;
use App\Application\Grading\Contracts\SectionEntryReadPort;
use App\Application\Grading\Support\GradingPlans;
use App\Domain\Exams\Data\PlanItemSnapshot;
use App\Domain\Grading\ValueObjects\GradebookSheetStatus;

/**
 * «النتائج» entry sheet (DEC-077, owner's request 2026-12-06): the teachers enter on /results, the gradebook on /exams
 * collects, approves and calculates — one source. The section's scheme is the active plan most of its subjects resolve
 * to (GradingPlans, most specific scope wins); its entry periods replace the old «الفصل», the components under the
 * chosen period replace the old «نوع الدرجة». A subject on another scheme shows no marks here (its own gradebook does).
 */
final class GetSectionEntrySheetHandler
{
    public function __construct(
        private readonly GradingPlans $plans,
        private readonly GradebookStorePort $store,
        private readonly SectionEntryReadPort $reads,
    ) {}

    /**
     * @return array{
     *     plan: array{id: int, name: string}|null,
     *     periods: list<array{id: int, name: string}>,
     *     period_id: ?int,
     *     components: list<array{id: int, name: string, max: string, pass: ?string}>,
     *     item_id: ?int,
     *     subject_plans: array<int, ?int>,
     *     marks: list<array<string, mixed>>,
     *     sheets: list<array{subject_id: int, status: int, editable: bool}>,
     *     counts: array<int, int>,
     *     summary: list<array<string, mixed>>
     * }
     */
    public function handle(GetSectionEntrySheetQuery $q): array
    {
        $empty = ['plan' => null, 'periods' => [], 'period_id' => null, 'components' => [], 'item_id' => null,
            'subject_plans' => [], 'marks' => [], 'sheets' => [], 'counts' => [], 'summary' => []];

        $roster = $this->store->sectionRoster($q->schoolId, $q->academicYearId, $q->sectionId);
        $subjectPlans = [];
        $votes = [];
        foreach ($q->subjectIds as $subjectId) {
            $planOf = array_filter($this->plans->resolve($q->schoolId, $q->academicYearId, $subjectId, $roster));
            $count = array_count_values($planOf);
            arsort($count);
            $planId = $count === [] ? null : (int) array_key_first($count);
            $subjectPlans[$subjectId] = $planId;
            if ($planId !== null) {
                $votes[$planId] = ($votes[$planId] ?? 0) + 1;
            }
        }
        arsort($votes);
        $planId = $votes === [] ? null : (int) array_key_first($votes);
        $plan = $planId === null ? null : $this->plans->plan($planId, $q->schoolId);
        if ($plan === null) {
            return ['subject_plans' => $subjectPlans] + $empty;
        }

        $items = $this->plans->items($plan->id);
        $periods = GradingPlans::periods($items);
        $periodIds = array_map(static fn (PlanItemSnapshot $p): int => $p->id, $periods);
        $periodId = in_array($q->periodId, $periodIds, true) ? $q->periodId : ($periodIds[0] ?? null);
        $leaves = $periodId === null ? [] : GradingPlans::leaves($items, $periodId);
        $leafIds = array_map(static fn (PlanItemSnapshot $l): int => $l->id, $leaves);
        $itemId = in_array($q->itemId, $leafIds, true) ? $q->itemId : null;
        $shown = $itemId === null ? $leafIds : [$itemId];

        // The subjects of this scheme only: another scheme's item ids are not this sheet's columns.
        $own = array_flip(array_keys(array_filter($subjectPlans, static fn (?int $p): bool => $p === $plan->id)));
        $marks = $q->summary ? [] : array_values(array_filter(
            $this->reads->marks($q->schoolId, $q->academicYearId, $q->sectionId, $shown),
            static fn (array $m): bool => isset($own[$m['subject_id']]),
        ));

        // A component is named from under its period («نظري», «عملي › الجزء الأول»); a period without parts by itself.
        $periodPath = $periodId === null ? '' : GradingPlans::path($items, $periodId).' › ';
        $componentName = static fn (PlanItemSnapshot $l): string => $l->id === $periodId
            ? $l->title
            : (str_starts_with($path = GradingPlans::path($items, $l->id), $periodPath) ? substr($path, strlen($periodPath)) : $l->title);

        $sheets = [];
        foreach ($this->reads->sheets($q->schoolId, $q->academicYearId, $q->sectionId, $periodId === null ? [] : [$periodId]) as $sheet) {
            $status = GradebookSheetStatus::from($sheet['status']);
            $sheets[] = ['subject_id' => $sheet['subject_id'], 'status' => $sheet['status'], 'editable' => $status->isEditable()];
        }

        return [
            'plan' => ['id' => $plan->id, 'name' => $plan->name],
            'periods' => array_map(static fn (PlanItemSnapshot $p): array => ['id' => $p->id, 'name' => GradingPlans::path($items, $p->id)], $periods),
            'period_id' => $periodId,
            'components' => array_map(static fn (PlanItemSnapshot $l): array => [
                'id' => $l->id,
                'name' => $componentName($l),
                'max' => (string) ($l->maxScore ?? '100.00'),
                'pass' => $l->passScore,
            ], $leaves),
            'item_id' => $itemId,
            'subject_plans' => $subjectPlans,
            'marks' => $marks,
            'sheets' => $sheets,
            'counts' => $this->reads->itemCounts($q->schoolId, $q->academicYearId, $leafIds),
            'summary' => $q->summary ? $this->reads->summary($q->schoolId, $q->academicYearId, $shown) : [],
        ];
    }
}
