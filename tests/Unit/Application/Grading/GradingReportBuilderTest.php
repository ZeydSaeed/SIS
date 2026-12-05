<?php

namespace Tests\Unit\Application\Grading;

use App\Application\Grading\Support\GradingReportBuilder;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class GradingReportBuilderTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function row(int $enrollment, int $subject, ?string $score, int $status, int $section = 1): array
    {
        return [
            'enrollment_id' => $enrollment, 'subject_id' => $subject, 'subject_name' => 'S'.$subject, 'section_id' => $section, 'section_name' => 'A',
            'class_id' => 1, 'class_name' => 'C1', 'branch_id' => 1, 'branch_name' => 'B', 'department_id' => null, 'department_name' => null,
            'student_name' => 'N'.$enrollment, 'student_code' => null, 'score' => $score, 'max' => '100.00', 'pass' => '50.00', 'status' => $status,
        ];
    }

    #[Test]
    public function equal_averages_share_a_rank_and_failed_students_are_listed(): void
    {
        $out = GradingReportBuilder::build([
            self::row(1, 1, '80.00', 1), self::row(2, 1, '80.00', 1), self::row(3, 1, '40.00', 2), self::row(3, 2, null, 5),
        ], []);
        $ranks = array_column($out['ranking'], 'school_rank', 'id');
        $this->assertSame([1 => 1, 2 => 1, 3 => 3], [1 => $ranks[1], 2 => $ranks[2], 3 => $ranks[3]]);
        $this->assertCount(1, $out['failing']);
        $this->assertSame(2, $out['failing'][0]['failed']);
        $this->assertSame(1, $out['failing'][0]['absent']);
        $subject = $out['subjects'][0];
        $this->assertSame([3, 2, 1, 80.0, 40.0], [$subject['results'], $subject['passed'], $subject['failed'], $subject['highest'], $subject['lowest']]);
    }

    #[Test]
    public function a_result_counts_for_its_main_teachers_or_else_the_assistants(): void
    {
        $assign = static fn (int $teacher, int $role, ?int $section) => ['teacher_id' => $teacher, 'teacher_name' => 'T'.$teacher, 'subject_id' => 1, 'branch_id' => 1, 'department_id' => null, 'class_id' => null, 'section_id' => $section, 'role' => $role];
        $rows = [self::row(1, 1, '70.00', 1, 1), self::row(2, 1, '60.00', 1, 2)];
        $out = GradingReportBuilder::build($rows, [$assign(10, 1, 1), $assign(11, 2, 1), $assign(11, 2, 2)]);
        $by = array_column($out['teacher_results'], 'results', 'teacher_id');
        $this->assertSame([10 => 1, 11 => 1], $by, 'section 1 → its main teacher; section 2 has only the assistant');
        $this->assertSame([], GradingReportBuilder::build($rows, [$assign(10, 1, 1)], [99])['teacher_results']);
    }

    #[Test]
    public function a_period_row_takes_the_trace_mark_and_its_own_status(): void
    {
        $row = self::row(1, 1, '90.00', 1) + ['node_score' => '8', 'node_max' => '20', 'node_state' => 'ok', 'node_pass' => null];
        $out = GradingReportBuilder::normalize([$row], true)[0];
        $this->assertSame(['8.00', '20.00', 2], [$out['score'], $out['max'], $out['status']], '8/20 < 10 (50/100 of 20): failed');
    }
}
