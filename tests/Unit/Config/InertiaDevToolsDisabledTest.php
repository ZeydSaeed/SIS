<?php

namespace Tests\Unit\Config;

use Inertia\DevTools\DevTools;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * QA-D-001: inertia-laravel 3.8 DevTools records every request's page props and serves them without authentication
 * whenever APP_ENV=local. It must stay off unless INERTIA_DEVTOOLS_ENABLED is set on purpose, in every environment.
 */
final class InertiaDevToolsDisabledTest extends TestCase
{
    #[Test]
    public function devtools_are_off_by_default_even_in_the_local_environment(): void
    {
        $config = require base_path('config/inertia.php');

        $this->assertArrayHasKey('devtools', $config, 'config/inertia.php must pin the devtools switch');
        $this->assertFalse($config['devtools']['enabled'], 'devtools must default to off (INERTIA_DEVTOOLS_ENABLED unset)');
        // The package merges config shallowly: the project block must carry every key the package reads.
        foreach (['except', 'storage', 'middleware', 'gate'] as $key) {
            $this->assertArrayHasKey($key, $config['devtools']);
        }

        $this->app->detectEnvironment(static fn (): string => 'local');
        $this->assertFalse(DevTools::enabled());
    }

    #[Test]
    public function the_devtools_entries_endpoint_is_not_served(): void
    {
        $this->get('/_inertia/devtools/entries')->assertNotFound();
    }
}
