<?php

namespace App\Domain\Grading\Services;

use App\Domain\Grading\ValueObjects\StudentVerdict;

/**
 * «القرار» (owner's rule, 2026-12-01): each student has a budget of decision marks (the scheme's decision cap, e.g. 5)
 * for the whole year. It goes only to subjects whose final mark is below their pass mark, nearest to passing first;
 * a subject receives exactly what it needs to pass, and only if that fits in what is left — otherwise it is skipped
 * and the rest goes to the next nearest. No mark is spent without making a subject pass. A subject failed on a
 * component of its own (e.g. practical) cannot be passed by the final mark, so it receives nothing.
 *
 * «أولويات القرار» (owner's rule, 2026-12-07 — DEC-078): a subject may carry a `rank` (0 = the first priority, e.g.
 * the specialization subjects); a lower rank is served first, and within a rank the nearest to passing. A subject
 * without a rank comes after every ranked one.
 *
 * Pure and deterministic: ties go to the lower subject id.
 */
final class DecisionAllocator
{
    /**
     * @param  list<array{subject_id: int, final: ?string, pass: string, component_failed: bool, rank?: int}>  $subjects
     * @return array<int, string> subject id → decision marks given (two places)
     */
    public static function allocate(array $subjects, string $budget): array
    {
        return self::spend(self::candidates($subjects, true), $budget);
    }

    /**
     * «لا قرار لا يغيّر النتيجة» (owner's rule, 2026-12-07 — DEC-078): decision marks are given only when they make the
     * student's verdict better (راسب → مكمل / ناجح, مكمل → ناجح). The priorities are tried first; when they do not
     * change the verdict, nearest-to-passing alone is tried; when neither does, nothing is given. A student with an
     * incomplete subject (no final mark, not exempt) gets nothing.
     *
     * @param  list<array{subject_id: int, final: ?string, pass: string, component_failed: bool, rank?: int, failed?: bool, incomplete?: bool}>  $subjects
     * @return array<int, string>
     */
    public static function allocateForVerdict(array $subjects, string $budget): array
    {
        $failed = 0;
        foreach ($subjects as $s) {
            if (($s['incomplete'] ?? false) === true) {
                return [];
            }
            if (self::isFailed($s)) {
                $failed++;
            }
        }
        $before = StudentVerdict::of($failed);
        foreach ([true, false] as $ranked) {
            $given = self::spend(self::candidates($subjects, $ranked), $budget);
            if ($given !== [] && StudentVerdict::of($failed - count($given))->betterThan($before)) {
                return $given;
            }
        }

        return [];
    }

    /** @param  array<string, mixed>  $s */
    private static function isFailed(array $s): bool
    {
        if (array_key_exists('failed', $s)) {
            return (bool) $s['failed'];
        }

        return $s['final'] !== null && ($s['component_failed'] || bccomp((string) $s['final'], (string) $s['pass'], 2) < 0);
    }

    /**
     * @param  list<array<string, mixed>>  $subjects
     * @return list<array{subject_id: int, need: string, rank: int}>
     */
    private static function candidates(array $subjects, bool $ranked): array
    {
        $out = [];
        foreach ($subjects as $s) {
            if ($s['final'] === null || $s['component_failed'] || bccomp((string) $s['final'], (string) $s['pass'], 2) >= 0) {
                continue;
            }
            $out[] = [
                'subject_id' => (int) $s['subject_id'],
                'need' => bcsub((string) $s['pass'], (string) $s['final'], 2),
                'rank' => $ranked ? (int) ($s['rank'] ?? PHP_INT_MAX) : 0,
            ];
        }
        usort($out, static fn (array $a, array $b): int => [$a['rank'], bccomp($a['need'], $b['need'], 2), $a['subject_id']] <=> [$b['rank'], 0, $b['subject_id']]);

        return $out;
    }

    /**
     * @param  list<array{subject_id: int, need: string, rank: int}>  $candidates
     * @return array<int, string>
     */
    private static function spend(array $candidates, string $budget): array
    {
        $left = bcadd($budget, '0', 2);
        $out = [];
        foreach ($candidates as $c) {
            if (bccomp($c['need'], $left, 2) <= 0) {
                $out[$c['subject_id']] = $c['need'];
                $left = bcsub($left, $c['need'], 2);
            }
        }

        return $out;
    }
}
