<?php

namespace Tests\Feature\Database\PostgreSql;

use App\Models\User;
use App\Support\Ops\OpsWorkspaceBootstrap;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Database\PostgreSqlIntegrationTestCase;

/**
 * A closed (4) or archived (5) academic year is read-only in every module (owner's request, 2026-12-13): the
 * trigger `academic_year_lock` on every table with `academic_year_id`, and the page's message instead of a 500.
 */
final class AcademicYearLockTriggersPostgreSqlTest extends PostgreSqlIntegrationTestCase
{
    private function yearWithTerm(string $code, int $status = 1): int
    {
        $id = (int) DB::table('academic.academic_years')->insertGetId([
            'code' => $code, 'name' => $code, 'start_date' => '2095-09-01', 'end_date' => '2096-06-30',
            'is_current' => false, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('academic.terms')->insert([
            'academic_year_id' => $id, 'code' => 'T1', 'name' => 'الفصل الأول', 'start_date' => '2095-09-01',
            'end_date' => '2096-01-31', 'term_order' => 1, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('academic.academic_years')->where('id', $id)->update(['status' => $status]);

        return $id;
    }

    private function assertLocked(callable $write): void
    {
        DB::statement('SAVEPOINT lock_probe');
        try {
            $write();
            $this->fail('The write into a closed year was not refused.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('academic.year_locked', $e->getMessage());
        } finally {
            DB::statement('ROLLBACK TO SAVEPOINT lock_probe');
        }
    }

    #[Test]
    public function every_table_with_an_academic_year_has_the_lock_trigger(): void
    {
        $missing = DB::select("
            SELECT n.nspname || '.' || c.relname AS t
            FROM pg_attribute a
            JOIN pg_class c ON c.oid = a.attrelid
            JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE a.attname = 'academic_year_id' AND NOT a.attisdropped
              AND c.relkind IN ('r', 'p') AND NOT c.relispartition
              AND n.nspname NOT IN ('pg_catalog', 'information_schema')
              AND NOT EXISTS (SELECT 1 FROM pg_trigger g WHERE g.tgrelid = c.oid AND g.tgname = 'academic_year_lock')
        ");

        $this->assertSame([], array_map(static fn (object $r): string => $r->t, $missing));
    }

    #[Test]
    public function rows_of_a_closed_or_archived_year_cannot_be_added_changed_or_deleted(): void
    {
        foreach ([4, 5] as $status) {
            $id = $this->yearWithTerm('LOCK-'.$status, $status);

            $this->assertLocked(fn () => DB::table('academic.terms')->insert([
                'academic_year_id' => $id, 'code' => 'T2', 'name' => 'x', 'start_date' => '2096-02-01',
                'end_date' => '2096-06-30', 'term_order' => 2, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]));
            $this->assertLocked(fn () => DB::table('academic.terms')->where('academic_year_id', $id)->update(['name' => 'x']));
            $this->assertLocked(fn () => DB::table('academic.terms')->where('academic_year_id', $id)->delete());
        }

        // An open year is not affected; reopening a closed one opens its rows again.
        $open = $this->yearWithTerm('LOCK-OPEN');
        DB::table('academic.terms')->where('academic_year_id', $open)->update(['name' => 'مفتوح']);
        $closed = (int) DB::table('academic.academic_years')->where('code', 'LOCK-4')->value('id');
        DB::table('academic.academic_years')->where('id', $closed)->update(['status' => 1]);
        DB::table('academic.terms')->where('academic_year_id', $closed)->update(['name' => 'أُعيد فتحها']);
        $this->assertSame('أُعيد فتحها', DB::table('academic.terms')->where('academic_year_id', $closed)->value('name'));
    }

    #[Test]
    public function a_module_page_shows_the_message_and_the_years_page_reopens_the_year(): void
    {
        $user = User::factory()->create();
        config(['security.ops_bootstrap_enabled' => true]);
        $context = app(OpsWorkspaceBootstrap::class)->bootstrapFor($user);
        $this->actingAs($user)->withSession(['current_school_id' => $context['school_id']]);
        $id = $this->yearWithTerm('LOCK-WEB', 4);

        // «العطل» (a module page): a holiday in the closed year — the message, not a 500, and nothing written.
        $this->withHeader('X-Idempotency-Key', 'lock-holiday-1')
            ->post('/leave/holidays', ['academic_year_id' => $id, 'name' => 'عطلة', 'start_date' => '2095-10-01', 'end_date' => '2095-10-01', 'holiday_type' => 2])
            ->assertRedirect()
            ->assertSessionHas('error', 'academic.year_locked');
        $this->assertSame(0, DB::table('academic.holidays')->where('academic_year_id', $id)->count());

        // The year's own page refuses to edit it while it stays closed …
        $payload = [
            'name' => 'معدلة', 'start_date' => '2095-09-01', 'end_date' => '2096-06-30', 'year_status' => 4,
            'terms' => [['id' => (int) DB::table('academic.terms')->where('academic_year_id', $id)->value('id'), 'code' => 'T1', 'name' => 'الفصل الأول', 'start_date' => '2095-09-01', 'end_date' => '2096-01-31']],
            'breaks' => [], 'events' => [],
        ];
        $this->withHeader('X-Idempotency-Key', 'lock-year-1')->patch("/organization/academic-years/{$id}", $payload)
            ->assertSessionHasErrors(['academic_year' => 'academic.year_locked']);

        // … and saves when the same save reopens it.
        $this->withHeader('X-Idempotency-Key', 'lock-year-2')->patch("/organization/academic-years/{$id}", ['year_status' => 1] + $payload)
            ->assertSessionHasNoErrors();
        $this->assertSame('معدلة', DB::table('academic.academic_years')->where('id', $id)->value('name'));

        // A year created closed gets its terms first, then the lock.
        $this->withHeader('X-Idempotency-Key', 'lock-year-3')->post('/organization/academic-years', [
            'code' => 'LOCK-NEW', 'name' => 'مغلقة من البداية', 'start_date' => '2097-09-01', 'end_date' => '2098-06-30', 'year_status' => 5,
            'terms' => [['id' => null, 'code' => 'T1', 'name' => 'الفصل', 'start_date' => '2097-09-01', 'end_date' => '2098-06-30']],
            'breaks' => [], 'events' => [],
        ])->assertSessionHasNoErrors();
        $new = (int) DB::table('academic.academic_years')->where('code', 'LOCK-NEW')->value('id');
        $this->assertSame(5, (int) DB::table('academic.academic_years')->where('id', $new)->value('status'));
        $this->assertSame(1, DB::table('academic.terms')->where('academic_year_id', $new)->count());
    }
}
