<?php

namespace Tests\Unit\Domain\Grading;

use App\Domain\Exams\Data\PlanItemSnapshot;
use App\Domain\Exams\ValueObjects\DeliveryMode;
use App\Domain\Exams\ValueObjects\PlanAggregation;
use App\Domain\Exams\ValueObjects\PlanItemKind;
use App\Domain\Grading\Data\CalcAdjustment;
use App\Domain\Grading\Data\CalcSettings;
use App\Domain\Grading\Data\Mark;
use App\Domain\Grading\Services\DecisionAllocator;
use App\Domain\Grading\Services\ExamExemption;
use App\Domain\Grading\Services\GradeCalculator;
use App\Domain\Grading\ValueObjects\AdjustmentType;
use App\Domain\Grading\ValueObjects\MarkState;
use App\Domain\Results\Support\ResultRounding;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\Grading\GradingOracle as O;

/**
 * QA Phase 06 (docs/quality/05-grading): the grading engine against an independent oracle, over seeded random
 * cases plus fixed boundary cases. A mismatch message carries the seed and case number to replay it.
 */
final class GradingOracleTest extends TestCase
{
    private const SEED = 20261211;

    private const CASES = 4000;

    /** @return array{items: list<PlanItemSnapshot>, t1: list<int>, mid: int, t2: list<int>, fin: int, ids: array<string,int>} */
    private static function template(int $months): array
    {
        $id = 0;
        $items = [];
        $entered = static function (?int $parent) use (&$id, &$items): int {
            $id++;
            $items[] = new PlanItemSnapshot($id, 1, $parent, PlanItemKind::Exam, "e{$id}", null, null, DeliveryMode::Theory, null, '100.00', null, $id);

            return $id;
        };
        $computed = static function (?int $parent, array $sources, bool $final = false) use (&$id, &$items): int {
            $id++;
            $items[] = new PlanItemSnapshot($id, 1, $parent, PlanItemKind::Group, "c{$id}", null, null, null, PlanAggregation::Mean, null, null, $id, sources: $sources, isFinal: $final);

            return $id;
        };
        $heading = static function () use (&$id, &$items): int {
            $id++;
            $items[] = new PlanItemSnapshot($id, 1, null, PlanItemKind::Group, "h{$id}", null, null, null, null, null, null, $id);

            return $id;
        };

        $h1 = $heading();
        $t1 = [];
        for ($m = 0; $m < $months; $m++) {
            $t1[] = $entered($h1);
        }
        $avg1 = $computed($h1, $t1);
        $mid = $entered(null);
        $h2 = $heading();
        $t2 = [];
        for ($m = 0; $m < $months; $m++) {
            $t2[] = $entered($h2);
        }
        $avg2 = $computed($h2, $t2);
        $cw = $computed(null, [$avg1, $mid, $avg2]);
        $fin = $entered(null);
        $final = $computed(null, [$cw, $fin], true);

        return ['items' => $items, 't1' => $t1, 'mid' => $mid, 't2' => $t2, 'fin' => $fin, 'ids' => ['avg1' => $avg1, 'avg2' => $avg2, 'cw' => $cw, 'final' => $final]];
    }

    /** @return array{state: string, score: ?string} */
    private static function randomMark(): array
    {
        $r = mt_rand(1, 100);
        if ($r <= 4) {
            return ['state' => 'absent', 'score' => null];
        }
        if ($r <= 7) {
            return ['state' => 'excused', 'score' => null];
        }
        if ($r <= 9) {
            return ['state' => 'missing', 'score' => null];
        }
        $boundary = ['0', '100', '49.5', '49.99', '50', '50.01', '0.5', '99.99', '89.5', '75.5', '33.33', '66.67'];
        if ($r <= 20) {
            return ['state' => 'scored', 'score' => $boundary[array_rand($boundary)]];
        }
        if ($r <= 60) {
            return ['state' => 'scored', 'score' => (string) mt_rand(0, 100)];
        }
        $cents = mt_rand(0, 10000);

        return ['state' => 'scored', 'score' => sprintf('%d.%02d', intdiv($cents, 100), $cents % 100)];
    }

    /** The equivalence class of a generated mark (combinatorial coverage). */
    private static function markClass(array $m): string
    {
        if ($m['state'] !== 'scored') {
            return $m['state'];
        }
        if (in_array($m['score'], ['0', '100', '49.5', '49.99', '50', '50.01', '0.5', '99.99', '89.5', '75.5', '33.33', '66.67'], true)) {
            return 'boundary';
        }

        return str_contains((string) $m['score'], '.') ? 'decimal' : 'integer';
    }

    /**
     * Share of all value combinations of every `$t` factors reached by the cases (t = 2: pairwise, 3: three-way).
     *
     * @param  array<string, list<string>>  $levels  factor → its levels
     * @param  list<array<string, string>>  $cases
     * @return array{covered: int, total: int}
     */
    private static function tWayCoverage(array $levels, array $cases, int $t): array
    {
        $names = array_keys($levels);
        $groups = [[]];
        foreach ($names as $name) {
            foreach ($groups as $g) {
                if (count($g) < $t) {
                    $groups[] = [...$g, $name];
                }
            }
        }
        $groups = array_values(array_filter($groups, static fn (array $g): bool => count($g) === $t));
        $covered = 0;
        $total = 0;
        foreach ($groups as $group) {
            $total += array_product(array_map(static fn (string $f): int => count($levels[$f]), $group));
            $seen = [];
            foreach ($cases as $c) {
                $seen[implode('|', array_map(static fn (string $f): string => $c[$f], $group))] = true;
            }
            $covered += count($seen);
        }

        return ['covered' => $covered, 'total' => $total];
    }

    private static function toMark(array $m): Mark
    {
        return new Mark(MarkState::from($m['state']), $m['score']);
    }

    private static function nodeScore(array $node, int $decimals): ?string
    {
        return $node['score'] === null ? null : O::format($node['score'], $decimals);
    }

    #[Test]
    public function the_dec_062_subject_matches_the_oracle_on_random_and_boundary_cases(): void
    {
        mt_srand(self::SEED);
        $statuses = [];
        $factors = [];
        for ($case = 1; $case <= self::CASES; $case++) {
            $months = mt_rand(1, 4);
            $decimals = [0, 0, 1, 2, 2][mt_rand(0, 4)];
            $tree = self::template($months);
            $t1 = array_map(static fn (): array => self::randomMark(), $tree['t1']);
            $t2 = array_map(static fn (): array => self::randomMark(), $tree['t2']);
            $mid = self::randomMark();
            $fin = self::randomMark();
            if (mt_rand(1, 40) === 1) {
                // Whole subject absent (or absent + excused): the only way to reach the «absent» outcome.
                $gone = static fn (): array => ['state' => mt_rand(0, 3) === 0 ? 'excused' : 'absent', 'score' => null];
                $t1 = array_map($gone, $t1);
                $t2 = array_map($gone, $t2);
                $mid = $gone();
                $fin = ['state' => 'absent', 'score' => null];
            }
            $pass = ['50.00', '50', '60.00', '49.50'][mt_rand(0, 3)];
            $cap = [null, '5', '5.00', '10'][mt_rand(0, 3)];
            $adjustments = [];
            $calcAdjustments = [];
            for ($a = mt_rand(0, 3); $a > 0; $a--) {
                $capped = mt_rand(0, 1) === 1;
                $amount = $capped ? (string) mt_rand(1, 7) : sprintf('%s%d.%02d', mt_rand(0, 4) === 0 ? '-' : '', mt_rand(0, 3), mt_rand(0, 99));
                $adjustments[] = ['capped' => $capped, 'amount' => $amount];
                $calcAdjustments[] = new CalcAdjustment(count($calcAdjustments) + 1, $capped ? AdjustmentType::Decision : AdjustmentType::Authorized, $amount);
            }

            $marks = [$tree['mid'] => self::toMark($mid), $tree['fin'] => self::toMark($fin)];
            foreach ($tree['t1'] as $i => $leafId) {
                $marks[$leafId] = self::toMark($t1[$i]);
            }
            foreach ($tree['t2'] as $i => $leafId) {
                $marks[$leafId] = self::toMark($t2[$i]);
            }

            $engine = GradeCalculator::calculate($tree['items'], $marks, new CalcSettings($pass, '50.00', $decimals, $cap), $calcAdjustments);
            $oracle = O::subject($t1, $mid, $t2, $fin, $decimals, $pass, $cap, $adjustments);
            $nodes = [];
            foreach ($engine->trace['nodes'] as $n) {
                $nodes[$n['id']] = $n;
            }

            $where = sprintf('seed %d case %d (months %d, decimals %d, pass %s, cap %s)', self::SEED, $case, $months, $decimals, $pass, $cap ?? 'none');
            $this->assertSame(self::nodeScore($oracle['t1'], $decimals), $nodes[$tree['ids']['avg1']]['score'], "term 1 average — {$where}");
            $this->assertSame(self::nodeScore($oracle['t2'], $decimals), $nodes[$tree['ids']['avg2']]['score'], "term 2 average — {$where}");
            $this->assertSame(self::nodeScore($oracle['cw'], $decimals), $nodes[$tree['ids']['cw']]['score'], "coursework — {$where}");
            $this->assertSame($oracle['raw'], $engine->rawScore, "raw final mark — {$where}");
            $this->assertSame($oracle['finalScore'], $engine->finalScore, "final mark after adjustments — {$where}");
            $this->assertSame($oracle['status'], strtolower($engine->status->name), "status — {$where}");
            $statuses[$oracle['status']] = ($statuses[$oracle['status']] ?? 0) + 1;
            $factors[] = [
                'months' => (string) $months, 'decimals' => (string) $decimals, 'pass' => $pass, 'cap' => $cap ?? 'none',
                'mid' => self::markClass($mid), 'fin' => self::markClass($fin), 'adjustments' => (string) count($adjustments),
            ];
        }

        // The random walk must actually reach every outcome, or it proves little.
        foreach (['passed', 'failed', 'absent', 'incomplete'] as $status) {
            $this->assertGreaterThan(20, $statuses[$status] ?? 0, "too few «{$status}» cases in the walk");
        }

        // Combinatorial coverage of the walk (QA GATE 4): every pair of factor values, and most triples, are reached.
        $classes = ['absent', 'excused', 'missing', 'boundary', 'integer', 'decimal'];
        $levels = [
            'months' => ['1', '2', '3', '4'], 'decimals' => ['0', '1', '2'], 'pass' => ['50.00', '50', '60.00', '49.50'],
            'cap' => ['none', '5', '5.00', '10'], 'mid' => $classes, 'fin' => $classes, 'adjustments' => ['0', '1', '2', '3'],
        ];
        $pairs = self::tWayCoverage($levels, $factors, 2);
        $triples = self::tWayCoverage($levels, $factors, 3);
        if (($out = getenv('QA_COVERAGE_OUT')) !== false && $out !== '') {
            file_put_contents($out, (string) json_encode([
                'cases' => count($factors), 'full_product' => array_product(array_map('count', $levels)),
                'pairwise' => $pairs, 'three_way' => $triples, 'outcomes' => $statuses,
            ], JSON_PRETTY_PRINT));
        }
        $this->assertSame($pairs['total'], $pairs['covered'], 'pairwise coverage of the oracle walk below 100%');
        $this->assertGreaterThanOrEqual(0.9, $triples['covered'] / $triples['total'], 'three-way coverage of the oracle walk below 90%');
    }

    #[Test]
    public function boundary_cases_of_the_dec_069_final_mark(): void
    {
        $tree = self::template(1);
        $calc = static function (string $m1, string $mid, string $m2, string $fin, int $decimals, array $adjustments = [], ?string $cap = null) use ($tree): array {
            $s = static fn (string $v): Mark => new Mark(MarkState::Scored, $v);
            $result = GradeCalculator::calculate(
                $tree['items'],
                [$tree['t1'][0] => $s($m1), $tree['mid'] => $s($mid), $tree['t2'][0] => $s($m2), $tree['fin'] => $s($fin)],
                new CalcSettings('50.00', '50.00', $decimals, $cap),
                $adjustments,
            );

            return [$result->finalScore, strtolower($result->status->name)];
        };

        // (50+50+50)/3 = 50, (50+50)/2 = 50 → exactly the pass mark passes.
        $this->assertSame(['50', 'passed'], $calc('50', '50', '50', '50', 0));
        // cw = 49.67 → 50 (integer plan, DEC-080), (50+49)/2 = 49.5 → 50: per-node rounding passes it.
        $this->assertSame(['50', 'passed'], $calc('49', '50', '50', '49', 0));
        // Same marks to two places: cw 49.67, (49.67+49)/2 = 49.335 → 49.34: failed.
        $this->assertSame(['49.34', 'failed'], $calc('49', '50', '50', '49', 2));
        // Zero everywhere = scored zero, not absent.
        $this->assertSame(['0', 'failed'], $calc('0', '0', '0', '0', 0));
        $this->assertSame(['100', 'passed'], $calc('100', '100', '100', '100', 0));
        // A decision mark of 7 against a cap of 5: 45 + 5 = 50.
        $this->assertSame(['50', 'passed'], $calc('45', '45', '45', '45', 0, [new CalcAdjustment(1, AdjustmentType::Decision, '7')], '5'));
        // Adjustments never push past the maximum or below zero.
        $this->assertSame(['100', 'passed'], $calc('99', '99', '99', '99', 0, [new CalcAdjustment(1, AdjustmentType::Authorized, '5')]));
        $this->assertSame(['0', 'failed'], $calc('1', '1', '1', '1', 0, [new CalcAdjustment(1, AdjustmentType::Administrative, '-9')]));
    }

    #[Test]
    public function the_decision_allocator_matches_the_oracle(): void
    {
        mt_srand(self::SEED + 1);
        for ($case = 1; $case <= self::CASES; $case++) {
            $subjects = [];
            for ($id = 1, $n = mt_rand(1, 12); $id <= $n; $id++) {
                $final = mt_rand(0, 9) === 0 ? null : (string) mt_rand(30, 70);
                $subject = ['subject_id' => $id, 'final' => $final, 'pass' => '50', 'component_failed' => mt_rand(0, 14) === 0];
                if (mt_rand(0, 2) === 0) {
                    $subject['rank'] = mt_rand(0, 2);
                }
                if ($final === null && mt_rand(0, 1) === 1) {
                    $subject['incomplete'] = true;
                }
                $subjects[] = $subject;
            }
            $budget = ['5', '5.00', '0', '10', '2.50'][mt_rand(0, 4)];
            $where = sprintf('seed %d case %d', self::SEED + 1, $case);

            $given = DecisionAllocator::allocate($subjects, $budget);
            $this->assertSame(O::allocate($subjects, $budget), $given, "allocate — {$where}");
            $this->assertSame(O::allocateForVerdict($subjects, $budget), DecisionAllocator::allocateForVerdict($subjects, $budget), "allocateForVerdict — {$where}");

            // Invariants that hold whatever the order: within budget, exact need, never to a passed/component-failed subject.
            $spent = O::q(0);
            $byId = array_column($subjects, null, 'subject_id');
            foreach ($given as $id => $amount) {
                $spent = O::add($spent, O::parse($amount));
                $this->assertFalse($byId[$id]['component_failed'], $where);
                $this->assertSame(0, O::cmp(O::add(O::parse((string) $byId[$id]['final']), O::parse($amount)), O::parse('50')), $where);
            }
            $this->assertLessThanOrEqual(0, O::cmp($spent, O::parse($budget)), $where);
        }
    }

    #[Test]
    public function exemption_labels_use_strictly_above(): void
    {
        $this->assertFalse(ExamExemption::individual('89'));
        $this->assertFalse(ExamExemption::individual('89.00'));
        $this->assertTrue(ExamExemption::individual('89.01'));
        $this->assertTrue(ExamExemption::individual('45', '50'), '45 of 50 = 90 %');
        $this->assertFalse(ExamExemption::individual(null));

        $all76 = [['final' => '76', 'max' => '100'], ['final' => '95', 'max' => '100']];
        $this->assertTrue(ExamExemption::general($all76, '90.01'));
        $this->assertFalse(ExamExemption::general($all76, '90'), 'average must be above 90');
        $this->assertFalse(ExamExemption::general([['final' => '75', 'max' => '100'], ['final' => '100', 'max' => '100']], '95'), '75 is not above 75');
        $this->assertFalse(ExamExemption::general([['final' => null, 'max' => '100']], '95'));
        $this->assertFalse(ExamExemption::general([], '95'));
    }

    #[Test]
    public function result_rounding_matches_the_oracle(): void
    {
        mt_srand(self::SEED + 2);
        for ($case = 1; $case <= self::CASES; $case++) {
            $terms = [];
            $expected = O::q(0);
            for ($i = mt_rand(1, 5); $i > 0; $i--) {
                $max = (string) [100, 50, 40, 60, 20][mt_rand(0, 4)];
                $scoreCents = mt_rand(0, (int) $max * 100);
                $score = sprintf('%d.%02d', intdiv($scoreCents, 100), $scoreCents % 100);
                $weight = mt_rand(0, 100);
                $terms[] = ['score' => $score, 'max' => $max, 'weight' => $weight];
                $expected = O::add($expected, O::divInt(O::mulInt(O::parse($score), $weight), (int) $max));
            }
            $this->assertSame(O::format(O::roundHalfUp($expected, 2), 2), ResultRounding::weightedPercentage($terms), "weightedPercentage seed case {$case}");

            $values = array_map(static fn (array $t): string => $t['score'], $terms);
            $sum = O::q(0);
            foreach ($values as $v) {
                $sum = O::add($sum, O::parse($v));
            }
            $this->assertSame(O::format(O::roundHalfUp(O::divInt($sum, count($values)), 2), 2), ResultRounding::mean($values), "mean case {$case}");
        }
        $this->assertSame('50.00', ResultRounding::mean(['49.99', '50.00']), '49.995 rounds half-up');
    }
}
