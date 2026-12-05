<?php

namespace App\Application\Exams\Queries;

use App\Application\Exams\Contracts\AssessmentPlanReadRepositoryInterface;
use App\Domain\Exams\Data\PlanItemSnapshot;
use App\Domain\Exams\Data\PlanScope;
use App\Domain\Exams\Data\PlanTreeIssue;
use App\Domain\Exams\Exceptions\AssessmentPlanException;
use App\Domain\Exams\Repositories\AssessmentPlanRepositoryInterface;
use App\Domain\Exams\Services\AssessmentPlanRules;

/**
 * One plan for the builder: the plan, its items in tree order (depth-first, with depth and the term each exam falls
 * in), its scopes, and the issues that keep it from being activated.
 */
final class GetAssessmentPlanHandler
{
    public function __construct(
        private readonly AssessmentPlanReadRepositoryInterface $reads,
        private readonly AssessmentPlanRepositoryInterface $plans,
    ) {}

    /** @return array{plan: array<string, mixed>, items: list<array<string, mixed>>, scopes: list<array<string, ?int>>, issues: list<array<string, mixed>>} */
    public function handle(GetAssessmentPlanQuery $query): array
    {
        $plan = $this->reads->find($query->planId, $query->schoolId) ?? throw AssessmentPlanException::notFound();
        $items = $this->plans->items($plan->id);
        $scopes = $this->plans->scopes($plan->id);
        $byId = AssessmentPlanRules::index($items);
        $children = AssessmentPlanRules::children($items);

        $rows = [];
        $walk = function (int $parent, int $depth) use (&$walk, &$rows, $children, $byId): void {
            foreach ($children[$parent] ?? [] as $item) {
                $rows[] = self::itemRow($item, $depth, count($children[$item->id] ?? []), AssessmentPlanRules::termOf($item, $byId));
                $walk($item->id, $depth + 1);
            }
        };
        $walk(0, 0);

        return [
            'plan' => [
                'id' => $plan->id,
                'academic_year_id' => $plan->academicYearId,
                'code' => $plan->code,
                'name' => $plan->name,
                'status' => $plan->status->value,
                'version_no' => $plan->versionNo,
                'based_on_plan_id' => $plan->basedOnPlanId,
                'effective_from' => $plan->effectiveFrom,
                'effective_to' => $plan->effectiveTo,
                'pass_score' => $plan->passScore,
                'decimals' => $plan->decimals,
                'max_failed_subjects' => $plan->maxFailedSubjects,
                'decision_cap' => $plan->decisionCap,
                'scheme_type' => $plan->schemeType,
            ],
            'items' => $rows,
            'scopes' => array_map(static fn (PlanScope $s): array => [
                'branch_id' => $s->branchId,
                'department_id' => $s->departmentId,
                'class_id' => $s->classId,
                'section_id' => $s->sectionId,
                'subject_id' => $s->subjectId,
            ], $scopes),
            'issues' => array_map(static fn (PlanTreeIssue $i): array => [
                'code' => $i->code,
                'item_id' => $i->itemId,
                'params' => $i->params,
            ], AssessmentPlanRules::treeIssues($items, count($scopes))),
        ];
    }

    /** @return array<string, mixed> */
    private static function itemRow(PlanItemSnapshot $item, int $depth, int $childCount, ?int $effectiveTermId): array
    {
        return [
            'id' => $item->id,
            'parent_id' => $item->parentId,
            'depth' => $depth,
            'children' => $childCount,
            'kind' => $item->kind->value,
            'title' => $item->title,
            'term_id' => $item->termId,
            'effective_term_id' => $effectiveTermId,
            'exam_type_id' => $item->examTypeId,
            'delivery_mode' => $item->deliveryMode?->value,
            'aggregation' => $item->aggregation?->value,
            'max_score' => $item->maxScore,
            'weight' => $item->weight,
            'sort_order' => $item->sortOrder,
            'title_en' => $item->titleEn,
            'pass_score' => $item->passScore,
            'is_required' => $item->isRequired,
            'component_type' => $item->componentType,
            'function_code' => $item->function?->value,
            'function_arg' => $item->functionArg,
            'evaluation_type' => $item->evaluationType,
            'function_params' => $item->functionParams,
            'sources' => $item->sources ?? [],
            'is_final' => $item->isFinal,
            'abbreviation' => $item->abbreviation,
        ];
    }
}
