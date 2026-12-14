<?php

namespace Tests\Unit\Enrollment;

use App\Domain\Enrollment\Services\ClassSectionLabel;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** PD-029: a class with a single section prints without its letter. */
final class ClassSectionLabelTest extends TestCase
{
    #[Test]
    public function a_single_section_class_prints_alone(): void
    {
        $this->assertSame('الأول', ClassSectionLabel::of('الأول', 'A', true));
        $this->assertSame('الأول A', ClassSectionLabel::of('الأول', 'A', false));
        $this->assertSame('الأول — B', ClassSectionLabel::of('الأول', 'B', false, ' — '));
        $this->assertSame('الأول', ClassSectionLabel::of('الأول', null, false));
        $this->assertSame('A', ClassSectionLabel::of(null, 'A', false));
        $this->assertSame('', ClassSectionLabel::of(null, null, true));
    }
}
