<?php

namespace App\Domain\Grading\Services;

use App\Domain\Grading\Data\ScoredSubject;
use App\Domain\Grading\ValueObjects\SubjectResultStatus;

/**
 * «نتيجة الطالب» (owner's request, 2026-12-05): a student's standing from the current subject results.
 *
 * - Counted subjects are those with a final mark (an exemption that leaves the subject out, or an incomplete result,
 *   has none and is not counted).
 * - Total = the sum of the counted final marks, out of the sum of their maximums.
 * - Average = the mean of each counted subject's share of its own maximum, as a percentage (subjects with different
 *   maximums weigh the same), rounded half-up to two decimals.
 * - Failed subjects = failed or absent (an absent student did not pass).
 * - Rank = competition ranking on the average, highest first (1, 1, 3); students without an average are not ranked.
 *
 * The overall promotion decision (how many failed subjects still allow moving up) is HOLD H2 and is not decided here.
 */
final class StudentStanding
{
    private const SCALE = 6;

    /**
     * @param  list<ScoredSubject>  $subjects
     * @return array{total: ?string, max_total: ?string, average: ?string, counted: int, failed: list<int>}
     */
    public static function summarize(array $subjects): array
    {
        $total = '0';
        $maxTotal = '0';
        $shares = '0';
        $counted = 0;
        $failed = [];
        foreach ($subjects as $s) {
            if ($s->status === SubjectResultStatus::Failed || $s->status === SubjectResultStatus::Absent) {
                $failed[] = $s->subjectId;
            }
            if ($s->finalScore === null || bccomp($s->maxScore, '0', self::SCALE) <= 0) {
                continue;
            }
            $counted++;
            $total = bcadd($total, $s->finalScore, self::SCALE);
            $maxTotal = bcadd($maxTotal, $s->maxScore, self::SCALE);
            $shares = bcadd($shares, bcdiv(bcmul($s->finalScore, '100', self::SCALE), $s->maxScore, self::SCALE), self::SCALE);
        }

        return [
            'total' => $counted === 0 ? null : self::round($total),
            'max_total' => $counted === 0 ? null : self::round($maxTotal),
            'average' => $counted === 0 ? null : self::round(bcdiv($shares, (string) $counted, self::SCALE)),
            'counted' => $counted,
            'failed' => $failed,
        ];
    }

    /**
     * @param  array<int, ?string>  $averages  student key → average (null = not ranked)
     * @return array<int, int> student key → rank (1 = highest; equal averages share a rank)
     */
    public static function ranks(array $averages): array
    {
        $ranked = array_filter($averages, static fn (?string $a): bool => $a !== null);
        uasort($ranked, static fn (string $a, string $b): int => bccomp($b, $a, 2));
        $out = [];
        $position = 0;
        $rank = 0;
        $previous = null;
        foreach ($ranked as $key => $average) {
            $position++;
            if ($previous === null || bccomp($average, $previous, 2) !== 0) {
                $rank = $position;
                $previous = $average;
            }
            $out[$key] = $rank;
        }

        return $out;
    }

    /** Half-up to two decimals (the values here are never negative). */
    private static function round(string $value): string
    {
        return bcadd($value, '0.005', 2);
    }
}
