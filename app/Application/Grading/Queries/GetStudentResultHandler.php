<?php

namespace App\Application\Grading\Queries;

use App\Application\Grading\Contracts\StudentResultReadPort;
use App\Domain\Grading\Data\ScoredSubject;
use App\Domain\Grading\Services\ResultTrace;
use App\Domain\Grading\Services\StudentStanding;
use App\Domain\Grading\ValueObjects\SubjectResultStatus;

/**
 * «نتيجة الطالب» (owner's request, 2026-12-05): the student and their place, each subject (marks, decision,
 * exemption, teacher), the total, the average, the failed subjects, the rank in the section and in the class, and the
 * individual and general exemptions that reach the student. Built only from the current recorded results.
 */
final class GetStudentResultHandler
{
    private const MAIN_TEACHER = 1;

    /** The view key of the final result (the periods are keyed by their title paths). */
    public const FINAL = 'final';

    public function __construct(private readonly StudentResultReadPort $reads) {}

    /** @return array<string, mixed>|null null when the enrollment is not one of this school-year's */
    public function handle(GetStudentResultQuery $query): ?array
    {
        $student = $this->reads->student($query->schoolId, $query->academicYearId, $query->enrollmentId);
        if ($student === null) {
            return null;
        }
        $results = $this->reads->results($query->schoolId, $query->academicYearId, $query->enrollmentId);
        $exemptions = $this->reads->exemptions($query->schoolId, $query->academicYearId, $query->enrollmentId,
            $student['department_id'], $student['class_id'], $student['section_id']);
        $teachers = self::teacherNames($this->reads->teachers($query->schoolId, $query->academicYearId, $student['branch_id'],
            $student['department_id'], $student['class_id'], $student['section_id'], array_column($results, 'subject_id')));
        $exemptionById = array_column($exemptions, null, 'id');

        // The periods the student's schemes record (owner's requests, 2026-12-05): «النهائية» and / or several periods,
        // each by its title path; one column of marks and one column of statistics each, in the scheme's order.
        $found = [];
        foreach ($results as $r) {
            foreach (array_keys(ResultTrace::periods($r['nodes'])) as $path) {
                $found[$path] = true;
            }
        }
        $periodList = self::periodList(array_keys($found));
        $wanted = array_flip($query->periods);
        $chosen = array_values(array_filter(
            [self::FINAL, ...array_column($periodList, 'key')],
            static fn (string $key): bool => isset($wanted[$key]),
        ));
        if ($chosen === []) {
            $chosen = [self::FINAL];
        }
        $byKey = array_column($periodList, null, 'key');
        $needsNodes = $chosen !== [self::FINAL];
        $cohort = $this->reads->cohort($query->schoolId, $query->academicYearId, $student['class_id'], $student['branch_id'], $needsNodes);
        $calculated = array_filter(array_column($results, 'calculated_at'));

        $views = [];
        $marksOf = [];
        foreach ($chosen as $key) {
            $period = $key === self::FINAL ? null : $key;
            // The mark each subject shows: the final result, or the period's mark from the result's trace.
            $marks = array_map(static fn (array $r): array => self::mark($r, $period), $results);
            $marksOf[$key] = $marks;
            $summary = StudentStanding::summarize(array_map(self::scored(...), $marks));
            $ranks = self::ranks($cohort, $student, $period);
            $failedIds = array_flip($summary['failed']);
            $views[] = [
                'key' => $key,
                'label' => $period === null ? null : $byKey[$key]['label'],
                'path' => $period === null ? null : $byKey[$key]['path'],
                'summary' => [
                    'subjects' => count($results),
                    'counted' => $summary['counted'],
                    'total' => $summary['total'],
                    'max_total' => $summary['max_total'],
                    'average' => $summary['average'],
                    'passed' => count(array_filter($marks, static fn (array $r): bool => $r['status'] === SubjectResultStatus::Passed->value)),
                    'failed' => array_values(array_map(
                        static fn (array $r): array => ['subject_id' => $r['subject_id'], 'subject_name' => $r['subject_name'], 'final_score' => $r['final_score'], 'max_score' => $r['max_score'], 'status' => $r['status']],
                        array_filter($marks, static fn (array $r): bool => isset($failedIds[$r['subject_id']])),
                    )),
                    ...$ranks,
                    'calculated_at' => $calculated === [] ? null : max($calculated),
                ],
            ];
        }

        $subjects = [];
        foreach ($results as $i => $r) {
            $applied = $r['exemption_id'] === null ? null : ($exemptionById[$r['exemption_id']] ?? null);
            $subjects[] = [
                // One mark per chosen view, in the views' order.
                'marks' => array_map(
                    static fn (string $key): array => ['score' => $marksOf[$key][$i]['final_score'], 'max' => $marksOf[$key][$i]['max_score'], 'status' => $marksOf[$key][$i]['status']],
                    $chosen,
                ),
                'subject_id' => $r['subject_id'],
                'subject_name' => $r['subject_name'],
                'plan_name' => $r['plan_name'],
                'teachers' => $teachers[$r['subject_id']] ?? [],
                'raw_score' => $r['raw_score'],
                'adjustment_total' => $r['adjustment_total'],
                'final_score' => $r['final_score'],
                'max_score' => $r['max_score'],
                'pass_score' => $r['pass_score'],
                'status' => $r['status'],
                'exemption' => $r['exemption_id'] === null ? null : [
                    'id' => $r['exemption_id'],
                    'kind' => $applied === null ? null : ($applied['enrollment_id'] === null ? 'general' : 'individual'),
                    'level' => $applied === null ? null : self::level($applied),
                    'method' => $r['exemption_method'],
                    'score' => $r['exemption_score'],
                ],
            ];
        }
        $appliedIds = array_flip(array_values(array_filter(array_column($results, 'exemption_id'))));
        $exemptionRow = static fn (array $x): array => [
            'id' => $x['id'],
            'subject_name' => $x['subject_name'],
            'level' => self::level($x),
            'method' => $x['method'],
            'score' => $x['score'],
            'reason' => $x['reason'],
            'reference' => $x['reference'],
            'decided_at' => $x['decided_at'],
            'applied' => isset($appliedIds[$x['id']]),
        ];

        return [
            'student' => $student,
            'periods' => $periodList,
            'views' => $views,
            'subjects' => $subjects,
            // The first view's statistics (the final result unless only periods are chosen) — the CSV download.
            'summary' => $views[0]['summary'],
            'exemptions' => [
                'individual' => array_values(array_map($exemptionRow, array_filter($exemptions, static fn (array $x): bool => $x['enrollment_id'] !== null))),
                'general' => array_values(array_map($exemptionRow, array_filter($exemptions, static fn (array $x): bool => $x['enrollment_id'] === null))),
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $cohort  the class's current results (with trace nodes when a period is shown)
     * @param  array<string, mixed>  $student
     * @return array{section_rank: ?int, section_ranked: int, class_rank: ?int, class_ranked: int}
     */
    private static function ranks(array $cohort, array $student, ?string $period): array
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
    private static function periodList(array $paths): array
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
    private static function mark(array $row, ?string $period): array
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
    private static function scored(array $row): ScoredSubject
    {
        return new ScoredSubject($row['subject_id'], $row['final_score'], $row['max_score'], SubjectResultStatus::from($row['status']));
    }

    /**
     * The main teachers of each subject (the assistants when no main teacher covers the place).
     *
     * @param  list<array{subject_id: int, teacher_name: string, role: int}>  $rows
     * @return array<int, list<string>>
     */
    private static function teacherNames(array $rows): array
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
    private static function level(array $x): string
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
