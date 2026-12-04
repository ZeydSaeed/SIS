<?php

namespace Tests\Unit\Domain\Grading;

use App\Domain\Grading\Services\DecisionAllocator;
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
}
