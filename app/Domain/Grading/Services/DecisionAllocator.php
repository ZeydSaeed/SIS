<?php

namespace App\Domain\Grading\Services;

/**
 * «القرار» (owner's rule, 2026-12-01): each student has a budget of decision marks (the scheme's decision cap, e.g. 5)
 * for the whole year. It goes only to subjects whose final mark is below their pass mark, nearest to passing first;
 * a subject receives exactly what it needs to pass, and only if that fits in what is left — otherwise it is skipped
 * and the rest goes to the next nearest. No mark is spent without making a subject pass. A subject failed on a
 * component of its own (e.g. practical) cannot be passed by the final mark, so it receives nothing.
 *
 * Pure and deterministic: ties go to the lower subject id.
 */
final class DecisionAllocator
{
    /**
     * @param  list<array{subject_id: int, final: ?string, pass: string, component_failed: bool}>  $subjects
     * @return array<int, string> subject id → decision marks given (two places)
     */
    public static function allocate(array $subjects, string $budget): array
    {
        $candidates = [];
        foreach ($subjects as $s) {
            if ($s['final'] === null || $s['component_failed'] || bccomp($s['final'], $s['pass'], 2) >= 0) {
                continue;
            }
            $candidates[] = ['subject_id' => $s['subject_id'], 'need' => bcsub($s['pass'], $s['final'], 2)];
        }
        usort($candidates, static fn (array $a, array $b): int => [bccomp($a['need'], $b['need'], 2), $a['subject_id']] <=> [0, $b['subject_id']]);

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
