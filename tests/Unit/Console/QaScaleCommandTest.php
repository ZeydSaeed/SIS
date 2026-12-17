<?php

namespace Tests\Unit\Console;

use Illuminate\Contracts\Console\Kernel;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * sis:qa-scale tops an isolated sis_e2e* database up to the QA load-stage sizes. Anywhere else it refuses before
 * touching anything — the test database of this suite is not a sis_e2e* PostgreSQL database.
 */
final class QaScaleCommandTest extends TestCase
{
    #[Test]
    public function it_refuses_a_database_that_is_not_an_isolated_e2e_copy(): void
    {
        $this->artisan('sis:qa-scale', ['--students' => 1])
            ->expectsOutputToContain('Refused:')
            ->assertFailed();
    }

    #[Test]
    public function the_capacity_option_is_opt_in(): void
    {
        $definition = $this->app->make(Kernel::class)->all()['sis:qa-scale']->getDefinition();

        $this->assertNull($definition->getOption('section-capacity')->getDefault());
        $this->assertNull($definition->getOption('sections-per-class')->getDefault());
    }
}
