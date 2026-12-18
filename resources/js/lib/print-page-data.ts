import { useSyncExternalStore } from 'react';

/**
 * «ملف» › «طباعة» on every page (owner's request, 2026-12-15): print the data the page shows, as it shows it — not the
 * page. Only what is rendered is printed: a hidden column, a row left out by a filter or the titlebar search, a closed
 * part of the page are not. The title bar, ribbon, side bar, buttons, pagers, tool bars and icons are left out; a field
 * prints as its value. A table wider than the paper turns the page to landscape and is scaled to fit. Printed from a
 * hidden frame with the page's own styles. Icons are left out; a chart prints as drawn.
 *
 * A module that prints its own way («نظام الدرجات», «النتائج», …) registers its own «ملف» commands and is not affected.
 */

// ── While printing, client-paged tables show all their rows (owner's request, 2026-12-08) ─────────────────────────

let printAllRows = false;
const printAllListeners = new Set<() => void>();

export function setTablesPrintAll(on: boolean): void {
    printAllRows = on;
    printAllListeners.forEach((listener) => listener());
}

export function usePrintAllRows(): boolean {
    return useSyncExternalStore(
        (listener) => {
            printAllListeners.add(listener);

            return () => printAllListeners.delete(listener);
        },
        () => printAllRows,
        () => false,
    );
}

// ── The copy ─────────────────────────────────────────────────────────────────────────────────────────────────────────

/**
 * Never data, wherever it is (owner's request, 2026-12-15: «بيانات الصفحة فقط»): side panels and rails on either side,
 * tool bars, tab bars, ribbons and filter bars, pagers, selection columns, notices.
 */
const NOT_DATA = [
    'aside',
    '.sis-att-board__rail',
    '.sis-att-board__side',
    '.sis-att-board__nav',
    '.sis-leave-rail',
    '.sis-admission-sidebar-rail',
    '.sis-follow-up-overview__side',
    '.sis-follow-up-show__side',
    '.sis-side-icons',
    '.sis-side-strip',
    '.sis-rail-card',
    '.sis-rail-collapse',
    '.sis-bar-toggle-row',
    '.sis-grading-panel',
    '.sis-timetable-print-panel',
    '.sis-timetable-tray',
    '.sis-workflow-notice',
    '.sis-admission-filters',
    '.sis-teachers-sheet__nav',
    '.sis-curriculum-view-tabs',
    '.sis-timetable-cell-tabs',
    '[class*="sis-ribbon"]',
    '[class*="toolbar"]',
    '.sr-only',
    '.sis-admission-drafts-table__select',
    '.sis-admission-pagination',
    '.sis-admission-drafts-pagination',
    '.sis-sheet-tabs',
    '[role="toolbar"]',
    '[role="tablist"]',
    '[role="status"]',
    '[role="alert"]',
    '[data-print-skip]',
    'nav',
    'caption',
    'dialog',
    'template',
    'script',
    'noscript',
].join(', ');

const SELECTED_ROW = 'sis-admission-periods-table__row--selected';

const escapeHtml = (value: string) =>
    value.replace(
        /[&<>"']/g,
        (c) =>
            ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;',
            })[c] ?? c,
    );

/** Not rendered on the screen (hidden, display:none, invisible). */
function notShown(el: Element): boolean {
    if (el instanceof HTMLElement && el.hidden) {
        return true;
    }
    const style = window.getComputedStyle(el);

    return (
        style.display === 'none' ||
        style.visibility === 'hidden' ||
        style.visibility === 'collapse'
    );
}

/** A field's value as it reads on the screen. */
function fieldText(el: Element): string {
    if (el instanceof HTMLSelectElement) {
        return el.selectedOptions[0]?.textContent?.trim() ?? '';
    }
    if (el instanceof HTMLInputElement) {
        if (el.type === 'checkbox' || el.type === 'radio') {
            return el.checked ? '✓' : '';
        }
        if (
            el.type === 'hidden' ||
            el.type === 'file' ||
            el.type === 'password'
        ) {
            return '';
        }

        return el.value;
    }
    if (el instanceof HTMLTextAreaElement) {
        return el.value;
    }

    return '';
}

/** A copy of `root` with only the data shown on the screen. */
export function copyShownData(root: HTMLElement): HTMLElement {
    const live = [root, ...root.querySelectorAll('*')];
    const copy = root.cloneNode(true) as HTMLElement;
    const copied = [copy, ...copy.querySelectorAll('*')];
    const drop: Element[] = [];
    const fields: Array<[Element, string]> = [];
    const buttons: Array<[Element, boolean]> = [];
    const leftOut = (el: Element) => notShown(el) || el.matches(NOT_DATA);

    // A column that is not printed (hidden, or the selection column) also loses its <col>, so it keeps no width.
    const droppedCols = new Set<Element>();
    root.querySelectorAll('table').forEach((table) => {
        const cols = [...table.querySelectorAll(':scope > colgroup > col')];
        const cells = [...(table.rows[0]?.cells ?? [])];
        if (
            cols.length !== cells.length ||
            cells.some((cell) => cell.colSpan !== 1)
        ) {
            return;
        }
        cells.forEach((cell, i) => {
            if (leftOut(cell)) {
                droppedCols.add(cols[i]);
            }
        });
    });

    // The clone has the same elements in the same order: decide on the live element, act on its copy.
    live.forEach((el, i) => {
        const twin = copied[i];
        if (twin === undefined || i === 0) {
            return;
        }
        if (droppedCols.has(el) || leftOut(el)) {
            drop.push(twin);

            return;
        }
        const inTable = el.closest('table') !== null;
        if (el.matches('input, select, textarea')) {
            const text = fieldText(el);
            if (text === '' && !inTable) {
                drop.push(twin);
            } else {
                fields.push([twin, text]);
            }

            return;
        }
        if (el.matches('button, [role="button"]')) {
            // A chosen value (a select's button) and a cell's button read as their text; any other button is a command.
            buttons.push([
                twin,
                inTable || el.getAttribute('role') === 'combobox',
            ]);
        }
    });

    drop.forEach((el) => el.remove());
    fields.forEach(([el, text]) => {
        const span = document.createElement('span');
        span.textContent = text;
        el.replaceWith(span);
    });
    buttons.forEach(([el, keep]) => {
        if (keep) {
            el.replaceWith(document.createTextNode(el.textContent ?? ''));
        } else {
            el.remove();
        }
    });

    copy.querySelectorAll(`.${SELECTED_ROW}`).forEach((el) =>
        el.classList.remove(SELECTED_ROW),
    );
    copy.querySelectorAll(
        'svg.lucide, svg[aria-hidden="true"], img[aria-hidden="true"]',
    ).forEach((el) => el.remove());

    return copy;
}

/**
 * «ترويسة الصفحات» for a printed copy, when it is shown on the screen (owner's request, 2026-12-18): the whole
 * heading as it looks — kept at its screen width and height (its boxes are placed in % and px of that box, so a
 * narrower paper would wrap and cut them), then scaled as one piece to the paper's width, never split over pages.
 * `room` = the paper's width in CSS px; `pageScale` = the zoom the printed page already applies.
 */
export function headingForPrint(room: number, pageScale: number): HTMLElement | null {
    const live = document.querySelector<HTMLElement>('.sis-page-surface [data-page-heading]');
    const sheet = live?.querySelector<HTMLElement>('.sis-reg-head');
    if (!live || !sheet || notShown(live)) {
        return null;
    }
    const width = sheet.getBoundingClientRect().width;
    const height = sheet.getBoundingClientRect().height;
    if (width <= 0 || height <= 0) {
        return null;
    }
    const copy = live.cloneNode(true) as HTMLElement;
    copy.removeAttribute('data-page-heading');
    copy.setAttribute('data-print-heading', '');
    const fit = Math.min(1, room / width);
    copy.style.setProperty('padding', '0', 'important');
    copy.style.setProperty('margin', '0 0 4mm', 'important');
    copy.style.setProperty('zoom', String(fit / (pageScale || 1)), 'important');
    copy.style.setProperty('break-inside', 'avoid', 'important');
    const sheetCopy = copy.querySelector<HTMLElement>('.sis-reg-head');
    sheetCopy?.style.setProperty('width', `${width}px`, 'important');
    sheetCopy?.style.setProperty('height', `${height}px`, 'important');
    copy.querySelector<HTMLElement>('.sis-reg-head__area')?.style.setProperty('height', '100%', 'important');
    copy.querySelector<HTMLElement>('.sis-reg-head-wrap')?.style.setProperty('margin', '0', 'important');

    return copy;
}

function printHtml(html: string): void {
    const frame = document.createElement('iframe');
    frame.setAttribute('aria-hidden', 'true');
    frame.style.cssText =
        'position:fixed;inset-inline-end:0;bottom:0;width:0;height:0;border:0;visibility:hidden';
    document.body.appendChild(frame);
    const doc = frame.contentDocument;
    const win = frame.contentWindow;
    if (doc === null || win === null) {
        frame.remove();

        return;
    }
    doc.open();
    doc.write(html);
    doc.close();
    let done = false;
    const print = () => {
        if (done) {
            return;
        }
        done = true;
        win.focus();
        win.print();
        window.setTimeout(() => frame.remove(), 1500);
    };
    frame.addEventListener('load', print);
    // The page's styles are already cached; print even if «load» does not come.
    window.setTimeout(print, 800);
}

function printShown(root: HTMLElement, title: string): void {
    const widest = Math.max(
        0,
        ...[...root.querySelectorAll<HTMLElement>('table')]
            .filter((el) => !notShown(el))
            .map((el) => el.scrollWidth),
    );
    const copy = copyShownData(root);

    // The paper: A4 portrait ~ 718px wide at 96 dpi with 10mm margins; landscape ~ 1047px.
    const landscape = widest > 718;
    const room = landscape ? 1040 : 712;
    const scale = widest > room ? room / widest : 1;
    // «ترويسة الصفحات» on top, whole (also when the copied root holds it: that copy is replaced).
    copy.querySelectorAll('[data-page-heading]').forEach((el) => el.remove());
    const heading = headingForPrint(room, scale);
    if (heading !== null) {
        copy.prepend(heading);
    }
    const dir = document.documentElement.dir || 'rtl';
    const lang = document.documentElement.lang || 'ar';
    const styles = [
        ...document.querySelectorAll('link[rel="stylesheet"], style'),
    ]
        .map((el) => el.outerHTML)
        .join('');
    const css = `
        @page { size: A4 ${landscape ? 'landscape' : 'portrait'}; margin: 10mm; }
        * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        html, body { height: auto !important; overflow: visible !important; background: #fff !important; }
        body { margin: 0; padding: 0; }
        .sis-print-page { zoom: ${scale}; }
        .sis-print-page, .sis-print-page * { overflow: visible !important; max-height: none !important; }
        .sis-print-page :is(div, section, main, article, form, ul, ol) { height: auto !important; min-height: 0 !important; }
        .sis-print-page thead { display: table-header-group; }
        .sis-print-page tr { break-inside: avoid; }
        .sis-print-page [style*="position: sticky"], .sis-print-page th, .sis-print-page td { position: static !important; }`;
    const html = `<!doctype html><html dir="${escapeHtml(dir)}" lang="${escapeHtml(lang)}"><head><meta charset="utf-8"><title>${escapeHtml(title)}</title>${styles}<style>${css}</style></head><body><div class="sis-print-page ${escapeHtml(root.className)}">${copy.innerHTML}</div></body></html>`;

    printHtml(html);
}

/**
 * Ctrl+P (⌘P) = «ملف» › «طباعة البيانات» (owner's request, 2026-12-18): the page's data with its heading, not the
 * screen. Matched on the key's place (`KeyP`), so it works with the Arabic layout too (ح).
 */
export function printShortcut(event: KeyboardEvent): void {
    if ((event.ctrlKey || event.metaKey) && !event.altKey && !event.shiftKey && event.code === 'KeyP') {
        event.preventDefault();
        event.stopPropagation();
        printPageData();
    }
}

/** «ملف» › «طباعة»: the data the page shows, as it shows it. */
export function printPageData(): void {
    // A module page (rail | data | side panel): its data column only; any other page: its content.
    const surface = document.querySelector<HTMLElement>('.sis-page-surface');
    const root =
        surface?.querySelector<HTMLElement>('.sis-att-shell__main') ?? surface;
    if (root === null || root === undefined) {
        window.print();

        return;
    }
    const title = document.title;
    setTablesPrintAll(true);
    // Two frames for client-paged tables to draw every row, then the copy (the tables return to their pages at once).
    window.requestAnimationFrame(() =>
        window.requestAnimationFrame(() => {
            try {
                printShown(root, title);
            } finally {
                setTablesPrintAll(false);
            }
        }),
    );
}
