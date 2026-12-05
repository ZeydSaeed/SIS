<?php

namespace Tests\Unit\Domain\Grading;

use App\Domain\Grading\Services\DecisionEffect;
use App\Domain\Grading\ValueObjects\DecisionStatus as D;
use App\Domain\Grading\ValueObjects\ExemptionMethod;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DecisionEffectTest extends TestCase
{
    #[Test]
    public function an_adjustment_shows_the_mark_without_it_and_with_it(): void
    {
        // Counted in the result: the result without it, and the result.
        $this->assertSame(['before' => '46.00', 'after' => '50.00', 'expected' => false, 'excluded' => false], DecisionEffect::adjustment('50.00', '100.00', '4.00', D::Approved, true));
        // Not counted yet: the result now and what it becomes (within the maximum).
        $this->assertSame(['before' => '98.00', 'after' => '100.00', 'expected' => true, 'excluded' => false], DecisionEffect::adjustment('98.00', '100.00', '5.00', D::Proposed, false));
        // Rejected / cancelled: no change; no result yet: nothing to show.
        $this->assertSame(['before' => '40.00', 'after' => '40.00', 'expected' => false, 'excluded' => false], DecisionEffect::adjustment('40.00', '100.00', '5.00', D::Rejected, false));
        $this->assertSame(['before' => null, 'after' => null, 'expected' => false, 'excluded' => false], DecisionEffect::adjustment(null, null, '5.00', D::Proposed, false));
    }

    #[Test]
    public function an_exemption_shows_the_fixed_mark_or_the_subject_left_out(): void
    {
        $this->assertSame(['before' => '30.00', 'after' => '55.00', 'expected' => false, 'excluded' => false], DecisionEffect::exemption('30.00', '55.00', '100.00', ExemptionMethod::FixedScore, '55', D::Approved, true));
        $this->assertSame(['before' => '30.00', 'after' => null, 'expected' => true, 'excluded' => true], DecisionEffect::exemption('30.00', '30.00', '100.00', ExemptionMethod::Exclude, null, D::Proposed, false));
        $this->assertSame(['before' => '30.00', 'after' => '30.00', 'expected' => false, 'excluded' => false], DecisionEffect::exemption('30.00', '30.00', '100.00', ExemptionMethod::FixedScore, '55', D::Cancelled, false));
    }
}
