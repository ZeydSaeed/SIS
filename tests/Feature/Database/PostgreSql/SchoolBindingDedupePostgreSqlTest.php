<?php

namespace Tests\Feature\Database\PostgreSql;

use App\Infrastructure\Database\SisPostgresConnection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * PP-016 (18-page-speed.mdc): the transaction-local school binding is skipped only when it cannot change anything; the
 * school the server holds is always the one the code last bound.
 */
final class SchoolBindingDedupePostgreSqlTest extends TestCase
{
    private const BIND = "SELECT set_config('app.current_school_id', ?, true)";

    private int $sent = 0;

    protected function setUp(): void
    {
        parent::setUp();
        DB::listen(function (QueryExecuted $q): void {
            if (str_contains($q->sql, "set_config('app.current_school_id', ?, true)")) {
                $this->sent++;
            }
        });
    }

    private function school(): ?string
    {
        $v = DB::selectOne("SELECT current_setting('app.current_school_id', true) AS v")->v;

        return $v === '' ? null : $v;
    }

    #[Test]
    public function the_connection_is_the_deduplicating_one(): void
    {
        $this->assertInstanceOf(SisPostgresConnection::class, DB::connection());
    }

    #[Test]
    public function outside_a_transaction_the_void_binding_is_not_sent_and_changes_nothing(): void
    {
        DB::statement("SELECT set_config('app.current_school_id', '3', false)");
        DB::statement(self::BIND, ['9']);
        $this->assertSame(0, $this->sent);
        $this->assertSame('3', $this->school());
        DB::statement("SELECT set_config('app.current_school_id', '', false)");
    }

    #[Test]
    public function inside_a_transaction_a_repeat_is_skipped_and_a_change_is_sent(): void
    {
        DB::transaction(function (): void {
            DB::statement(self::BIND, ['5']);
            DB::statement(self::BIND, ['5']);
            DB::statement(self::BIND, ['5']);
            $this->assertSame(1, $this->sent);
            $this->assertSame('5', $this->school());
            DB::statement(self::BIND, ['6']);
            $this->assertSame(2, $this->sent);
            $this->assertSame('6', $this->school());
        });
    }

    #[Test]
    public function a_rolled_back_savepoint_forgets_what_it_bound(): void
    {
        DB::transaction(function (): void {
            DB::statement(self::BIND, ['5']);
            try {
                DB::transaction(function (): void {
                    DB::statement(self::BIND, ['6']);
                    throw new RuntimeException('inner fails');
                });
            } catch (RuntimeException) {
            }
            // The savepoint's 6 is gone on the server: 5 again.
            $this->assertSame('5', $this->school());
            // Binding 6 again must reach the server (not be skipped as «already 6»).
            DB::statement(self::BIND, ['6']);
            $this->assertSame('6', $this->school());
        });
    }

    #[Test]
    public function a_binding_made_another_way_is_never_assumed(): void
    {
        DB::transaction(function (): void {
            DB::statement(self::BIND, ['5']);
            DB::select("SELECT set_config('app.current_school_id', '8', true)");
            $this->assertSame('8', $this->school());
            DB::statement(self::BIND, ['5']);
            $this->assertSame('5', $this->school());
        });
    }

    #[Test]
    public function a_new_transaction_binds_again(): void
    {
        DB::transaction(fn () => DB::statement(self::BIND, ['5']));
        DB::transaction(function (): void {
            $this->assertNull($this->school());
            DB::statement(self::BIND, ['5']);
            $this->assertSame('5', $this->school());
        });
        $this->assertSame(2, $this->sent);
    }
}
