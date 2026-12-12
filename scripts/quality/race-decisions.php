<?php

/*
 * QA concurrency probe — run N copies at once against a sis_e2e_qa* copy (never sis):
 *   php artisan tinker --execute="require 'scripts/quality/race-decisions.php';"
 * env: RACE_SECTION, RACE_ROUNDS (default 10), RACE_ACTOR (default 3), RACE_TAG.
 * Each round applies «تطبيق قرار الدرجات» to the section and commits the results; prints one JSON line.
 */

use App\Application\Grading\Support\DecisionMarksService;
use App\Security\Context\SchoolContext;
use Illuminate\Support\Facades\DB;

$db = DB::connection()->getDatabaseName();
if (! str_starts_with($db, 'sis_e2e_qa')) {
    fwrite(STDERR, "refusing to run on {$db}\n");

    return;
}
$school = 1;
$year = (int) DB::table('academic.academic_years')->where('is_current', true)->value('id');
$section = (int) getenv('RACE_SECTION');
$rounds = (int) (getenv('RACE_ROUNDS') ?: 10);
$actor = (int) (getenv('RACE_ACTOR') ?: 3);
app(SchoolContext::class)->set($school);
DB::statement("SELECT set_config('app.current_school_id', ?, false)", [(string) $school]);

$ok = 0;
$errors = [];
$started = microtime(true);
for ($i = 0; $i < $rounds; $i++) {
    try {
        DB::transaction(static fn () => app(DecisionMarksService::class)->apply($school, $year, $section, $actor, null, null, true));
        $ok++;
    } catch (Throwable $e) {
        $key = get_class($e).': '.mb_substr($e->getMessage(), 0, 160);
        $errors[$key] = ($errors[$key] ?? 0) + 1;
    }
}
echo json_encode(['tag' => getenv('RACE_TAG'), 'ok' => $ok, 'errors' => $errors, 'seconds' => round(microtime(true) - $started, 2)], JSON_UNESCAPED_UNICODE), PHP_EOL;
