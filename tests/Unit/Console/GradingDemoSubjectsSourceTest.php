<?php

namespace Tests\Unit\Console;

use Illuminate\Contracts\Console\Kernel;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * QA-D-002: sis:grading-demo found no subjects on data built by sis:e2e-seed (its curricula carry no class) and
 * reported «0 results» as a success. --subjects-from=enrollments is the opt-in source; anything else is refused
 * before the database is touched. The default (curriculum) keeps the old behaviour.
 */
final class GradingDemoSubjectsSourceTest extends TestCase
{
    #[Test]
    public function an_unknown_subjects_source_is_refused(): void
    {
        $this->artisan('sis:grading-demo', ['--force' => true, '--subjects-from' => 'everything'])
            ->expectsOutputToContain('--subjects-from must be curriculum or enrollments.')
            ->assertFailed();
    }

    #[Test]
    public function the_default_source_is_the_curriculum(): void
    {
        $definition = $this->app->make(Kernel::class)->all()['sis:grading-demo']->getDefinition();

        $this->assertSame('curriculum', $definition->getOption('subjects-from')->getDefault());
    }
}
