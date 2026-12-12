<?php

namespace Tests\Support\Grading;

/**
 * Independent reference implementation of the grading rules (docs/quality/05-grading), used to check the production
 * engine (GradeCalculator, DecisionAllocator, ExamExemption, ResultRounding). It shares no code with them: exact
 * rationals over native integers (no bcmath, no floats), written from the accepted decisions, not from the engine:
 *
 * - DEC-062: term average = mean of its monthly exams; coursework = mean(term 1, mid-year, term 2).
 * - DEC-069: final mark = mean(coursework, final exam); decision budget per student, nearest-to-pass first, only
 *   what makes a subject pass, skipped when it does not fit; never to a subject failed on its own component.
 * - DEC-078: ranked subjects first; marks only when they improve the student's verdict (0 failed = pass,
 *   1–2 = resit, 3+ = fail; an incomplete subject = no allocation).
 * - DEC-007 / DEC-080: half-up rounding; every computed node rounded to the plan's decimals.
 * - DEC-080: individual exemption = coursework > 89 %; general = every subject final > 75 % and average > 90.
 *
 * Numbers are [numerator, denominator] pairs with denominator > 0, kept reduced.
 */
final class GradingOracle
{
    /** @return array{0: int, 1: int} */
    public static function q(int $num, int $den = 1): array
    {
        if ($den < 0) {
            [$num, $den] = [-$num, -$den];
        }
        $g = self::gcd(abs($num), $den);

        return [intdiv($num, $g), intdiv($den, $g)];
    }

    /** "53.34" / "-2.5" / "7" → exact rational. */
    public static function parse(string $decimal): array
    {
        $negative = str_starts_with($decimal, '-');
        $decimal = ltrim($decimal, '-+');
        [$whole, $frac] = array_pad(explode('.', $decimal, 2), 2, '');
        $den = 10 ** strlen($frac);
        $num = (int) $whole * $den + ($frac === '' ? 0 : (int) $frac);

        return self::q($negative ? -$num : $num, $den);
    }

    public static function add(array $a, array $b): array
    {
        return self::q($a[0] * $b[1] + $b[0] * $a[1], $a[1] * $b[1]);
    }

    public static function sub(array $a, array $b): array
    {
        return self::add($a, [-$b[0], $b[1]]);
    }

    public static function mulInt(array $a, int $k): array
    {
        return self::q($a[0] * $k, $a[1]);
    }

    public static function divInt(array $a, int $k): array
    {
        return self::q($a[0], $a[1] * $k);
    }

    public static function cmp(array $a, array $b): int
    {
        return $a[0] * $b[1] <=> $b[0] * $a[1];
    }

    /** Half-up to $decimals places of a non-negative rational: floor(x·10^d + 1/2) / 10^d. */
    public static function roundHalfUp(array $x, int $decimals): array
    {
        $scale = 10 ** $decimals;
        $n = $x[0] * $scale * 2 + $x[1];
        $d = $x[1] * 2;
        $units = intdiv($n, $d); // n, d > 0 → floor

        return self::q($units, $scale);
    }

    /** Fixed-point text with exactly $decimals places (the engine's string form). */
    public static function format(array $x, int $decimals): string
    {
        $scale = 10 ** $decimals;
        $units = intdiv($x[0] * $scale, $x[1]);
        if ($x[0] * $scale % $x[1] !== 0) {
            throw new \LogicException('format() expects a value already rounded to '.$decimals.' places');
        }
        $sign = $units < 0 ? '-' : '';
        $units = abs($units);
        if ($decimals === 0) {
            return $sign.$units;
        }

        return $sign.intdiv($units, $scale).'.'.str_pad((string) ($units % $scale), $decimals, '0', STR_PAD_LEFT);
    }

    /**
     * A mark node: state ok|absent|excused|missing and its score (null when excused / missing).
     *
     * @param  array{state: string, score: ?string}  $mark  raw entered mark
     * @return array{state: string, score: ?array{0:int,1:int}}
     */
    public static function leaf(array $mark, int $decimals): array
    {
        return match ($mark['state']) {
            'scored' => ['state' => 'ok', 'score' => self::roundHalfUp(self::parse((string) $mark['score']), $decimals)],
            'absent' => ['state' => 'absent', 'score' => self::q(0)],
            'excused' => ['state' => 'excused', 'score' => null],
            default => ['state' => 'missing', 'score' => null],
        };
    }

    /**
     * Mean of nodes that all have maximum 100 (the DEC-062 template): a missing required input makes the result
     * missing; excused inputs are left out and the rest prorated; all left out → excused (if any) else missing;
     * all counted inputs absent → absent.
     *
     * @param  list<array{state: string, score: ?array}>  $inputs
     * @return array{state: string, score: ?array}
     */
    public static function mean(array $inputs, int $decimals): array
    {
        $counted = [];
        $excused = false;
        foreach ($inputs as $in) {
            if ($in['state'] === 'missing') {
                return ['state' => 'missing', 'score' => null];
            }
            if ($in['state'] === 'excused') {
                $excused = true;

                continue;
            }
            $counted[] = $in;
        }
        if ($counted === []) {
            return ['state' => $excused ? 'excused' : 'missing', 'score' => null];
        }
        $sum = self::q(0);
        $allAbsent = true;
        foreach ($counted as $in) {
            $sum = self::add($sum, $in['score']);
            $allAbsent = $allAbsent && $in['state'] === 'absent';
        }

        return ['state' => $allAbsent ? 'absent' : 'ok', 'score' => self::roundHalfUp(self::divInt($sum, count($counted)), $decimals)];
    }

    /**
     * The whole DEC-062 subject: months per term, mid-year, final exam; adjustments; pass mark.
     *
     * @param  list<array{state: string, score: ?string}>  $term1
     * @param  list<array{state: string, score: ?string}>  $term2
     * @param  list<array{capped: bool, amount: string}>  $adjustments
     * @return array{t1: array, t2: array, cw: array, final: array, raw: ?string, finalScore: ?string, status: string}
     */
    public static function subject(array $term1, array $mid, array $term2, array $fin, int $decimals, string $pass, ?string $decisionCap, array $adjustments): array
    {
        $t1 = self::mean(array_map(static fn (array $m): array => self::leaf($m, $decimals), $term1), $decimals);
        $t2 = self::mean(array_map(static fn (array $m): array => self::leaf($m, $decimals), $term2), $decimals);
        $cw = self::mean([$t1, self::leaf($mid, $decimals), $t2], $decimals);
        $final = self::mean([$cw, self::leaf($fin, $decimals)], $decimals);

        $out = ['t1' => $t1, 't2' => $t2, 'cw' => $cw, 'final' => $final, 'raw' => null, 'finalScore' => null, 'status' => 'incomplete'];
        if (in_array($final['state'], ['missing', 'excused'], true)) {
            return $out;
        }
        $out['raw'] = self::format($final['score'], $decimals);

        $capped = self::q(0);
        $other = self::q(0);
        foreach ($adjustments as $a) {
            if ($a['capped']) {
                $capped = self::add($capped, self::parse($a['amount']));
            } else {
                $other = self::add($other, self::parse($a['amount']));
            }
        }
        if ($decisionCap !== null && self::cmp($capped, self::parse($decisionCap)) > 0) {
            $capped = self::parse($decisionCap);
        }
        $value = self::add($final['score'], self::add($capped, $other));
        $hundred = self::q(100);
        if (self::cmp($value, self::q(0)) < 0) {
            $value = self::q(0);
        }
        if (self::cmp($value, $hundred) > 0) {
            $value = $hundred;
        }
        $value = self::roundHalfUp($value, $decimals);
        $out['finalScore'] = self::format($value, $decimals);
        $passMark = self::roundHalfUp(self::parse($pass), $decimals);
        $out['status'] = $final['state'] === 'absent' ? 'absent' : (self::cmp($value, $passMark) >= 0 ? 'passed' : 'failed');

        return $out;
    }

    /**
     * DEC-069 + DEC-078 greedy allocation, in hundredths.
     *
     * @param  list<array{subject_id: int, final: ?string, pass: string, component_failed: bool, rank?: int}>  $subjects
     * @return array<int, string>
     */
    public static function allocate(array $subjects, string $budget, bool $ranked = true): array
    {
        $cents = static fn (string $v): int => (int) round(((float) $v) * 100); // inputs have ≤ 2 places
        $queue = [];
        foreach ($subjects as $s) {
            if ($s['final'] === null || $s['component_failed']) {
                continue;
            }
            $need = $cents($s['pass']) - $cents($s['final']);
            if ($need <= 0) {
                continue;
            }
            $queue[] = [$ranked && isset($s['rank']) ? $s['rank'] : ($ranked ? PHP_INT_MAX : 0), $need, $s['subject_id']];
        }
        sort($queue);
        $left = $cents($budget);
        $given = [];
        foreach ($queue as [$rank, $need, $id]) {
            if ($need <= $left) {
                $given[$id] = sprintf('%d.%02d', intdiv($need, 100), $need % 100);
                $left -= $need;
            }
        }

        return $given;
    }

    /** DEC-078: 0 failed = 1 (pass), 1–2 = 2 (resit), 3+ = 3 (fail). */
    public static function verdict(int $failed): int
    {
        return $failed <= 0 ? 1 : ($failed <= 2 ? 2 : 3);
    }

    /**
     * @param  list<array{subject_id: int, final: ?string, pass: string, component_failed: bool, rank?: int, incomplete?: bool}>  $subjects
     * @return array<int, string>
     */
    public static function allocateForVerdict(array $subjects, string $budget): array
    {
        $failed = 0;
        foreach ($subjects as $s) {
            if (($s['incomplete'] ?? false) === true) {
                return [];
            }
            if ($s['final'] !== null && ($s['component_failed'] || self::cmp(self::parse($s['final']), self::parse($s['pass'])) < 0)) {
                $failed++;
            }
        }
        foreach ([true, false] as $ranked) {
            $given = self::allocate($subjects, $budget, $ranked);
            if ($given !== [] && self::verdict($failed - count($given)) < self::verdict($failed)) {
                return $given;
            }
        }

        return [];
    }

    private static function gcd(int $a, int $b): int
    {
        while ($b !== 0) {
            [$a, $b] = [$b, $a % $b];
        }

        return $a === 0 ? 1 : $a;
    }
}
