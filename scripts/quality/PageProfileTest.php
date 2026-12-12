<?php

namespace Tests\Scratch;

use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * QA GATE 6 — per-page profile on a sis_e2e_qa* database: wall time, SQL count / time, slowest statements and
 * repeated statement shapes (N+1). Reads only (each request inside a rolled-back transaction).
 *
 * DB_DATABASE=sis_e2e_qa_c SIS_PGSQL_TEST_DATABASE=sis_e2e_qa_c SIS_DESTRUCTIVE_ALLOWED_DATABASES=sis_e2e_qa_c \
 * PROFILE_PAGES=/students,/exams/results PROFILE_OUT=<file.json> \
 * php -d memory_limit=2G -d opcache.enable_cli=1 vendor/bin/phpunit -c phpunit.database-pgsql.xml scripts/quality/PageProfileTest.php
 */
final class PageProfileTest extends TestCase
{
    #[Test]
    public function profile(): void
    {
        $db = DB::connection()->getDatabaseName();
        $this->assertStringStartsWith('sis_e2e_qa', $db, 'isolation: refusing to run on '.$db);
        $pages = explode(',', (string) (getenv('PROFILE_PAGES') ?: '/dashboard,/students,/teachers,/attendance,/timetable,/enrollments,/exams/results,/exams/review,/results/reports,/admission/follow-up,/curriculum/curricula'));
        $runs = (int) (getenv('PROFILE_RUNS') ?: 3);
        $user = User::query()->findOrFail(1);

        $queries = [];
        DB::listen(static function (QueryExecuted $q) use (&$queries): void {
            $queries[] = ['sql' => $q->sql, 'ms' => $q->time, 'bindings' => $q->bindings];
        });

        $report = [];
        foreach ($pages as $page) {
            $samples = [];
            for ($i = 0; $i <= $runs; $i++) { // run 0 warms caches and is discarded
                DB::beginTransaction();
                $this->flushSession();
                $queries = [];
                $t = hrtime(true);
                $response = $this->actingAs($user)->withSession(['current_school_id' => 1])->get($page);
                $status = $response->getStatusCode();
                $bytes = strlen((string) $response->getContent());
                $wall = (hrtime(true) - $t) / 1e6;
                DB::rollBack();
                app('auth')->forgetGuards();
                if ($i === 0) {
                    continue;
                }
                $shapes = [];
                foreach ($queries as $q) {
                    $shape = preg_replace(['/\s+/', '/\b\d+\b/', "/'[^']*'/"], [' ', 'N', "'S'"], $q['sql']);
                    $shapes[$shape] ??= ['n' => 0, 'ms' => 0.0];
                    $shapes[$shape]['n']++;
                    $shapes[$shape]['ms'] += $q['ms'];
                }
                uasort($shapes, static fn (array $a, array $b): int => $b['ms'] <=> $a['ms']);
                $samples[] = [
                    'status' => $status, 'bytes' => $bytes, 'wall_ms' => round($wall, 1), 'queries' => count($queries),
                    'sql_ms' => round(array_sum(array_column($queries, 'ms')), 1),
                    'top' => array_slice(array_map(static fn (string $s, array $v): array => ['n' => $v['n'], 'ms' => round($v['ms'], 1), 'sql' => mb_substr($s, 0, 220)], array_keys($shapes), $shapes), 0, 5),
                    'repeated' => array_values(array_map(static fn (string $s, array $v): array => ['n' => $v['n'], 'ms' => round($v['ms'], 1), 'sql' => mb_substr($s, 0, 220)], array_keys(array_filter($shapes, static fn (array $v): bool => $v['n'] >= 5)), array_filter($shapes, static fn (array $v): bool => $v['n'] >= 5))),
                ];
            }
            $walls = array_column($samples, 'wall_ms');
            sort($walls);
            $slowest = $queries === [] ? null : array_reduce($queries, static fn (?array $c, array $q): array => $c === null || $q['ms'] > $c['ms'] ? $q : $c);
            $report[$page] = ['slowest_full' => $slowest, 'status' => $samples[0]['status'], 'bytes' => $samples[0]['bytes'], 'wall_ms_median' => $walls[intdiv(count($walls), 2)], 'queries' => $samples[0]['queries'], 'sql_ms' => $samples[0]['sql_ms'], 'top' => $samples[0]['top'], 'repeated' => $samples[0]['repeated']];
        }
        file_put_contents((string) getenv('PROFILE_OUT'), json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->assertNotEmpty($report);
    }
}
