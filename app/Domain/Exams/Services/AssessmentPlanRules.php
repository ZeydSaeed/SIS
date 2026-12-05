<?php

namespace App\Domain\Exams\Services;

use App\Domain\Exams\Data\PlanItemFields;
use App\Domain\Exams\Data\PlanItemSnapshot;
use App\Domain\Exams\Data\PlanTreeIssue;
use App\Domain\Exams\Exceptions\AssessmentPlanException;
use App\Domain\Exams\ValueObjects\DeliveryMode;
use App\Domain\Exams\ValueObjects\PlanAggregation;
use App\Domain\Exams\ValueObjects\PlanFunction;
use App\Domain\Exams\ValueObjects\PlanItemKind;

/**
 * Rules of an assessment plan (DEC-062..065).
 *
 * Field rules run on every edit of a draft. Tree rules (treeIssues) are what the builder shows as warnings, and what
 * activation requires to be empty: an active plan is frozen, so it must be complete and add up before it is used.
 * Decimals are strings with two places, compared with bcmath (no floats — REJ-002).
 */
final class AssessmentPlanRules
{
    public const MAX_ITEMS = 500;

    public const MAX_BATCH = 20;

    public static function code(string $code): string
    {
        $code = trim($code);
        // Any letters (Arabic or English), digits or symbols, 1–30 characters; only control characters are refused.
        if ($code === '' || mb_strlen($code) > 30 || preg_match('/\p{C}/u', $code) === 1) {
            throw AssessmentPlanException::invalidCode();
        }

        return $code;
    }

    public static function name(string $name): string
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 150) {
            throw AssessmentPlanException::invalidName();
        }

        return $name;
    }

    /**
     * Checks and normalizes the fields of one item. Fields that do not apply to the kind are dropped, so a stored row
     * never carries a stray value (e.g. a mark type on a part).
     */
    public static function fields(
        int $kind,
        string $title,
        ?int $termId,
        ?int $examTypeId,
        ?int $deliveryMode,
        ?int $aggregation,
        ?string $maxScore,
        ?string $weight,
        ?string $titleEn = null,
        ?string $passScore = null,
        bool $isRequired = true,
        ?int $componentType = null,
        ?string $function = null,
        ?string $functionArg = null,
        ?int $evaluationType = null,
        ?array $functionParams = null,
        ?array $sources = null,
        bool $isFinal = false,
        ?string $abbreviation = null,
    ): PlanItemFields {
        $kindValue = PlanItemKind::tryFrom($kind) ?? throw AssessmentPlanException::invalidKind();

        $title = trim($title);
        if ($title === '' || mb_strlen($title) > 150) {
            throw AssessmentPlanException::invalidTitle();
        }

        $weightValue = self::weight($weight);
        $score = $kindValue->hasMaxScore() ? self::score($maxScore) : null;
        if ($kindValue->hasMaxScore() && $score === null) {
            throw AssessmentPlanException::scoreRequired();
        }

        $titleEn = $titleEn === null ? null : trim($titleEn);
        if ($titleEn === '') {
            $titleEn = null;
        }
        if ($titleEn !== null && mb_strlen($titleEn) > 150) {
            throw AssessmentPlanException::invalidTitle();
        }
        $pass = self::score($passScore);
        if ($pass !== null && $score !== null && bccomp($pass, $score, 2) > 0) {
            throw AssessmentPlanException::invalidScore();
        }
        // Component types: the built-in 1–13 and 99, or a school's own type (>= 100, «إضافة نوع المكوّن»).
        if ($componentType !== null && ! (($componentType >= 1 && $componentType <= 13) || $componentType === 99 || ($componentType >= 100 && $componentType <= 32767))) {
            throw AssessmentPlanException::invalidKind();
        }
        if ($evaluationType !== null && ! ($evaluationType >= 100 && $evaluationType <= 32767)) {
            throw AssessmentPlanException::invalidKind();
        }

        $base = match ($kindValue) {
            PlanItemKind::Group => new PlanItemFields(
                $kindValue, $title, $termId, null, null,
                // No aggregation = «عنوان»: a heading that only groups the items under it (owner's request, 2026-12-04).
                $aggregation === null || $aggregation === 0 ? null : (PlanAggregation::tryFrom($aggregation) ?? throw AssessmentPlanException::aggregationRequired()),
                null, $weightValue,
            ),
            PlanItemKind::Exam => new PlanItemFields(
                $kindValue, $title, $termId, $examTypeId,
                DeliveryMode::tryFrom($deliveryMode ?? 0) ?? throw AssessmentPlanException::deliveryRequired(),
                null, $score, $weightValue,
            ),
            PlanItemKind::Exercise, PlanItemKind::Part => new PlanItemFields(
                $kindValue, $title, null, null, null, null, $score, $weightValue,
            ),
        };

        // «دالة»: a function from the library, with its number when it takes one (else none is stored).
        $fn = null;
        $arg = null;
        $params = null;
        if ($base->aggregation === PlanAggregation::Formula) {
            $fn = PlanFunction::tryFrom((string) $function) ?? throw AssessmentPlanException::aggregationRequired();
            if ($fn->needsArgument()) {
                $arg = $functionArg === null || trim($functionArg) === '' ? $fn->defaultArgument() : trim($functionArg);
                if ($arg === null || ! $fn->acceptsArgument($arg)) {
                    throw AssessmentPlanException::invalidScore();
                }
                $arg = bcadd($arg, '0', 2);
            }
            if ($fn->conditional()) {
                $params = $fn->normalizeParams($functionParams) ?? throw AssessmentPlanException::invalidScore();
            }
        }

        return new PlanItemFields(
            $base->kind, $base->title, $base->termId, $base->examTypeId, $base->deliveryMode, $base->aggregation,
            $base->maxScore, $base->weight, $titleEn, $pass, $isRequired, $componentType,
            $fn, $arg, $base->kind === PlanItemKind::Exam ? $evaluationType : null, $params,
            $base->kind === PlanItemKind::Group && $base->aggregation !== null ? self::sourceIds($sources) : null,
            $isFinal && ($base->kind === PlanItemKind::Exam || ($base->kind === PlanItemKind::Group && $base->aggregation !== null)),
            self::abbreviation($abbreviation),
        );
    }

    /** «رمز الاختصار»: any letters, digits or symbols, 1–20 characters; empty = none. */
    private static function abbreviation(?string $value): ?string
    {
        $value = $value === null ? '' : trim($value);
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value) > 20 || preg_match('/\p{C}/u', $value) === 1) {
            throw AssessmentPlanException::invalidTitle();
        }

        return $value;
    }

    /**
     * @param  array<int, mixed>|null  $sources
     * @return list<int>|null
     */
    private static function sourceIds(?array $sources): ?array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $sources ?? []), static fn (int $id): bool => $id > 0)));
        if (count($ids) > 50) {
            throw AssessmentPlanException::invalidKind();
        }

        return $ids === [] ? null : $ids;
    }

    /**
     * «يُحسب من»: every source is another item of the plan that has a mark (not a heading), and no chain of sources
     * or children leads back to the item itself.
     *
     * @param  list<PlanItemSnapshot>  $items
     * @param  list<int>  $sources
     */
    public static function assertSources(array $items, ?int $itemId, array $sources): void
    {
        $byId = self::index($items);
        foreach ($sources as $id) {
            $source = $byId[$id] ?? null;
            if ($source === null || $id === $itemId || $source->isHeading()) {
                throw AssessmentPlanException::invalidSources();
            }
        }
        if ($itemId === null) {
            return;
        }
        $children = self::children($items);
        $seen = [];
        $stack = $sources;
        while ($stack !== []) {
            $id = array_pop($stack);
            if ($id === $itemId) {
                throw AssessmentPlanException::invalidSources();
            }
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            foreach ($byId[$id]->sources ?? [] as $s) {
                $stack[] = $s;
            }
            foreach ($children[$id] ?? [] as $kid) {
                $stack[] = $kid->id;
            }
        }
    }

    /**
     * The grading settings of a plan (ADR-026): pass score 0 < x <= 1000, decimals 0-4, failed subjects 0-50, decision
     * cap 0-100. Empty = not set (HOLD fields stay unset until the regulation is confirmed).
     *
     * @return array{0: ?string, 1: int, 2: ?int, 3: ?string}
     */
    public static function settings(?string $passScore, int $decimals, ?int $maxFailedSubjects, ?string $decisionCap): array
    {
        if ($decimals < 0 || $decimals > 4 || ($maxFailedSubjects !== null && ($maxFailedSubjects < 0 || $maxFailedSubjects > 50))) {
            throw AssessmentPlanException::invalidScore();
        }

        return [self::score($passScore), $decimals, $maxFailedSubjects, self::weight($decisionCap)];
    }

    public static function score(?string $value): ?string
    {
        $value = $value === null ? '' : trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{1,4}(\.\d{1,2})?$/', $value) !== 1 || ! is_numeric($value)) {
            throw AssessmentPlanException::invalidScore();
        }
        $value = bcadd($value, '0', 2);
        if (bccomp($value, '0', 2) <= 0 || bccomp($value, '1000', 2) > 0) {
            throw AssessmentPlanException::invalidScore();
        }

        return $value;
    }

    public static function weight(?string $value): ?string
    {
        $value = $value === null ? '' : trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{1,3}(\.\d{1,2})?$/', $value) !== 1 || ! is_numeric($value)) {
            throw AssessmentPlanException::invalidWeight();
        }
        $value = bcadd($value, '0', 2);
        if (bccomp($value, '100', 2) > 0) {
            throw AssessmentPlanException::invalidWeight();
        }

        return $value;
    }

    public static function assertParent(?PlanItemSnapshot $parent, PlanItemKind $kind): void
    {
        $allowed = $parent === null ? $kind->canBeRoot() : in_array($kind, $parent->kind->allowedChildren(), true);
        if (! $allowed) {
            throw AssessmentPlanException::parentNotAllowed();
        }
    }

    /**
     * An item may change its type when its parent takes the new type and every item under it fits under the new one.
     *
     * @param  list<PlanItemSnapshot>  $items
     */
    public static function assertKindChange(array $items, PlanItemSnapshot $item, PlanItemKind $kind): void
    {
        $byId = self::index($items);
        self::assertParent($item->parentId === null ? null : ($byId[$item->parentId] ?? null), $kind);
        foreach (self::children($items)[$item->id] ?? [] as $child) {
            if (! in_array($child->kind, $kind->allowedChildren(), true)) {
                throw AssessmentPlanException::parentNotAllowed();
            }
        }
    }

    /**
     * Moving `$itemId` under `$newParentId` must keep the tree a tree and respect the level rules.
     *
     * @param  list<PlanItemSnapshot>  $items
     */
    public static function assertMove(array $items, int $itemId, ?int $newParentId): void
    {
        $byId = self::index($items);
        $item = $byId[$itemId] ?? throw AssessmentPlanException::notFound();
        $parent = null;
        if ($newParentId !== null) {
            $parent = $byId[$newParentId] ?? throw AssessmentPlanException::notFound();
            for ($cursor = $parent; $cursor !== null; $cursor = $cursor->parentId === null ? null : ($byId[$cursor->parentId] ?? null)) {
                if ($cursor->id === $itemId) {
                    throw AssessmentPlanException::cycle();
                }
            }
        }
        self::assertParent($parent, $item->kind);
    }

    /**
     * The ids of an item and everything under it (deepest first), for removing a draft subtree.
     *
     * @param  list<PlanItemSnapshot>  $items
     * @return list<int>
     */
    public static function subtree(array $items, int $itemId): array
    {
        $children = self::children($items);
        $out = [];
        $walk = function (int $id) use (&$walk, &$out, $children): void {
            foreach ($children[$id] ?? [] as $child) {
                $walk($child->id);
            }
            $out[] = $id;
        };
        $walk($itemId);

        return $out;
    }

    /**
     * Everything that keeps a draft from being activated. Empty list = ready.
     *
     * @param  list<PlanItemSnapshot>  $items
     * @return list<PlanTreeIssue>
     */
    public static function treeIssues(array $items, int $scopeCount): array
    {
        $issues = [];
        if ($scopeCount === 0) {
            $issues[] = new PlanTreeIssue('exams.plans.issue.no_scope');
        }

        $byId = self::index($items);
        $children = self::children($items);
        $exams = array_values(array_filter($items, static fn (PlanItemSnapshot $i): bool => $i->kind === PlanItemKind::Exam));
        if ($exams === []) {
            $issues[] = new PlanTreeIssue('exams.plans.issue.no_exam');
        }

        $slots = [];
        foreach ($items as $item) {
            $kids = $children[$item->id] ?? [];

            if ($item->kind === PlanItemKind::Group) {
                $inputs = $item->sources !== null && $item->sources !== []
                    ? array_values(array_filter(array_map(static fn (int $id): ?PlanItemSnapshot => $byId[$id] ?? null, $item->sources)))
                    : $kids;
                if ($inputs === []) {
                    $issues[] = new PlanTreeIssue('exams.plans.issue.group_empty', $item->id);
                } elseif ($item->sources !== null && $item->sources !== []) {
                    try {
                        self::assertSources($items, $item->id, $item->sources);
                    } catch (AssessmentPlanException) {
                        $issues[] = new PlanTreeIssue('exams.plans.issue.sources_invalid', $item->id);
                    }
                }
                if ($inputs !== [] && $item->aggregation === PlanAggregation::Weighted) {
                    $sum = self::sum(array_map(static fn (PlanItemSnapshot $k): ?string => $k->weight, $inputs));
                    if (bccomp($sum, '100', 2) !== 0) {
                        $issues[] = new PlanTreeIssue('exams.plans.issue.weights_sum', $item->id, ['sum' => $sum]);
                    }
                }
            }

            if ($item->kind === PlanItemKind::Exam) {
                // «نظام الدرجات» (ADR-026): a mark type and a term are optional — no exam records are involved.
                $termId = self::termOf($item, $byId);
                if ($item->examTypeId !== null && $termId !== null) {
                    $slot = $termId.':'.$item->examTypeId;
                    if (isset($slots[$slot])) {
                        $issues[] = new PlanTreeIssue('exams.plans.issue.slot_duplicate', $item->id);
                    }
                    $slots[$slot] = true;
                }
            }

            if (($item->kind === PlanItemKind::Exam || $item->kind === PlanItemKind::Exercise) && $kids !== [] && $item->maxScore !== null) {
                $sum = self::sum(array_map(static fn (PlanItemSnapshot $k): ?string => $k->maxScore, $kids));
                if (bccomp($sum, $item->maxScore, 2) !== 0) {
                    $code = $item->kind === PlanItemKind::Exam ? 'exams.plans.issue.exercises_sum' : 'exams.plans.issue.parts_sum';
                    $issues[] = new PlanTreeIssue($code, $item->id, ['sum' => $sum, 'max' => $item->maxScore]);
                }
            }
        }

        return $issues;
    }

    /**
     * The term an exam belongs to: its own, else the nearest group above it that names one.
     *
     * @param  array<int, PlanItemSnapshot>  $byId
     */
    public static function termOf(PlanItemSnapshot $item, array $byId): ?int
    {
        for ($cursor = $item; $cursor !== null; $cursor = $cursor->parentId === null ? null : ($byId[$cursor->parentId] ?? null)) {
            if ($cursor->termId !== null) {
                return $cursor->termId;
            }
        }

        return null;
    }

    /**
     * @param  list<PlanItemSnapshot>  $items
     * @return array<int, PlanItemSnapshot>
     */
    public static function index(array $items): array
    {
        $byId = [];
        foreach ($items as $item) {
            $byId[$item->id] = $item;
        }

        return $byId;
    }

    /**
     * @param  list<PlanItemSnapshot>  $items
     * @return array<int, list<PlanItemSnapshot>> parent id (0 = root) → children in display order
     */
    public static function children(array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            $out[$item->parentId ?? 0][] = $item;
        }
        foreach ($out as &$list) {
            usort($list, static fn (PlanItemSnapshot $a, PlanItemSnapshot $b): int => [$a->sortOrder, $a->id] <=> [$b->sortOrder, $b->id]);
        }

        return $out;
    }

    /** @param  list<?string>  $values */
    private static function sum(array $values): string
    {
        $sum = '0.00';
        foreach ($values as $value) {
            $sum = bcadd($sum, $value ?? '0', 2);
        }

        return $sum;
    }
}
