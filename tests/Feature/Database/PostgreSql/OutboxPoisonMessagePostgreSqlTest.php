<?php

namespace Tests\Feature\Database\PostgreSql;

use App\Infrastructure\Jobs\ProcessOutboxJob;
use App\Infrastructure\Persistence\Outbox\EloquentOutboxRepository;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Database\PostgreSqlIntegrationTestCase;

/**
 * Review 2026-12-11: the outbox must not be blocked by messages that keep failing, and two runs must not overlap.
 */
final class OutboxPoisonMessagePostgreSqlTest extends PostgreSqlIntegrationTestCase
{
    #[Test]
    public function a_message_that_failed_too_often_is_parked_and_no_longer_blocks_the_queue(): void
    {
        $table = 'audit.outbox_messages';
        DB::table($table)->delete();
        $insert = static fn (int $attempts): int => (int) DB::table($table)->insertGetId([
            'event_type' => 'Test\\UnknownEvent',
            'payload' => json_encode([]),
            'occurred_at' => now(),
            'attempts' => $attempts,
            'created_at' => now(),
        ]);
        $parked = $insert(EloquentOutboxRepository::MAX_ATTEMPTS);
        $retry = $insert(EloquentOutboxRepository::MAX_ATTEMPTS - 1);

        $outbox = app(EloquentOutboxRepository::class);
        $ids = array_map(static fn ($m): int => (int) $m->id, $outbox->fetchUnprocessed());

        $this->assertNotContains($parked, $ids, 'a message at the attempts cap is not fetched again');
        $this->assertContains($retry, $ids, 'a message below the cap is still retried');

        (new ProcessOutboxJob)->handle($outbox);

        $this->assertNotNull(DB::table($table)->where('id', $retry)->value('processed_at'));
        $this->assertNull(DB::table($table)->where('id', $parked)->value('processed_at'), 'parked, kept for an operator');
        $this->assertSame(1, DB::table($table)->where('id', $parked)->count(), 'never deleted');
    }

    #[Test]
    public function the_outbox_job_is_unique_so_two_runs_never_overlap(): void
    {
        $job = new ProcessOutboxJob;

        $this->assertInstanceOf(ShouldBeUnique::class, $job);
        $this->assertGreaterThan(0, $job->uniqueFor);
    }
}
