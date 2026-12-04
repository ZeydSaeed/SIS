<?php

namespace App\Domain\Grading\Services;

use App\Domain\Exams\Data\PlanItemSnapshot;
use App\Domain\Exams\ValueObjects\PlanAggregation;
use App\Domain\Exams\ValueObjects\PlanFunction;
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
 * - A group combines its children: sum, mean (of each child's share of its maximum), weighted (by each child's
 *   weight), or a function («دالة», PlanFunction — on the children's shares). A group's maximum = the sum of its
 *   children's (sum, or the sum function), else their common maximum, else 100.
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

        $byId = [];
        foreach ($items as $item) {
            $byId[$item->id] = $item;
        }
        $ctx = ['children' => $children, 'byId' => $byId, 'marks' => $marks, 'settings' => $settings, 'trace' => [], 'failed' => [], 'memo' => [], 'visiting' => []];
        $roots = $children[0] ?? [];
        foreach ($roots as $r) {
            self::node($r, $ctx);
        }
        foreach ($items as $item) {
            self::node($item, $ctx);
        }
        $trace = $ctx['trace'];
        $failed = $ctx['failed'];
        // The subject's mark: the item marked «الدرجة النهائية»; else (a scheme of headings and sources) the last
        // top-level item with a mark; else the top-level items (one, or their sum) as before.
        $final = array_values(array_filter($items, static fn (PlanItemSnapshot $i): bool => $i->isFinal))[0] ?? null;
        $marked = array_values(array_filter($roots, static fn (PlanItemSnapshot $i): bool => ! $i->isHeading()));
        $usesSources = array_filter($items, static fn (PlanItemSnapshot $i): bool => ($i->sources ?? []) !== [] || $i->isHeading()) !== [];
        if ($final !== null) {
            $root = $ctx['memo'][$final->id];
        } elseif ($usesSources) {
            $last = end($marked);
            $root = $last === false ? ['score' => null, 'max' => '100.00', 'state' => 'missing', 'required' => true] : $ctx['memo'][$last->id];
        } else {
            $values = array_map(static fn (PlanItemSnapshot $r): array => $ctx['memo'][$r->id], $roots);
            $root = count($values) === 1 ? $values[0] : self::combine(PlanAggregation::Sum, null, $roots, $values, $settings->decimals);
        }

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
                ...($i->function === null ? [] : [$i->function->value, $i->functionArg, $i->functionParams]),
                ...(($i->sources ?? []) === [] && ! $i->isFinal ? [] : ['src' => $i->sources, 'final' => $i->isFinal]),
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
     * One item's value, once (memoised): a heading has none; a computed item with sources combines them; one with
     * children combines its children (headings left out); a leaf is its entered mark. A loop of sources is missing.
     *
     * @param  array{children: array<int, list<PlanItemSnapshot>>, byId: array<int, PlanItemSnapshot>, marks: array<int, Mark>, settings: CalcSettings, trace: list<array<string, mixed>>, failed: list<int>, memo: array<int, array{score: ?string, max: string, state: string, required: bool}>, visiting: array<int, bool>}  $ctx
     * @return array{score: ?string, max: string, state: string, required: bool}
     */
    private static function node(PlanItemSnapshot $item, array &$ctx): array
    {
        if (isset($ctx['memo'][$item->id])) {
            return $ctx['memo'][$item->id];
        }
        if (isset($ctx['visiting'][$item->id])) {
            return ['score' => null, 'max' => $item->maxScore ?? '100.00', 'state' => 'missing', 'required' => true];
        }
        $ctx['visiting'][$item->id] = true;
        $decimals = $ctx['settings']->decimals;
        $kids = $ctx['children'][$item->id] ?? [];
        $sources = array_values(array_filter(array_map(static fn (int $id): ?PlanItemSnapshot => $ctx['byId'][$id] ?? null, $item->sources ?? [])));
        $kidValues = [];
        foreach ($kids as $k) {
            $kidValues[] = self::node($k, $ctx);
        }

        if ($item->isHeading()) {
            $value = ['score' => null, 'max' => '0.00', 'state' => 'heading', 'required' => false];
        } elseif ($sources !== []) {
            $values = [];
            foreach ($sources as $src) {
                $values[] = self::node($src, $ctx);
            }
            $aggregation = $item->aggregation ?? PlanAggregation::Mean;
            $value = self::combine($aggregation, null, $sources, $values, $decimals, $aggregation === PlanAggregation::Formula ? $item : null);
        } else {
            $marked = [];
            $values = [];
            foreach ($kids as $n => $k) {
                if (! $k->isHeading()) {
                    $marked[] = $k;
                    $values[] = $kidValues[$n];
                }
            }
            if ($marked === []) {
                $value = self::leaf($item, $ctx['marks'][$item->id] ?? Mark::missing(), $decimals);
            } else {
                $aggregation = $item->kind === PlanItemKind::Group ? ($item->aggregation ?? PlanAggregation::Sum) : PlanAggregation::Sum;
                $value = self::combine($aggregation, $item->kind === PlanItemKind::Group ? null : $item->maxScore, $marked, $values, $decimals, $aggregation === PlanAggregation::Formula ? $item : null);
            }
        }
        $value['required'] = $item->isHeading() ? false : $item->isRequired;

        if ($item->passScore !== null && $value['state'] !== 'missing' && $value['score'] !== null
            && bccomp($value['score'], $item->passScore, self::SCALE) < 0) {
            $ctx['failed'][] = $item->id;
        }

        $combined = ! $item->isHeading() && ($sources !== [] || $kids !== []);
        $ctx['trace'][] = [
            'id' => $item->id,
            'title' => $item->title,
            'kind' => $item->kind->value,
            'aggregation' => $combined ? ($item->aggregation?->value ?? PlanAggregation::Sum->value) : null,
            'function' => $combined && $item->function !== null ? ['code' => $item->function->value, 'arg' => $item->functionArg, 'params' => $item->functionParams] : null,
            'weight' => $item->weight,
            'max' => $value['max'],
            'score' => $value['score'],
            'state' => $value['state'],
            'pass' => $item->passScore,
            'children' => array_map(static fn (PlanItemSnapshot $k): int => $k->id, $kids),
            'sources' => array_map(static fn (PlanItemSnapshot $k): int => $k->id, $sources),
            'final' => $item->isFinal,
        ];
        unset($ctx['visiting'][$item->id]);
        $ctx['memo'][$item->id] = $value;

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
    private static function combine(PlanAggregation $aggregation, ?string $ownMax, array $kids, array $values, int $decimals, ?PlanItemSnapshot $formula = null): array
    {
        $function = $formula?->function ?? PlanFunction::Average;
        $max = $ownMax ?? self::groupMax($aggregation === PlanAggregation::Formula && $function === PlanFunction::Sum ? PlanAggregation::Sum : $aggregation, $values);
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
            $included[] = ['value' => $value, 'weight' => $kids[$i]->weight, 'pass' => $kids[$i]->passScore];
        }
        if ($included === []) {
            return ['score' => null, 'max' => $max, 'state' => $anyExcused ? 'excused' : 'missing', 'required' => true];
        }

        $share = match ($aggregation) {
            PlanAggregation::Sum => self::sumShare($included),
            PlanAggregation::Mean => self::meanShare($included),
            PlanAggregation::Weighted => self::weightedShare($included),
            PlanAggregation::Formula => self::functionShare($function, $formula?->functionArg, $formula?->functionParams, $included, count($kids)),
        };
        $allAbsent = array_reduce($included, static fn (bool $carry, array $x): bool => $carry && $x['value']['state'] === 'absent', true);
        $score = bcmul($share, $max, self::SCALE);
        if ($aggregation === PlanAggregation::Formula) {
            $score = self::functionRound($function, $formula?->functionArg, $score);
            $score = bccomp($score, $max, self::SCALE) > 0 ? $max : $score;
        }

        return [
            'score' => self::round($score, $decimals),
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
     * «دالة»: the function on the children's shares (score ÷ max, 0 … 1). Conditions compare each share as a
     * percentage. GEOMEAN, HARMEAN, POWER use floating point rounded to 8 places (deterministic); the rest is bcmath.
     *
     * @param  array<string, string>|null  $params
     * @param  list<array{value: array{score: ?string, max: string, state: string, required: bool}, weight: ?string, pass: ?string}>  $included
     */
    private static function functionShare(PlanFunction $function, ?string $arg, ?array $params, array $included, int $children): string
    {
        $shares = [];
        $passed = 0;
        $percent = bcdiv($arg ?? '50', '100', self::SCALE);
        foreach ($included as $x) {
            $share = bccomp($x['value']['max'], '0', self::SCALE) === 0 ? '0' : bcdiv((string) $x['value']['score'], $x['value']['max'], self::SCALE);
            $shares[] = $share;
            $threshold = $x['pass'] !== null && bccomp($x['value']['max'], '0', self::SCALE) > 0 ? bcdiv($x['pass'], $x['value']['max'], self::SCALE) : $percent;
            if (bccomp($share, $threshold, self::SCALE) >= 0) {
                $passed++;
            }
        }
        $desc = $shares;
        usort($desc, static fn (string $a, string $b): int => bccomp($b, $a, self::SCALE));
        $asc = array_reverse($desc);
        $count = count($shares);
        $n = max(1, (int) ($arg ?? '1'));
        $mean = static fn (array $list): string => $list === [] ? '0' : bcdiv(array_reduce($list, static fn (string $c, string $v): string => bcadd($c, $v, self::SCALE), '0'), (string) count($list), self::SCALE);
        $median = static function (array $sorted): string {
            $c = count($sorted);

            return $c === 0 ? '0' : ($c % 2 === 1 ? $sorted[intdiv($c, 2)] : bcdiv(bcadd($sorted[$c / 2 - 1], $sorted[$c / 2], self::SCALE), '2', self::SCALE));
        };
        $percentile = static function (array $sorted, string $k): string {
            $c = count($sorted);
            $rank = bcmul($k, (string) ($c - 1), self::SCALE);
            $low = (int) bcadd($rank, '0', 0);
            $high = min($c - 1, $low + 1);
            $frac = bcsub($rank, (string) $low, self::SCALE);

            return bcadd($sorted[$low], bcmul($frac, bcsub($sorted[$high], $sorted[$low], self::SCALE), self::SCALE), self::SCALE);
        };
        $float = static fn (float $v): string => number_format(max(0.0, $v), 8, '.', '');
        $matches = static function (string $share) use ($params): bool {
            $v = bcmul($share, '100', self::SCALE);
            $c = bccomp($v, (string) ($params['value'] ?? '0'), self::SCALE);

            return match ($params['op'] ?? '>=') {
                '>' => $c > 0, '<=' => $c <= 0, '<' => $c < 0, '=' => $c === 0, '<>' => $c !== 0, default => $c >= 0,
            };
        };
        $chosen = array_values(array_filter($shares, $matches));
        $chosenItems = [];
        $allMax = '0';
        foreach ($included as $i => $x) {
            $allMax = bcadd($allMax, $x['value']['max'], self::SCALE);
            if ($matches($shares[$i])) {
                $chosenItems[] = $x;
            }
        }
        $allMax = bccomp($allMax, '0', self::SCALE) === 0 ? '1' : $allMax;
        $result = static function (string $key) use ($params, $mean, $median, $shares, $desc, $asc, $included): string {
            return match ($params[$key] ?? ($key === 'then' ? 'average' : 'min')) {
                'max' => $desc[0],
                'min' => end($desc),
                'sum' => self::sumShare($included),
                'median' => $median($asc),
                'value' => bcdiv((string) ($params[$key.'_value'] ?? '0'), '100', self::SCALE),
                default => $mean($shares),
            };
        };

        return match ($function) {
            PlanFunction::Sum => self::sumShare($included),
            PlanFunction::Average, PlanFunction::RoundUpAverage, PlanFunction::Round, PlanFunction::RoundUp, PlanFunction::RoundDown,
            PlanFunction::Int, PlanFunction::Trunc, PlanFunction::Ceiling, PlanFunction::Floor, PlanFunction::MRound => $mean($shares),
            PlanFunction::Sqrt => bcsqrt($mean($shares), self::SCALE),
            PlanFunction::Power => $float(((float) $mean($shares)) ** ((float) ($arg ?? '2'))),
            PlanFunction::Product => array_reduce($shares, static fn (string $c, string $v): string => bcmul($c, $v, self::SCALE), '1'),
            PlanFunction::SumProduct => self::weightedShare($included),
            PlanFunction::Max => $desc[0],
            PlanFunction::Min => $desc[$count - 1],
            PlanFunction::Median => $median($asc),
            PlanFunction::Mode => self::mode($desc) ?? $mean($shares),
            PlanFunction::Large => $desc[min($n, $count) - 1],
            PlanFunction::Small => $asc[min($n, $count) - 1],
            PlanFunction::GeoMean => in_array(0, array_map(static fn (string $v): int => bccomp($v, '0', self::SCALE), $shares), true)
                ? '0'
                : $float(exp(array_sum(array_map(static fn (string $v): float => log((float) $v), $shares)) / $count)),
            PlanFunction::HarMean => in_array(0, array_map(static fn (string $v): int => bccomp($v, '0', self::SCALE), $shares), true)
                ? '0'
                : $float($count / array_sum(array_map(static fn (string $v): float => 1 / (float) $v, $shares))),
            PlanFunction::TrimMean => $mean(array_slice($asc, intdiv(intdiv((int) floor($count * (float) ($arg ?? '20') / 100), 2) * 2, 2), $count - intdiv((int) floor($count * (float) ($arg ?? '20') / 100), 2) * 2)),
            PlanFunction::Percentile => $percentile($asc, bcdiv($arg ?? '50', '100', self::SCALE)),
            PlanFunction::Quartile => $percentile($asc, bcdiv($arg ?? '2', '4', self::SCALE)),
            PlanFunction::Count => bcdiv((string) $count, (string) max(1, $children), self::SCALE),
            PlanFunction::BestOf => $mean(array_slice($desc, 0, min($n, $count))),
            PlanFunction::DropLowest => $mean(array_slice($desc, 0, max(1, $count - $n))),
            PlanFunction::IfAverage => $matches($mean($shares)) ? $result('then') : $result('else'),
            PlanFunction::AndAll => count($chosen) === $count ? $result('then') : $result('else'),
            PlanFunction::OrAny => $chosen !== [] ? $result('then') : $result('else'),
            PlanFunction::CountIf => bcdiv((string) count($chosen), (string) $count, self::SCALE),
            PlanFunction::SumIf => bcdiv(
                array_reduce($chosenItems, static fn (string $c, array $x): string => bcadd($c, (string) $x['value']['score'], self::SCALE), '0'),
                $allMax,
                self::SCALE,
            ),
            PlanFunction::AverageIf => $mean($chosen),
            PlanFunction::MaxIfs => $chosen === [] ? '0' : self::extreme($chosen, true),
            PlanFunction::MinIfs => $chosen === [] ? '0' : self::extreme($chosen, false),
            PlanFunction::PassRatio => bcdiv((string) $passed, (string) $count, self::SCALE),
            PlanFunction::AverageIfAllPass => $passed === $count ? $mean($shares) : $desc[$count - 1],
        };
    }

    /** @param  list<string>  $list */
    private static function extreme(array $list, bool $highest): string
    {
        $best = $list[0];
        foreach ($list as $v) {
            if (($highest && bccomp($v, $best, self::SCALE) > 0) || (! $highest && bccomp($v, $best, self::SCALE) < 0)) {
                $best = $v;
            }
        }

        return $best;
    }

    /** MODE.SNGL: the most frequent share (to 4 places); a tie goes to the higher one; all different → null. @param  list<string>  $desc */
    private static function mode(array $desc): ?string
    {
        $counts = [];
        foreach ($desc as $v) {
            $key = bcadd($v, '0', 4);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        $top = max($counts);
        if ($top < 2) {
            return null;
        }

        return (string) array_search($top, $counts, true);
    }

    /** The rounding functions round the mark itself (ROUND / ROUNDUP / ROUNDDOWN / INT / TRUNC by digits, CEILING / FLOOR / MROUND by step). */
    private static function functionRound(PlanFunction $function, ?string $arg, string $score): string
    {
        $digits = (int) ($arg ?? '0');
        $step = $arg === null || bccomp($arg, '0', 2) <= 0 ? '1' : $arg;
        $down = static fn (string $v, int $d): string => bcadd($v, '0', $d);
        $up = static function (string $v, int $d) use ($down): string {
            $t = $down($v, $d);

            return bccomp($t, $v, self::SCALE) < 0 ? bcadd($t, $d === 0 ? '1' : '0.'.str_repeat('0', $d - 1).'1', $d) : $t;
        };
        $multiple = static function (string $v, string $s, string $how) use ($down): string {
            $q = bcdiv($v, $s, self::SCALE);
            $whole = $down($q, 0);
            $q = match ($how) {
                'up' => bccomp($whole, $q, self::SCALE) < 0 ? bcadd($whole, '1', 0) : $whole,
                'down' => $whole,
                default => $down(bcadd($q, '0.5', self::SCALE), 0),
            };

            return bcmul($q, $s, self::SCALE);
        };

        return match ($function) {
            PlanFunction::RoundUpAverage => $up($score, 0),
            PlanFunction::Round => self::round($score, $digits),
            PlanFunction::RoundUp => $up($score, $digits),
            PlanFunction::RoundDown, PlanFunction::Trunc => $down($score, $digits),
            PlanFunction::Int => $down($score, 0),
            PlanFunction::Ceiling => $multiple($score, $step, 'up'),
            PlanFunction::Floor => $multiple($score, $step, 'down'),
            PlanFunction::MRound => $multiple($score, $step, 'near'),
            default => $score,
        };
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
