<?php

use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Page-speed probe (rule 18-page-speed.mdc). Measures, per page, the server time, the number of SQL queries, their time
 * and the response size — as a first load, a warm load and an Inertia visit (what a click in the app costs).
 *
 * READ-ONLY: every request runs inside one PostgreSQL transaction that is rolled back at the end (sessions, audit
 * rows, cache writes — nothing persists). Run from Git Bash with path conversion off:
 *
 *   MSYS_NO_PATHCONV=1 php -d memory_limit=1G scripts/perf-probe.php <user-id> /students /teachers ...
 *
 * Options (environment): PROBE_QUERIES=1 prints every query (time + SQL) to STDERR; PROBE_REPEATS=<n> (top repeated
 * queries per page) prints the n most repeated statements — the N+1 / duplicate finder.
 */
$root = dirname(__DIR__);
$userId = (int) ($argv[1] ?? 0);
$urls = array_slice($argv, 2);
if ($userId <= 0 || $urls === []) {
    fwrite(STDERR, "usage: php scripts/perf-probe.php <user-id> <url> [<url> ...]\n");
    exit(2);
}
chdir($root);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$db = DB::connection();
$queries = 0;
$queryMs = 0.0;
$seen = [];
$printQueries = getenv('PROBE_QUERIES') === '1';
DB::listen(function ($q) use (&$queries, &$queryMs, &$seen, $printQueries): void {
    $queries++;
    $queryMs += $q->time;
    $sql = substr((string) preg_replace('/\s+/', ' ', $q->sql), 0, 140);
    $seen[$sql] = ($seen[$sql] ?? 0) + 1;
    if ($printQueries) {
        fwrite(STDERR, sprintf("%7.2f ms  %s\n", $q->time, $sql));
    }
});

$db->beginTransaction();
$user = User::query()->findOrFail($userId);
$version = null;
printf("%-40s %-8s %6s %10s %8s %10s %9s\n", 'page', 'pass', 'status', 'server', 'queries', 'sql', 'size');
try {
    foreach ($urls as $url) {
        foreach (['first', 'warm', 'inertia'] as $pass) {
            $request = Request::create($url, 'GET');
            if ($pass === 'inertia' && $version !== null) {
                $request->headers->set('X-Inertia', 'true');
                $request->headers->set('X-Inertia-Version', $version);
                $request->headers->set('X-Requested-With', 'XMLHttpRequest');
            }
            $app['auth']->guard('web')->setUser($user);
            [$queries, $queryMs, $seen] = [0, 0.0, []];
            $started = hrtime(true);
            $response = $kernel->handle($request);
            $ms = (hrtime(true) - $started) / 1e6;
            $kernel->terminate($request, $response);
            $body = (string) $response->getContent();
            if ($version === null && preg_match('/data-page="([^"]+)"/', $body, $m)) {
                $version = json_decode(html_entity_decode($m[1]), true)['version'] ?? null;
            }
            printf("%-40s %-8s %6d %7.1f ms %8d %7.1f ms %6.1f KB\n", $url, $pass, $response->getStatusCode(), $ms, $queries, $queryMs, strlen($body) / 1024);
            if ($pass === 'inertia' && ($top = (int) getenv('PROBE_REPEATS')) > 0) {
                arsort($seen);
                foreach (array_slice(array_filter($seen, static fn (int $n): bool => $n > 1), 0, $top, true) as $sql => $n) {
                    printf("      %3dx  %s\n", $n, $sql);
                }
            }
            $app->forgetInstance('request');
        }
    }
} finally {
    $db->rollBack();
}
