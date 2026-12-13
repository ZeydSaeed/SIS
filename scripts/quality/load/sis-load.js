// QA GATE 6/7 — HTTP load against an isolated QA database served by a local php -S worker pool (never sis / sis.test).
//
//   k6 run -e PORTS=8201,8202 -e EMAIL=e2e-admin@sis.test -e PASSWORD_FILE=<file> -e STAGE=c -e VUS=25 -e DURATION=60s \
//          --summary-export out.json scripts/quality/load/sis-load.js
//
// One session per VU (GET pages only — the workload is reading, which is what most users do). Each iteration opens one page of the weighted mix; each VU stays on one worker port.
import http from 'k6/http';
import { check } from 'k6';
import { Trend, Rate } from 'k6/metrics';

const PORTS = (__ENV.PORTS || '8201').split(',');
// The persona password is read from a file (never passed on the command line).
const PASSWORD = __ENV.PASSWORD_FILE ? open(__ENV.PASSWORD_FILE).trim() : __ENV.PASSWORD;
const base = (i) => `http://127.0.0.1:${PORTS[i % PORTS.length]}`;

// [path, weight] — the heaviest everyday pages found by the authorization sweep (docs/quality/10-security).
const MIX = [
    ['/students', 14], ['/teachers', 8], ['/attendance', 12], ['/timetable', 6], ['/curriculum/curricula', 6],
    ['/admission/follow-up', 6], ['/exams/results', 10], ['/exams/review', 8], ['/results/reports', 6], ['/dashboard', 14],
    ['/enrollments', 10],
];
// ONLY=/dashboard,/students narrows the mix (capacity probes).
if (__ENV.ONLY) {
    const keep = __ENV.ONLY.split(',');
    for (let i = MIX.length - 1; i >= 0; i--) {
        if (!keep.includes(MIX[i][0])) MIX.splice(i, 1);
    }
}
const TOTAL = MIX.reduce((a, [, w]) => a + w, 0);

const pageTime = {};
for (const [path] of MIX) {
    pageTime[path] = new Trend(`page_${path.replace(/[^a-z]/g, '_')}`, true);
}
const pageErrors = new Rate('page_errors');
// The spike's recovery window (the last 55s, base load again): its own time and error rate.
const recovery = new Trend('recovery_time', true);
const recoveryErrors = new Rate('recovery_errors');
// The run's start, shared by every VU (the init context of VU 0 is not shared, so each VU reads the env set below).
const START = Number(__ENV.START_MS || Date.now());

export const options = {
    // SCENARIO=spike: a sudden jump from the base load to VUS (default 100) in 10s, held 60s, back to the base and
    // 60s to recover — the recovery window shows whether the system comes back, not only whether it survives.
    scenarios:
        __ENV.SCENARIO === 'spike'
            ? {
                  spike: {
                      executor: 'ramping-vus',
                      startVUs: Number(__ENV.BASE_VUS || 5),
                      stages: [
                          { duration: '30s', target: Number(__ENV.BASE_VUS || 5) },
                          { duration: '10s', target: Number(__ENV.VUS || 100) },
                          { duration: '60s', target: Number(__ENV.VUS || 100) },
                          { duration: '10s', target: Number(__ENV.BASE_VUS || 5) },
                          { duration: '60s', target: Number(__ENV.BASE_VUS || 5) },
                      ],
                      gracefulRampDown: '30s',
                  },
              }
            : { steady: { executor: 'constant-vus', vus: Number(__ENV.VUS || 5), duration: __ENV.DURATION || '60s' } },
    thresholds: { page_errors: ['rate<0.01'] },
    // k6 clears each VU's cookies at every iteration by default; a browser keeps the cookie the app re-issues.
    noCookiesReset: true,
    summaryTrendStats: ['avg', 'min', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
};

function pick() {
    let r = Math.random() * TOTAL;
    for (const [path, w] of MIX) {
        r -= w;
        if (r < 0) return path;
    }
    return MIX[0][0];
}

function login(url) {
    const jar = http.cookieJar();
    http.get(`${url}/login`);
    const xsrf = decodeURIComponent((jar.cookiesForURL(url)['XSRF-TOKEN'] || [''])[0]);
    const res = http.post(`${url}/login`, JSON.stringify({ email: __ENV.EMAIL, password: PASSWORD }), {
        headers: { 'Content-Type': 'application/json', Accept: 'text/html', 'X-XSRF-TOKEN': xsrf, 'X-Requested-With': 'XMLHttpRequest' },
        redirects: 0,
    });
    const location = res.headers.Location || '';
    if (res.status !== 302 || location.endsWith('/login')) {
        throw new Error(`login failed: status ${res.status} → ${location}`);
    }

    return jar.cookiesForURL(url);
}

// setup(): proves the credentials and that a session is accepted before the run starts.
export function setup() {
    if (__ENV.SESSIONS_FILE) {
        return;
    }
    const url = base(0);
    login(url);
    const probe = http.get(`${url}/students`, { redirects: 0 });
    if (probe.status !== 200) {
        throw new Error(`session not accepted: /students → ${probe.status}`);
    }
}

// Each VU has its own session: SESSIONS_FILE (scripts/quality/load/make-sessions.php) holds one signed-in cookie per
// session — a shared session serializes on the session file and measures the test, not the application.
const SESSIONS = __ENV.SESSIONS_FILE ? JSON.parse(open(__ENV.SESSIONS_FILE)) : null;
let ready = false;
let loggedFailure = false;
export default function () {
    // One origin per VU, as a browser: the VU stays on its worker port and keeps whatever cookie the app re-issues.
    const origin = base(__VU - 1);
    if (!ready) {
        const cookies = SESSIONS === null ? login(origin) : Object.fromEntries(Object.entries(SESSIONS[(__VU - 1) % SESSIONS.length]).map(([k, v]) => [k, [v]]));
        const jar = http.cookieJar();
        for (const [name, values] of Object.entries(cookies)) {
            jar.set(origin, name, values[0]);
        }
        ready = true;
    }
    const path = pick();
    const res = http.get(`${origin}${path}`, { redirects: 0, tags: { page: path } });
    const ok = check(res, { 'status 200': (r) => r.status === 200 });
    if (!ok && !loggedFailure) {
        loggedFailure = true;
        console.warn(`VU ${__VU} ${path} → ${res.status} ${res.headers.Location || ''}`);
    }
    pageErrors.add(!ok);
    pageTime[path].add(res.timings.duration);
    // Spike: the base load after the peak is measured apart (recovery) — tagged by the time since the start.
    if (__ENV.SCENARIO === 'spike' && Date.now() - START >= 115_000) {
        recovery.add(res.timings.duration);
        recoveryErrors.add(!ok);
    }
}
