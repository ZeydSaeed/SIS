<?php

namespace App\Domain\Grading\Services;

use App\Domain\Grading\ValueObjects\SubjectResultStatus;

/**
 * A subject result's calculation trace (grading.subject_results.trace → nodes) read by period (owner's request,
 * 2026-12-05: «نتيجة الطالب» of «الفصل الأول › الشهر الأول» …). A period is named by its path of titles in the scheme
 * tree, so the same period of different subjects' schemes lines up; a heading without a mark is not a period.
 */
final class ResultTrace
{
    public const SEPARATOR = ' › ';

    /**
     * Each node that carries a mark, by its title path, in the trace's order.
     *
     * @param  list<array<string, mixed>>  $nodes
     * @return array<string, array{score: ?string, max: string, state: string, pass: ?string}>
     */
    public static function periods(array $nodes): array
    {
        $byId = [];
        $parent = [];
        foreach ($nodes as $node) {
            if (! isset($node['id'])) {
                continue;
            }
            $byId[(int) $node['id']] = $node;
            foreach ((array) ($node['children'] ?? []) as $child) {
                $parent[(int) $child] = (int) $node['id'];
            }
        }
        $out = [];
        foreach ($byId as $id => $node) {
            if (($node['state'] ?? '') === 'heading') {
                continue;
            }
            $titles = [];
            for ($cursor = $id, $guard = 0; $cursor !== null && $guard < 32; $guard++) {
                array_unshift($titles, trim((string) ($byId[$cursor]['title'] ?? '')));
                $cursor = $parent[$cursor] ?? null;
            }
            $path = implode(self::SEPARATOR, array_filter($titles, static fn (string $t): bool => $t !== ''));
            if ($path === '' || isset($out[$path])) {
                continue;
            }
            $out[$path] = [
                'score' => isset($node['score']) && $node['score'] !== null ? bcadd((string) $node['score'], '0', 2) : null,
                'max' => bcadd((string) ($node['max'] ?? '100'), '0', 2),
                'state' => (string) ($node['state'] ?? 'missing'),
                'pass' => isset($node['pass']) && $node['pass'] !== null ? bcadd((string) $node['pass'], '0', 2) : null,
            ];
        }

        return $out;
    }

    /**
     * A period mark's status: not entered (missing / excused) → incomplete; absent → absent; otherwise passed when the
     * mark reaches the item's own pass mark, or else the subject's pass mark in proportion to the period's maximum.
     */
    public static function status(?string $score, string $max, string $state, ?string $itemPass, string $subjectPass, string $subjectMax): SubjectResultStatus
    {
        if ($score === null || $state === 'missing' || $state === 'excused') {
            return SubjectResultStatus::Incomplete;
        }
        if ($state === 'absent') {
            return SubjectResultStatus::Absent;
        }
        $pass = $itemPass ?? (bccomp($subjectMax, '0', 2) > 0 ? bcdiv(bcmul($subjectPass, $max, 6), $subjectMax, 6) : '0');

        return bccomp($score, $pass, 6) >= 0 ? SubjectResultStatus::Passed : SubjectResultStatus::Failed;
    }
}
