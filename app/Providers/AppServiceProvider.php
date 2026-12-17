<?php

namespace App\Providers;

use App\Database\ProtectedDatabaseGuard;
use App\Infrastructure\Database\ResettingPostgresConnector;
use App\Infrastructure\Database\SisPostgresConnection;
use App\Security\Validation\RobustValidator;
use Carbon\CarbonImmutable;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * @var list<string>
     */
    private const DESTRUCTIVE_ARTISAN_COMMANDS = [
        'migrate:fresh',
        'migrate:refresh',
        'migrate:reset',
        'db:wipe',
        'schema:drop',
    ];

    public function register(): void
    {
        $this->app->singleton(ProtectedDatabaseGuard::class);
        // PP-014: persistent PostgreSQL connections for the web server, wiped before each request.
        $this->app->bind('db.connector.pgsql', static fn (): ResettingPostgresConnector => new ResettingPostgresConnector);
        // PP-016: the school's transaction-local RLS binding is not re-sent when it cannot change anything.
        Connection::resolverFor('pgsql', static fn ($pdo, string $database, string $prefix, array $config): SisPostgresConnection => new SisPostgresConnection($pdo, $database, $prefix, $config));
    }

    public function boot(): void
    {
        $this->configureDefaults();
        $this->hardenValidator();
        $this->protectDestructiveArtisanCommands();
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        $guard = $this->app->make(ProtectedDatabaseGuard::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction() || $guard->isProtected()
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /** Hostile values in date fields fail validation (422) instead of crashing the request (500). */
    protected function hardenValidator(): void
    {
        Validator::resolver(static fn ($translator, array $data, array $rules, array $messages, array $attributes): RobustValidator => new RobustValidator($translator, $data, $rules, $messages, $attributes));
    }

    protected function protectDestructiveArtisanCommands(): void
    {
        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            $command = (string) $event->command;

            if (! in_array($command, self::DESTRUCTIVE_ARTISAN_COMMANDS, true)) {
                return;
            }

            $this->app->make(ProtectedDatabaseGuard::class)->assertSafeForDestructiveOperations();
        });
    }
}
