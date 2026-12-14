<?php

namespace App\Application\Grading\Support;

use App\Domain\Grading\ValueObjects\SubjectResultStatus;

/**
 * «نتائج الطلاب» › «الفترة» (owner's request, 2026-12-14): a chosen entry period shows its approved marks as soon as
 * their sheet is approved — before any calculation. Each subject keeps its calculated value of the period when there
 * is one; otherwise the approved mark («غ» absent, «م» excused) fills it. A student or subject with approved marks
 * but no calculated result yet is added as «غير مكتمل».
 */
final class ApprovedPeriodMarks
{
    public const ABSENT = 'غ';

    public const EXCUSED = 'م';

    /**
     * @param  list<array<string, mixed>>  $students  the calculated students (GradingReadPort::finalResults)
     * @param  list<array<string, mixed>>  $marks  GradingReadPort::approvedPeriodMarks
     * @param  array<int, string>  $keyOf  item id => the period's key (title path)
     * @return list<array<string, mixed>> the students, each subject with `approved` = key => mark
     */
    public static function merge(array $students, array $marks, array $keyOf, int $limit): array
    {
        $byId = [];
        foreach ($students as $s) {
            $byId[(int) $s['enrollment_id']] = $s;
        }
        $added = false;
        foreach ($marks as $m) {
            $key = $keyOf[$m['item_id']] ?? null;
            if ($key === null) {
                continue;
            }
            $id = $m['enrollment_id'];
            if (! isset($byId[$id])) {
                if (count($byId) >= $limit) {
                    continue;
                }
                $byId[$id] = ['enrollment_id' => $id, 'student_name' => $m['student_name'], 'student_code' => $m['student_code'],
                    'class_name' => $m['class_name'], 'section_name' => $m['section_name'], 'section_id' => $m['section_id'], 'subjects' => []];
                $added = true;
            }
            $at = self::subjectAt($byId[$id], $m);
            $byId[$id]['subjects'][$at]['approved'][$key] = $m['absent'] ? ($m['excused'] ? self::EXCUSED : self::ABSENT) : $m['score'];
        }

        $out = array_values($byId);
        if ($added) {
            usort($out, static fn (array $a, array $b): int => [$a['class_name'], $a['section_name'], $a['student_name'], $a['enrollment_id']]
                <=> [$b['class_name'], $b['section_name'], $b['student_name'], $b['enrollment_id']]);
        }

        return $out;
    }

    /**
     * The subject's index in the student's row, added as «غير مكتمل» (no calculated result yet) when missing.
     *
     * @param  array<string, mixed>  $student
     * @param  array<string, mixed>  $m
     */
    private static function subjectAt(array &$student, array $m): int
    {
        foreach ($student['subjects'] as $i => $r) {
            if ((int) $r['subject_id'] === $m['subject_id']) {
                return $i;
            }
        }
        $student['subjects'][] = [
            'id' => 0, 'enrollment_id' => $m['enrollment_id'], 'subject_id' => $m['subject_id'], 'section_id' => $m['section_id'],
            'student_name' => $m['student_name'], 'student_code' => $m['student_code'], 'subject_name' => $m['subject_name'],
            'section_name' => $m['section_name'], 'class_name' => $m['class_name'],
            'raw_score' => null, 'adjustment_total' => null, 'final_score' => null, 'max_score' => $m['max_score'], 'pass_score' => null,
            'status' => SubjectResultStatus::Incomplete->value, 'calculated_at' => '', 'nodes' => [],
        ];

        return array_key_last($student['subjects']);
    }
}
