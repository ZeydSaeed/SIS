<?php

/**
 * Load test (18-page-speed.mdc): N signed-in sessions for the k6 scenario `authenticated-pages.js`, one per virtual
 * user, so no two users share a session row. Refuses anything but an isolated `sis_e2e*` database.
 *
 *   DB_DATABASE=sis_e2e_load LOAD_SESSIONS=200 LOAD_OUT=<file.json> php artisan tinker --execute="require 'tests/load/make-sessions.php';"
 *
 * Writes [{name, value}] cookies (encrypted as the app's EncryptCookies expects). Database or file session store. Delete the sessions afterwards:
 * they are ordinary rows of the throwaway database's `sessions` table.
 */
use Illuminate\Auth\SessionGuard;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$database = DB::getDatabaseName();
if (! str_starts_with($database, 'sis_e2e')) {
    throw new RuntimeException("refusing to write sessions into {$database}");
}
$count = max(1, (int) (getenv('LOAD_SESSIONS') ?: 50));
$out = (string) getenv('LOAD_OUT');
if ($out === '') {
    throw new RuntimeException('LOAD_OUT is required');
}
// Users who can open the staff pages: every account holding a role in a school, the first ones first — or only
// LOAD_USERS (ids, comma separated): a scenario that visits every page needs accounts allowed on every page, else the
// run measures 403s (correct refusals) instead of pages.
$only = array_values(array_filter(array_map('intval', explode(',', (string) getenv('LOAD_USERS')))));
$holders = DB::table('security.user_roles')->whereNotNull('school_id')
    ->when($only !== [], static fn ($q) => $q->whereIn('user_id', $only))
    ->select('user_id', 'school_id')->distinct()->orderBy('user_id')->limit($count)->get();
if ($holders->isEmpty()) {
    throw new RuntimeException('no user holds a school role');
}
$cookieName = (string) config('session.cookie');
$json = config('session.serialization') === 'json';
$rows = [];
$cookies = [];
for ($i = 0; $i < $count; $i++) {
    $holder = $holders[$i % $holders->count()];
    $id = Str::random(40);
    $payload = [
        '_token' => Str::random(40),
        'login_web_'.sha1(SessionGuard::class) => (int) $holder->user_id,
        'current_school_id' => (int) $holder->school_id,
        '_previous' => ['url' => 'http://127.0.0.1/'],
        '_flash' => ['old' => [], 'new' => []],
    ];
    $data = $json ? (string) json_encode($payload) : serialize($payload);
    if (config('session.driver') === 'file') {
        // FileSessionHandler: one file per session id holding the stored string as is.
        file_put_contents(rtrim((string) config('session.files'), '/\\').DIRECTORY_SEPARATOR.$id, $data);
    } else {
        $rows[] = [
            'id' => $id,
            'user_id' => (int) $holder->user_id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'k6',
            'payload' => base64_encode($data),
            'last_activity' => time(),
        ];
    }
    $cookies[] = ['name' => $cookieName, 'value' => Crypt::encrypt(CookieValuePrefix::create($cookieName, Crypt::getKey()).$id, false), 'user_id' => (int) $holder->user_id];
}
foreach (array_chunk($rows, 500) as $chunk) {
    DB::table((string) config('session.table', 'sessions'))->insert($chunk);
}
file_put_contents($out, json_encode($cookies));
echo count($cookies).' sessions for '.$holders->count()." user(s) on {$database}\n";
