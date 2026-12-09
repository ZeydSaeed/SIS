<?php

namespace App\Application\Grading\Support;

use App\Domain\Grading\Services\ResultTrace;
use App\Domain\Grading\ValueObjects\SubjectResultStatus;

/**
 * «التقارير» of «نظام الدرجات» (owner's request, 2026-12-05): every report is built from the same filtered rows — one
 * per current subject result, or one per result and chosen period (the period's mark read from the result's trace, as
 * «نتيجة الطالب» reads it). Framework-free: the rows come from the read port.
 *
 * A row: enrollment_id, subject_id, subject_name, section_id, section_name, class_id, class_name, branch_id,
 * branch_name, department_id, department_name, student_name, student_code, score (?string), max (string), pass (string),
 * status (int) — and, for a period, node_score / node_max / node_state / node_pass.
 */
final class GradingReportBuilder
{
    /** The result statuses counted as failed in the reports (failed, absent). */
    private const FAILED = [2, 5];

    /**
     * Each row's shown mark: the final result, or the chosen period's mark and status (ResultTrace::status).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function normalize(array $rows, bool $byPeriod): array
    {
        if (! $byPeriod) {
            return $rows;
        }

        return array_map(static function (array $r): array {
            $score = $r['node_score'] === null || $r['node_score'] === '' ? null : bcadd((string) $r['node_score'], '0', 2);
            $max = bcadd((string) ($r['node_max'] ?? '100'), '0', 2);
            $pass = $r['node_pass'] === null || $r['node_pass'] === '' ? null : bcadd((string) $r['node_pass'], '0', 2);
            $status = ResultTrace::status($score, $max, (string) ($r['node_state'] ?? 'missing'), $pass, (string) $r['pass'], (string) $r['max']);

            return ['score' => $score, 'max' => $max, 'status' => $status->value] + $r;
        }, $rows);
    }

    /**
     * @param  list<array<string, mixed>>  $rows  normalized rows
     * @param  list<array<string, mixed>>  $assignments  active teaching assignments (teacher_id, teacher_name, subject_id,
     *                                                   branch_id, department_id, class_id, section_id, role)
     * @param  list<int>  $teacherIds  the chosen teachers (none = all) — «حسب المدرس» shows only them
     * @return array<string, list<array<string, mixed>>>
     */
    public static function build(array $rows, array $assignments, array $teacherIds = []): array
    {
        return [
            'subjects' => self::bySubject($rows),
            'sections' => self::byGroup($rows, static fn (array $r): string => (string) $r['section_id'], static fn (array $r): array => [
                'id' => (int) $r['section_id'], 'name' => (string) $r['section_name'], 'class_name' => (string) $r['class_name'], 'branch_name' => $r['branch_name'],
            ]),
            'classes' => self::byGroup($rows, static fn (array $r): string => (string) $r['class_id'], static fn (array $r): array => [
                'id' => (int) $r['class_id'], 'name' => (string) $r['class_name'],
            ]),
            'branches' => self::byGroup($rows, static fn (array $r): string => ($r['branch_id'] ?? 0).':'.($r['department_id'] ?? 0), static fn (array $r): array => [
                'id' => (int) ($r['branch_id'] ?? 0) * 100000 + (int) ($r['department_id'] ?? 0),
                'name' => (string) ($r['branch_name'] ?? '—'),
                'department_name' => $r['department_name'],
            ]),
            'teacher_results' => $byTeacher = self::byTeacher($rows, $assignments, $teacherIds),
            // «التقارير الأكاديمية» for the teachers (owner's request, 2026-12-08): each teacher over all their subjects.
            'teacher_summary' => self::teacherSummary($rows, $assignments, $teacherIds, $byTeacher),
            'ranking' => self::ranking($rows),
            'failing' => self::failing($rows),
        ];
    }

    /** @param list<array<string, mixed>> $rows */
    private static function bySubject(array $rows): array
    {
        $out = [];
        foreach (self::groupBy($rows, static fn (array $r): string => (string) $r['subject_id']) as $list) {
            $first = $list[0];
            $stats = self::stats($list);
            $pct = self::percents($list);
            $bucket = static fn (float $lo, float $hi): int => count(array_filter($pct, static fn (float $p): bool => $p >= $lo && $p < $hi));
            $out[] = [
                'id' => (int) $first['subject_id'],
                'name' => (string) $first['subject_name'],
                ...$stats,
                'b0' => $bucket(-INF, 50), 'b50' => $bucket(50, 60), 'b60' => $bucket(60, 70),
                'b70' => $bucket(70, 80), 'b80' => $bucket(80, 90), 'b90' => $bucket(90, INF),
            ];
        }
        usort($out, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  callable(array<string, mixed>): string  $key
     * @param  callable(array<string, mixed>): array<string, mixed>  $head
     */
    private static function byGroup(array $rows, callable $key, callable $head): array
    {
        $out = [];
        foreach (self::groupBy($rows, $key) as $list) {
            $out[] = $head($list[0]) + self::stats($list);
        }
        usort($out, static fn (array $a, array $b): int => strcmp(($a['class_name'] ?? '').$a['name'], ($b['class_name'] ?? '').$b['name']));

        return $out;
    }

    /**
     * Each teacher's results in each subject: the rows their active assignments cover (the subject at the place — a
     * whole-class / whole-branch assignment covers each section); the main teachers, or the assistants where none is.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $assignments
     * @param  list<int>  $teacherIds
     */
    private static function byTeacher(array $rows, array $assignments, array $teacherIds): array
    {
        $bySubject = [];
        foreach ($assignments as $a) {
            $bySubject[(int) $a['subject_id']][] = $a;
        }
        $groups = [];
        $names = [];
        $codes = [];
        foreach ($rows as $r) {
            $covering = array_values(array_filter($bySubject[(int) $r['subject_id']] ?? [], static fn (array $a): bool => self::covers($a, $r)));
            $main = array_values(array_filter($covering, static fn (array $a): bool => (int) $a['role'] === 1));
            $chosen = $main !== [] ? $main : $covering;
            $seen = [];
            foreach ($chosen as $a) {
                $tid = (int) $a['teacher_id'];
                if (isset($seen[$tid]) || ($teacherIds !== [] && ! in_array($tid, $teacherIds, true))) {
                    continue;
                }
                $seen[$tid] = true;
                $names[$tid] = (string) $a['teacher_name'];
                $codes[$tid] = isset($a['employee_code']) ? (string) $a['employee_code'] : null;
                $groups[$tid.':'.$r['subject_id']][] = $r;
            }
        }
        $out = [];
        foreach ($groups as $key => $list) {
            [$tid] = explode(':', $key);
            $out[] = [
                'id' => count($out) + 1,
                'teacher_id' => (int) $tid,
                // The teacher's employee number (owner's request, 2026-12-08).
                'code' => $codes[(int) $tid] ?? null,
                'name' => $names[(int) $tid],
                'subject_id' => (int) $list[0]['subject_id'],
                'subject_name' => (string) $list[0]['subject_name'],
                'sections' => count(array_unique(array_map(static fn (array $r): int => (int) $r['section_id'], $list))),
                ...self::stats($list),
                ...self::bands($list),
            ];
        }
        usort($out, static fn (array $a, array $b): int => strcmp($a['name'].$a['subject_name'], $b['name'].$b['subject_name']));

        return $out;
    }

    /**
     * Each teacher over all their subjects: the subjects, the sections, the counts and the marks of every result their
     * subjects' rows hold (the same rows as «نتائج المدرس حسب المادة»).
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $assignments
     * @param  list<int>  $teacherIds
     * @param  list<array<string, mixed>>  $byTeacher
     * @return list<array<string, mixed>>
     */
    private static function teacherSummary(array $rows, array $assignments, array $teacherIds, array $byTeacher): array
    {
        $subjectsOf = [];
        foreach ($byTeacher as $t) {
            $subjectsOf[$t['teacher_id']][(int) $t['subject_id']] = true;
        }
        $bySubject = [];
        foreach ($assignments as $a) {
            $bySubject[(int) $a['subject_id']][] = $a;
        }
        $lists = [];
        $heads = [];
        foreach ($rows as $r) {
            $covering = array_values(array_filter($bySubject[(int) $r['subject_id']] ?? [], static fn (array $a): bool => self::covers($a, $r)));
            $main = array_values(array_filter($covering, static fn (array $a): bool => (int) $a['role'] === 1));
            $seen = [];
            foreach ($main !== [] ? $main : $covering as $a) {
                $tid = (int) $a['teacher_id'];
                if (isset($seen[$tid]) || ($teacherIds !== [] && ! in_array($tid, $teacherIds, true))) {
                    continue;
                }
                $seen[$tid] = true;
                $heads[$tid] = ['teacher_id' => $tid, 'code' => isset($a['employee_code']) ? (string) $a['employee_code'] : null, 'name' => (string) $a['teacher_name']];
                $lists[$tid][] = $r;
            }
        }
        $out = [];
        foreach ($lists as $tid => $list) {
            $out[] = [
                'id' => $tid,
                ...$heads[$tid],
                'subjects' => count($subjectsOf[$tid] ?? []),
                'sections' => count(array_unique(array_map(static fn (array $r): int => (int) $r['section_id'], $list))),
                ...self::stats($list),
            ];
        }
        usort($out, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $out;
    }

    /**
     * How many shown marks fall in each band (below 50, 50–59 … 90 and above), in percent of their maximum.
     *
     * @param  list<array<string, mixed>>  $list
     * @return array{b0: int, b50: int, b60: int, b70: int, b80: int, b90: int}
     */
    private static function bands(array $list): array
    {
        $pct = self::percents($list);
        $bucket = static fn (float $lo, float $hi): int => count(array_filter($pct, static fn (float $p): bool => $p >= $lo && $p < $hi));

        return ['b0' => $bucket(-INF, 50), 'b50' => $bucket(50, 60), 'b60' => $bucket(60, 70), 'b70' => $bucket(70, 80), 'b80' => $bucket(80, 90), 'b90' => $bucket(90, INF)];
    }

    /** @param array<string, mixed> $a @param array<string, mixed> $r */
    private static function covers(array $a, array $r): bool
    {
        $fits = static fn (mixed $want, mixed $have): bool => $want === null || ($have !== null && (int) $want === (int) $have);

        return ($r['branch_id'] === null || (int) $a['branch_id'] === (int) $r['branch_id'])
            && $fits($a['department_id'], $r['department_id'])
            && $fits($a['class_id'], $r['class_id'])
            && $fits($a['section_id'], $r['section_id']);
    }

    /**
     * Each student's standing: subjects, passed, failed, the total and the average of the shown marks; ranked
     * (equal averages share a rank) in the section, the class and the school.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private static function ranking(array $rows): array
    {
        $out = [];
        foreach (self::groupBy($rows, static fn (array $r): string => (string) $r['enrollment_id']) as $list) {
            $r = $list[0];
            $pct = self::percents($list);
            $total = array_sum(array_map(static fn (array $x): float => $x['score'] === null ? 0.0 : (float) $x['score'], $list));
            $out[] = [
                'id' => (int) $r['enrollment_id'],
                'name' => (string) $r['student_name'],
                'code' => $r['student_code'],
                'class_name' => (string) $r['class_name'],
                'section_name' => (string) $r['section_name'],
                'branch_name' => $r['branch_name'],
                'department_name' => $r['department_name'],
                'section_id' => (int) $r['section_id'],
                'class_id' => (int) $r['class_id'],
                'subjects' => count($list),
                'passed' => self::count($list, [SubjectResultStatus::Passed->value]),
                'failed' => self::count($list, self::FAILED),
                'total' => round($total, 2),
                'average' => $pct === [] ? null : round(array_sum($pct) / count($pct), 2),
            ];
        }
        foreach (['section_rank' => 'section_id', 'class_rank' => 'class_id', 'school_rank' => null] as $rankKey => $by) {
            $out = self::rank($out, $rankKey, $by);
        }
        usort($out, static fn (array $a, array $b): int => [$a['class_name'], $a['section_name'], $a['section_rank']] <=> [$b['class_name'], $b['section_name'], $b['section_rank']]);

        return $out;
    }

    /** @param list<array<string, mixed>> $rows */
    private static function failing(array $rows): array
    {
        $out = [];
        foreach (self::groupBy($rows, static fn (array $r): string => (string) $r['enrollment_id']) as $list) {
            $failed = array_values(array_filter($list, static fn (array $x): bool => in_array((int) $x['status'], self::FAILED, true)));
            if ($failed === []) {
                continue;
            }
            $r = $list[0];
            $out[] = [
                'id' => (int) $r['enrollment_id'],
                'name' => (string) $r['student_name'],
                'code' => $r['student_code'],
                'class_name' => (string) $r['class_name'],
                'section_name' => (string) $r['section_name'],
                'branch_name' => $r['branch_name'],
                'subjects' => count($list),
                'failed' => count($failed),
                'absent' => self::count($list, [SubjectResultStatus::Absent->value]),
                'failed_subjects' => implode('، ', array_map(static fn (array $x): string => (string) $x['subject_name'], $failed)),
            ];
        }
        usort($out, static fn (array $a, array $b): int => [$b['failed'], $a['class_name'], $a['section_name'], $a['name']] <=> [$a['failed'], $b['class_name'], $b['section_name'], $b['name']]);

        return $out;
    }

    /**
     * The counts and marks of a group of rows.
     *
     * @param  list<array<string, mixed>>  $list
     * @return array<string, int|float|null>
     */
    private static function stats(array $list): array
    {
        $pct = self::percents($list);

        return [
            'students' => count(array_unique(array_map(static fn (array $r): int => (int) $r['enrollment_id'], $list))),
            'results' => count($list),
            'passed' => self::count($list, [SubjectResultStatus::Passed->value]),
            'failed' => self::count($list, self::FAILED),
            'absent' => self::count($list, [SubjectResultStatus::Absent->value]),
            'exempt' => self::count($list, [SubjectResultStatus::Exempt->value]),
            'incomplete' => self::count($list, [SubjectResultStatus::Incomplete->value]),
            'average' => $pct === [] ? null : round(array_sum($pct) / count($pct), 2),
            'highest' => $pct === [] ? null : round(max($pct), 2),
            'lowest' => $pct === [] ? null : round(min($pct), 2),
        ];
    }

    /**
     * The shown marks in percent (rows without a mark are left out).
     *
     * @param  list<array<string, mixed>>  $list
     * @return list<float>
     */
    private static function percents(array $list): array
    {
        $out = [];
        foreach ($list as $r) {
            if ($r['score'] !== null && (float) $r['max'] > 0) {
                $out[] = (float) $r['score'] / (float) $r['max'] * 100;
            }
        }

        return $out;
    }

    /** @param list<array<string, mixed>> $list @param list<int> $statuses */
    private static function count(array $list, array $statuses): int
    {
        return count(array_filter($list, static fn (array $r): bool => in_array((int) $r['status'], $statuses, true)));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, list<array<string, mixed>>>
     */
    private static function groupBy(array $rows, callable $key): array
    {
        $out = [];
        foreach ($rows as $r) {
            $out[$key($r)][] = $r;
        }

        return $out;
    }

    /**
     * Competition rank by average (highest first; no average last), within each group of `$by` (null = everyone).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private static function rank(array $rows, string $rankKey, ?string $by): array
    {
        $groups = [];
        foreach ($rows as $i => $r) {
            $groups[$by === null ? 0 : $r[$by]][] = $i;
        }
        foreach ($groups as $indexes) {
            usort($indexes, static fn (int $a, int $b): int => ($rows[$b]['average'] ?? -1) <=> ($rows[$a]['average'] ?? -1));
            $place = 0;
            $previous = null;
            foreach ($indexes as $n => $i) {
                $avg = $rows[$i]['average'];
                if ($n === 0 || $avg !== $previous) {
                    $place = $n + 1;
                    $previous = $avg;
                }
                $rows[$i][$rankKey] = $place;
            }
        }

        return $rows;
    }
}
