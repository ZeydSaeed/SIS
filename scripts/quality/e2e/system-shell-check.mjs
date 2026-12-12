// QA — the «نظام الدرجات» columns on the base-data pages, exercised in a real browser on a QA server (never sis.test):
// rail item → view applied and marked; side card option → applied, the rail's view kept; both folds; no page overflow.
//   node scripts/quality/e2e/system-shell-check.mjs <sessions.json> http://127.0.0.1:<port> <out-dir>
import { chromium } from 'playwright';
import { readFileSync } from 'node:fs';

const [sessionsFile, base, out] = process.argv.slice(2);
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(base ?? '')) throw new Error('QA servers on 127.0.0.1 only');
const [cookie] = JSON.parse(readFileSync(sessionsFile, 'utf8'));
const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe' });
const context = await browser.newContext({ viewport: { width: 1600, height: 900 }, locale: 'ar-IQ' });
await context.addCookies(Object.entries(cookie).map(([name, value]) => ({ name, value, domain: '127.0.0.1', path: '/' })));
const page = await context.newPage();
const errors = [];
page.on('pageerror', (e) => errors.push(`${page.url().replace(base, '')}: ${e.message}`));
let failed = 0;
const check = (name, ok, detail = '') => {
    if (!ok) failed++;
    console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${detail ? ` — ${detail}` : ''}`);
};
const settle = async () => {
    await page.waitForLoadState('networkidle').catch(() => undefined);
    await page.waitForTimeout(1500);
};
const params = () => new URL(page.url()).searchParams;
const current = () => page.locator('.sis-att-board__rail .sis-rail-row[aria-current="page"] .sis-rail-row__label').innerText({ timeout: 3000 }).catch(() => '');
const shot = (path, tag = '') => page.screenshot({ path: `${out}/check${path.replace(/[^a-z0-9]+/g, '-')}${tag}.png` });

const folds = async (path) => {
    await page.locator('.sis-att-board__rail button[aria-expanded]').first().click();
    await page.waitForTimeout(600);
    check(`${path}: rail folds`, (await page.locator('.sis-att-shell--rail-collapsed').count()) === 1);
    await page.locator('.sis-att-board__rail button[aria-expanded]').first().click();
    await page.waitForTimeout(600);
    await page.locator('.sis-panel-head__btn').first().click();
    await page.waitForTimeout(600);
    check(`${path}: side column folds to the strip`, (await page.locator('.sis-att-shell--side-collapsed .sis-side-icons').count()) === 1);
    await page.locator('.sis-side-icons .sis-bar-toggle').first().click();
    await page.waitForTimeout(600);
    check(`${path}: side column comes back`, (await page.locator('.sis-att-shell--side-collapsed').count()) === 0);
};

// 1) Server-filtered pages: the exact query parameter each control writes.
const cases = [
    { path: '/students', rail: 'موقوف', railParam: ['status', '2'], card: 'الجنس', option: 'ذكر', cardParam: ['gender', '1'] },
    { path: '/organization/rooms', rail: 'العملي فقط', railParam: ['practical', '1'], card: 'الفرع', option: 'التجاري', cardParam: ['branch_id', '2'] },
];
for (const c of cases) {
    await page.goto(base + c.path, { timeout: 90_000 });
    await settle();
    check(`${c.path}: shell present`, (await page.locator('.sis-att-shell .sis-att-board__rail').count()) === 1 && (await page.locator('.sis-att-shell .sis-att-board__side').count()) === 1);

    await page.locator('.sis-att-board__rail .sis-rail-row', { hasText: c.rail }).first().click();
    await settle();
    check(`${c.path}: rail «${c.rail}» applies ${c.railParam[0]}`, params().get(c.railParam[0]) === c.railParam[1] || (c.railParam[0] === 'practical' && ['1', 'true'].includes(params().get('practical') ?? '')), page.url().replace(base, ''));
    check(`${c.path}: rail marks «${c.rail}» current`, (await current()) === c.rail, `current = «${await current()}»`);

    const card = page.locator('.sis-grading-panel__group', { has: page.locator('.sis-grading-panel__head', { hasText: c.card }) }).first();
    check(`${c.path}: side card «${c.card}» present`, (await card.count()) === 1);
    await card.getByText(c.option, { exact: true }).first().click();
    await settle();
    const [key, value] = c.cardParam;
    const got = [...params().keys()].find((k) => k === key || k.startsWith(`${key}[`));
    check(`${c.path}: card «${c.option}» applies ${key}`, value === null ? got !== undefined : params().get(key) === value, page.url().replace(base, ''));
    check(`${c.path}: rail filter kept after the card`, params().get(c.railParam[0]) !== null, `${c.railParam[0]}=${params().get(c.railParam[0])}`);
    await shot(c.path);
    await folds(c.path);
}

// 2) Every page of the request: a generic pass — the second rail view, then a non-year side card's first unpressed
//    option (not «الكل») — whatever the page's own handlers are (server visit or client state).
const pages = [
    '/admission',
    '/admission/submitted',
    '/students',
    '/enrollments',
    '/organization/branches',
    '/organization/classes-sections',
    '/curriculum',
    '/curriculum/curricula',
    '/teachers',
    '/organization/rooms',
    '/timetable',
    '/curriculum/curricula/8',
    '/curriculum/curricula/all',
];
// The rail's place on «نظام الدرجات» — every page's rail must sit exactly there: against the page's edge, right under
// the toolbar, down to the foot (owner's request, 2026-12-12).
const railRect = () =>
    page.evaluate(() => {
        const r = document.querySelector('.sis-att-board__rail')?.getBoundingClientRect();
        if (!r) return null;
        // Painted, not only placed: the point 4px from the page's edge belongs to the rail (nothing clips it).
        const edge = document.elementFromPoint(4, r.top + (r.bottom - r.top) / 2)?.closest('.sis-att-board__rail') !== null;
        return { left: Math.round(r.left), top: Math.round(r.top), bottom: Math.round(r.bottom), foot: innerHeight, edge };
    });
await page.goto(base + '/exams/gradebook', { timeout: 90_000 });
await settle();
const reference = await railRect();
console.log(`INFO rail on «نظام الدرجات»: ${JSON.stringify(reference)}`);
for (const path of pages) {
    await page.goto(base + path, { timeout: 90_000 });
    await settle();
    const shell = (await page.locator('.sis-att-shell .sis-att-board__rail').count()) === 1 && (await page.locator('.sis-att-shell .sis-att-board__side').count()) === 1;
    check(`${path}: shell present (rail + side)`, shell, page.url().replace(base, ''));
    if (!shell) continue;
    const overflow = await page.evaluate(() => {
        const el = document.scrollingElement;
        return el ? el.scrollWidth - el.clientWidth : 0;
    });
    check(`${path}: no horizontal page overflow`, overflow <= 1, `${overflow}px`);
    const rail = await railRect();
    check(
        `${path}: rail placed as on «نظام الدرجات» (edge, under the toolbar, to the foot)`,
        rail !== null && reference !== null && rail.left === reference.left && rail.top === reference.top && rail.bottom === rail.foot && rail.edge === reference.edge && rail.edge,
        JSON.stringify(rail),
    );
    if (path === '/timetable') {
        // «إظهار وإخفاء»: «الاستراحات» toggles the break rows and back.
        const chip = page.locator('.sis-att-board__side .sis-grading-panel__chips button', { hasText: 'الاستراحات' }).first();
        const before = await chip.getAttribute('aria-pressed');
        await chip.click();
        await page.waitForTimeout(500);
        check('/timetable: «الاستراحات» toggles', (await chip.getAttribute('aria-pressed')) !== before, `${before} → ${await chip.getAttribute('aria-pressed')}`);
        await chip.click();
        await page.waitForTimeout(500);
        check('/timetable: «الاستراحات» back', (await chip.getAttribute('aria-pressed')) === before);
        for (const title of ['إظهار في الخلية', 'إظهار في الجدول', 'محتوى الخلية']) {
            check(`/timetable: card «${title}» present`, (await page.locator('.sis-att-board__side .sis-grading-panel__head', { hasText: title }).count()) === 1);
        }
    }
    const rows = page.locator('.sis-att-board__rail .sis-rail-row');
    const railCount = await rows.count();
    check(`${path}: rail lists the page views`, railCount >= 2, `${railCount} rows`);
    // Side card titles whole (owner's request 2026-12-12): no title wider than its box, none cut by an ellipsis.
    const cut = await page.evaluate(() =>
        [...document.querySelectorAll('.sis-att-board__side .sis-grading-panel__title, .sis-att-board__side .sis-grading-chip__label')]
            .filter((el) => el.scrollWidth > el.clientWidth + 1 || getComputedStyle(el).textOverflow === 'ellipsis' && el.scrollWidth > el.clientWidth)
            .map((el) => (el.textContent ?? '').trim()),
    );
    check(`${path}: side titles and choices shown whole`, cut.length === 0, cut.slice(0, 3).join(' | '));
    if (path === '/enrollments') {
        const heads = await page.evaluate(() => [...document.querySelectorAll('.sis-att-shell__main thead th')].map((th) => (th.textContent ?? '').trim()));
        const at = heads.indexOf('الرقم التعريفي');
        check('/enrollments: «الرقم التعريفي» right after the student name', at > 0 && heads[at - 1].startsWith('اسم الطالب'), heads.join(' | '));
        const codes = await page.evaluate(() => {
            const ths = [...document.querySelectorAll('.sis-att-shell__main thead th')];
            const i = ths.findIndex((th) => (th.textContent ?? '').trim() === 'الرقم التعريفي');
            return [...document.querySelectorAll('.sis-att-shell__main tbody tr')].slice(0, 5).map((tr) => (tr.children[i]?.textContent ?? '').trim());
        });
        check('/enrollments: the column holds the students\' codes', codes.length > 0 && codes.every((c) => c !== '' && c !== '—'), codes.join(', '));
    }
    check(`${path}: rail marks a current view`, (await current()) !== '', `current = «${await current()}»`);
    await shot(path, '-0');

    if (railCount >= 2) {
        const label = (await rows.nth(1).locator('.sis-rail-row__label').innerText()).trim();
        await rows.nth(1).click();
        await settle();
        check(`${path}: rail «${label}» becomes current`, (await current()) === label, `current = «${await current()}» at ${page.url().replace(base, '')}`);
    }
    const railNow = await current();

    const groups = page.locator('.sis-att-board__side .sis-grading-panel__group');
    let tried = false;
    for (let i = 0; i < (await groups.count()) && !tried; i++) {
        const group = groups.nth(i);
        const head = (await group.locator('.sis-grading-panel__head').innerText().catch(() => '')).trim();
        if (head.includes('العام') || head.includes('السنة')) continue;
        const chips = group.locator('.sis-grading-panel__chips button[aria-pressed="false"]');
        for (let j = 0; j < (await chips.count()); j++) {
            const text = (await chips.nth(j).innerText()).trim();
            if (text === '' || text.startsWith('الكل') || text.startsWith('كل ')) continue;
            await chips.nth(j).click();
            await settle();
            tried = true;
            // The same card by position (a multi card's head carries a live count, so its text changes).
            const pressed = await page
                .locator('.sis-att-board__side .sis-grading-panel__group')
                .nth(i)
                .locator('.sis-grading-panel__chips button[aria-pressed="true"]', { hasText: text })
                .count();
            check(`${path}: card «${head.split('\n')[0]}» → «${text}» applied`, pressed >= 1, page.url().replace(base, ''));
            check(`${path}: rail view kept after the card`, (await current()) === railNow, `«${railNow}» → «${await current()}»`);
            break;
        }
    }
    check(`${path}: a side card was exercised`, tried);

    // The side panel reaches the foot of its column (owner's request: «السايد بار على طول الصفحة»).
    const gap = await page.evaluate(() => {
        const side = document.querySelector('.sis-att-board__side');
        const panel = side?.querySelector('.sis-grading-panel');
        return side && panel ? Math.round(side.getBoundingClientRect().bottom - panel.getBoundingClientRect().bottom) : -1;
    });
    check(`${path}: side panel full height`, gap >= 0 && gap <= 2, `${gap}px short`);

    // «إظهار الأعمدة»: hide a shown column of the page's table, see it gone, show it again.
    const colCard = page.locator('.sis-att-board__side .sis-grading-panel__group', { has: page.locator('.sis-grading-panel__head', { hasText: 'إظهار الأعمدة' }) }).first();
    if ((await colCard.count()) === 0) {
        console.log(`INFO ${path}: no plain table with named columns — no «إظهار الأعمدة» card`);
    } else {
        const chip = colCard.locator('.sis-grading-panel__chips button[aria-pressed="true"]').nth(1);
        const label = (await chip.innerText()).replace(/\s+/g, ' ').trim();
        const headState = () =>
            page.evaluate((name) => {
                const heads = [...document.querySelectorAll('.sis-att-shell__main thead th')].filter((th) => (th.textContent ?? '').replace(/\s+/g, ' ').trim() === name);
                return heads.length === 0 ? 'missing' : heads.every((th) => getComputedStyle(th).display === 'none') ? 'hidden' : 'shown';
            }, label);
        await chip.click();
        await page.waitForTimeout(500);
        check(`${path}: column «${label}» hides`, (await headState()) === 'hidden', await headState());
        await shot(path, '-cols');
        await colCard.locator('.sis-grading-panel__chips button', { hasText: label }).first().click();
        await page.waitForTimeout(500);
        check(`${path}: column «${label}» shows again`, (await headState()) === 'shown', await headState());
    }
    await shot(path, '-1');
    await folds(path);
}
check('no uncaught JavaScript errors', errors.length === 0, errors.slice(0, 3).join(' | '));
console.log(JSON.stringify({ failed }));
await browser.close();
process.exit(failed === 0 ? 0 : 1);
