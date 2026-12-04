<?php

namespace App\Application\Grading\Support;

use App\Application\Exams\Contracts\AssessmentPlanReadRepositoryInterface;
use App\Domain\Exams\Data\AssessmentPlanSnapshot;
use App\Domain\Exams\Data\PlanItemSnapshot;
use App\Domain\Exams\Data\PlanPlace;
use App\Domain\Exams\Exceptions\AssessmentPlanException;
use App\Domain\Exams\Repositories\AssessmentPlanRepositoryInterface;
use App\Domain\Exams\Services\PlanScopeResolver;
use App\Domain\Exams\ValueObjects\PlanItemKind;
use App\Domain\Grading\Data\StudentPlace;
use App\Domain\Grading\ValueObjects\ComponentType;

/**
 * The grading schemes («خطط التقويم», exams.assessment_plans) as the gradebook sees them: which active plan applies
 * to each student (most specific scope wins, DEC-064), the frozen item tree, its entry periods and their columns.
 */
final class GradingPlans
{
    /** @var array<int, list<PlanItemSnapshot>> */
    private array $items = [];

    /** @var array<string, list<array{planId: int, scope: \App\Domain\Exams\Data\PlanScope}>> */
    private array $candidates = [];

    public function __construct(
        private readonly AssessmentPlanReadRepositoryInterface $reads,
        private readonly AssessmentPlanRepositoryInterface $plans,
    ) {}

    /**
     * @param  list<StudentPlace>  $students
     * @return array<int, ?int> enrollment id → plan id (null = no active plan, or two plans tie)
     */
    public function resolve(int $schoolId, int $academicYearId, int $subjectId, array $students): array
    {
        $key = $schoolId.':'.$academicYearId;
        $candidates = $this->candidates[$key] ??= $this->reads->activeCandidates($schoolId, $academicYearId);
        $out = [];
        foreach ($students as $s) {
            try {
                $out[$s->enrollmentId] = PlanScopeResolver::resolve(
                    $candidates,
                    new PlanPlace($s->branchId, $s->departmentId, $s->classId, $s->sectionId, $subjectId),
                );
            } catch (AssessmentPlanException) {
                $out[$s->enrollmentId] = null;
            }
        }

        return $out;
    }

    public function plan(int $planId, int $schoolId): ?AssessmentPlanSnapshot
    {
        return $this->reads->find($planId, $schoolId);
    }

    /** @return list<PlanItemSnapshot> */
    public function items(int $planId): array
    {
        return $this->items[$planId] ??= $this->plans->items($planId);
    }

    /**
     * Entry periods: every assessment item (monthly, mid-year, final …) — one gradebook sheet each.
     *
     * @param  list<PlanItemSnapshot>  $items
     * @return list<PlanItemSnapshot>
     */
    public static function periods(array $items): array
    {
        return array_values(array_filter($items, static fn (PlanItemSnapshot $i): bool => $i->kind === PlanItemKind::Exam));
    }

    /**
     * The columns of a sheet: the leaves under (or equal to) the period item, in tree order.
     *
     * @param  list<PlanItemSnapshot>  $items
     * @return list<PlanItemSnapshot>
     */
    public static function leaves(array $items, int $itemId): array
    {
        $children = self::children($items);
        $byId = self::byId($items);
        if (! isset($byId[$itemId])) {
            return [];
        }
        $out = [];
        $walk = function (PlanItemSnapshot $item) use (&$walk, &$out, $children): void {
            $kids = $children[$item->id] ?? [];
            if ($kids === []) {
                $out[] = $item;

                return;
            }
            foreach ($kids as $kid) {
                $walk($kid);
            }
        };
        $walk($byId[$itemId]);

        return $out;
    }

    /** The component type that applies to an item: its own, else the nearest ancestor's. */
    public static function componentOf(array $items, int $itemId): ?ComponentType
    {
        $byId = self::byId($items);
        $item = $byId[$itemId] ?? null;
        while ($item !== null) {
            if ($item->componentType !== null) {
                return ComponentType::tryFrom($item->componentType);
            }
            $item = $item->parentId === null ? null : ($byId[$item->parentId] ?? null);
        }

        return null;
    }

    /** Titles from the top of the tree down to the item («الفصل الأول › الشهر الأول»). */
    public static function path(array $items, int $itemId): string
    {
        $byId = self::byId($items);
        $titles = [];
        $item = $byId[$itemId] ?? null;
        while ($item !== null) {
            array_unshift($titles, $item->title);
            $item = $item->parentId === null ? null : ($byId[$item->parentId] ?? null);
        }

        return implode(' › ', $titles);
    }

    /**
     * @param  list<PlanItemSnapshot>  $items
     * @return array<int, list<PlanItemSnapshot>>
     */
    public static function children(array $items): array
    {
        $children = [];
        foreach ($items as $item) {
            $children[$item->parentId ?? 0][] = $item;
        }
        foreach ($children as &$list) {
            usort($list, static fn (PlanItemSnapshot $a, PlanItemSnapshot $b): int => [$a->sortOrder, $a->id] <=> [$b->sortOrder, $b->id]);
        }

        return $children;
    }

    /**
     * @param  list<PlanItemSnapshot>  $items
     * @return array<int, PlanItemSnapshot>
     */
    public static function byId(array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            $out[$item->id] = $item;
        }

        return $out;
    }
}
