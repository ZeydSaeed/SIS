import fs from 'node:fs';
import path from 'node:path';
import { expect, test } from '@playwright/test';

/**
 * QA GATE 3 — every page the school admin can open (113, from the authorization sweep), at the viewport of the
 * project: stability (uncaught errors, console errors, failed requests), RTL / Arabic, horizontal overflow and
 * WCAG 2.2 AA basics (accessible names, alt text, duplicate ids, text contrast, visible keyboard focus).
 * Findings go to QA_SWEEP_OUT (one JSON line per page); the test fails only on a crash, a 5xx or a blank page.
 * Runs against an isolated sis_e2e_qa* copy only (scripts/quality/e2e/playwright.quality.config.ts).
 */
const PAGES: string[] = JSON.parse(fs.readFileSync(new URL('./pages.json', import.meta.url), 'utf8'));
const OUT = process.env.QA_SWEEP_OUT ?? path.join('test-results', 'qa-page-sweep.jsonl');

// Runs in the page: the WCAG / RTL / layout checks. Returns counts and a few examples of each finding.
function audit() {
    const visible = (el: Element): boolean => {
        const r = (el as HTMLElement).getBoundingClientRect();
        const s = getComputedStyle(el);
        return r.width > 0 && r.height > 0 && s.visibility !== 'hidden' && s.display !== 'none' && s.opacity !== '0';
    };
    const label = (el: Element): string => {
        const a = el.getAttribute('aria-label') ?? '';
        const by = (el.getAttribute('aria-labelledby') ?? '').split(/\s+/).map((id) => document.getElementById(id)?.textContent ?? '').join(' ');
        const own = (el as HTMLElement).innerText ?? '';
        const title = el.getAttribute('title') ?? '';
        const id = el.getAttribute('id');
        const forLabel = id ? (document.querySelector(`label[for="${CSS.escape(id)}"]`)?.textContent ?? '') : '';
        const wrap = el.closest('label')?.textContent ?? '';
        const img = Array.from(el.querySelectorAll('img[alt], svg[aria-label]')).map((i) => i.getAttribute('alt') ?? i.getAttribute('aria-label')).join(' ');
        return `${a} ${by} ${own} ${title} ${forLabel} ${wrap} ${img}`.trim();
    };
    const describe = (el: Element): string => {
        const h = el as HTMLElement;
        return `${el.tagName.toLowerCase()}${h.id ? '#' + h.id : ''}${h.className && typeof h.className === 'string' ? '.' + h.className.split(/\s+/).slice(0, 2).join('.') : ''}`.slice(0, 90);
    };

    // Accessible names.
    const controls = Array.from(document.querySelectorAll('button, a[href], [role="button"], input:not([type="hidden"]), select, textarea, [role="combobox"], [role="tab"], [role="checkbox"], [role="switch"]')).filter(visible);
    const unnamed = controls.filter((el) => {
        if (el.tagName === 'INPUT' && ['submit', 'button', 'reset'].includes((el as HTMLInputElement).type)) {
            return ((el as HTMLInputElement).value ?? '').trim() === '' && label(el) === '';
        }
        return label(el) === '';
    });
    const placeholderOnly = controls.filter((el) => ['INPUT', 'TEXTAREA'].includes(el.tagName) && label(el) === '' && (el.getAttribute('placeholder') ?? '') !== '');

    // Images, ids.
    const imagesNoAlt = Array.from(document.images).filter((i) => visible(i) && !i.hasAttribute('alt'));
    const ids = new Map<string, number>();
    document.querySelectorAll('[id]').forEach((el) => ids.set(el.id, (ids.get(el.id) ?? 0) + 1));
    const duplicateIds = Array.from(ids.entries()).filter(([id, n]) => id !== '' && n > 1).map(([id, n]) => `${id}×${n}`);

    // Contrast of visible text (WCAG 1.4.3): own text nodes only, background from the nearest opaque ancestor.
    const rgb = (c: string): number[] | null => {
        const m = c.match(/rgba?\(([^)]+)\)/);
        if (!m) return null;
        const p = m[1].split(/[\s,/]+/).filter(Boolean).map(Number);
        return [p[0], p[1], p[2], p.length > 3 ? p[3] : 1];
    };
    const lum = ([r, g, b]: number[]): number => {
        const f = (v: number) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; };
        return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b);
    };
    const bgOf = (el: Element | null): number[] => {
        for (let e = el; e; e = e.parentElement) {
            const c = rgb(getComputedStyle(e).backgroundColor);
            if (c && c[3] > 0.95) return c;
            if (getComputedStyle(e).backgroundImage !== 'none') return [-1, -1, -1, 1]; // gradient / image: unknown
        }
        return [255, 255, 255, 1];
    };
    const lowContrast: string[] = [];
    let textChecked = 0;
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    const seen = new Set<Element>();
    for (let n = walker.nextNode(); n && textChecked < 600; n = walker.nextNode()) {
        const el = n.parentElement;
        if (!el || seen.has(el) || (n.textContent ?? '').trim().length < 2 || !visible(el)) continue;
        seen.add(el);
        const s = getComputedStyle(el);
        const fg = rgb(s.color);
        const bg = bgOf(el);
        if (!fg || bg[0] < 0 || fg[3] < 0.5) continue;
        textChecked++;
        const [l1, l2] = [lum(fg), lum(bg)].sort((a, b) => b - a);
        const ratio = (l1 + 0.05) / (l2 + 0.05);
        const size = parseFloat(s.fontSize);
        const large = size >= 24 || (size >= 18.66 && Number(s.fontWeight) >= 700);
        if (ratio < (large ? 3 : 4.5) && !el.closest('[disabled], [aria-disabled="true"]')) {
            lowContrast.push(`${ratio.toFixed(2)} ${describe(el)} «${(n.textContent ?? '').trim().slice(0, 30)}»`);
        }
    }

    const html = document.documentElement;
    return {
        dir: html.getAttribute('dir'),
        lang: html.getAttribute('lang'),
        overflowX: Math.max(0, html.scrollWidth - window.innerWidth),
        controls: controls.length,
        unnamed: unnamed.length,
        unnamedExamples: unnamed.slice(0, 5).map(describe),
        placeholderOnly: placeholderOnly.length,
        imagesNoAlt: imagesNoAlt.length,
        duplicateIds: duplicateIds.slice(0, 8),
        textChecked,
        lowContrast: lowContrast.length,
        lowContrastExamples: lowContrast.slice(0, 5),
        headings: document.querySelectorAll('h1, h2, h3').length,
        main: document.querySelectorAll('main, [role="main"]').length,
    };
}

for (const url of PAGES) {
    test(`page ${url}`, async ({ page }, info) => {
        const errors: string[] = [];
        const consoleErrors: string[] = [];
        const failed: string[] = [];
        page.on('pageerror', (e) => errors.push(e.message.slice(0, 200)));
        page.on('console', (m) => { if (m.type() === 'error') consoleErrors.push(m.text().slice(0, 200)); });
        page.on('response', (r) => { if (r.status() >= 400) failed.push(`${r.status()} ${new URL(r.url()).pathname}`); });

        const started = Date.now();
        const response = await page.goto(url, { waitUntil: 'load', timeout: 90_000 });
        // Mounted: the Inertia root has rendered something with text in it (single-threaded server: be patient).
        await page.waitForFunction(() => (document.querySelector('#app, [data-page]')?.textContent ?? document.body.innerText).trim().length > 20, null, { timeout: 60_000 }).catch(() => undefined);
        await page.waitForTimeout(300);
        const loadMs = Date.now() - started;
        const result = await page.evaluate(audit);

        // Keyboard: Tab through the first 12 stops; a stop is «visible» when it draws an outline or a ring (box-shadow).
        let focusStops = 0;
        let focusInvisible = 0;
        const focusExamples: string[] = [];
        for (let i = 0; i < 12; i++) {
            await page.keyboard.press('Tab');
            const s = await page.evaluate(() => {
                const el = document.activeElement as HTMLElement | null;
                if (!el || el === document.body) return null;
                const cs = getComputedStyle(el);
                const visible = (cs.outlineStyle !== 'none' && parseFloat(cs.outlineWidth) > 0) || (cs.boxShadow !== 'none' && cs.boxShadow !== '');
                return { visible, what: `${el.tagName.toLowerCase()} ${(el.innerText || el.getAttribute('aria-label') || '').trim().slice(0, 25)}` };
            });
            if (!s) continue;
            focusStops++;
            if (!s.visible) {
                focusInvisible++;
                if (focusExamples.length < 3) focusExamples.push(s.what);
            }
        }

        const row = {
            project: info.project.name, url, status: response?.status() ?? 0, loadMs,
            pageErrors: errors, consoleErrors: consoleErrors.slice(0, 5), failedRequests: failed.slice(0, 8),
            ...result, focusStops, focusInvisible, focusExamples,
        };
        fs.mkdirSync(path.dirname(OUT), { recursive: true });
        fs.appendFileSync(OUT, JSON.stringify(row) + '\n');

        expect(response?.status(), `${url} status`).toBeLessThan(500);
        expect(errors, `${url} uncaught errors`).toEqual([]);
        expect((await page.textContent('body'))?.trim().length ?? 0, `${url} blank page`).toBeGreaterThan(20);
    });
}
