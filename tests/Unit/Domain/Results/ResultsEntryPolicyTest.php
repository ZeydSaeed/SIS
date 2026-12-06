<?php

namespace Tests\Unit\Domain\Results;

use App\Domain\Results\Services\ResultsEntryPolicy;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The teachers' entry rules of «النتائج» (DEC-077, phase 2). */
final class ResultsEntryPolicyTest extends TestCase
{
    private function at(string $when): DateTimeImmutable
    {
        return new DateTimeImmutable($when);
    }

    #[Test]
    public function nothing_stored_is_open_everywhere_without_limits(): void
    {
        $policy = ResultsEntryPolicy::fromSettings(null, null);

        $this->assertTrue($policy->mayEnter($this->at('2030-01-01')));
        $this->assertTrue($policy->placeOpen('1:0:2:A'));
        $this->assertTrue($policy->mayChange('2000-01-01 00:00:00', $this->at('2030-01-01')));
        $this->assertFalse($policy->blocksAccess());
    }

    #[Test]
    public function the_entry_window_opens_only_its_places(): void
    {
        $policy = ResultsEntryPolicy::fromSettings(['open' => ['1:0:2:A'], 'published' => []], null);

        $this->assertTrue($policy->placeOpen(ResultsEntryPolicy::placeKey(1, null, 2, 'A')));
        $this->assertFalse($policy->placeOpen(ResultsEntryPolicy::placeKey(1, null, 2, 'B')));
        // A stored page with nothing open closes every place.
        $this->assertFalse(ResultsEntryPolicy::fromSettings(['open' => []], null)->placeOpen('1:0:2:A'));
    }

    #[Test]
    public function the_modes_and_the_last_date(): void
    {
        $now = $this->at('2026-12-06 10:00');
        $this->assertFalse(ResultsEntryPolicy::fromSettings(null, ['mode' => 'view_only'])->mayEnter($now));
        $blocked = ResultsEntryPolicy::fromSettings(null, ['mode' => 'blocked']);
        $this->assertFalse($blocked->mayEnter($now));
        $this->assertTrue($blocked->blocksAccess());
        // An unknown mode is the default «إدخال وتعديل».
        $this->assertTrue(ResultsEntryPolicy::fromSettings(null, ['mode' => 'other'])->mayEnter($now));
        // «أو حتى تاريخ»: the whole last day counts.
        $this->assertTrue(ResultsEntryPolicy::fromSettings(null, ['mode' => 'edit', 'until' => '2026-12-06'])->mayEnter($this->at('2026-12-06 23:59')));
        $this->assertFalse(ResultsEntryPolicy::fromSettings(null, ['mode' => 'timed', 'until' => '2026-12-05'])->mayEnter($now));
    }

    #[Test]
    public function a_mark_may_change_only_within_the_limit_of_its_first_entry(): void
    {
        $policy = ResultsEntryPolicy::fromSettings(null, ['mode' => 'timed', 'days' => '1', 'hours' => '2', 'minutes' => '']);

        $this->assertTrue($policy->mayChange('2026-12-05 09:00:00', $this->at('2026-12-06 11:00:00')));
        $this->assertFalse($policy->mayChange('2026-12-05 09:00:00', $this->at('2026-12-06 11:01:00')));
        // A new mark has no first entry yet.
        $this->assertTrue($policy->mayChange(null, $this->at('2030-01-01')));
        // The limit applies to edit / timed only.
        $this->assertTrue(ResultsEntryPolicy::fromSettings(null, ['mode' => 'view_only', 'days' => '1'])->mayChange('2000-01-01', $this->at('2030-01-01')));
    }
}
