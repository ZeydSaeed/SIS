<?php

namespace Tests\Unit\Domain\Grading;

use App\Domain\Grading\Services\DecisionAllocator;
use App\Domain\Grading\ValueObjects\StudentVerdict;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** «القرار»: 5 marks per student, nearest failing subject first, only what makes a subject pass. */
final class DecisionAllocatorTest extends TestCase
{
    private static function s(int $id, ?string $final, bool $component = false, string $pass = '50.00'): array
    {
        return ['subject_id' => $id, 'final' => $final, 'pass' => $pass, 'component_failed' => $component];
    }

    #[Test]
    public function the_nearest_subjects_get_what_they_need_until_the_budget_runs_out(): void
    {
        // 48 needs 2, 47 needs 3 → 5 used; 45 needs 5 but nothing is left.
        $this->assertSame([1 => '2.00', 2 => '3.00'], DecisionAllocator::allocate([
            self::s(3, '45.00'), self::s(1, '48.00'), self::s(2, '47.00'), self::s(4, '60.00'),
        ], '5'));
    }

    #[Test]
    public function a_subject_that_cannot_be_passed_is_skipped_and_the_rest_goes_on(): void
    {
        // 47 needs 3 (left 2); 44 needs 6 → skipped; 48.5 needs 1.5 → given (left 0.5).
        $this->assertSame([2 => '1.50', 1 => '3.00'], DecisionAllocator::allocate([
            self::s(1, '47.00'), self::s(3, '44.00'), self::s(2, '48.50'),
        ], '5'));
        $this->assertSame([], DecisionAllocator::allocate([self::s(1, '44.00'), self::s(2, '30.00')], '5'), 'nobody within reach');
    }

    #[Test]
    public function passed_incomplete_and_component_failed_subjects_get_nothing(): void
    {
        $this->assertSame([], DecisionAllocator::allocate([
            self::s(1, '50.00'), self::s(2, null), self::s(3, '49.00', component: true),
        ], '5'));
        $this->assertSame([1 => '1.00', 2 => '1.00'], DecisionAllocator::allocate([self::s(2, '49.00'), self::s(1, '49.00')], '5'), 'ties: lower id first, both fit');
    }
    #[Test]
    public function the_first_priority_is_served_before_a_nearer_subject(): void
    {
        // Rank 0 (e.g. specialization) needs 4, rank 1 needs 1: the specialization first, then what is left.
        $this->assertSame([2 => '4.00', 1 => '1.00'], DecisionAllocator::allocate([
            self::s(1, '49.00') + ['rank' => 1], self::s(2, '46.00') + ['rank' => 0],
        ], '5'));
        // Unranked subjects come after every ranked one.
        $this->assertSame([2 => '4.00'], DecisionAllocator::allocate([self::s(1, '49.00'), self::s(2, '46.00') + ['rank' => 0]], '4'));
    }

    #[Test]
    public function marks_are_given_only_when_the_verdict_gets_better(): void
    {
        // Two failed (مكمل): only one can be saved → still مكمل → nothing.
        $this->assertSame([], DecisionAllocator::allocateForVerdict([self::s(1, '48.00'), self::s(2, '40.00')], '5'));
        // Two failed, both within 5 → ناجح.
        $this->assertSame([1 => '2.00', 2 => '3.00'], DecisionAllocator::allocateForVerdict([self::s(1, '48.00'), self::s(2, '47.00')], '5'));
        // Three failed (راسب): saving one makes him مكمل → given.
        $this->assertSame([1 => '1.00'], DecisionAllocator::allocateForVerdict([self::s(1, '49.00'), self::s(2, '30.00'), self::s(3, '20.00')], '5'));
        // Four failed: saving one leaves three → still راسب → nothing.
        $this->assertSame([], DecisionAllocator::allocateForVerdict([self::s(1, '49.00'), self::s(2, '30.00'), self::s(3, '20.00'), self::s(4, '10.00')], '5'));
        // An incomplete subject: no verdict yet → nothing.
        $this->assertSame([], DecisionAllocator::allocateForVerdict([self::s(1, '49.00'), self::s(2, null) + ['incomplete' => true]], '5'));
    }

    #[Test]
    public function when_the_priorities_do_not_help_nearest_first_is_tried(): void
    {
        // راسب in four: the first priority (needs 4) uses all 4 and saves one (still راسب); nearest-first saves two
        // (1 + 1) → مكمل.
        $this->assertSame([2 => '1.00', 3 => '1.00'], DecisionAllocator::allocateForVerdict([
            self::s(1, '46.00') + ['rank' => 0], self::s(2, '49.00') + ['rank' => 1], self::s(3, '49.00') + ['rank' => 1], self::s(4, '20.00') + ['rank' => 1],
        ], '4'));
    }

    #[Test]
    public function the_verdict_follows_the_number_of_failed_subjects(): void
    {
        $this->assertSame(StudentVerdict::Passed, StudentVerdict::of(0));
        $this->assertSame(StudentVerdict::Resit, StudentVerdict::of(1));
        $this->assertSame(StudentVerdict::Resit, StudentVerdict::of(2));
        $this->assertSame(StudentVerdict::Failed, StudentVerdict::of(3));
        $this->assertSame(StudentVerdict::Incomplete, StudentVerdict::of(0, true));
        $this->assertTrue(StudentVerdict::Resit->betterThan(StudentVerdict::Failed));
        $this->assertFalse(StudentVerdict::Resit->betterThan(StudentVerdict::Resit));
        $this->assertFalse(StudentVerdict::Passed->betterThan(StudentVerdict::Incomplete));
    }
}
