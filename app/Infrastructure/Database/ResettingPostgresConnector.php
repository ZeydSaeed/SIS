<?php

namespace App\Infrastructure\Database;

use Illuminate\Database\Connectors\PostgresConnector;
use PDO;

/**
 * PP-014 (18-page-speed.mdc, owner's decision 2026-12-17): persistent PostgreSQL connections for the web server.
 *
 * A fresh connection per request cost 80–250 ms (connect + PostgreSQL loading its catalogue for every table the request
 * touches). A web worker now keeps its connection — and that warm catalogue — between requests.
 *
 * Tenant isolation: the school (`app.current_school_id`) and any other session state live on the connection, so a reused
 * connection is wiped BEFORE the request runs anything: `ROLLBACK` (a transaction a failed request left open) and
 * `DISCARD ALL` (every session variable, prepared statement, temporary table and session lock). Laravel's own settings
 * (time zone, search path, isolation) are applied after the wipe, as on a new connection.
 *
 * `persistent` (config/database.php, DB_PERSISTENT): `web` (default — persistent outside the command line only; queue
 * workers and artisan keep one connection per process anyway), `always`, `never`. Read at runtime, so a cached config
 * built from the command line does not switch it off for the web server.
 */
final class ResettingPostgresConnector extends PostgresConnector
{
    public function createConnection($dsn, array $config, array $options)
    {
        $persistent = self::persistent((string) ($config['persistent'] ?? 'web'));
        if ($persistent) {
            $options[PDO::ATTR_PERSISTENT] = true;
        }
        $pdo = parent::createConnection($dsn, $config, $options);
        if ($persistent) {
            self::wipe($pdo);
        }

        return $pdo;
    }

    public static function persistent(string $mode): bool
    {
        return match ($mode) {
            'always' => true,
            'never' => false,
            default => PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg',
        };
    }

    /** Leaves the connection as a new one: no open transaction, no session state of an earlier request. */
    private static function wipe(PDO $pdo): void
    {
        // Outside a transaction PostgreSQL answers ROLLBACK with a warning only.
        $pdo->query('ROLLBACK');
        $pdo->query('DISCARD ALL');
    }
}
