<?php

namespace Tests\Unit\Domain\Grading;

use App\Domain\Grading\Data\ScoredSubject;
use App\Domain\Grading\Services\StudentStanding;
use App\Domain\Grading\ValueObjects\SubjectResultStatus;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class StudentStandingTest extends TestCase
{
    #[Test]
    public function the_average_weighs_each_subject_by_its_own_maximum_and_skips_uncounted_ones(): void
    {
        $out = StudentStanding::summarize([
            new ScoredSubject(1, '45.00', '50.00', SubjectResultStatus::Passed),   // 90 %
            new ScoredSubject(2, '60.00', '100.00', SubjectResultStatus::Passed),  // 60 %
            new ScoredSubject(3, null, '100.00', SubjectResultStatus::Exempt),     // left out
            new ScoredSubject(4, null, '100.00', SubjectResultStatus::Incomplete), // not counted
        ]);

        $this->assertSame('75.00', $out['average']);
        $this->assertSame('105.00', $out['total']);
        $this->assertSame('150.00', $out['max_total']);
        $this->assertSame(2, $out['counted']);
        $this->assertSame([], $out['failed']);
    }

    #[Test]
    public function failed_and_absent_subjects_are_failed_and_the_average_rounds_half_up(): void
    {
        $out = StudentStanding::summarize([
            new ScoredSubject(7, '40.00', '100.00', SubjectResultStatus::Failed),
            new ScoredSubject(8, '0.00', '100.00', SubjectResultStatus::Absent),
            new ScoredSubject(9, '66.67', '100.00', SubjectResultStatus::Passed),
        ]);

        $this->assertSame([7, 8], $out['failed']);
        $this->assertSame('35.56', $out['average'], '(40 + 0 + 66.67) / 3 = 35.5566… → 35.56');
    }

    #[Test]
    public function nothing_counted_gives_no_average(): void
    {
        $out = StudentStanding::summarize([new ScoredSubject(1, null, '100.00', SubjectResultStatus::Incomplete)]);

        $this->assertNull($out['average']);
        $this->assertNull($out['total']);
        $this->assertSame(0, $out['counted']);
    }

    #[Test]
    public function equal_averages_share_a_rank_and_unranked_students_are_left_out(): void
    {
        $ranks = StudentStanding::ranks([10 => '75.00', 11 => '55.00', 12 => '75.00', 13 => '100.00', 14 => null]);

        $this->assertSame([13 => 1, 10 => 2, 12 => 2, 11 => 4], $ranks);
    }
}
