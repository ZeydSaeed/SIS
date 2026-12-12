import { Columns3 } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState, type RefObject } from 'react';
import { COLUMN_GROUP, type PanelGroup } from '@/components/grading/grading-chrome';
import { t } from '@/i18n';

/**
 * «إظهار الأعمدة» on the base-data pages (owner's request, 2026-12-12) — the same side card as «نظام الدرجات»
 * (`useGradingColumns`), for tables that are plain markup: the shell reads the tables shown in its middle column (their
 * header row), offers a chip per named column (lit = shown) and hides the others by CSS. Nothing in the page's table
 * code changes, so every page of the shell gets it from one place. Kept in the browser per page and table, by column
 * name, so a filter, a reload or another visit keeps the choice.
 *
 * Left out: the timetable grids (their columns are periods, not fields), a table whose header spans columns or rows,
 * and columns without a name (the selection box, the row commands), which always stay.
 */

const STORE_KEY = 'page-columns.hidden';
const TABLE_ATTR = 'data-sis-cols';
const STYLE_ID = 'sis-page-columns-style';

type PageTable = { key: string; index: number; caption: string; columns: Array<{ position: number; label: string }> };

function readHidden(): Record<string, string[]> {
    try {
        const value = JSON.parse(window.localStorage.getItem(STORE_KEY) ?? '{}') as unknown;

        return value !== null && typeof value === 'object' && !Array.isArray(value) ? (value as Record<string, string[]>) : {};
    } catch {
        return {};
    }
}

/**
 * The plain tables of the middle column, in page order, with their named columns (1-based positions). Tables with the
 * very same columns (one per curriculum on «كل المناهج») are one entry: one card shows / hides that column in all.
 */
function scan(root: HTMLElement): PageTable[] {
    const tables: PageTable[] = [];
    const bySignature = new Map<string, PageTable>();
    root.querySelectorAll('table').forEach((table) => {
        const head = table.tHead?.rows[0] ?? null;
        // The timetable grids are periods × days, not a list of records: no column card.
        if (head === null || table.closest('[role="dialog"]') !== null || table.classList.contains('sis-timetable-table')) {
            return;
        }
        const cells = Array.from(head.cells);
        if (table.tHead!.rows.length > 1 || cells.some((cell) => cell.colSpan > 1 || cell.rowSpan > 1)) {
            return;
        }
        const columns = cells
            .map((cell, i) => ({ position: i + 1, label: (cell.textContent ?? '').replace(/\s+/g, ' ').trim() }))
            .filter((column) => column.label !== '' && column.label !== '#');
        if (columns.length < 2) {
            return;
        }
        const signature = JSON.stringify(columns);
        let entry = bySignature.get(signature);
        if (entry === undefined) {
            const index = tables.length;
            const caption =
                table.getAttribute('aria-label') ??
                table.caption?.textContent?.trim() ??
                table.closest('section[aria-label]')?.getAttribute('aria-label') ??
                '';
            entry = { key: `${window.location.pathname}#${index}`, index, caption, columns };
            bySignature.set(signature, entry);
            tables.push(entry);
        }
        table.setAttribute(TABLE_ATTR, String(entry.index));
    });

    return tables;
}

export function usePageTableColumns(rootRef: RefObject<HTMLElement | null>): PanelGroup[] {
    const [tables, setTables] = useState<PageTable[]>([]);
    const [hidden, setHiddenState] = useState<Record<string, string[]>>(() => (typeof window === 'undefined' ? {} : readHidden()));

    // Follow the middle column: a table appears, changes its columns or goes away (a view switch, a reload).
    useEffect(() => {
        const root = rootRef.current;
        if (root === null) {
            return;
        }
        let frame = 0;
        const refresh = () => {
            frame = 0;
            const next = scan(root);
            setTables((current) => (JSON.stringify(current) === JSON.stringify(next) ? current : next));
        };
        refresh();
        const observer = new MutationObserver(() => {
            if (frame === 0) {
                frame = requestAnimationFrame(refresh);
            }
        });
        observer.observe(root, { childList: true, subtree: true, characterData: true });

        return () => {
            observer.disconnect();
            if (frame !== 0) {
                cancelAnimationFrame(frame);
            }
        };
    }, [rootRef]);

    // The hidden columns as one style sheet (cells, and the widths of a `colgroup`); a spanning cell (an empty-list
    // row) is never hidden.
    useEffect(() => {
        const rules = tables.flatMap((table) =>
            table.columns
                .filter((column) => (hidden[table.key] ?? []).includes(column.label))
                .map(
                    (column) =>
                        `table[${TABLE_ATTR}="${table.index}"] tr > :nth-child(${column.position}):not([colspan]),` +
                        `table[${TABLE_ATTR}="${table.index}"] colgroup > col:nth-child(${column.position}){display:none}`,
                ),
        );
        let style = document.getElementById(STYLE_ID);
        if (rules.length === 0) {
            style?.remove();

            return;
        }
        if (style === null) {
            style = document.createElement('style');
            style.id = STYLE_ID;
            document.head.appendChild(style);
        }
        style.textContent = rules.join('\n');
    }, [tables, hidden]);
    useEffect(() => () => document.getElementById(STYLE_ID)?.remove(), []);

    const setHidden = useCallback((key: string, labels: string[]) => {
        setHiddenState((all) => {
            const next = { ...all, [key]: labels };
            if (labels.length === 0) {
                delete next[key];
            }
            window.localStorage.setItem(STORE_KEY, JSON.stringify(next));

            return next;
        });
    }, []);

    const title = t().grading.panel.columns;

    return useMemo(
        (): PanelGroup[] =>
            tables.map((table) => {
                const labels = table.columns.map((column) => column.label);
                const off = (hidden[table.key] ?? []).filter((label) => labels.includes(label));

                return {
                    id: `${COLUMN_GROUP}page-${table.index}`,
                    title: tables.length > 1 && table.caption !== '' ? `${title} — ${table.caption}` : title,
                    icon: Columns3,
                    tone: 'steel',
                    count: off.length,
                    // «تحديد الكل» shows every column; «إلغاء التحديد» keeps the first one only (one always stays).
                    onSelectAll: off.length === 0 ? undefined : () => setHidden(table.key, []),
                    onClear: off.length >= labels.length - 1 ? undefined : () => setHidden(table.key, labels.slice(1)),
                    items: table.columns.map((column) => {
                        const shown = !off.includes(column.label);

                        return {
                            key: `${table.key}-col-${column.position}`,
                            label: column.label,
                            active: shown,
                            // The last shown column stays.
                            onSelect: () =>
                                shown
                                    ? off.length < labels.length - 1 && setHidden(table.key, [...off, column.label])
                                    : setHidden(table.key, off.filter((label) => label !== column.label)),
                        };
                    }),
                };
            }),
        [tables, hidden, title, setHidden],
    );
}
