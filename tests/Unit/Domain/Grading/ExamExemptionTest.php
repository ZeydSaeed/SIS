<?php

namespace Tests\Unit\Domain\Grading;

use App\Domain\Grading\Services\ExamExemption;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** DEC-080: «إعفاء فردي» = coursework above 89; «إعفاء عام» = every final above 75 and the average above 90. */
final class ExamExemptionTest extends TestCase
{
    #[Test]
    public function an_individual_exemption_needs_coursework_above_89(): void
    {
        $this->assertTrue(ExamExemption::individual('90'));
        $this->assertFalse(ExamExemption::individual('89'));
        $this->assertFalse(ExamExemption::individual(null));
        $this->assertTrue(ExamExemption::individual('46', '50'), 'a share of its maximum: 92%');
    }

    #[Test]
    public function a_general_exemption_needs_every_final_above_75_and_the_average_above_90(): void
    {
        $subjects = [['final' => '95', 'max' => '100'], ['final' => '88', 'max' => '100']];
        $this->assertTrue(ExamExemption::general($subjects, '91.5'));
        $this->assertFalse(ExamExemption::general($subjects, '90'), 'the average must be above 90');
        $this->assertFalse(ExamExemption::general([['final' => '100', 'max' => '100'], ['final' => '75', 'max' => '100']], '95'), 'a subject at 75 is not above it');
        $this->assertFalse(ExamExemption::general([], '95'));
        $this->assertFalse(ExamExemption::general($subjects, null));
    }
}
