// Load test (18-page-speed.mdc, capacity-planning-45k.md): signed-in staff moving between the main pages the way the app
// does it — Inertia visits (X-Inertia + version), a pause between clicks. Run only against an isolated sis_e2e* copy.
//
//   k6 run -e BASE_URL=http://sis-load.test -e RESOLVE=sis-load.test=127.0.0.1 -e SESSIONS=sessions.json -e VUS=50 tests/load/authenticated-pages.js
//
// Each virtual user takes its own session (tests/load/make-sessions.php). Thresholds follow PERFORMANCE-BUDGET.md
// (list pages / workspaces) — a breach fails the run.
import http from 'k6/http';
import { check, sleep } from 'k6';
import { SharedArray } from 'k6/data';
import { Trend } from 'k6/metrics';

const BASE = __ENV.BASE_URL || 'http://127.0.0.1:8124';
const VUS = Number(__ENV.VUS || 20);
const sessions = new SharedArray('sessions', () => JSON.parse(open(__ENV.SESSIONS || './sessions.json')));

const PAGES = [
    { path: '/dashboard', kind: 'list' },
    { path: '/students', kind: 'list' },
    { path: '/teachers', kind: 'list' },
    { path: '/enrollments', kind: 'list' },
    { path: '/attendance', kind: 'workspace' },
    { path: '/leave', kind: 'workspace' },
    { path: '/exams/gradebook', kind: 'workspace' },
    { path: '/timetable', kind: 'workspace' },
];
const perPage = Object.fromEntries(PAGES.map((p) => [p.path, new Trend(`page_${p.path.replace(/\W+/g, '_')}`, true)]));

export const options = {
    // A Herd site name not in the Windows hosts file (e.g. sis-load.test): resolve it to this machine inside k6 only.
    hosts: __ENV.RESOLVE ? Object.fromEntries(__ENV.RESOLVE.split(',').map((pair) => pair.split('='))) : {},
    scenarios: {
        browse: {
            executor: 'ramping-vus',
            startVUs: 1,
            stages: [
                { duration: __ENV.RAMP || '30s', target: VUS },
                { duration: __ENV.HOLD || '2m', target: VUS },
                { duration: '15s', target: 0 },
            ],
        },
    },
    thresholds: {
        http_req_failed: ['rate<0.01'],
        'http_req_duration{kind:list}': ['p(95)<1000'],
        'http_req_duration{kind:workspace}': ['p(95)<2000'],
    },
};

// The Inertia asset version: an Inertia visit with another version is answered 409 (full reload).
export function setup() {
    const s = sessions[0];
    const res = http.get(`${BASE}/dashboard`, { cookies: { [s.name]: s.value }, redirects: 0 });
    // Inertia 3 renders the page as JSON in <script data-page="app" type="application/json">; older ones in an attribute.
    const body = res.body || '';
    const tag = /<script[^>]*data-page="app"[^>]*>([\s\S]*?)<\/script>/.exec(body);
    const attr = tag ? null : /data-page="(\{[^"]+)"/.exec(body);
    if (res.status !== 200 || (!tag && !attr)) {
        throw new Error(`setup: /dashboard answered ${res.status} — is the session valid on ${BASE}?`);
    }
    const page = JSON.parse(tag ? tag[1] : attr[1].replace(/&quot;/g, '"').replace(/&amp;/g, '&').replace(/&#039;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>'));
    if (page.component === 'auth/login') {
        throw new Error('setup: the session is not signed in (login page)');
    }

    return { version: page.version };
}

export default function (data) {
    const s = sessions[(__VU - 1) % sessions.length];
    const jar = http.cookieJar();
    jar.set(BASE, s.name, s.value);
    const page = PAGES[Math.floor(Math.random() * PAGES.length)];
    const res = http.get(`${BASE}${page.path}`, {
        headers: { 'X-Inertia': 'true', 'X-Inertia-Version': data.version, 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html, application/xhtml+xml' },
        redirects: 0,
        tags: { kind: page.kind, page: page.path },
    });
    perPage[page.path].add(res.timings.duration);
    check(res, {
        'answered 200': (r) => r.status === 200,
        'is the page (not the login)': (r) => (r.headers['X-Inertia'] || r.headers['x-inertia']) === 'true' && !(r.body || '').includes('"component":"auth/login"'),
    });
    sleep(1 + Math.random() * 2);
}
