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
            // Inertia 3: the page is JSON inside <script data-page="app" type="application/json"> (older: an attribute).
            // Without the version the «inertia» pass would silently be a full page load again.
            if ($version === null && preg_match('#<script[^>]*data-page="app"[^>]*>(.*?)</script>#s', $body, $m)) {
                $version = json_decode($m[1], true)['version'] ?? null;
            } elseif ($version === null && preg_match('/data-page="(\{[^"]+)"/', $body, $m)) {
                $version = json_decode(html_entity_decode($m[1]), true)['version'] ?? null;
            }
            if ($pass === 'inertia' && $response->headers->get('X-Inertia') !== 'true') {
                $pass = 'FULL!';
            }
            printf("%-40s %-8s %6d %7.1f ms %8d %7.1f ms %6.1f KB\n", $url, $pass, $response->getStatusCode(), $ms, $queries, $queryMs, strlen($body) / 1024);
            if ($pass === 'inertia' && ($top = (int) getenv('PROBE_REPEATS')) > 0) {
                arsort($seen);
                foreach (array_slice(array_filter($seen, static fn (int $n): bool => $n > 1), 0, $top, true) as $sql => $n) {
                    printf("      %3dx  %s\n", $n, $sql);
                }
            }
            $app->forgetInstance('request');
            // PROBE_PROPS=1 (PP-022): the cost of each prop alone — an Inertia partial reload resolves only the props it
            // names, so «only this prop» minus «only a prop that does not exist» (the baseline: middleware, controller,
            // the props computed eagerly) is what that prop costs. Best of 3 each.
            if ($pass === 'inertia' && getenv('PROBE_PROPS') === '1') {
                $page = json_decode($body, true);
                $component = (string) ($page['component'] ?? '');
                $partial = function (string $only) use ($url, $version, $component, $kernel, $app, $user, &$queries, &$queryMs): array {
                    $best = [INF, 0, 0.0];
                    for ($i = 0; $i < 3; $i++) {
                        $r = Request::create($url, 'GET');
                        foreach (['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $version, 'X-Requested-With' => 'XMLHttpRequest',
                            'X-Inertia-Partial-Component' => $component, 'X-Inertia-Partial-Data' => $only] as $k => $v) {
                            $r->headers->set($k, $v);
                        }
                        $app['auth']->guard('web')->setUser($user);
                        [$queries, $queryMs] = [0, 0.0];
                        $t = hrtime(true);
                        $resp = $kernel->handle($r);
                        $ms = (hrtime(true) - $t) / 1e6;
                        $kernel->terminate($r, $resp);
                        $app->forgetInstance('request');
                        if ($ms < $best[0]) {
                            $best = [$ms, $queries, $queryMs];
                        }
                    }

                    return $best;
                };
                [$baseMs, $baseQ] = $partial('__probe_none__');
                printf("      %-34s %7.1f ms %4d q   (middleware + controller + eager props)\n", 'baseline', $baseMs, $baseQ);
                $rows = [];
                foreach (array_keys($page['props'] ?? []) as $prop) {
                    if ($prop === 'errors') {
                        continue;
                    }
                    [$ms, $q, $sql] = $partial($prop);
                    $rows[$prop] = [$ms - $baseMs, $q - $baseQ, $sql];
                }
                uasort($rows, static fn (array $a, array $b): int => $b[0] <=> $a[0]);
                foreach (array_slice($rows, 0, (int) (getenv('PROBE_PROPS_TOP') ?: 12), true) as $prop => [$ms, $q, $sql]) {
                    printf("      + %-32s %7.1f ms %4d q %6.1f ms sql\n", $prop, $ms, $q, $sql);
                }
            }
        }
    }
} finally {
    $db->rollBack();
}
