<?php

/*
 * QA load — N signed-in web sessions for one user on an isolated QA database (never sis), written to the FILE session
 * store the php -S workers use (SESSION_DRIVER=file), and their encrypted cookies to a JSON file for k6.
 * Needed because the login limiter (correctly) refuses many quick sign-ins of one account.
 *
 *   DB_DATABASE=sis_e2e_qa_c SESSION_DRIVER=file QA_SESSIONS=100 QA_SESSIONS_OUT=<file.json> \
 *   php artisan tinker --execute="require 'scripts/quality/load/make-sessions.php';"
 */

use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$db = DB::connection()->getDatabaseName();
if (! str_starts_with($db, 'sis_e2e_qa') || config('session.driver') !== 'file') {
    fwrite(STDERR, "refusing: database {$db}, session driver ".config('session.driver')."\n");

    return;
}
$count = max(1, (int) (getenv('QA_SESSIONS') ?: 50));
$user = User::query()->findOrFail((int) (getenv('QA_SESSION_USER') ?: 1));
$guard = 'login_web_'.sha1(SessionGuard::class);
$cookie = (string) config('session.cookie');
$handler = app('session')->driver()->getHandler();
$key = app('encrypter')->getKey();

$out = [];
for ($i = 0; $i < $count; $i++) {
    $id = Str::random(40);
    // The app stores sessions as JSON (config session.serialization = json — no PHP gadget chains if APP_KEY leaks).
    $encode = config('session.serialization') === 'json' ? static fn (array $a): string => (string) json_encode($a) : static fn (array $a): string => serialize($a);
    $payload = $encode([
        '_token' => Str::random(40),
        $guard => $user->getAuthIdentifier(),
        'current_school_id' => 1,
        '_previous' => ['url' => 'http://127.0.0.1/dashboard'],
        '_flash' => ['old' => [], 'new' => []],
    ]);
    $handler->write($id, $payload);
    // URL-encoded as Laravel sends it: a raw base64 «+» would reach PHP as a space and fail decryption.
    $out[] = [$cookie => rawurlencode(Crypt::encrypt(CookieValuePrefix::create($cookie, $key).$id, false))];
}
file_put_contents((string) getenv('QA_SESSIONS_OUT'), json_encode($out));
echo "{$count} sessions for user {$user->id} written ({$cookie}) on {$db}\n";
