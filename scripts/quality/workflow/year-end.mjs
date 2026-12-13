// QA — end of the school year as people do it, over HTTP on a QA server (never sis / sis.test): an exemption proposed
// and approved by two people and applied by the results commit; the exam committee formed, staffed, given a deadline
// and a notice; and a student carried into the next year (a class for that year, then the enrollment). After each step
// the database is read back: what must change did, what must not (the grade, the old result, the past year) did not.
//
//   node scripts/quality/workflow/year-end.mjs <sessions-dir> http://127.0.0.1:<port> <sis_e2e_qa_db>
//   <sessions-dir>: u1.json (approver/admin), u3.json (proposer, grades_manager), u4.json (teacher, no grading role),
//   each make-sessions.php output for that user (QA_SESSION_USER).
import { spawnSync } from 'node:child_process';
import { readFileSync } from 'node:fs';

const [dir, base, db] = process.argv.slice(2);
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(base ?? '')) throw new Error('QA servers on 127.0.0.1 only');
if (!/^sis_e2e_qa[a-z0-9_]*$/.test(db ?? '')) throw new Error(`refused: ${db} is not a sis_e2e_qa* copy`);

let failed = 0;
const check = (name, ok, detail = '') => {
    if (!ok) failed++;
    console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${detail ? ` — ${detail}` : ''}`);
};

// ── The database, read only (the QA copy) ─────────────────────────────────────────────────────────────────────────
const q = (sql) => {
    const code = `echo '@@'.json_encode(DB::select(${JSON.stringify(sql).replace(/\$/g, '\\$')}));`;
    const r = spawnSync('php', ['artisan', 'tinker', `--execute=${code}`], {
        env: { ...process.env, DB_CONNECTION: 'pgsql', DB_DATABASE: db, CACHE_STORE: 'array', SESSION_DRIVER: 'array' },
        encoding: 'utf8',
    });
    const line = (r.stdout ?? '').split('\n').find((l) => l.startsWith('@@'));
    if (!line) throw new Error(`query failed: ${sql}\n${r.stdout}\n${r.stderr}`);
    return JSON.parse(line.slice(2));
};
const one = (sql) => q(sql)[0] ?? null;

// ── People: a cookie jar each, the CSRF token from a page, Inertia's version for reading flashes ──────────────────────
const users = {};
for (const id of [1, 3, 4]) {
    const [cookie] = JSON.parse(readFileSync(`${dir}/u${id}.json`, 'utf8'));
    users[id] = { jar: { ...cookie }, version: '' };
}
const cookieHeader = (u) => Object.entries(u.jar).map(([k, v]) => `${k}=${v}`).join('; ');
const keep = (u, res) => {
    for (const c of res.headers.getSetCookie?.() ?? []) {
        const [pair] = c.split(';');
        const at = pair.indexOf('=');
        u.jar[pair.slice(0, at)] = pair.slice(at + 1);
    }
};
const get = async (u, path, inertia = false) => {
    const res = await fetch(base + path, {
        headers: { Cookie: cookieHeader(u), ...(inertia ? { 'X-Inertia': 'true', 'X-Inertia-Version': u.version, 'X-Requested-With': 'XMLHttpRequest' } : {}) },
        redirect: 'manual',
        signal: AbortSignal.timeout(60_000),
    });
    keep(u, res);
    return res;
};
const open = async (u, path) => {
    const res = await get(u, path);
    const html = await res.text();
    // Inertia 2+ writes the page into <script data-page="app" type="application/json">; older, into the attribute.
    const script = html.match(/<script[^>]*data-page="app"[^>]*>([\s\S]*?)<\/script>/);
    const attr = html.match(/data-page="(\{[^"]+)"/);
    const json = script ? script[1] : attr ? attr[1].replace(/&quot;/g, '"').replace(/&amp;/g, '&') : null;
    if (json) u.version = JSON.parse(json).version ?? '';
    return res.status;
};
let n = 0;
/** A form post as the page sends it; the answer is the flash the page then shows ({success} / {error} / {errors}). */
const post = async (u, path, body, from) => {
    const res = await fetch(base + path, {
        method: 'POST',
        headers: {
            Cookie: cookieHeader(u),
            'Content-Type': 'application/json',
            Accept: 'text/html, application/xhtml+xml',
            'X-XSRF-TOKEN': decodeURIComponent(u.jar['XSRF-TOKEN'] ?? ''),
            'X-Idempotency-Key': `qa-ye-${Date.now()}-${++n}`,
            'X-Requested-With': 'XMLHttpRequest',
            Referer: base + from,
        },
        body: JSON.stringify(body),
        redirect: 'manual',
        signal: AbortSignal.timeout(60_000),
    });
    keep(u, res);
    if (res.status !== 302 && res.status !== 303) return { status: res.status };
    if (/\/login$/.test(res.headers.get('location') ?? '')) throw new Error(`${path}: signed out (the session is gone)`);
    const next =await get(u, new URL(res.headers.get('location'), base).pathname + new URL(res.headers.get('location'), base).search, true);
    const page = next.status === 200 ? await next.json() : null;
    return { status: res.status, flash: page?.props?.flash ?? {}, errors: page?.props?.errors ?? {} };
};

const [admin, proposer, teacher] = [users[1], users[3], users[4]];
for (const u of [admin, proposer, teacher]) await open(u, '/dashboard');
const year = one('select id from academic.academic_years where is_current').id;

// ═══ 1. An exemption: proposed, refused to its own proposer, approved by another, applied by the commit ═════════════
console.log('== 1. exemption');
// A student whose current result in one subject is a fail (status 2) — the case an exemption is for.
const target = one(`select r.enrollment_id, r.subject_id, e.section_id, r.id result_id, r.final_score, r.status
    from grading.subject_results r join enrollment.enrollments e on e.id = r.enrollment_id
    where r.is_current and r.status = 2 and r.academic_year_id = ${year} order by r.id limit 1`);
check('a failing result to exempt exists', target !== null, JSON.stringify(target));
const gradeHash = () => one(`select md5(string_agg(id||':'||coalesce(score::text,'')||':'||status, ',' order by id)) h from exams.student_grades where enrollment_id = ${target.enrollment_id}`).h;
const sectionHash = () => one(`select md5(string_agg(r.enrollment_id||':'||r.final_score||':'||r.status, ',' order by r.enrollment_id)) h
    from grading.subject_results r join enrollment.enrollments e on e.id = r.enrollment_id
    where r.is_current and r.subject_id = ${target.subject_id} and e.section_id = ${target.section_id} and r.enrollment_id <> ${target.enrollment_id}`).h;
const before = { grade: gradeHash(), others: sectionHash(), rows: one(`select count(*) c from grading.subject_results where enrollment_id = ${target.enrollment_id} and subject_id = ${target.subject_id}`).c };

let r = await post(proposer, '/exams/exemptions', {
    academic_year_id: year, enrollment_id: target.enrollment_id, subject_id: target.subject_id, method: 2, score: '55', reason: 'QA: إعفاء صحي',
}, '/exams/exemptions');
check('proposer: exemption proposed', r.flash?.success != null, JSON.stringify(r));
const ex = one(`select id, status from grading.exemptions order by id desc limit 1`);
check('the exemption waits for a decision', ex !== null && Number(ex.status) === 1, JSON.stringify(ex));
r = await post(proposer, `/exams/exemptions/${ex.id}/decide`, { decision: 2 }, '/exams/exemptions');
check('the proposer may not approve their own (four eyes)', r.flash?.error === 'grading.own_decision', JSON.stringify(r.flash ?? r));
r = await post(teacher, `/exams/exemptions/${ex.id}/decide`, { decision: 2 }, '/exams/exemptions');
check('a teacher without a grading role may not decide', r.status === 403 || r.flash?.error != null, JSON.stringify(r.flash ?? r));
r = await post(admin, `/exams/exemptions/${ex.id}/decide`, { decision: 2, note: 'QA' }, '/exams/exemptions');
check('another person approves', r.flash?.success != null, JSON.stringify(r.flash ?? r));
r = await post(admin, '/exams/results/commit', { academic_year_id: year, section_id: target.section_id, subject_id: target.subject_id }, '/exams/results');
check('results committed for the section and subject', r.flash?.success != null, JSON.stringify(r.flash ?? r));
const now = one(`select id, final_score, status from grading.subject_results where is_current and enrollment_id = ${target.enrollment_id} and subject_id = ${target.subject_id}`);
check('the result is now «معفى» with the exemption mark (DEC-080: status 3, 55)', Number(now.status) === 3 && Number(now.final_score) === 55, JSON.stringify(now));
check('the grade itself never changed', gradeHash() === before.grade);
const old = one(`select is_current from grading.subject_results where id = ${target.result_id}`);
check('the previous result is kept (not deleted), no longer current', old !== null && old.is_current === false, JSON.stringify(old));
check('one new result row, none removed', one(`select count(*) c from grading.subject_results where enrollment_id = ${target.enrollment_id} and subject_id = ${target.subject_id}`).c === before.rows + 1);
check("the rest of the section's results unchanged", sectionHash() === before.others);

// ═══ 2. The exam committee: formed, staffed, closed and reopened, a deadline, a notice ═══════════════════════════════
console.log('== 2. committee');
r = await post(teacher, '/committee/committees', { academic_year_id: year, name: 'QA لجنة', kind: 1 }, '/committee/committees');
check('a teacher without the role may not form a committee', r.status === 403 || r.flash?.error != null, JSON.stringify(r.flash ?? r));
r = await post(admin, '/committee/committees', { academic_year_id: year, name: 'لجنة الامتحانات QA', kind: 1, decree_no: 'QA/1', formed_on: '2026-12-01' }, '/committee/committees');
check('committee formed', r.flash?.success != null, JSON.stringify(r.flash ?? r));
const committee = one(`select id, status, academic_year_id from grading.committees order by id desc limit 1`);
check('the committee belongs to the year', committee !== null && committee.academic_year_id === year, JSON.stringify(committee));
const teachers = q(`select id from teachers.teachers order by id limit 3`).map((t) => t.id);
r = await post(admin, '/committee/members', { committee_id: committee.id, teacher_ids: [teachers[0]], role: 1 }, '/committee/committees');
check('a chair added', r.flash?.success != null, JSON.stringify(r.flash ?? r));
r = await post(admin, '/committee/members', { committee_id: committee.id, teacher_ids: teachers.slice(1), role: 3 }, '/committee/committees');
check('members added', r.flash?.success != null, JSON.stringify(r.flash ?? r));
check('3 members on record', one(`select count(*) c from grading.committee_members where committee_id = ${committee.id}`).c === 3);
r = await post(admin, '/committee/deadlines', { committee_id: committee.id, title: 'QA إدخال', subject_id: target.subject_id, closes_at: '2026-12-31 23:59' }, '/committee/deadlines');
check('an entry deadline set', r.flash?.success != null, JSON.stringify(r.flash ?? r));
r = await post(admin, '/committee/notices', { committee_id: committee.id, kind: 1, title: 'QA تبليغ', body: 'موعد الإدخال', teacher_ids: teachers }, '/committee/notices');
check('a notice sent to the members', r.flash?.success != null, JSON.stringify(r.flash ?? r));
r = await post(admin, '/committee/committees/status', { committee_ids: [committee.id], status: 2 }, '/committee/committees');
check('committee closed', r.flash?.success != null && Number(one(`select status from grading.committees where id = ${committee.id}`).status) === 2, JSON.stringify(r.flash ?? r));
r = await post(admin, '/committee/committees/status', { committee_ids: [committee.id], status: 1 }, '/committee/committees');
check('committee reopened (a status, never a delete)', r.flash?.success != null && one(`select count(*) c from grading.committees where id = ${committee.id}`).c === 1, JSON.stringify(r.flash ?? r));

// ═══ 3. The next year: a class there, then a student of this year carried into it ═══════════════════════════════════
console.log('== 3. next year');
const next = one(`select id from academic.academic_years where start_date > (select start_date from academic.academic_years where id = ${year}) order by start_date limit 1`);
const pastHash = () => one(`select md5(string_agg(e.id||':'||e.section_id||':'||e.status||':'||coalesce(e.effective_to::text,''), ',' order by e.id)) h, count(*) c from enrollment.enrollments e where e.academic_year_id = ${year}`);
const pastResults = () => one(`select md5(string_agg(id||':'||final_score||':'||status, ',' order by id)) h from grading.subject_results where academic_year_id = ${year}`).h;
const past = { enrollments: pastHash(), results: pastResults() };
const cls = one(`select c.id, c.grade_level_id, c.name from enrollment.classes c where c.academic_year_id = ${year} order by c.id offset 1 limit 1`);
r = await post(admin, '/organization/classes', { academic_year_id: next.id, grade_level_id: cls.grade_level_id, name: cls.name, sections: ['A'] }, '/organization/classes-sections');
check(`class «${cls.name}» created for the next year with section A`, r.flash?.success != null || r.status === 302, JSON.stringify(r.flash ?? r));
const nextSection = one(`select s.id section_id, c.id class_id from enrollment.sections s join enrollment.classes c on c.id = s.class_id where c.academic_year_id = ${next.id} order by s.id desc limit 1`);
check('the section exists in the next year only', nextSection !== null, JSON.stringify(nextSection));
// A student of this year whose final decision lets them move on (any of the year's enrollments in the first class).
const mover = one(`select e.id enrollment_id, e.student_id, e.branch_id, e.department_id from enrollment.enrollments e join enrollment.classes c on c.id = e.class_id
    where e.academic_year_id = ${year} and c.id <> ${cls.id} and e.status = 1 order by e.id limit 1`);
r = await post(admin, '/enrollments', {
    student_id: mover.student_id, academic_year_id: next.id, class_id: nextSection.class_id, section_id: nextSection.section_id,
    effective_from: '2027-09-01', branch_id: mover.branch_id, department_id: mover.department_id,
}, '/enrollments');
check('the student enrolled in the next year', r.status === 302 && r.flash?.error == null && Object.keys(r.errors ?? {}).length === 0, JSON.stringify(r.flash ?? r) + JSON.stringify(r.errors ?? {}));
const both = q(`select academic_year_id, status from enrollment.enrollments where student_id = ${mover.student_id} order by academic_year_id`);
check('one enrollment per year: this year and the next', both.length === 2 && both[0].academic_year_id === year && both[1].academic_year_id === next.id, JSON.stringify(both));
r = await post(admin, '/enrollments', {
    student_id: mover.student_id, academic_year_id: next.id, class_id: nextSection.class_id, section_id: nextSection.section_id, effective_from: '2027-09-02',
}, '/enrollments');
check('a second enrollment in the same year is refused', r.flash?.error != null || Object.keys(r.errors ?? {}).length > 0, JSON.stringify(r.flash ?? r) + JSON.stringify(r.errors ?? {}));
const pastNow = pastHash();
check("this year's enrollments untouched by the move", pastNow.h === past.enrollments.h && pastNow.c === past.enrollments.c);
check("this year's results untouched by the move", pastResults() === past.results);
// The next year's pages see the next year only.
const status = await get(admin, `/enrollments?academic_year_id=${next.id}`, true);
const pageNext = status.status === 200 ? await status.json() : null;
const rows = pageNext?.props?.enrollments?.data ?? [];
check('the next year’s enrollments page lists only that year', rows.length === 1 && rows.every((x) => x.academic_year_id === next.id), `${rows.length} rows`);

console.log(JSON.stringify({ failed }));
process.exit(failed === 0 ? 0 : 1);
