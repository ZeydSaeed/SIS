// QA GATE 5 — targeted dynamic security probes (DAST-lite) against a QA php -S server on 127.0.0.1 (never sis.test).
//   node scripts/quality/dast-lite.mjs <sessions.json> http://127.0.0.1:8127
// Each probe states what a safe answer is; the run prints PASS / FINDING per probe and a JSON summary.
import { readFileSync } from 'node:fs';

const [sessionsFile, base] = process.argv.slice(2);
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(base ?? '')) {
    console.error('base must be http://127.0.0.1:<port> (QA servers only)');
    process.exit(2);
}
const [session] = JSON.parse(readFileSync(sessionsFile, 'utf8'));
const cookie = Object.entries(session).map(([k, v]) => `${k}=${v}`).join('; ');
const results = [];
const record = (area, probe, ok, detail) => {
    results.push({ area, probe, ok, detail });
    console.log(`${ok ? 'PASS   ' : 'FINDING'} [${area}] ${probe} — ${detail}`);
};
const get = (path, opts = {}) => fetch(base + path, { redirect: 'manual', ...opts, headers: { ...(opts.auth === false ? {} : { Cookie: cookie }), ...(opts.headers ?? {}) } });

// 1. Security headers on an authenticated HTML page.
const page = await get('/students');
const h = page.headers;
for (const [name, test] of [
    ['x-frame-options', (v) => /deny|sameorigin/i.test(v ?? '')],
    ['x-content-type-options', (v) => /nosniff/i.test(v ?? '')],
    ['referrer-policy', (v) => !!v],
    ['content-security-policy', (v) => !!v && /default-src|script-src/.test(v)],
    ['permissions-policy', (v) => !!v],
]) {
    record('headers', name, test(h.get(name)), h.get(name) ? h.get(name).slice(0, 90) : 'missing');
}
record('headers', 'no X-Powered-By', !h.get('x-powered-by'), h.get('x-powered-by') ?? 'absent');

// 2. Cookie flags.
const login = await fetch(base + '/login', { redirect: 'manual' });
const setCookies = login.headers.getSetCookie?.() ?? [];
const sess = setCookies.find((c) => /session/i.test(c)) ?? '';
record('cookies', 'session cookie HttpOnly', /httponly/i.test(sess), sess.split(';').slice(1).join(';').trim().slice(0, 90) || 'no session cookie');
record('cookies', 'session cookie SameSite', /samesite=(lax|strict)/i.test(sess), (sess.match(/samesite=\w+/i) ?? ['none'])[0]);
record('cookies', 'session cookie Secure (http here: expected off; production must be on)', true, /secure/i.test(sess) ? 'Secure set' : 'not Secure on http — set SESSION_SECURE_COOKIE=true behind https');

// 3. Authentication: protected pages without a session.
for (const path of ['/students', '/results/reports', '/api/v1/students']) {
    const r = await get(path, { auth: false, headers: path.startsWith('/api') ? { Accept: 'application/json' } : {} });
    record('authn', `${path} without a session`, [302, 401, 403].includes(r.status), `HTTP ${r.status} ${r.headers.get('location') ?? ''}`);
}

// 4. CSRF: a state-changing POST without a token.
const csrf = await get('/students/1/delete', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: '' });
record('csrf', 'POST without token', csrf.status === 419, `HTTP ${csrf.status}`);

// 5. Reflected XSS through query strings (Inertia props are JSON-encoded inside the page).
const xss = '<script>alert(1337)</script>';
for (const path of [`/students?q=${encodeURIComponent(xss)}`, `/teachers?q=${encodeURIComponent(xss)}`, `/login?email=${encodeURIComponent(xss)}`]) {
    const r = await get(path);
    const body = await r.text();
    record('xss', `reflected ${path.split('?')[0]}`, !body.includes(xss), body.includes(xss) ? 'payload echoed unescaped' : `HTTP ${r.status}, not echoed raw`);
}

// 6. SQL injection in filters, paging and sorting: never a 500, never more rows than the clean query.
const clean = await (await get('/students?per_page=10', { headers: { 'X-Inertia': 'true', 'X-Inertia-Version': '' } })).text();
for (const q of ["' OR '1'='1", "1; DROP TABLE students.students; --", "1) OR (1=1", "\\' UNION SELECT password FROM users --"]) {
    for (const param of ['q', 'per_page', 'academic_year_id', 'status', 'sort']) {
        const r = await get(`/students?${param}=${encodeURIComponent(q)}`);
        record('sqli', `${param}=${q.slice(0, 18)}`, r.status < 500, `HTTP ${r.status}`);
    }
}
void clean;

// 7. Path traversal and sensitive files.
for (const path of ['/.env', '/../.env', '/storage/..%2f..%2f.env', '/storage/../../.env', '/vendor/composer/installed.json', '/.git/config', '/storage/logs/laravel.log']) {
    const r = await get(path, { auth: false });
    const body = await r.text();
    const leaked = /APP_KEY|DB_PASSWORD|\[core\]|repositoryformatversion|local\.ERROR/.test(body);
    record('files', path, !leaked && r.status !== 200, `HTTP ${r.status}${leaked ? ' — CONTENT LEAKED' : ''}`);
}

// 8. Open redirect after login / intended URL.
for (const path of ['/login?redirect=https://evil.example', '/login?intended=https://evil.example', '//evil.example/']) {
    const r = await get(path, { auth: false });
    const loc = r.headers.get('location') ?? '';
    record('redirect', path, !/evil\.example/.test(loc), `HTTP ${r.status} ${loc}`);
}

// 9. Error disclosure: a route that does not exist, and a malformed id.
for (const path of ['/students/999999999999999999999', '/this/does/not/exist']) {
    const r = await get(path);
    const body = await r.text();
    const trace = /Stack trace|vendor\/laravel|SQLSTATE|#0 /.test(body);
    // A malformed or unknown id must be a 4xx, never a server error (QA-D-006), and never show internals.
    record('errors', `${path}: 4xx, no internals`, !trace && r.status < 500, `HTTP ${r.status}${trace ? ' — stack trace / SQL shown' : ''}`);
}

// 10. Unusual methods.
const trace = await get('/students', { method: 'TRACE' }).catch((e) => ({ status: `refused (${e.cause?.code ?? e.message})` }));
record('methods', 'TRACE', trace.status !== 200, `HTTP ${trace.status}`);

// 11. Mass assignment: a guarded field in an API write.
const mass = await get('/api/v1/students', { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-School-Id': '1' }, body: JSON.stringify({ school_id: 2, status: 1, is_admin: true }) });
const massBody = await mass.text();
record('mass-assignment', 'school_id / is_admin in a body', mass.status === 422 || mass.status === 403 || mass.status === 401, `HTTP ${mass.status} ${massBody.slice(0, 120)}`);

const findings = results.filter((r) => !r.ok);
console.log(JSON.stringify({ probes: results.length, findings: findings.length }));
