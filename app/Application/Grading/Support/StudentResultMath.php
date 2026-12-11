<?php

namespace App\Application\Grading\Support;

use App\Domain\Grading\Data\ScoredSubject;
use App\Domain\Grading\Services\ResultTrace;
use App\Domain\Grading\Services\StudentStanding;
use App\Domain\Grading\ValueObjects\SubjectResultStatus;

/**
 * «نتيجة الطالب»: the pure calculations behind the page — the ranks in the section and the class, the list of
 * periods in scheme order, the mark a row stands for in a period, the teachers of each subject and the level of an
 * exemption. No reads: the handler passes the rows.
 */
final class StudentResultMath
{
    private const MAIN_TEACHER = 1;

    /**
     * @param  list<array<string, mixed>>  $cohort  the class's current results (with trace nodes when a period is shown)
     * @param  array<string, mixed>  $student
     * @return array{section_rank: ?int, section_ranked: int, class_rank: ?int, class_ranked: int}
     */
    public static function ranks(array $cohort, array $student, ?string $period): array
    {
        $byStudent = [];
        $sectionOf = [];
        foreach ($cohort as $row) {
            $byStudent[$row['enrollment_id']][] = self::scored(self::mark($row, $period));
            $sectionOf[$row['enrollment_id']] = $row['section_id'];
        }
        $averages = array_map(static fn (array $subjects): ?string => StudentStanding::summarize($subjects)['average'], $byStudent);
        $classRanks = StudentStanding::ranks($averages);
        $sectionRanks = StudentStanding::ranks(array_filter(
            $averages,
            static fn (int $enrollmentId): bool => $sectionOf[$enrollmentId] === $student['section_id'],
            ARRAY_FILTER_USE_KEY,
        ));
        $id = $student['enrollment_id'];

        return [
            'section_rank' => $sectionRanks[$id] ?? null,
            'section_ranked' => count($sectionRanks),
            'class_rank' => $classRanks[$id] ?? null,
            'class_ranked' => count($classRanks),
        ];
    }

    /**
     * The periods for the page: the root that holds every other one is the final result itself (left out, and its title
     * taken off the others); each period keeps its key, a short label (its own title), the rest of its path and its depth.
     *
     * @param  list<string>  $paths
     * @return list<array{key: string, label: string, path: string, level: int}>
     */
    public static function periodList(array $paths): array
    {
        $root = '';
        foreach ($paths as $candidate) {
            $prefix = $candidate.ResultTrace::SEPARATOR;
            $holdsAll = array_reduce($paths, static fn (bool $ok, string $p): bool => $ok && ($p === $candidate || str_starts_with($p, $prefix)), true);
            if ($holdsAll && count($paths) > 1) {
                $root = $prefix;
                break;
            }
        }
        $out = [];
        foreach ($paths as $path) {
            if ($root !== '' && ! str_starts_with($path, $root)) {
                continue;
            }
            $rest = $root === '' ? $path : substr($path, strlen($root));
            $parts = explode(ResultTrace::SEPARATOR, $rest);
            $out[] = ['key' => $path, 'label' => (string) end($parts), 'path' => $rest, 'level' => count($parts) - 1];
        }
        // As the scheme tree reads (the trace lists a heading after its children): each heading, then what is under it.
        $first = [];
        foreach ($out as $i => $p) {
            $parts = explode(ResultTrace::SEPARATOR, $p['path']);
            for ($k = 1; $k <= count($parts); $k++) {
                $first[implode(ResultTrace::SEPARATOR, array_slice($parts, 0, $k))] ??= $i;
            }
        }
        usort($out, static function (array $a, array $b) use ($first): int {
            $x = explode(ResultTrace::SEPARATOR, $a['path']);
            $y = explode(ResultTrace::SEPARATOR, $b['path']);
            for ($k = 1; $k <= min(count($x), count($y)); $k++) {
                $px = implode(ResultTrace::SEPARATOR, array_slice($x, 0, $k));
                $py = implode(ResultTrace::SEPARATOR, array_slice($y, 0, $k));
                if ($px !== $py) {
                    return $first[$px] <=> $first[$py];
                }
            }

            return count($x) <=> count($y);
        });

        return $out;
    }

    /**
     * The mark a row stands for: the final result (no period), or the period's mark from the trace — a subject whose
     * scheme has no such period is not counted for it.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed> the row with final_score / max_score / status of the shown mark
     */
    public static function mark(array $row, ?string $period): array
    {
        if ($period === null) {
            return $row;
        }
        $node = ResultTrace::periods($row['nodes'] ?? [])[$period] ?? null;
        if ($node === null) {
            return ['final_score' => null, 'status' => SubjectResultStatus::Incomplete->value] + $row;
        }
        $status = ResultTrace::status($node['score'], $node['max'], $node['state'], $node['pass'], $row['pass_score'], $row['max_score']);

        return ['final_score' => $node['score'], 'max_score' => $node['max'], 'status' => $status->value] + $row;
    }

    /** @param array{subject_id: int, final_score: ?string, max_score: string, status: int} $row */
    public static function scored(array $row): ScoredSubject
    {
        return new ScoredSubject($row['subject_id'], $row['final_score'], $row['max_score'], SubjectResultStatus::from($row['status']));
    }

    /**
     * The main teachers of each subject (the assistants when no main teacher covers the place).
     *
     * @param  list<array{subject_id: int, teacher_name: string, role: int}>  $rows
     * @return array<int, list<string>>
     */
    public static function teacherNames(array $rows): array
    {
        $main = [];
        $other = [];
        foreach ($rows as $r) {
            if ($r['role'] === self::MAIN_TEACHER) {
                $main[$r['subject_id']][$r['teacher_name']] = true;
            } else {
                $other[$r['subject_id']][$r['teacher_name']] = true;
            }
        }
        $out = [];
        foreach ($main + $other as $subjectId => $_) {
            $out[$subjectId] = array_keys($main[$subjectId] ?? $other[$subjectId]);
        }

        return $out;
    }

    /** @param array{enrollment_id: ?int, department_id: ?int, class_id: ?int, section_id: ?int} $x  individual | section | class | department | school */
    public static function level(array $x): string
    {
        return match (true) {
            $x['enrollment_id'] !== null => 'individual',
            $x['section_id'] !== null => 'section',
            $x['class_id'] !== null => 'class',
            $x['department_id'] !== null => 'department',
            default => 'school',
        };
    }
}
