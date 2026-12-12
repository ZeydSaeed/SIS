// QA — fetch one page with a generated session (make-sessions.php) from a QA php -S server; prints status, size, time.
//   node scripts/quality/load/probe-page.mjs <sessions.json> <base-url> <path>
import { readFileSync } from 'node:fs';

const [sessionsFile, base, path] = process.argv.slice(2);
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(base ?? '')) {
    console.error('base must be http://127.0.0.1:<port> (QA servers only)');
    process.exit(2);
}
const [cookie] = JSON.parse(readFileSync(sessionsFile, 'utf8'));
const header = Object.entries(cookie).map(([k, v]) => `${k}=${v}`).join('; ');
const t = Date.now();
// 45 s at most: a fault (an unreachable Redis …) may hang the server instead of failing.
const res = await fetch(base + path, { headers: { Cookie: header }, redirect: 'manual', signal: AbortSignal.timeout(45_000) }).catch((e) => ({ status: `no answer (${e.name})`, text: async () => '', headers: new Headers() }));
const body = await res.text();
console.log(`${path} → ${res.status} ${body.length} bytes ${Date.now() - t} ms ${res.headers.get('location') ?? ''}`);
const fatal = body.match(/Allowed memory size[^<]*|Maximum execution time[^<]*/);
if (fatal) console.log('fatal:', fatal[0].slice(0, 120));
