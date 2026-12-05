<?php

namespace App\Application\Exams\Support;

use App\Domain\Exams\Data\AssessmentPlanSnapshot;
use App\Domain\Exams\Data\PlanItemFields;
use App\Domain\Exams\Data\PlanItemSnapshot;
use App\Domain\Exams\Data\PlanScope;
use App\Domain\Exams\Data\PlanTemplateNode;
use App\Domain\Exams\Exceptions\AssessmentPlanException;
use App\Domain\Exams\Repositories\AssessmentPlanRepositoryInterface;
use App\Domain\Exams\Repositories\ExamTypeRepositoryInterface;
use App\Domain\Exams\Services\AssessmentPlanRules;
use App\Domain\Exams\Services\ExamTypeRules;
use App\Domain\Exams\Services\IraqiVocationalPlanTemplate;
use App\Domain\Exams\Services\PlanScopeResolver;
use App\Domain\Exams\ValueObjects\AssessmentPlanStatus;
use App\Domain\Exams\ValueObjects\DeliveryMode;
use App\Domain\Exams\ValueObjects\PlanItemKind;

/**
 * The mutations of assessment plans. Always called inside AssessmentPlanCommandRunner's transaction, so every method
 * locks the plan row first and works on a consistent tree.
 *
 * @phpstan-type Mutation array{plan_id: int, item_ids?: list<int>, details?: array<string, mixed>}
 */
final class AssessmentPlanEditor
{
    public const SOURCE_BLANK = 'blank';

    public const SOURCE_TEMPLATE = 'template';

    public const SOURCE_COPY = 'copy';

    public function __construct(
        private readonly AssessmentPlanRepositoryInterface $plans,
        private readonly ExamTypeRepositoryInterface $types,
    ) {}

    /** @return Mutation */
    public function create(
        int $schoolId,
        int $academicYearId,
        string $code,
        string $name,
        string $source,
        ?int $copyFromPlanId,
        int $monthsPerTerm,
        int $deliveryMode,
        int $actorUserId,
    ): array {
        $code = AssessmentPlanRules::code($code);
        $name = AssessmentPlanRules::name($name);
        if (! $this->plans->yearExists($academicYearId)) {
            throw AssessmentPlanException::yearInvalid();
        }
        if ($this->plans->codeTaken($schoolId, $academicYearId, $code)) {
            throw AssessmentPlanException::codeTaken();
        }

        $planId = $this->plans->insertPlan($schoolId, $academicYearId, $code, $name, 1, null, $actorUserId);
        $itemIds = match ($source) {
            self::SOURCE_TEMPLATE => $this->applyTemplate($planId, $schoolId, $academicYearId, $monthsPerTerm, DeliveryMode::tryFrom($deliveryMode) ?? DeliveryMode::Theory),
            self::SOURCE_COPY => $this->copyTree($this->sameYearPlan($copyFromPlanId ?? 0, $schoolId, $academicYearId), $planId, $schoolId),
            default => [],
        };

        return ['plan_id' => $planId, 'item_ids' => $itemIds, 'details' => ['source' => $source, 'code' => $code]];
    }

    /** @return Mutation */
    public function rename(int $planId, int $schoolId, string $name, ?string $schemeType = null): array
    {
        $this->draft($planId, $schoolId);
        $type = $schemeType === null ? null : trim($schemeType);
        if ($type !== null && mb_strlen($type) > 100) {
            throw AssessmentPlanException::invalidName();
        }
        $this->plans->renamePlan($planId, AssessmentPlanRules::name($name), $type === '' ? null : $type);

        return ['plan_id' => $planId];
    }

    /**
     * «نظام الدرجات» settings of a draft plan: pass score, decimals and the HOLD fields (ADR-026).
     *
     * @return Mutation
     */
    public function settings(int $planId, int $schoolId, ?string $passScore, int $decimals, ?int $maxFailedSubjects, ?string $decisionCap): array
    {
        $this->draft($planId, $schoolId);
        [$pass, $places, $failed, $cap] = AssessmentPlanRules::settings($passScore, $decimals, $maxFailedSubjects, $decisionCap);
        $this->plans->updateSettings($planId, $pass, $places, $failed, $cap);

        return ['plan_id' => $planId];
    }

    /**
     * Adds one item per title (the "add N months" shortcut sends several titles), at the end of the parent.
     *
     * @param  list<string>  $titles
     * @return Mutation
     */
    public function addItems(int $planId, int $schoolId, ?int $parentId, PlanItemFields $fields, array $titles): array
    {
        $plan = $this->draft($planId, $schoolId);
        $items = $this->plans->items($planId);
        if ($titles === [] || count($titles) > AssessmentPlanRules::MAX_BATCH || count($items) + count($titles) > AssessmentPlanRules::MAX_ITEMS) {
            throw AssessmentPlanException::tooManyItems();
        }

        $byId = AssessmentPlanRules::index($items);
        $parent = $parentId === null ? null : ($byId[$parentId] ?? throw AssessmentPlanException::notFound());
        AssessmentPlanRules::assertParent($parent, $fields->kind);
        $this->assertLookups($plan, $fields);

        if ($fields->sources !== null) {
            AssessmentPlanRules::assertSources($items, null, $fields->sources);
        }
        $sort = $this->nextSort($items, $parentId);
        $ids = [];
        foreach ($titles as $title) {
            $one = AssessmentPlanRules::fields(
                $fields->kind->value, $title, $fields->termId, $fields->examTypeId, $fields->deliveryMode?->value,
                $fields->aggregation?->value, $fields->maxScore, $fields->weight,
                $fields->titleEn, $fields->passScore, $fields->isRequired, $fields->componentType,
                $fields->function?->value, $fields->functionArg, $fields->evaluationType, $fields->functionParams,
                $fields->sources, $fields->isFinal && count($titles) === 1, $fields->abbreviation,
            );
            if ($one->isFinal) {
                $this->plans->clearFinal($planId, 0);
            }
            $ids[] = $this->plans->insertItem($planId, $schoolId, $parentId, $one, $sort++);
        }

        return ['plan_id' => $planId, 'item_ids' => $ids];
    }

    /** @return Mutation */
    public function updateItem(int $planId, int $schoolId, int $itemId, PlanItemFields $fields): array
    {
        $plan = $this->draft($planId, $schoolId);
        $all = $this->plans->items($planId);
        $item = AssessmentPlanRules::index($all)[$itemId] ?? throw AssessmentPlanException::notFound();
        if ($item->kind !== $fields->kind) {
            // «تعديل بند» may change its type (owner's request, 2026-12-05) while nothing was entered on it.
            if (in_array($itemId, $this->plans->usedItemIds($planId), true)) {
                throw AssessmentPlanException::itemInUse();
            }
            AssessmentPlanRules::assertKindChange($all, $item, $fields->kind);
        }
        if ($fields->kind === PlanItemKind::Group && $fields->aggregation === null) {
            // A heading has no mark: no item may keep computing from it.
            foreach ($all as $other) {
                if (in_array($itemId, $other->sources ?? [], true)) {
                    throw AssessmentPlanException::invalidSources();
                }
            }
        }
        // Marks entered on an item keep their maximum (each grade row carries it): it cannot change under them.
        if ($item->maxScore !== $fields->maxScore && in_array($itemId, $this->plans->usedItemIds($planId), true)) {
            throw AssessmentPlanException::itemInUse();
        }
        $this->assertLookups($plan, $fields);
        if ($fields->sources !== null) {
            AssessmentPlanRules::assertSources($this->plans->items($planId), $itemId, $fields->sources);
        }
        if ($fields->isFinal) {
            $this->plans->clearFinal($planId, $itemId);
        }
        $this->plans->updateItem($itemId, $fields);

        return ['plan_id' => $planId, 'details' => ['item_id' => $itemId]];
    }

    /** @return Mutation */
    public function moveItem(int $planId, int $schoolId, int $itemId, ?int $parentId, int $position): array
    {
        $this->draft($planId, $schoolId);
        $items = $this->plans->items($planId);
        AssessmentPlanRules::assertMove($items, $itemId, $parentId);

        $siblings = array_values(array_filter(
            AssessmentPlanRules::children($items)[$parentId ?? 0] ?? [],
            static fn (PlanItemSnapshot $s): bool => $s->id !== $itemId,
        ));
        $ids = array_map(static fn (PlanItemSnapshot $s): int => $s->id, $siblings);
        // `position` is the item's place among its siblings, from 1 (the request requires >= 1).
        array_splice($ids, max(0, min($position - 1, count($ids))), 0, [$itemId]);
        foreach ($ids as $order => $id) {
            $this->plans->moveItem($id, $parentId, $order + 1);
        }

        return ['plan_id' => $planId, 'details' => ['item_id' => $itemId, 'parent_id' => $parentId, 'position' => $position]];
    }

    /**
     * Removes a draft item and everything under it (a draft is not an official record yet).
     *
     * @return Mutation
     */
    public function removeItem(int $planId, int $schoolId, int $itemId): array
    {
        $this->draft($planId, $schoolId);
        $items = $this->plans->items($planId);
        if (! isset(AssessmentPlanRules::index($items)[$itemId])) {
            throw AssessmentPlanException::notFound();
        }
        $ids = AssessmentPlanRules::subtree($items, $itemId);
        if (array_intersect($ids, $this->plans->usedItemIds($planId)) !== []) {
            throw AssessmentPlanException::itemInUse();
        }
        $this->plans->deleteItems($planId, $ids);
        $this->plans->pruneSources($planId, $ids);

        return ['plan_id' => $planId, 'details' => ['removed' => $ids]];
    }

    /**
     * @param  list<PlanScope>  $scopes
     * @return Mutation
     */
    public function setScopes(int $planId, int $schoolId, array $scopes): array
    {
        $plan = $this->draft($planId, $schoolId);
        $unique = [];
        foreach ($scopes as $scope) {
            $unique[$scope->key()] = $scope;
        }
        $scopes = array_values($unique);
        if (count($scopes) > 200 || ! $this->plans->scopesBelong($schoolId, $plan->academicYearId, $scopes)) {
            throw AssessmentPlanException::scopeInvalid();
        }
        $this->plans->replaceScopes($planId, $schoolId, $scopes);

        return ['plan_id' => $planId, 'details' => ['scopes' => array_map(static fn (PlanScope $s): string => $s->key(), $scopes)]];
    }

    /**
     * Freezes a complete draft. An older active version of the same code is retired in the same transaction.
     *
     * @return Mutation
     */
    public function activate(int $planId, int $schoolId): array
    {
        $plan = $this->draft($planId, $schoolId);
        $scopes = $this->plans->scopes($planId);
        if (AssessmentPlanRules::treeIssues($this->plans->items($planId), count($scopes)) !== []) {
            throw AssessmentPlanException::notReady();
        }

        $this->plans->lockActivePlans($schoolId, $plan->academicYearId);
        $others = array_map(
            static fn (array $c): PlanScope => $c['scope'],
            $this->plans->activeScopes($schoolId, $plan->academicYearId, $plan->code),
        );
        if (PlanScopeResolver::conflicts($scopes, $others)) {
            throw AssessmentPlanException::scopeConflict();
        }

        $today = (new \DateTimeImmutable('today'))->format('Y-m-d');
        $previous = $this->plans->activePlanOfCode($schoolId, $plan->academicYearId, $plan->code);
        if ($previous !== null) {
            $this->plans->setStatus($previous->id, AssessmentPlanStatus::Draft, $previous->effectiveFrom, $today);
        }
        $this->plans->setStatus($planId, AssessmentPlanStatus::Active, $today, null);

        return ['plan_id' => $planId, 'details' => ['retired_plan_id' => $previous?->id]];
    }

    /** @return Mutation */
    /**
     * Deletes a draft scheme that was never used (owner's request, 2026-12-03). An active or inactive scheme, or a
     * draft already referenced by a sheet, grade, result or newer version, is refused — grades are never orphaned.
     *
     * @return Mutation
     */
    public function delete(int $planId, int $schoolId): array
    {
        $plan = $this->plan($planId, $schoolId);
        if ($plan->status === AssessmentPlanStatus::Active) {
            throw AssessmentPlanException::notDraft();
        }
        if ($this->plans->planInUse($planId)) {
            throw AssessmentPlanException::inUse();
        }
        $this->plans->deletePlan($planId);

        return ['plan_id' => $planId];
    }

    public function retire(int $planId, int $schoolId): array
    {
        $plan = $this->plan($planId, $schoolId);
        if ($plan->status !== AssessmentPlanStatus::Active) {
            throw AssessmentPlanException::notActive();
        }
        // «إلغاء التفعيل» (2026-12-04): the scheme becomes inactive and editable in place again.
        $this->plans->setStatus($planId, AssessmentPlanStatus::Draft, $plan->effectiveFrom, (new \DateTimeImmutable('today'))->format('Y-m-d'));

        return ['plan_id' => $planId];
    }

    /**
     * A new editable draft (version + 1) copied from an active or retired plan, with its items and scopes.
     *
     * @return Mutation
     */
    public function newVersion(int $planId, int $schoolId, int $actorUserId): array
    {
        $source = $this->plan($planId, $schoolId);
        if ($source->status === AssessmentPlanStatus::Draft) {
            throw AssessmentPlanException::versionFromDraft();
        }
        if ($this->plans->draftOfCodeExists($schoolId, $source->academicYearId, $source->code)) {
            throw AssessmentPlanException::draftVersionExists();
        }

        $version = $this->plans->maxVersion($schoolId, $source->academicYearId, $source->code) + 1;
        $newId = $this->plans->insertPlan($schoolId, $source->academicYearId, $source->code, $source->name, $version, $source->id, $actorUserId);
        $this->plans->updateSettings($newId, $source->passScore, $source->decimals, $source->maxFailedSubjects, $source->decisionCap);
        $itemIds = $this->copyTree($source->id, $newId, $schoolId);
        $this->plans->replaceScopes($newId, $schoolId, $this->plans->scopes($source->id));

        return ['plan_id' => $newId, 'item_ids' => $itemIds, 'details' => ['based_on_plan_id' => $source->id, 'version_no' => $version]];
    }

    private function plan(int $planId, int $schoolId): AssessmentPlanSnapshot
    {
        return $this->plans->lockPlan($planId, $schoolId) ?? throw AssessmentPlanException::notFound();
    }

    /** A copied tree keeps its term ids, so it can only come from a plan of the same year. */
    private function sameYearPlan(int $planId, int $schoolId, int $academicYearId): int
    {
        $plan = $this->plan($planId, $schoolId);
        if ($plan->academicYearId !== $academicYearId) {
            throw AssessmentPlanException::lookupInvalid();
        }

        return $plan->id;
    }

    private function draft(int $planId, int $schoolId): AssessmentPlanSnapshot
    {
        $plan = $this->plan($planId, $schoolId);
        if (! $plan->status->isEditable()) {
            throw AssessmentPlanException::notDraft();
        }

        return $plan;
    }

    private function assertLookups(AssessmentPlanSnapshot $plan, PlanItemFields $fields): void
    {
        if ($fields->termId !== null && ! $this->plans->termBelongs($fields->termId, $plan->academicYearId)) {
            throw AssessmentPlanException::lookupInvalid();
        }
        if ($fields->examTypeId !== null && ! $this->plans->examTypeBelongs($fields->examTypeId, $plan->schoolId)) {
            throw AssessmentPlanException::lookupInvalid();
        }
    }

    /** @param  list<PlanItemSnapshot>  $items */
    private function nextSort(array $items, ?int $parentId): int
    {
        $max = 0;
        foreach ($items as $item) {
            if ($item->parentId === $parentId) {
                $max = max($max, $item->sortOrder);
            }
        }

        return $max + 1;
    }

    /**
     * Inserts the default template (DEC-062).
     *
     * @return list<int>
     */
    private function applyTemplate(int $planId, int $schoolId, int $academicYearId, int $monthsPerTerm, DeliveryMode $mode): array
    {
        $terms = $this->plans->termsOfYear($academicYearId);
        if (count($terms) < 2) {
            throw AssessmentPlanException::templateNeedsTerms();
        }
        $termByOrder = [];
        foreach ($terms as $i => $term) {
            $termByOrder[$i + 1] = $term['id'];
        }

        $typeByCode = [];
        foreach ($this->types->listForSchool($schoolId) as $type) {
            $typeByCode[strtoupper($type->code)] = $type->id;
        }

        $ids = [];
        $refs = [];
        $links = [];
        $insert = function (PlanTemplateNode $node, ?int $parentId, int $sort) use (&$insert, &$ids, &$refs, &$links, &$typeByCode, $planId, $schoolId, $termByOrder): void {
            // «نظام الدرجات» (ADR-026): the template no longer creates exam (mark) types — an existing one is linked.
            $typeId = $node->examTypeCode === null ? null : ($typeByCode[strtoupper(ExamTypeRules::code($node->examTypeCode))] ?? null);
            $fields = AssessmentPlanRules::fields(
                $node->kind->value, $node->title,
                $node->termOrder === null ? null : ($termByOrder[$node->termOrder] ?? end($termByOrder)),
                $typeId, $node->deliveryMode?->value, $node->aggregation?->value, $node->maxScore, $node->weight,
                abbreviation: $node->abbreviation,
            );
            $id = $this->plans->insertItem($planId, $schoolId, $parentId, $fields, $sort);
            $ids[] = $id;
            if ($node->ref !== null) {
                $refs[$node->ref] = $id;
            }
            if ($node->sources !== [] || $node->isFinal) {
                $links[] = [$id, $node];
            }
            foreach ($node->children as $i => $child) {
                $insert($child, $id, $i + 1);
            }
        };
        foreach (IraqiVocationalPlanTemplate::build($monthsPerTerm, $mode, count($terms)) as $i => $top) {
            $insert($top, null, $i + 1);
        }
        foreach ($links as [$id, $node]) {
            $sources = array_values(array_filter(array_map(static fn (string $ref): ?int => $refs[$ref] ?? null, $node->sources)));
            $this->plans->setLinks($id, $sources === [] ? null : $sources, $node->isFinal);
        }

        return $ids;
    }

    /** @return list<int> the new item ids, parents before children */
    private function copyTree(int $fromPlanId, int $toPlanId, int $schoolId): array
    {
        $children = AssessmentPlanRules::children($this->plans->items($fromPlanId));
        $ids = [];
        $map = [];
        $links = [];
        $copy = function (int $oldParent, ?int $newParent) use (&$copy, &$ids, &$map, &$links, $children, $toPlanId, $schoolId): void {
            foreach ($children[$oldParent] ?? [] as $item) {
                $id = $this->plans->insertItem($toPlanId, $schoolId, $newParent, new PlanItemFields(
                    $item->kind, $item->title, $item->termId, $item->examTypeId, $item->deliveryMode,
                    $item->aggregation, $item->maxScore, $item->weight,
                    $item->titleEn, $item->passScore, $item->isRequired, $item->componentType,
                    $item->function, $item->functionArg, $item->evaluationType, $item->functionParams,
                    null, false, $item->abbreviation,
                ), $item->sortOrder);
                $map[$item->id] = $id;
                $links[] = $item;
                $ids[] = $id;
                $copy($item->id, $id);
            }
        };
        $copy(0, null);
        // «يُحسب من» points at the copy's own items; the final item stays final.
        foreach ($links as $item) {
            if ($item->sources !== null || $item->isFinal) {
                $this->plans->setLinks($map[$item->id], $item->sources === null ? null : array_values(array_filter(array_map(static fn (int $id): ?int => $map[$id] ?? null, $item->sources))), $item->isFinal);
            }
        }

        return $ids;
    }
}
