<?php

namespace App\Domain\Grading\Services;

use App\Domain\Exams\Data\PlanItemSnapshot;
use App\Domain\Exams\ValueObjects\PlanAggregation;
use App\Domain\Exams\ValueObjects\PlanItemKind;
use App\Domain\Grading\Data\CalcAdjustment;
use App\Domain\Grading\Data\CalcExemption;
use App\Domain\Grading\Data\CalcSettings;
use App\Domain\Grading\Data\Mark;
use App\Domain\Grading\Data\SubjectCalculation;
use App\Domain\Grading\ValueObjects\ExemptionMethod;
use App\Domain\Grading\ValueObjects\MarkState;
use App\Domain\Grading\ValueObjects\SubjectResultStatus;

/**
 * The «نظام الدرجات» calculation engine (ADR-026, GRADING-SYSTEM-DESIGN §C). Pure and deterministic: the same plan
 * version, marks, adjustments, exemption and settings always give the same result and fingerprint.
 *
 * Tree rules (one rule set, documented):
 * - A leaf (an assessment, exercise or part without children) is an entered mark: a score, absent (= 0) or absent
 *   with an excuse (left out). Nothing entered = missing.
 * - An assessment or exercise with children = the sum of its children (scaled to its own maximum when it has one).
 * - A group combines its children: sum, mean (of each child's share of its maximum), or weighted (by each child's
 *   weight). A group's maximum = the sum of its children's (sum), else their common maximum, else 100.
 * - Left-out children (excused, or missing but optional) do not count: the rest is prorated to the full maximum.
 * - A missing required mark makes the node — and the subject — incomplete (never published as a result).
 * - Several top-level items = their sum.
 * - Every node is rounded half-up to the plan's decimals (bcmath; no floats).
 * - The final mark = raw + approved adjustments (decision marks capped by the plan's cap), kept within 0 … maximum.
 * - Passed = final ≥ pass score AND every component with its own pass score reached it.
 */
final class GradeCalculator
{
    private const SCALE = 8;

    /**
     * @param  list<PlanItemSnapshot>  $items  the frozen tree of the plan version used
     * @param  array<int, Mark>  $marks  entered marks by leaf item id
     * @param  list<CalcAdjustment>  $adjustments  approved adjustments only
     */
    public static function calculate(
        array $items,
        array $marks,
        CalcSettings $settings,
        array $adjustments = [],
        ?CalcExemption $exemption = null,
    ): SubjectCalculation {
        $children = [];
        foreach ($items as $item) {
            $children[$item->parentId ?? 0][] = $item;
        }
        foreach ($children as &$list) {
            usort($list, static fn (PlanItemSnapshot $a, PlanItemSnapshot $b): int => [$a->sortOrder, $a->id] <=> [$b->sortOrder, $b->id]);
        }
        unset($list);

        $trace = [];
        $failed = [];
        $roots = $children[0] ?? [];
        $values = [];
        foreach ($roots as $r) {
            $values[] = self::node($r, $children, $marks, $settings, $trace, $failed);
        }
        $root = count($values) === 1 ? $values[0] : self::combine(PlanAggregation::Sum, null, $roots, $values, $settings->decimals);

        $max = $root['max'];
        $pass = $settings->passScore ?? self::round(bcdiv(bcmul($settings->subjectPassGrade, $max, self::SCALE), '100', self::SCALE), $settings->decimals);
        [$adjustmentTotal, $adjustmentTrace] = self::adjustments($adjustments, $settings);

        $raw = in_array($root['state'], ['missing', 'excused'], true) ? null : $root['score'];
        $final = null;
        if ($exemption !== null) {
            $status = SubjectResultStatus::Exempt;
            $final = $exemption->method === ExemptionMethod::FixedScore
                ? self::clamp((string) $exemption->score, $max, $settings->decimals)
                : null;
        } elseif ($raw === null) {
            $status = SubjectResultStatus::Incomplete;
        } else {
            $final = self::clamp(bcadd($raw, $adjustmentTotal, self::SCALE), $max, $settings->decimals);
            if ($root['state'] === 'absent') {
                $status = SubjectResultStatus::Absent;
            } else {
                $status = bccomp($final, $pass, self::SCALE) >= 0 && $failed === [] ? SubjectResultStatus::Passed : SubjectResultStatus::Failed;
            }
        }

        $fingerprint = hash('sha256', (string) json_encode([
            'items' => array_map(static fn (PlanItemSnapshot $i): array => [
                $i->id, $i->parentId, $i->kind->value, $i->aggregation?->value, $i->maxScore, $i->weight, $i->passScore, $i->isRequired, $i->sortOrder,
            ], $items),
            'marks' => array_map(static fn (Mark $m): array => [$m->state->value, $m->score, $m->gradeId], self::sortedByKey($marks)),
            'settings' => [$settings->passScore, $settings->subjectPassGrade, $settings->decimals, $settings->decisionCap],
            'adjustments' => array_map(static fn (CalcAdjustment $a): array => [$a->id, $a->type->value, $a->amount], $adjustments),
            'exemption' => $exemption === null ? null : [$exemption->id, $exemption->method->value, $exemption->score],
        ]));

        return new SubjectCalculation(
            rawScore: $raw,
            adjustmentTotal: $adjustmentTotal,
            finalScore: $final,
            maxScore: $max,
            passScore: $pass,
            status: $status,
            failedComponents: $failed,
            fingerprint: $fingerprint,
            trace: [
                'nodes' => $trace,
                'adjustments' => $adjustmentTrace,
                'exemption' => $exemption === null ? null : ['id' => $exemption->id, 'method' => $exemption->method->value, 'score' => $exemption->score],
                'settings' => ['pass_score' => $pass, 'decimals' => $settings->decimals, 'decision_cap' => $settings->decisionCap, 'rounding' => 'half_up'],
                'failed_components' => $failed,
            ],
        );
    }

    /**
     * @param  array<int, list<PlanItemSnapshot>>  $children
     * @param  array<int, Mark>  $marks
     * @param  list<array<string, mixed>>  $trace
     * @param  list<int>  $failed
     * @return array{score: ?string, max: string, state: string, required: bool}
     */
    private static function node(PlanItemSnapshot $item, array $children, array $marks, CalcSettings $settings, array &$trace, array &$failed): array
    {
        $kids = $children[$item->id] ?? [];

        if ($kids === []) {
            $value = self::leaf($item, $marks[$item->id] ?? Mark::missing(), $settings->decimals);
        } else {
            $values = [];
            foreach ($kids as $k) {
                $values[] = self::node($k, $children, $marks, $settings, $trace, $failed);
            }
            $aggregation = $item->kind === PlanItemKind::Group ? ($item->aggregation ?? PlanAggregation::Sum) : PlanAggregation::Sum;
            $value = self::combine($aggregation, $item->kind === PlanItemKind::Group ? null : $item->maxScore, $kids, $values, $settings->decimals);
        }
        $value['required'] = $item->isRequired;

        if ($item->passScore !== null && $value['state'] !== 'missing' && $value['score'] !== null
            && bccomp($value['score'], $item->passScore, self::SCALE) < 0) {
            $failed[] = $item->id;
        }

        $trace[] = [
            'id' => $item->id,
            'title' => $item->title,
            'kind' => $item->kind->value,
            'aggregation' => $kids === [] ? null : ($item->aggregation?->value ?? PlanAggregation::Sum->value),
            'weight' => $item->weight,
            'max' => $value['max'],
            'score' => $value['score'],
            'state' => $value['state'],
            'pass' => $item->passScore,
            'children' => array_map(static fn (PlanItemSnapshot $k): int => $k->id, $kids),
        ];

        return $value;
    }

    /** @return array{score: ?string, max: string, state: string, required: bool} */
    private static function leaf(PlanItemSnapshot $item, Mark $mark, int $decimals): array
    {
        $max = $item->maxScore ?? '100.00';

        return match ($mark->state) {
            MarkState::Scored => ['score' => self::round((string) $mark->score, $decimals), 'max' => $max, 'state' => 'ok', 'required' => $item->isRequired],
            MarkState::Absent => ['score' => '0.00', 'max' => $max, 'state' => 'absent', 'required' => $item->isRequired],
            MarkState::Excused => ['score' => null, 'max' => $max, 'state' => 'excused', 'required' => $item->isRequired],
            MarkState::Missing => ['score' => null, 'max' => $max, 'state' => 'missing', 'required' => $item->isRequired],
        };
    }

    /**
     * @param  list<PlanItemSnapshot>  $kids
     * @param  list<array{score: ?string, max: string, state: string, required: bool}>  $values
     * @return array{score: ?string, max: string, state: string, required: bool}
     */
    private static function combine(PlanAggregation $aggregation, ?string $ownMax, array $kids, array $values, int $decimals): array
    {
        $max = $ownMax ?? self::groupMax($aggregation, $values);
        $included = [];
        $anyExcused = false;
        foreach ($values as $i => $value) {
            if ($value['state'] === 'missing') {
                if ($value['required']) {
                    return ['score' => null, 'max' => $max, 'state' => 'missing', 'required' => true];
                }

                continue;
            }
            if ($value['state'] === 'excused') {
                $anyExcused = true;

                continue;
            }
            $included[] = ['value' => $value, 'weight' => $kids[$i]->weight];
        }
        if ($included === []) {
            return ['score' => null, 'max' => $max, 'state' => $anyExcused ? 'excused' : 'missing', 'required' => true];
        }

        $share = match ($aggregation) {
            PlanAggregation::Sum => self::sumShare($included),
            PlanAggregation::Mean => self::meanShare($included),
            PlanAggregation::Weighted => self::weightedShare($included),
        };
        $allAbsent = array_reduce($included, static fn (bool $carry, array $x): bool => $carry && $x['value']['state'] === 'absent', true);

        return [
            'score' => self::round(bcmul($share, $max, self::SCALE), $decimals),
            'max' => $max,
            'state' => $allAbsent ? 'absent' : 'ok',
            'required' => true,
        ];
    }

    /** @param  list<array{score: ?string, max: string, state: string, required: bool}>  $values */
    private static function groupMax(PlanAggregation $aggregation, array $values): string
    {
        if ($aggregation === PlanAggregation::Sum) {
            return array_reduce($values, static fn (string $carry, array $v): string => bcadd($carry, $v['max'], 2), '0.00');
        }
        $maxes = array_unique(array_map(static fn (array $v): string => bcadd($v['max'], '0', 2), $values));

        return count($maxes) === 1 ? reset($maxes) : '100.00';
    }

    /** Share (0…1) of a sum: the included scores over the included maximums (left-out children are prorated). */
    private static function sumShare(array $included): string
    {
        $score = '0';
        $max = '0';
        foreach ($included as $x) {
            $score = bcadd($score, (string) $x['value']['score'], self::SCALE);
            $max = bcadd($max, $x['value']['max'], self::SCALE);
        }

        return bccomp($max, '0', self::SCALE) === 0 ? '0' : bcdiv($score, $max, self::SCALE);
    }

    private static function meanShare(array $included): string
    {
        $total = '0';
        foreach ($included as $x) {
            $total = bcadd($total, bcdiv((string) $x['value']['score'], $x['value']['max'], self::SCALE), self::SCALE);
        }

        return bcdiv($total, (string) count($included), self::SCALE);
    }

    private static function weightedShare(array $included): string
    {
        $total = '0';
        $weights = '0';
        foreach ($included as $x) {
            $w = $x['weight'] ?? '0';
            $total = bcadd($total, bcmul(bcdiv((string) $x['value']['score'], $x['value']['max'], self::SCALE), $w, self::SCALE), self::SCALE);
            $weights = bcadd($weights, $w, self::SCALE);
        }

        return bccomp($weights, '0', self::SCALE) === 0 ? self::meanShare($included) : bcdiv($total, $weights, self::SCALE);
    }

    /**
     * @param  list<CalcAdjustment>  $adjustments
     * @return array{0: string, 1: list<array<string, mixed>>}
     */
    private static function adjustments(array $adjustments, CalcSettings $settings): array
    {
        $capped = '0';
        $other = '0';
        $trace = [];
        foreach ($adjustments as $a) {
            if ($a->type->isCapped()) {
                $capped = bcadd($capped, $a->amount, 2);
            } else {
                $other = bcadd($other, $a->amount, 2);
            }
            $trace[] = ['id' => $a->id, 'type' => $a->type->value, 'amount' => $a->amount];
        }
        if ($settings->decisionCap !== null && bccomp($capped, $settings->decisionCap, 2) > 0) {
            $trace[] = ['cap_applied' => $settings->decisionCap, 'requested' => $capped];
            $capped = $settings->decisionCap;
        }

        return [bcadd($capped, $other, 2), $trace];
    }

    private static function clamp(string $value, string $max, int $decimals): string
    {
        if (bccomp($value, '0', self::SCALE) < 0) {
            $value = '0';
        }
        if (bccomp($value, $max, self::SCALE) > 0) {
            $value = $max;
        }

        return self::round($value, $decimals);
    }

    /** Half-up rounding of a non-negative decimal string (bcmath, REJ-002). */
    public static function round(string $value, int $decimals): string
    {
        $half = $decimals === 0 ? '0.5' : '0.'.str_repeat('0', $decimals).'5';

        return bcadd(bcadd($value, $half, $decimals + 1), '0', $decimals);
    }

    /**
     * @param  array<int, Mark>  $marks
     * @return array<int, Mark>
     */
    private static function sortedByKey(array $marks): array
    {
        ksort($marks);

        return $marks;
    }
}
