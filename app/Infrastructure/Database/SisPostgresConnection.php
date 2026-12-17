<?php

namespace App\Infrastructure\Database;

use Closure;
use Illuminate\Database\PostgresConnection;

/**
 * PP-016 (18-page-speed.mdc, owner's decision 2026-12-17): ~40 repositories bind the school for row-level security with
 * `SELECT set_config('app.current_school_id', ?, true)` before each read — 25 times in one «الجدول المدرسي» request.
 *
 * That statement is transaction-local (`true`), so:
 * - outside a transaction it changes nothing (its effect ends with the statement): it is not sent;
 * - inside a transaction, the same school bound again in the same transaction changes nothing: it is not sent.
 * Every other case runs as before. The memo of «bound in this transaction» is dropped at every transaction boundary
 * (begin, commit, rollback — savepoints included) and by any other statement that names the school variable or resets
 * the session, so a value is never assumed that the server does not hold. The session-level binding of
 * SchoolContextMiddleware (`set_config(…, false)`) is untouched.
 */
final class SisPostgresConnection extends PostgresConnection
{
    private const LOCAL_BIND = "SELECT set_config('app.current_school_id', ?, true)";

    /** The school bound with LOCAL_BIND in the open transaction, or null (unknown / none). */
    private ?string $boundInTransaction = null;

    public function statement($query, $bindings = [])
    {
        if (self::normalize($query) === self::LOCAL_BIND && count($bindings) === 1) {
            $value = (string) array_values($bindings)[0];
            if ($this->pretending() === false) {
                // Outside a transaction (the server's own state, not only Laravel's counter) the local setting is void.
                if (! $this->getPdo()->inTransaction()) {
                    return true;
                }
                if ($this->boundInTransaction === $value) {
                    return true;
                }
            }
            $result = parent::statement($query, $bindings);
            $this->boundInTransaction = $value;

            return $result;
        }

        return parent::statement($query, $bindings);
    }

    protected function run($query, $bindings, Closure $callback)
    {
        if (self::normalize($query) !== self::LOCAL_BIND && self::touchesSession($query)) {
            $this->boundInTransaction = null;
        }

        return parent::run($query, $bindings, $callback);
    }

    public function beginTransaction()
    {
        $this->boundInTransaction = null;
        parent::beginTransaction();
    }

    public function commit()
    {
        $this->boundInTransaction = null;
        parent::commit();
    }

    public function rollBack($toLevel = null)
    {
        $this->boundInTransaction = null;
        parent::rollBack($toLevel);
    }

    public function disconnect()
    {
        $this->boundInTransaction = null;
        parent::disconnect();
    }

    private static function normalize(string $query): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $query));
    }

    /** A statement that may change the school variable or the transaction outside Laravel's own calls. */
    private static function touchesSession(string $query): bool
    {
        return str_contains($query, 'app.current_school_id')
            || preg_match('/^\s*(BEGIN|START|COMMIT|END|ROLLBACK|ABORT|SAVEPOINT|RELEASE|DISCARD|RESET|SET)\b/i', $query) === 1;
    }
}
