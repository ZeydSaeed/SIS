<?php

namespace Tests\Feature\Database\PostgreSql;

use App\Infrastructure\Database\ResettingPostgresConnector;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PP-014 (18-page-speed.mdc): a persistent connection reused by the next request carries nothing of the previous one —
 * no school, no open transaction — and gets Laravel's session settings again. Uses its own connection name so the
 * suite's default connection is untouched.
 */
final class PersistentConnectionIsolationPostgreSqlTest extends TestCase
{
    private const NAME = 'pgsql_persistent_probe';

    protected function tearDown(): void
    {
        DB::purge(self::NAME);
        parent::tearDown();
    }

    #[Test]
    public function a_reused_connection_starts_without_the_previous_requests_school_or_transaction(): void
    {
        config(['database.connections.'.self::NAME => ['persistent' => 'always'] + config('database.connections.pgsql')]);

        // «Request 1»: binds a school, a transfer target, opens a transaction and dies without cleaning up.
        $first = DB::connection(self::NAME);
        $pid = (int) $first->selectOne('SELECT pg_backend_pid() AS pid')->pid;
        $first->statement("SELECT set_config('app.current_school_id', '77', false)");
        $first->statement("SELECT set_config('app.transfer_target_school_id', '5', false)");
        $first->getPdo()->exec('BEGIN');
        $first->statement("SELECT set_config('search_path', 'public', false)");
        DB::purge(self::NAME);

        // «Request 2» gets the very same server process (the connection really is reused) …
        $second = DB::connection(self::NAME);
        $this->assertSame($pid, (int) $second->selectOne('SELECT pg_backend_pid() AS pid')->pid);

        // … with no school, no transfer target, no open transaction …
        $this->assertContains($second->selectOne("SELECT current_setting('app.current_school_id', true) AS v")->v, [null, '']);
        $this->assertContains($second->selectOne("SELECT current_setting('app.transfer_target_school_id', true) AS v")->v, [null, '']);
        $this->assertFalse($second->getPdo()->inTransaction());
        try {
            $second->statement('SAVEPOINT pp014');
            $this->fail('A transaction was still open on the reused connection.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('SAVEPOINT can only be used in transaction blocks', $e->getMessage());
        }

        // … and Laravel's own settings applied again after the wipe.
        $this->assertSame('UTC', $second->selectOne('SHOW timezone')->TimeZone ?? $second->selectOne('SHOW timezone')->timezone);
        $this->assertStringContainsString('organization', (string) $second->selectOne('SHOW search_path')->search_path);
    }

    #[Test]
    public function the_default_mode_is_persistent_for_the_web_server_only(): void
    {
        $this->assertFalse(ResettingPostgresConnector::persistent('web'), 'the command line (tests, queue, artisan) stays non-persistent');
        $this->assertTrue(ResettingPostgresConnector::persistent('always'));
        $this->assertFalse(ResettingPostgresConnector::persistent('never'));
        $this->assertSame('web', config('database.connections.pgsql.persistent'));
    }
}
