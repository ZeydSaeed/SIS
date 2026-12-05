<?php

namespace Tests\Unit\Domain\Grading;

use App\Domain\Grading\Services\ResultTrace;
use App\Domain\Grading\ValueObjects\SubjectResultStatus;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ResultTraceTest extends TestCase
{
    /** @return list<array<string, mixed>> a trace as the calculator writes it (children listed before their heading) */
    private static function nodes(): array
    {
        return [
            ['id' => 2, 'title' => 'الشهر الأول', 'score' => '80', 'max' => '100.00', 'state' => 'ok', 'pass' => null, 'children' => []],
            ['id' => 3, 'title' => 'الشهر الثاني', 'score' => null, 'max' => '100.00', 'state' => 'missing', 'pass' => null, 'children' => []],
            ['id' => 1, 'title' => 'الفصل الأول', 'score' => '80.00', 'max' => '100.00', 'state' => 'ok', 'pass' => null, 'children' => [2, 3]],
            ['id' => 4, 'title' => 'عنوان', 'score' => null, 'max' => '0.00', 'state' => 'heading', 'pass' => null, 'children' => []],
            ['id' => 5, 'title' => 'العملي', 'score' => '0.00', 'max' => '40.00', 'state' => 'absent', 'pass' => '20.00', 'children' => []],
        ];
    }

    #[Test]
    public function periods_are_named_by_their_title_path_and_headings_are_left_out(): void
    {
        $periods = ResultTrace::periods(self::nodes());

        $this->assertSame(['الفصل الأول › الشهر الأول', 'الفصل الأول › الشهر الثاني', 'الفصل الأول', 'العملي'], array_keys($periods));
        $this->assertSame('80.00', $periods['الفصل الأول › الشهر الأول']['score']);
        $this->assertNull($periods['الفصل الأول › الشهر الثاني']['score']);
        $this->assertSame('20.00', $periods['العملي']['pass']);
    }

    #[Test]
    public function a_period_passes_on_its_own_pass_mark_or_the_subjects_in_proportion(): void
    {
        // Subject pass 50 of 100 → a period out of 40 passes at 20.
        $this->assertSame(SubjectResultStatus::Passed, ResultTrace::status('20.00', '40.00', 'ok', null, '50.00', '100.00'));
        $this->assertSame(SubjectResultStatus::Failed, ResultTrace::status('19.99', '40.00', 'ok', null, '50.00', '100.00'));
        // The item's own pass mark wins.
        $this->assertSame(SubjectResultStatus::Failed, ResultTrace::status('25.00', '40.00', 'ok', '30.00', '50.00', '100.00'));
        $this->assertSame(SubjectResultStatus::Incomplete, ResultTrace::status(null, '100.00', 'missing', null, '50.00', '100.00'));
        $this->assertSame(SubjectResultStatus::Incomplete, ResultTrace::status(null, '100.00', 'excused', null, '50.00', '100.00'));
        $this->assertSame(SubjectResultStatus::Absent, ResultTrace::status('0.00', '100.00', 'absent', null, '50.00', '100.00'));
    }
}
