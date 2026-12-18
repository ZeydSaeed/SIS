import { Head, router, usePage } from '@inertiajs/react';
import {
    Building2,
    Eraser,
    CheckCheck,
    CalendarDays,
    CircleDot,
    Eye,
    SlidersHorizontal,
    BookOpenCheck,
    Columns3,
    FilterX,
    CalendarClock,
    ClipboardList,
    UserRound,
    ClipboardCheck,
    FileChartColumn,
    FileDown,
    FileSpreadsheet,
    Gavel,
    HelpCircle,
    LayoutDashboard,
    ListTree,
    Printer,
    RefreshCw,
    ShieldMinus,
    UserCheck,
    Link2,
    LogIn,
    Smartphone,
    UsersRound,
    Layers,
    Rows3,
    Percent,
    PenLine,
    BookOpen,
    CalendarRange,
    GitBranch,
    ListChecks,
    Palette,
    School,
    Shapes,
    Award,
    PanelRightClose,
    PanelRightOpen,
    type LucideIcon,
    DoorOpen,
    BadgeCheck,
    Briefcase,
    GraduationCap,
    IdCard,
} from 'lucide-react';
import { createContext, useCallback, useContext, useEffect, useId, useMemo, useRef, useState, type ComponentProps, type ReactNode } from 'react';
import {
    AttendanceTable,
    AttendanceWindow,
    TableSizingContext,
    useAttendanceMessages,
    useAttendanceZoom,
    visitWith,
    zoomGroup,
    type IconTone,
    TableColumnsContext,
    setTablesPrintAll,
    type TableColumnsApi,
    type TablePrintSource,
    useHomeFilterSpecs,
} from '@/components/attendance/attendance-chrome';
import type { FilterSpec } from '@/components/sis/ribbon-filter';
import { Button } from '@/components/ui/button';
import { type DayTotalRow } from '@/components/attendance/day-board';
import { ResultsCellInput } from '@/components/results/results-chrome';
import { usePageError } from '@/components/sis/page-error-context';
import { sisListPageClass } from '@/components/sis/page-theme';
import {
    useRegisterPageRibbon,
    type PageRibbonCommand,
    type PageRibbonGroup,
} from '@/components/sis/page-ribbon-context';
import { useRegisterPageTitlebarHome } from '@/components/sis/page-titlebar-home-context';
import {
    PanelHead,
    useShellPanels,
} from '@/components/sis/shell-panels';
import { SystemRail, SystemShellLayout } from '@/components/sis/system-shell';
import { t } from '@/i18n';
import { headingForPrint } from '@/lib/print-page-data';

/** The «نظام الدرجات» sections, in the rail's order — each with its own icon and colour (system tones only). */
export type GradingSection =
    | 'dashboard'
    | 'schemes'
    | 'gradebook'
    | 'review'
    | 'results'
    | 'adjustments'
    | 'exemptions'
    | 'transcript'
    | 'reports'
    | 'assignments';

/** The sections of «نظام الدرجات» in the rail's order (the home board draws them as cards, 2026-12-07). */
export const SECTIONS: Array<{ key: GradingSection; href: string; icon: LucideIcon; tone: IconTone }> = [
    // «لوحة الدرجات» is its own page again (owner's request, 2026-12-08); /exams is the home's section cards.
    { key: 'dashboard', href: '/exams/dashboard', icon: LayoutDashboard, tone: 'sky' },
    { key: 'schemes', href: '/exams/schemes', icon: ListTree, tone: 'authority' },
    { key: 'gradebook', href: '/exams/gradebook', icon: PenLine, tone: 'ok' },
    { key: 'review', href: '/exams/review', icon: ClipboardCheck, tone: 'amber' },
    // A medal: the students' final result (owner's request, 2026-12-08; Σ was the old «احتساب»).
    { key: 'results', href: '/exams/results', icon: Award, tone: 'education' },
    // «القرارات والإضافات» is a sheet of «النتائج النهائية ومعالجتها» now (DEC-078): no entry of its own.
    { key: 'exemptions', href: '/exams/exemptions', icon: ShieldMinus, tone: 'growth' },
    // «نتائج الطلاب» removed (owner's request, 2026-12-08): /exams/transcript leads to «النتائج النهائية للطلاب».
    { key: 'reports', href: '/exams/reports', icon: FileChartColumn, tone: 'steel' },
    { key: 'assignments', href: '/exams/assignments', icon: UserCheck, tone: 'warning' },
];

export type GradingShell = {
    date: string;
    today: string;
    weekday: number;
    abilities: Record<string, boolean>;
    totals: { students: number; sections: number; marks: number; approved: number; sheets: number };
    counts: Partial<Record<GradingSection, number>>;
    lookups?: {
        branches: Array<{ id: number; name: string }>;
        departments: Array<{ id: number; name: string; branch_id: number | null }>;
        classes: Array<{ id: number; name: string; branch_ids?: number[]; department_ids?: number[] }>;
        subjects: Array<{ id: number; name: string; branch_ids?: number[]; department_ids?: number[]; class_ids?: number[] }>;
        /** Each curriculum of the year: its place and subjects (the panel offers only these). */
        curricula?: Array<{ branch_id: number | null; department_id: number | null; class_id: number | null; section_id: number | null; subject_ids: number[] }>;
        sections: Array<{ id: number; name: string; class_id: number; class_name: string; branch_ids?: number[]; department_ids?: number[] }>;
        /** The year's schemes, their entry periods and the teachers with an active assignment (side panel). */
        plans?: Array<{ id: number; name: string; version: number; status: number }>;
        periods?: Array<{ id: number; plan_id: number; title: string; heading: string | null }>;
        teachers?: Array<{ id: number; name: string; subject_ids?: number[] }>;
    };
    formatting?: { settings: Record<string, unknown>; version: number } | null;
};

export function useGradingShell(): GradingShell | null {
    return usePage<{ gradingShell?: GradingShell | null }>().props.gradingShell ?? null;
}

/** Whether the signed-in user may do this in the school (the server re-checks every request). */
export function useGradingAbility(ability: string): boolean {
    return useGradingShell()?.abilities[ability] === true;
}

export function sectionLabel(key: GradingSection): string {
    return t().grading.sections[key];
}

/**
 * The folded side column of «نظام الدرجات» and «النتائج» (owner's requests, 2026-12-08): as the folded rail, a strip
 * of the panel's cards by their icons (each in its colour, its title on hover) under the switch that brings the column
 * back — pressing a card's icon brings it back too.
 */
export function SideFoldStrip({ groups = [] }: { groups?: PanelGroup[] }) {
    const panels = useShellPanels();
    const label = `${t().shellPanels.show}: ${t().grading.panel.title}`;
    const open = () => panels.set(['calendar', 'totals'], false);

    return (
        <nav className="sis-side-icons" aria-label={t().grading.panel.title}>
            <div className="sis-bar-toggle-row sis-bar-toggle-row--side">
                <button type="button" className="sis-bar-toggle" aria-expanded={false} title={label} aria-label={label} onClick={open}>
                    <PanelRightOpen className="size-4" aria-hidden />
                </button>
            </div>
            {groups.map((g) => {
                const chosen = g.items.filter((i) => i.active && !i.heading).length;

                return (
                    <button key={g.id} type="button" className="sis-side-icons__btn" title={chosen > 0 ? `${g.title}: ${chosen}` : g.title} aria-label={g.title} onClick={open}>
                        <g.icon className={`sis-att-tone sis-att-tone--${g.tone} size-4`} aria-hidden />
                        {chosen > 0 ? <span className="sis-side-icons__dot" aria-hidden /> : null}
                    </button>
                );
            })}
        </nav>
    );
}

function GradingRail({ current }: { current: GradingSection }) {
    const counts = useGradingShell()?.counts ?? {};

    // The shared rail (system-shell.tsx); counts exact (owner's request, 2026-12-08), grouped by thousands.
    return (
        <SystemRail
            label={t().grading.title}
            current={current}
            items={SECTIONS.map((item) => ({ key: item.key, label: sectionLabel(item.key), icon: item.icon, tone: item.tone, count: counts[item.key], href: item.href }))}
        />
    );
}

function shellRows(totals: GradingShell['totals']): DayTotalRow[] {
    const s = t().grading.shell;

    return [
        { id: 'approved', label: s.approved, value: `${totals.approved} / ${totals.sheets}`, icon: Percent, tone: 'ok', main: true },
        { id: 'marks', label: s.marks, value: totals.marks, icon: Layers, tone: 'education' },
        { id: 'sections', label: s.sections, value: totals.sections, icon: Rows3, tone: 'sky' },
        { id: 'students', label: s.students, value: totals.students, icon: UsersRound, tone: 'forest' },
    ];
}

/**
 * Page shell of every «نظام الدرجات» page — the attendance / results layout (one source): side panel (day card,
 * calendar, the year's grading summary), the page, and the rail of the sections.
 */
export function GradingPage({
    title,
    current,
    children,
    panel = [],
    filterPanel = false,
    summary = true,
}: {
    title: string;
    current: GradingSection;
    children: ReactNode;
    panel?: PanelGroup[];
    /** «ملخص السنة» under the side panel (an opened student result leaves it out, owner's request 2026-12-08). */
    summary?: boolean;
    /** The page's ribbon filters (`useAttendanceHomeFilters`) as side-panel chips too — the section sheet (2026-12-07). */
    filterPanel?: boolean;
}) {
    const shell = useGradingShell();
    const homeFilters = useHomeFilterSpecs();
    const pageYears = (usePage().props as { academicYears?: YearRow[] }).academicYears ?? [];
    if (filterPanel) {
        const own = new Set(panel.map((g) => g.id));
        panel = [...homeFilters.specs.filter((spec) => !own.has(spec.key)).map((spec) => specGroup(spec, pageYears)), ...panel];
    }
    useRegisterPageTitlebarHome(useMemo(() => ({ href: '/exams', ariaLabel: t().overview.back }), []));
    useSmoothWindowScroll();
    const [formatOpen, setFormatOpen] = useState(false);
    const columns = useGradingColumns();
    const printing = usePrintData(title, panel, columns.sources);
    const pageYear = Number(usePage<{ yearId?: number }>().props.yearId ?? 0);
    useEffect(() => {
        const open = () => setFormatOpen(true);
        window.addEventListener(FORMAT_EVENT, open);

        return () => window.removeEventListener(FORMAT_EVENT, open);
    }, []);

    return (
        // Every table of «نظام الدرجات» (pages and windows): columns as wide as their content, sideways scrolling.
        <TableSizingContext.Provider value="content">
        <TableColumnsContext.Provider value={columns.api}>
        <WindowTrailProvider>
            <Head title={title} />
            {/* `data-grading-page`: the grading pages' own table look in app.css (white tables, one selection). */}
            <div className={sisListPageClass({ hiddenScroll: true, flush: true })} dir="rtl" lang="ar" data-grading-page>
                <div className="sis-admission-page-body">
                    {shell ? (
                        // The shared shell (system-shell.tsx). Folded (its switch is in «التصفية»'s bar, owner's request
                        // 2026-12-08): a thin dark strip with the switch alone, white outline, to bring the column back.
                        <SystemShellLayout
                            sideLabel={t().grading.shell.side}
                            strip={<SideFoldStrip groups={[...panel, ...columns.groups]} />}
                            panel={<GradingSidePanel groups={[...panel, ...columns.groups]} current={current} summary={summary} />}
                            rail={<GradingRail current={current} />}
                        >
                            {children}
                        </SystemShellLayout>
                    ) : (
                        children
                    )}
                </div>
            </div>
            {formatOpen && shell ? <FormatWindow yearId={pageYear} onClose={() => setFormatOpen(false)} /> : null}
            {printing}
        </WindowTrailProvider>
        </TableColumnsContext.Provider>
        </TableSizingContext.Provider>
    );
}

// ── «الأعمدة» (owner's request, 2026-12-05) ───────────────────────────────────────────────────────────────────────

const COLUMNS_KEY = 'grading-columns.hidden';
/** The id prefix of a «الأعمدة» group (the side panel keeps them after the filters, outside «إلغاء التصفية»). */
export const COLUMN_GROUP = 'columns:';

function readHidden(): Record<string, string[]> {
    try {
        const value = JSON.parse(window.localStorage.getItem(COLUMNS_KEY) ?? '{}') as unknown;

        return value !== null && typeof value === 'object' && !Array.isArray(value) ? (value as Record<string, string[]>) : {};
    } catch {
        return {};
    }
}

/**
 * Show / hide the columns of every table on a «نظام الدرجات» page from the side panel: one group per table (its
 * caption), a chip per column (lit = shown), «الكل» shows them all again. Kept in the browser per table, so a filter,
 * a reload or another visit keeps the choice.
 */
export function useGradingColumns(): { api: TableColumnsApi; groups: PanelGroup[]; sources: () => TablePrintSource[] } {
    type Table = { caption: string; columns: Array<{ id: string; label: string }> };
    const [tables, setTables] = useState<Array<[string, Table]>>([]);
    const printers = useRef(new Map<string, () => TablePrintSource>());
    const [hidden, setHiddenState] = useState<Record<string, string[]>>(() => (typeof window === 'undefined' ? {} : readHidden()));
    const register = useCallback((key: string, caption: string, columns: Table['columns'], print: () => TablePrintSource) => {
        printers.current.set(key, print);
        const sig = JSON.stringify([caption, columns]);
        setTables((list) => {
            const at = list.findIndex(([k]) => k === key);
            if (at >= 0 && JSON.stringify([list[at][1].caption, list[at][1].columns]) === sig) {
                return list;
            }
            const next = [...list];
            if (at >= 0) {
                next[at] = [key, { caption, columns }];
            } else {
                next.push([key, { caption, columns }]);
            }

            return next;
        });

        return () => {
            printers.current.delete(key);
            setTables((list) => list.filter(([k]) => k !== key));
        };
    }, []);
    // The page's tables in their order on the page (the registration order).
    const sources = useCallback(() => [...printers.current.values()].map((get) => get()), []);
    const setHidden = useCallback((key: string, ids: string[]) => {
        setHiddenState((all) => {
            const next = { ...all, [key]: ids };
            if (ids.length === 0) {
                delete next[key];
            }
            window.localStorage.setItem(COLUMNS_KEY, JSON.stringify(next));

            return next;
        });
    }, []);
    const api = useMemo((): TableColumnsApi => ({ register, hidden }), [register, hidden]);
    const p = t().grading.panel;
    const groups = useMemo(
        (): PanelGroup[] =>
            tables
                .filter(([, table]) => table.columns.length > 1)
                .map(([key, table]) => {
                    const off = (hidden[key] ?? []).filter((id) => table.columns.some((c) => c.id === id));

                    return {
                        id: `${COLUMN_GROUP}${key}`,
                        title: tables.length > 1 ? `${p.columns} — ${table.caption}` : p.columns,
                        icon: Columns3,
                        tone: 'steel',
                        count: off.length,
                        // «تحديد الكل» shows every column; «إلغاء التحديد» keeps the first one only (one always stays).
                        onSelectAll: off.length === 0 ? undefined : () => setHidden(key, []),
                        onClear: off.length >= table.columns.length - 1 ? undefined : () => setHidden(key, table.columns.slice(1).map((c) => c.id)),
                        items: table.columns.map((c) => {
                            const shown = !off.includes(c.id);

                            return {
                                key: `${key}-col-${c.id}`,
                                label: c.label,
                                active: shown,
                                // The last shown column stays.
                                onSelect: () => (shown ? off.length < table.columns.length - 1 && setHidden(key, [...off, c.id]) : setHidden(key, off.filter((x) => x !== c.id))),
                            };
                        }),
                    };
                }),
        [tables, hidden, p.columns, setHidden],
    );

    return { api, groups, sources };
}

// ── «طباعة البيانات» (owner's request, 2026-12-05) ───────────────────────────────────────────────────────────────

const PRINT_EVENT = 'sis-grading-print-data';

/** More commands than this in a page's «تحرير» group → the group is folded into one button. */
const FOLD_AFTER = 5;

/** «ملف» / «أدوات» › «طباعة»: the page's data, not the page (the frame prints it). */
export function printGradingData(): void {
    window.dispatchEvent(new Event(PRINT_EVENT));
}

const escapeHtml = (value: string) => value.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c] ?? c);

/**
 * Prints the page exactly as it is (owner's requests, 2026-12-08: «طبق الأصل», only what is on the screen): a copy of
 * the page's content — the heading it shows (not when hidden), its tables with their header rows, lines, borders, colours
 * and order, only the shown columns — with every row (the tables show all their rows while copied, then return to their
 * pages). Not printed: the selection column and highlight, the pages' buttons, the sheet tabs, tool bars and icons; a
 * field prints as its value. A table wider than the paper turns the page to landscape and is scaled to fit. Printed
 * from a hidden frame with the page's own styles.
 */
export function usePrintData(title: string, panel: PanelGroup[], sources: () => TablePrintSource[]): ReactNode {
    void panel;
    void sources;
    const latest = useRef(title);
    latest.current = title;
    useEffect(() => {
        const go = () => {
            setTablesPrintAll(true);
            // Two frames for the tables to draw every row, then the copy (the tables return to their pages at once).
            window.requestAnimationFrame(() =>
                window.requestAnimationFrame(() => {
                    try {
                        printPage(latest.current);
                    } finally {
                        setTablesPrintAll(false);
                    }
                }),
            );
        };
        window.addEventListener(PRINT_EVENT, go);

        return () => window.removeEventListener(PRINT_EVENT, go);
    }, []);

    return null;
}

function printPage(title: string): void {
    const main = document.querySelector<HTMLElement>('[data-grading-page] .sis-att-shell__main') ?? document.querySelector<HTMLElement>('.sis-att-shell__main');
    if (main === null) {
        return;
    }
    const widest = Math.max(0, ...[...main.querySelectorAll<HTMLElement>('table')].map((el) => el.scrollWidth));
    const copy = main.cloneNode(true) as HTMLElement;
    // Not data: the selection column (and its <col>), the highlight, the pages, the sheet tabs, hidden marks.
    copy.querySelectorAll('table').forEach((table) => {
        if (table.querySelector('.sis-admission-drafts-table__select') !== null) {
            table.querySelector('colgroup > col')?.remove();
        }
    });
    copy.querySelectorAll('.sis-admission-drafts-table__select, .sis-admission-pagination, .sis-sheet-tabs, [hidden], caption, [role="toolbar"], [data-print-skip]').forEach((el) => el.remove());
    copy.querySelectorAll('.sis-admission-periods-table__row--selected').forEach((el) => el.classList.remove('sis-admission-periods-table__row--selected'));
    // Fields as their values, icons out, buttons as their text (the same as `printable`, on the live page's values).
    const live = main.querySelectorAll<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>('input, select, textarea');
    const liveValues = new Map<string, string>();
    live.forEach((el, i) => liveValues.set(String(i), el instanceof HTMLSelectElement ? (el.selectedOptions[0]?.textContent ?? '') : el instanceof HTMLInputElement && (el.type === 'checkbox' || el.type === 'radio') ? (el.checked ? '✓' : '') : el.value));
    let n = 0;
    main.querySelectorAll('input, select, textarea').forEach((el) => el.setAttribute('data-print-n', String(n++)));
    copy.querySelectorAll<HTMLElement>('input, select, textarea').forEach((el) => {
        const span = document.createElement('span');
        span.textContent = liveValues.get(el.getAttribute('data-print-n') ?? '') ?? '';
        el.replaceWith(span);
    });
    main.querySelectorAll('[data-print-n]').forEach((el) => el.removeAttribute('data-print-n'));
    copy.querySelectorAll('svg').forEach((el) => el.remove());
    copy.querySelectorAll('button').forEach((el) => el.replaceWith(document.createTextNode(el.textContent ?? '')));

    // The paper: A4 portrait ~ 718px wide at 96 dpi with 10mm margins; landscape ~ 1047px.
    const landscape = widest > 718;
    const room = landscape ? 1040 : 712;
    const scale = widest > room ? room / widest : 1;
    // «ترويسة الصفحات» (when shown) on top of the printed copy, whole and fitted to the paper.
    copy.querySelectorAll('[data-page-heading]').forEach((el) => el.remove());
    const heading = headingForPrint(room, scale);
    if (heading !== null) {
        copy.prepend(heading);
    }
    const styles = [...document.querySelectorAll('link[rel="stylesheet"], style')].map((el) => el.outerHTML).join('');
    const css = `
        @page { size: A4 ${landscape ? 'landscape' : 'portrait'}; margin: 10mm; }
        * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        html, body { height: auto !important; overflow: visible !important; background: #fff !important; }
        body { margin: 0; padding: 0; direction: rtl; }
        .sis-print-page { zoom: ${scale}; }
        .sis-print-page, .sis-print-page * { overflow: visible !important; max-height: none !important; }
        .sis-print-page thead { display: table-header-group; }
        .sis-print-page tr { break-inside: avoid; }
        .sis-print-page [style*="position: sticky"], .sis-print-page th, .sis-print-page td { position: static !important; }`;
    const html = `<!doctype html><html dir="rtl" lang="ar"><head><meta charset="utf-8"><title>${escapeHtml(title)}</title>${styles}<style>${css}</style></head><body><div class="sis-print-page ${main.className}"${main.closest('[data-grading-page]') ? ' data-grading-page' : ''}>${copy.innerHTML}</div></body></html>`;

    const frame = document.createElement('iframe');
    frame.setAttribute('aria-hidden', 'true');
    frame.style.cssText = 'position:fixed;inset-inline-end:0;bottom:0;width:0;height:0;border:0;visibility:hidden';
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

// ── Windows (owner's request, 2026-12-04) ─────────────────────────────────────────────────────────────────────────

type TrailApi = { register: (id: string) => () => void };

const WindowTrailContext = createContext<TrailApi | null>(null);

const windowClass = (id: string) => `sis-gw-${id.replace(/[^a-zA-Z0-9]/g, '')}`;

/**
 * The windows open on a «نظام الدرجات» page, in the order they opened. Closing a window that was opened from another
 * one brings that window back to the front with the focus (owner's request: «إغلاق» returns to the form it came from).
 */
function WindowTrailProvider({ children }: { children: ReactNode }) {
    const layers = useRef<string[]>([]);
    const register = useCallback((id: string) => {
        layers.current = [...layers.current.filter((x) => x !== id), id];

        return () => {
            const list = layers.current;
            const index = list.indexOf(id);
            const parent = index > 0 && index === list.length - 1 ? list[index - 1] : null;
            layers.current = list.filter((x) => x !== id);
            if (parent !== null) {
                requestAnimationFrame(() => {
                    const el = document.querySelector<HTMLElement>(`.${windowClass(parent)}`);
                    if (el) {
                        el.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true }));
                        el.focus({ preventScroll: true });
                    }
                });
            }
        };
    }, []);
    const value = useMemo(() => ({ register }), [register]);

    return <WindowTrailContext.Provider value={value}>{children}</WindowTrailContext.Provider>;
}

/**
 * The window of every «نظام الدرجات» page: the system's window (AttendanceWindow, one source); closing it returns to
 * the window it was opened from. `reopen` is kept for callers (no longer used).
 */
export function GradingWindow({ reopen, className, ...props }: ComponentProps<typeof AttendanceWindow> & { reopen?: () => void }) {
    void reopen;
    const trail = useContext(WindowTrailContext);
    const id = useId();
    const register = trail?.register;
    useEffect(() => (register ? register(id) : undefined), [register, id]);

    // A window's tables stay out of the side panel's «الأعمدة» (the panel is behind the window).
    return (
        <TableColumnsContext.Provider value={null}>
            <AttendanceWindow {...props} className={[className ?? '', windowClass(id)].filter(Boolean).join(' ')} />
        </TableColumnsContext.Provider>
    );
}

/**
 * «نظام الدرجات» scrolling (owner's requests, 2026-12-04 / 12-05): no scrollbar (CSS `.sis-grading-windows`) and a very
 * smooth wheel — each turn eases the nearest scrolling box toward its target instead of jumping. Up/down: inside the
 * windows and on the student result page (`.sis-grading-smooth`). Right/left (Shift + wheel, or a sideways wheel /
 * touchpad): every table and box that scrolls sideways on the grading pages.
 */
/** Share of the remaining distance moved each frame: lower = a longer, softer glide (owner: «سموث جدا جدا»). */
const GLIDE = 0.085;

export function useSmoothWindowScroll(): void {
    useEffect(() => {
        document.body.classList.add('sis-grading-windows');
        if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) {
            return () => document.body.classList.remove('sis-grading-windows');
        }
        type Axis = 'x' | 'y';
        const state = new WeakMap<HTMLElement, Record<Axis, { target: number; frame: number }>>();
        // The scroll range of a box on an axis (a right-to-left box scrolls sideways from 0 down to −max).
        const range = (el: HTMLElement, axis: Axis): [number, number] => {
            if (axis === 'y') {
                return [0, el.scrollHeight - el.clientHeight];
            }
            const max = el.scrollWidth - el.clientWidth;

            return getComputedStyle(el).direction === 'rtl' ? [-max, 0] : [0, max];
        };
        const scroller = (from: EventTarget | null, axis: Axis, delta: number, stop: string): HTMLElement | null => {
            let el = from instanceof Element ? from : null;
            while (el !== null) {
                if (el instanceof HTMLElement) {
                    const size = axis === 'y' ? el.scrollHeight > el.clientHeight + 1 : el.scrollWidth > el.clientWidth + 1;
                    const overflow = axis === 'y' ? getComputedStyle(el).overflowY : getComputedStyle(el).overflowX;
                    if (size && (overflow === 'auto' || overflow === 'scroll')) {
                        const [min, max] = range(el, axis);
                        const now = axis === 'y' ? el.scrollTop : el.scrollLeft;
                        if (delta > 0 ? now < max - 1 : now > min + 1) {
                            return el;
                        }
                    }
                }
                if (el.matches(stop)) {
                    return null;
                }
                el = el.parentElement;
            }

            return null;
        };
        const glide = (el: HTMLElement, axis: Axis, delta: number) => {
            const all = state.get(el) ?? { x: { target: 0, frame: 0 }, y: { target: 0, frame: 0 } };
            const s = all[axis];
            const now = () => (axis === 'y' ? el.scrollTop : el.scrollLeft);
            if (s.frame === 0) {
                s.target = now();
            }
            const [min, max] = range(el, axis);
            s.target = Math.max(min, Math.min(max, s.target + delta));
            state.set(el, all);
            if (s.frame !== 0) {
                return;
            }
            const step = () => {
                const diff = s.target - now();
                if (Math.abs(diff) < 0.6) {
                    if (axis === 'y') {
                        el.scrollTop = s.target;
                    } else {
                        el.scrollLeft = s.target;
                    }
                    s.frame = 0;

                    return;
                }
                if (axis === 'y') {
                    el.scrollTop += diff * GLIDE;
                } else {
                    el.scrollLeft += diff * GLIDE;
                }
                s.frame = requestAnimationFrame(step);
            };
            s.frame = requestAnimationFrame(step);
        };
        const onWheel = (event: WheelEvent) => {
            // A table that glides by itself (`useSmoothVerticalScroll`) has taken the turn already: one glide, not two.
            if (event.defaultPrevented || event.ctrlKey || !(event.target instanceof Element)) {
                return;
            }
            const unit = (el: HTMLElement, axis: Axis) => (event.deltaMode === 1 ? 18 : event.deltaMode === 2 ? (axis === 'y' ? el.clientHeight : el.clientWidth) : 1);
            const sideways = event.shiftKey || Math.abs(event.deltaX) > Math.abs(event.deltaY);
            if (sideways) {
                // Shift + wheel: the browser may hand the turn over as deltaX already (Chrome does) — either way the
                // wheel's turn, and wheel down moves toward the row's end: in a right-to-left table that is to the left.
                const raw = event.shiftKey ? (event.deltaY !== 0 ? event.deltaY : event.deltaX) : event.deltaX;
                const rtl = getComputedStyle(event.target).direction === 'rtl';
                const delta = rtl && event.shiftKey ? -raw : raw;
                const el = scroller(event.target, 'x', delta, 'body');
                if (el === null) {
                    return;
                }
                event.preventDefault();
                glide(el, 'x', delta * unit(el, 'x'));

                return;
            }
            // Every page laid out as «نظام الدرجات» glides up and down too (owner's request, 2026-12-10): its tables, its side
            // panel and the page itself.
            const area = event.target.closest('.sis-registry-sheet, .sis-grading-smooth, [data-grading-page]');
            if (area === null) {
                return;
            }
            const el = scroller(event.target, 'y', event.deltaY, area.matches('.sis-registry-sheet') ? '.sis-registry-sheet' : 'body') ??
                (area.matches('.sis-grading-smooth, [data-grading-page]') ? (document.scrollingElement as HTMLElement | null) : null);
            if (el === null) {
                return;
            }
            const [min, max] = range(el, 'y');
            if (event.deltaY > 0 ? el.scrollTop >= max - 1 : el.scrollTop <= min + 1) {
                return;
            }
            event.preventDefault();
            glide(el, 'y', event.deltaY * unit(el, 'y'));
        };
        document.addEventListener('wheel', onWheel, { passive: false });

        return () => {
            document.body.classList.remove('sis-grading-windows');
            document.removeEventListener('wheel', onWheel);
        };
    }, []);
}

// ── «التنسيق الشرطي» (owner's request, 2026-12-04) ────────────────────────────────────────────────────────────

export type FormatRule = { from: number; to: number; color: string; bold?: boolean };
export type GradeFormat = { enabled: boolean; rules: FormatRule[] };
export const FORMAT_COLORS = ['red', 'orange', 'yellow', 'lime', 'green', 'teal', 'blue', 'steel'];
export const DEFAULT_FORMAT: GradeFormat = {
    enabled: true,
    rules: [
        { from: 0, to: 50, color: 'red', bold: true },
        { from: 50, to: 65, color: 'orange' },
        { from: 65, to: 85, color: 'lime' },
        { from: 85, to: 100, color: 'green', bold: true },
    ],
};
const FORMAT_EVENT = 'sis-grading-format-open';

export function useGradeFormat(): GradeFormat & { className: (value: string | null | undefined, max: string | number | null | undefined) => string } {
    const stored = useGradingShell()?.formatting?.settings as GradeFormat | undefined;
    const format = stored && Array.isArray(stored.rules) ? stored : DEFAULT_FORMAT;

    return {
        ...format,
        className: (value, max) => {
            const v = Number(value);
            const m = Number(max);
            if (!format.enabled || value === null || value === undefined || value === '' || !Number.isFinite(v) || !Number.isFinite(m) || m <= 0) {
                return '';
            }
            const pct = (v / m) * 100;
            const rule = format.rules.find((x) => pct >= x.from && (pct < x.to || (x.to >= 100 && pct <= 100)));

            return rule ? `sis-grade-fmt sis-grade-fmt--${rule.color}${rule.bold ? ' sis-grade-fmt--bold' : ''}` : '';
        },
    };
}

/**
 * A mark as text (owner's request, 2026-12-08: whole marks, no decimals): a whole value without its «.00» (49.00 → 49,
 * +4.00 → +4); a value with a real fraction keeps it (the scheme decides the decimals; the calculation rounds).
 */
export function markText(value: string | number | null | undefined): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }
    const n = Number(value);
    if (!Number.isFinite(n)) {
        return String(value);
    }
    const sign = typeof value === 'string' && value.trim().startsWith('+') ? '+' : '';

    return Number.isInteger(n) ? `${sign}${n}` : `${sign}${String(value).replace(/^\+/, '').replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '')}`;
}

/** A mark shown with the conditional formatting. */
export function FormattedMark({ value, max }: { value: string | null | undefined; max: string | number | null | undefined }) {
    const format = useGradeFormat();

    return (
        <span dir="ltr" className={format.className(value, max)}>
            {markText(value)}
        </span>
    );
}

function FormatWindow({ yearId, onClose }: { yearId: number; onClose: () => void }) {
    const g = t().grading;
    const f = g.format;
    const shell = useGradingShell();
    const stored = shell?.formatting?.settings as GradeFormat | undefined;
    const [format, setFormat] = useState<GradeFormat>(() => (stored && Array.isArray(stored.rules) ? stored : DEFAULT_FORMAT));
    const canSave = shell?.abilities.configure === true;
    const set = (i: number, patch: Partial<FormatRule>) => setFormat({ ...format, rules: format.rules.map((r, n) => (n === i ? { ...r, ...patch } : r)) });
    const valid = format.rules.every((r) => r.from >= 0 && r.to <= 100 && r.from <= r.to);
    const rows = format.rules.map((r, n) => ({ ...r, n: n + 1 }));

    return (
        <GradingWindow
            title={f.title}
            wide
            confirmLabel={canSave ? g.common.save : undefined}
            confirmDisabled={!valid}
            onConfirm={canSave ? () => gradingPost('/exams/format', { academic_year_id: yearId, version: shell?.formatting?.version ?? null, settings: format }, { onSuccess: onClose }) : undefined}
            onClose={onClose}
            footer={
                canSave ? (
                    <>
                        <Button type="button" variant="outline" disabled={format.rules.length >= 12} onClick={() => setFormat({ ...format, rules: [...format.rules, { from: 0, to: 100, color: 'blue' }] })}>
                            {f.add}
                        </Button>
                        <Button type="button" variant="outline" onClick={() => setFormat(DEFAULT_FORMAT)}>
                            {f.reset}
                        </Button>
                    </>
                ) : undefined
            }
            sections={[
                {
                    id: 'grading-format-on',
                    title: f.title,
                    content: (
                        <div className="flex min-w-0 flex-col gap-2">
                            <label className="flex items-center gap-2">
                                <input type="checkbox" checked={format.enabled} disabled={!canSave} onChange={(e) => setFormat({ ...format, enabled: e.target.checked })} />
                                <span>{f.enabled}</span>
                            </label>
                            <p className="sis-admission-sheet__label">{f.help}</p>
                            <div className="sis-grade-fmt-preview" aria-label={f.preview}>
                                {[35, 55, 72, 92].map((v) => (
                                    <span key={v} className={formatPreview(format, v)}>
                                        {v}
                                    </span>
                                ))}
                            </div>
                        </div>
                    ),
                },
                {
                    id: 'grading-format-rules',
                    title: f.rules,
                    plain: true,
                    content: (
                        <AttendanceTable
                            caption={f.rules}
                            storageKey="grading-format-rules"
                            rows={rows}
                            rowKey={(row) => row.n}
                            columns={[
                                { id: 'from', header: f.from, kind: 'plain', sort: false, cell: (row) => (canSave ? <ResultsCellInput label={f.from} type="number" width="5rem" value={String(row.from)} onChange={(v) => set(row.n - 1, { from: Number(v) })} /> : <span dir="ltr">{row.from}</span>) },
                                { id: 'to', header: f.to, kind: 'plain', sort: false, cell: (row) => (canSave ? <ResultsCellInput label={f.to} type="number" width="5rem" value={String(row.to)} onChange={(v) => set(row.n - 1, { to: Number(v) })} /> : <span dir="ltr">{row.to}</span>) },
                                {
                                    id: 'color',
                                    header: f.color,
                                    kind: 'plain',
                                    sort: false,
                                    cell: (row) => (
                                        <span className="sis-grade-fmt-swatches" role="radiogroup" aria-label={f.color}>
                                            {FORMAT_COLORS.map((c) => (
                                                <button key={c} type="button" role="radio" aria-checked={row.color === c} aria-label={f.colors[c]} title={f.colors[c]} disabled={!canSave} className={`sis-grade-fmt-swatch sis-grade-fmt--${c}`} onClick={() => set(row.n - 1, { color: c })} />
                                            ))}
                                        </span>
                                    ),
                                },
                                { id: 'bold', header: f.bold, kind: 'plain', sort: false, cell: (row) => <input type="checkbox" aria-label={f.bold} checked={row.bold === true} disabled={!canSave} onChange={(e) => set(row.n - 1, { bold: e.target.checked })} /> },
                                { id: 'remove', header: f.remove, kind: 'plain', sort: false, cell: (row) => (canSave ? <Button type="button" variant="outline" aria-label={f.remove} onClick={() => setFormat({ ...format, rules: format.rules.filter((_, n) => n !== row.n - 1) })}>×</Button> : null) },
                            ]}
                            emptyText="—"
                            fit={false}
                            pageSize={12}
                        />
                    ),
                },
            ]}
        />
    );
}

function formatPreview(format: GradeFormat, pct: number): string {
    const rule = format.enabled ? format.rules.find((x) => pct >= x.from && (pct < x.to || (x.to >= 100 && pct <= 100))) : undefined;

    return rule ? `sis-grade-fmt sis-grade-fmt--${rule.color}${rule.bold ? ' sis-grade-fmt--bold' : ''}` : '';
}

// ── The side panel (owner's request, 2026-12-04): filter buttons in place of the calendar ─────────────────────

/** A filter button; `heading` / `level` lay a tree out (a scheme: its headings, their items, the items under those). */
/**
 * «السنة الدراسية» in the side bar (owner's request, 2026-12-07): the current year and the one before it only — plus the
 * chosen year when it is another, so it stays visible. `years` as the shared `academicYears` prop.
 */
export function recentYears<T extends { id: number; is_current?: boolean; start_date?: string }>(years: T[], chosen: number | null): T[] {
    const ordered = [...years].sort((a, b) => (a.start_date ?? '').localeCompare(b.start_date ?? '') || a.id - b.id);
    const at = ordered.findIndex((y) => y.is_current === true);
    const current = at >= 0 ? at : Math.max(0, ordered.findIndex((y) => y.id === chosen));
    const near = ordered.slice(Math.max(0, current - 1), current + 1);
    const extra = ordered.find((y) => y.id === chosen && !near.includes(y));

    return (extra ? [...near, extra] : near).sort((a, b) => (b.start_date ?? '').localeCompare(a.start_date ?? ''));
}

/** The year filter's options limited the same way (the options' values are the year ids). */
function recentYearOptions(
    options: Array<{ value: string; label: string }>,
    chosen: string,
    years: Array<{ id: number; is_current?: boolean; start_date?: string }>,
): Array<{ value: string; label: string }> {
    const known = years.filter((y) => options.some((o) => o.value === String(y.id)));
    if (known.length === 0) {
        return options;
    }
    const order = recentYears(known, chosen === '' ? null : Number(chosen)).map((y) => String(y.id));

    return options.filter((o) => order.includes(o.value)).sort((a, b) => order.indexOf(a.value) - order.indexOf(b.value));
}

/** The shared `academicYears` prop (id, current flag, start date). */
export type YearRow = { id: number; name: string; code?: string; is_current?: boolean; start_date?: string };

/** A filter of the page (`useAttendanceHomeFilters`) as a side-panel group: one chip per choice, as «نظام الدرجات». */
const SPEC_LOOK: Record<string, { icon: LucideIcon; tone: string }> = {
    year: { icon: CalendarRange, tone: 'authority' },
    view: { icon: Eye, tone: 'sky' },
    term: { icon: CalendarDays, tone: 'education' },
    period: { icon: CalendarDays, tone: 'education' },
    type: { icon: ClipboardList, tone: 'growth' },
    branch: { icon: Building2, tone: 'forest' },
    department: { icon: Layers, tone: 'education' },
    class: { icon: Layers, tone: 'education' },
    section: { icon: Rows3, tone: 'sky' },
    subject: { icon: BookOpen, tone: 'forest' },
    status: { icon: CircleDot, tone: 'rose' },
    // The base-data pages' filters (system-shell, owner's request 2026-12-12).
    gender: { icon: UsersRound, tone: 'violet' },
    enrolled: { icon: ClipboardCheck, tone: 'ok' },
    'request-kind': { icon: GitBranch, tone: 'teal' },
    // Teachers name their filters by column (branch_id, subject_id) — the same look as branch / subject.
    branch_id: { icon: Building2, tone: 'forest' },
    subject_id: { icon: BookOpen, tone: 'forest' },
    specialization: { icon: Award, tone: 'gold' },
    // «المعلمون» › every category (owner's request, 2026-12-15).
    employment: { icon: Briefcase, tone: 'teal' },
    degree: { icon: GraduationCap, tone: 'education' },
    title: { icon: BadgeCheck, tone: 'violet' },
    post: { icon: School, tone: 'sky' },
    code: { icon: IdCard, tone: 'steel' },
    // «البوابات الأكاديمية» (PD-040): which portal, signed in, remembered device, teacher prepared.
    portal: { icon: Link2, tone: 'sky' },
    signed: { icon: LogIn, tone: 'ok' },
    device: { icon: Smartphone, tone: 'teal' },
    ready: { icon: UserCheck, tone: 'gold' },
    // The timetable's teacher / room views.
    teacher: { icon: UserRound, tone: 'steel' },
    room: { icon: DoorOpen, tone: 'teal' },
};

export function specGroup(spec: FilterSpec, years: YearRow[] = []): PanelGroup {
    if (spec.key === 'year') {
        spec = { ...spec, options: recentYearOptions(spec.options, spec.type === 'single' ? spec.value : '', years) } as FilterSpec;
    }
    const look = SPEC_LOOK[spec.key] ?? { icon: SlidersHorizontal, tone: 'steel' };
    if (spec.type === 'single') {
        return {
            id: spec.key,
            title: spec.label,
            icon: look.icon,
            tone: look.tone,
            single: true,
            items: spec.options.map((option) => ({
                key: `${spec.key}-${option.value}`,
                label: option.label,
                active: option.value === spec.value,
                onSelect: () => !spec.disabled && option.value !== spec.value && spec.onChange(option.value),
            })),
        };
    }

    return {
        id: spec.key,
        title: spec.label,
        icon: look.icon,
        tone: look.tone,
        count: spec.values.length,
        onClear: spec.values.length > 0 ? () => spec.onChange([]) : undefined,
        onSelectAll: spec.options.length > 1 ? () => spec.onChange(spec.options.map((o) => o.value)) : undefined,
        items: spec.options.map((option) => {
            const on = spec.values.includes(option.value);

            return {
                key: `${spec.key}-${option.value}`,
                label: option.label,
                active: on,
                onSelect: () =>
                    !spec.disabled &&
                    spec.onChange(on ? spec.values.filter((v) => v !== option.value) : [...spec.values, option.value]),
            };
        }),
    };
}

/**
 * A side-panel card title (owner's request, 2026-12-10): «إظهار الأعمدة — مؤشرات …» shows as two tidy lines — the
 * title, then what it is for in a smaller line under it — always inside the card.
 */
function PanelTitle({ title }: { title: string }) {
    const cut = title.indexOf(' — ');
    if (cut < 0) {
        return <span className="sis-grading-panel__title">{title}</span>;
    }

    return (
        <span className="sis-grading-panel__title sis-grading-panel__title--two">
            <span>{title.slice(0, cut)}</span>
            <small>{title.slice(cut + 3)}</small>
        </span>
    );
}

/**
 * A list of periods laid out as a tree (owner's request, 2026-12-10 — as «مدير النظام» on «المستخدمون»): an item with
 * items under it («الفصل الاول» over its months) becomes a heading bar; choosing the bar still picks that item.
 */
export function periodTree(items: PanelItem[]): PanelItem[] {
    return items.map((item, i) => {
        const next = items[i + 1];

        return !item.heading && next !== undefined && (next.level ?? 0) > (item.level ?? 0) ? { ...item, heading: true } : item;
    });
}

export type PanelItem = { key: string; label: string; active: boolean; onSelect: () => void; count?: number; heading?: boolean; level?: number; hint?: string };
export type PanelGroup = {
    id: string;
    title: string;
    icon: LucideIcon;
    tone: string;
    items: PanelItem[];
    onClear?: () => void;
    /** «تحديد الكل» (owner's request, 2026-12-07): every choice of a several-choice group at once. */
    onSelectAll?: () => void;
    count?: number;
    single?: boolean;
};

/** A filter's chosen ids: one id, several (array or «1,4»), or none. */
export function chosenIds(value: unknown): number[] {
    if (value === null || value === undefined || value === '') {
        return [];
    }
    const list = Array.isArray(value) ? value : String(value).split(',');

    return list.map(Number).filter((n) => Number.isFinite(n) && n > 0);
}

/** A list of ids for the query string («1,4»), or null for none. */
export const idsParam = (ids: number[]): string | null => (ids.length === 0 ? null : ids.join(','));

/** Visit a page with its filters (each list sent as «1,4»; other values as they are) and the given changes. */
export function visitFilters(path: string, yearId: number, filters: Record<string, unknown>, next: Record<string, unknown> = {}): void {
    const all: Record<string, unknown> = { academic_year_id: yearId };
    Object.entries({ ...filters, ...next }).forEach(([k, v]) => {
        all[k] = Array.isArray(v) ? idsParam(chosenIds(v)) : v;
    });
    visitWith(path, all as never);
}

/** The query string of a page's filters (for an export link). */
export function filtersQuery(filters: Record<string, unknown>): string {
    return Object.entries(filters)
        .map(([k, v]) => [k, Array.isArray(v) ? idsParam(chosenIds(v)) : v] as const)
        .filter(([, v]) => v !== null && v !== undefined && v !== '' && v !== false)
        .map(([k, v]) => `&${k}=${encodeURIComponent(String(v))}`)
        .join('');
}

/** The one id of a filter when exactly one is chosen (a page step that works on one: a preview, a sheet). */
export const oneId = (value: unknown): number | null => {
    const ids = chosenIds(value);

    return ids.length === 1 ? ids[0] : null;
};

/** Toggle one id in a chosen list. */
export const toggleId = (ids: number[], id: number): number[] => (ids.includes(id) ? ids.filter((x) => x !== id) : [...ids, id]);

/** exams.assessment_plans.status of an active scheme (AssessmentPlanStatus::Active). */
const ACTIVE_PLAN = 2;

/** «ملخص السنة» under the side panel: off on every page (owner's request, 2026-12-08). */
const SHOW_YEAR_SUMMARY = false;

export type PanelKey = 'branch' | 'department' | 'class' | 'section' | 'subject' | 'plan' | 'period' | 'teacher';

/**
 * The page's filter buttons (owner's request, 2026-12-05): the places (branch, specialization, class, section, subject),
 * the scheme, its entry periods and the teacher — each page chooses its keys; each group in its own colour; every
 * group a multiple choice (any of the chosen matches); every click filters the page on the server.
 * `values` are the page's current filters; `single` lists the keys a page takes one at a time (e.g. the register's subject).
 */
export function usePlaceFilters(path: string, values: Record<string, unknown>, keys: PanelKey[], single: PanelKey[] = []): PanelGroup[] {
    const lookups = useGradingShell()?.lookups;
    const years = ((usePage().props as { academicYears?: YearRow[] }).academicYears ?? []);
    const p = t().grading.panel;
    if (!lookups) {
        return [];
    }
    const sel: Record<string, number[]> = {};
    ['branch', 'department', 'class', 'section', 'subject', 'plan', 'period', 'teacher'].forEach((k) => {
        sel[k] = chosenIds(values[`${k}_id`]);
    });
    // Only what the curricula hold («المناهج», owner's request 2026-12-05), each level narrowed by the ones above it.
    const curricula = lookups.curricula ?? [];
    const allowedFor = (s: Record<string, number[]>) => {
        const has = (list: number[], id: number | null) => list.length === 0 || (id !== null && list.includes(id));
        const ids = (list: Array<number | null>) => new Set(list.filter((x): x is number => x !== null));
        const inBranch = curricula.filter((c) => has(s.branch, c.branch_id));
        const inDepartment = inBranch.filter((c) => has(s.department, c.department_id));
        const inClass = inDepartment.filter((c) => has(s.class, c.class_id) && c.class_id !== null);
        const sections = lookups.sections.filter(
            (x) => s.class.includes(x.class_id) && inClass.some((c) => c.class_id === x.class_id && (c.section_id === null || c.section_id === x.id)),
        );
        const subjects = ids(inClass.filter((c) => s.section.length === 0 || c.section_id === null || s.section.includes(c.section_id)).flatMap((c) => c.subject_ids));
        const periods = (lookups.periods ?? []).filter((x) => s.plan.length === 0 || s.plan.includes(x.plan_id));

        return {
            branch: ids(curricula.map((c) => c.branch_id)),
            department: ids(inBranch.map((c) => c.department_id)),
            class: ids(inDepartment.map((c) => c.class_id)),
            section: new Set(sections.map((x) => x.id)),
            subject: subjects,
            period: new Set(periods.map((x) => x.id)),
        };
    };
    const allowed = allowedFor(sel);
    // A change keeps the narrower choices that still fit and drops the rest (the year clears them all).
    const NARROWER: Record<string, string[]> = { branch: ['department', 'class', 'section', 'subject'], department: ['class', 'section', 'subject'], class: ['section', 'subject'], section: ['subject'], plan: ['period'] };
    // «المادة» ↔ «اسم المدرس» (owner's request, 2026-12-07): each narrows the other — a subject shows its teachers, a
    // teacher their subjects, both together only the pairs that teach.
    const teacherList = lookups.teachers ?? [];
    const teaches = (teacherId: number, subjectIds: number[]) =>
        (teacherList.find((x) => x.id === teacherId)?.subject_ids ?? []).some((s) => subjectIds.includes(s));
    const go = (key: string, ids: number[]) => {
        const next: Record<string, number[]> = { ...sel, [key]: ids };
        const fit = allowedFor(next);
        (NARROWER[key] ?? []).forEach((k) => {
            const ok = fit[k as keyof typeof fit];
            next[k] = next[k].filter((id) => ok.has(id));
        });
        if (keys.includes('teacher') && next.subject.length > 0 && next.teacher.length > 0) {
            if (key === 'teacher') {
                next.subject = next.subject.filter((s) => next.teacher.some((t) => teaches(t, [s])));
            } else {
                next.teacher = next.teacher.filter((t) => teaches(t, next.subject));
            }
        }
        const params: Record<string, unknown> = { ...values };
        Object.entries(next).forEach(([k, list]) => {
            if (`${k}_id` in values || list.length > 0 || k === key) {
                params[`${k}_id`] = idsParam(list);
            }
        });
        visitWith(path, params as never);
    };
    const group = (id: PanelKey, title: string, icon: LucideIcon, tone: string, options: Array<{ id: number | number[]; name: string; hint?: string }>): PanelGroup => {
        const chosen = sel[id];
        const one = single.includes(id);

        const every = options.flatMap((o) => (Array.isArray(o.id) ? o.id : [o.id]));

        return {
            id,
            title,
            icon,
            tone,
            count: chosen.length,
            onClear: chosen.length === 0 ? undefined : () => go(id, []),
            onSelectAll: one || every.length < 2 ? undefined : () => go(id, every),
            items: options.map((o) => {
                // An option may stand for several ids (a period of every scheme that has it).
                const ids = Array.isArray(o.id) ? o.id : [o.id];
                const active = ids.some((x) => chosen.includes(x));

                return {
                    key: `${id}-${ids.join('-')}`,
                    label: o.name,
                    hint: o.hint,
                    active,
                    onSelect: () => go(id, one ? (active ? [] : ids) : active ? chosen.filter((x) => !ids.includes(x)) : [...chosen, ...ids]),
                };
            }),
        };
    };
    // A group laid out as a tree (owner's request, 2026-12-10 — as «الدور» on «المستخدمون»): each parent a heading bar
    // (it picks or drops all its items), its items under it. One parent only: the plain list.
    const nest = (base: PanelGroup, parentOf: (id: number) => { key: string; label: string } | null): PanelGroup => {
        const parents: Array<{ key: string; label: string; items: PanelItem[]; ids: number[] }> = [];
        base.items.forEach((item) => {
            const id = Number(item.key.slice(base.id.length + 1));
            const parent = parentOf(id) ?? { key: 'none', label: '' };
            let entry = parents.find((x) => x.key === parent.key);
            if (!entry) {
                entry = { ...parent, items: [], ids: [] };
                parents.push(entry);
            }
            entry.items.push({ ...item, level: 1 });
            entry.ids.push(id);
        });
        if (parents.length < 2) {
            return base;
        }
        const chosen = sel[base.id] ?? [];

        return {
            ...base,
            items: parents.flatMap((x) => {
                const all = x.ids.every((id) => chosen.includes(id));

                return [
                    ...(x.label === '' ? [] : [{
                        key: `${base.id}-head-${x.key}`,
                        label: x.label,
                        heading: true,
                        active: all,
                        hint: x.label,
                        onSelect: () => go(base.id, all ? chosen.filter((id) => !x.ids.includes(id)) : [...chosen, ...x.ids.filter((id) => !chosen.includes(id))]),
                    }]),
                    ...x.items,
                ];
            }),
        };
    };
    const out: PanelGroup[] = [];
    if (years.length > 0 && values.academic_year_id !== undefined) {
        // The year stays one (every page is the year's): the chosen year and the two before and after it.
        const year = Number(values.academic_year_id);
        // The current year and the one before it (owner's request, 2026-12-07), plus the chosen one when it is another.
        const near = recentYears(years, year);
        out.push({
            id: 'year',
            title: p.year,
            icon: CalendarRange,
            tone: 'authority',
            single: true,
            items: near.map((y) => ({
                key: `year-${y.id}`,
                label: (y.name.match(/\d{4}\s*[-–/]\s*\d{4}/)?.[0] ?? y.name).replace(/\s+/g, ''),
                active: y.id === year,
                onSelect: () => (y.id === year ? undefined : visitWith(path, { academic_year_id: y.id } as never)),
            })),
        });
    }
    const manyClasses = sel.class.length > 1;
    for (const k of keys) {
        if (k === 'branch') {
            out.push(group('branch', p.branch, GitBranch, 'education', lookups.branches.filter((b) => allowed.branch.has(b.id))));
        } else if (k === 'department') {
            // Each branch a heading, its departments under it (the branches' order).
            const branchOf = new Map(lookups.departments.map((d) => [d.id, d.branch_id]));
            const branchName = new Map(lookups.branches.map((b) => [b.id, b.name]));
            const branchOrder = new Map(lookups.branches.map((b, i) => [b.id, i]));
            const departments = lookups.departments
                .filter((d) => allowed.department.has(d.id))
                .sort((a, b) => (branchOrder.get(a.branch_id ?? -1) ?? 999) - (branchOrder.get(b.branch_id ?? -1) ?? 999));
            out.push(nest(group('department', p.department, Shapes, 'growth', departments), (id) => {
                const branch = branchOf.get(id) ?? null;

                return branch === null ? null : { key: String(branch), label: branchName.get(branch) ?? '' };
            }));
        } else if (k === 'class') {
            out.push(group('class', p.class, School, 'sky', lookups.classes.filter((c) => allowed.class.has(c.id))));
        } else if (k === 'section') {
            // A section by its letter (A, B …) once a class is chosen; with several classes, the class too.
            // With several classes: each class a heading, its sections (by letter) under it.
            const sectionClass = new Map(lookups.sections.map((x) => [x.id, x]));
            out.push(nest(group('section', p.section, Rows3, 'amber', lookups.sections.filter((x) => allowed.section.has(x.id)).map((x) => ({ id: x.id, name: x.name }))), (id) => {
                const x = sectionClass.get(id);

                return manyClasses && x ? { key: String(x.class_id), label: x.class_name } : null;
            }));
        } else if (k === 'subject') {
            // With teachers chosen, only their subjects.
            out.push(group('subject', p.subject, BookOpen, 'rose', lookups.subjects.filter((x) => allowed.subject.has(x.id)
                && (!keys.includes('teacher') || sel.teacher.length === 0 || sel.teacher.some((t) => teaches(t, [x.id]))))));
        } else if (k === 'plan') {
            // Active schemes only (owner's request, 2026-12-08): a draft or retired scheme is not offered.
            const plans = (lookups.plans ?? []).filter((x) => x.status === ACTIVE_PLAN);
            const twice = (name: string) => plans.filter((x) => x.name === name).length > 1;
            out.push(group('plan', p.plan, ClipboardList, 'violet', plans.map((x) => ({ id: x.id, name: twice(x.name) ? `${x.name} (v${x.version})` : x.name }))));
        } else if (k === 'period') {
            // Each scheme with its own periods (owner's request, 2026-12-07): the scheme a bar (it picks all its periods),
            // its headings («الفصل الاول» …) under it, their periods under those — only the chosen schemes when one is.
            const plans = (lookups.plans ?? []).filter((x) => x.status === ACTIVE_PLAN && (sel.plan.length === 0 || sel.plan.includes(x.id)));
            const twice = (name: string) => (lookups.plans ?? []).filter((x) => x.name === name).length > 1;
            const periods = (lookups.periods ?? []).filter((x) => allowed.period.has(x.id));
            const base = group('period', p.period, CalendarClock, 'teal', []);
            const chosen = sel.period;
            const flip = (ids: number[], on: boolean) => go('period', on ? chosen.filter((x) => !ids.includes(x)) : [...chosen, ...ids.filter((x) => !chosen.includes(x))]);
            const allIn = (ids: number[]) => ids.length > 0 && ids.every((x) => chosen.includes(x));
            base.items = plans.flatMap((plan) => {
                const own = periods.filter((x) => x.plan_id === plan.id);
                if (own.length === 0) {
                    return [];
                }
                const planIds = own.map((x) => x.id);
                // Laid out as «الدور» on «المستخدمون» (owner's request, 2026-12-10): each heading («الفصل الاول») a full bar
                // with its periods under it; the scheme's own bar only when several schemes share the list.
                const rows: PanelItem[] = plans.length > 1 ? [
                    {
                        key: `period-plan-${plan.id}`,
                        label: twice(plan.name) ? `${plan.name} (v${plan.version})` : plan.name,
                        heading: true,
                        active: allIn(planIds),
                        hint: plan.name,
                        onSelect: () => flip(planIds, allIn(planIds)),
                    },
                ] : [];
                let lastHead: string | null = null;
                own.forEach((x) => {
                    const head = x.heading ?? '';
                    if (head !== '' && head !== lastHead) {
                        const headIds = own.filter((y) => (y.heading ?? '') === head).map((y) => y.id);
                        rows.push({ key: `period-head-${plan.id}-${head}`, label: head, heading: true, active: allIn(headIds), hint: head, onSelect: () => flip(headIds, allIn(headIds)) });
                    }
                    lastHead = head;
                    const on = chosen.includes(x.id);
                    rows.push({ key: `period-${x.id}`, label: x.title, level: 1, active: on, onSelect: () => flip([x.id], on) });
                });

                return rows;
            });
            const everyPeriod = plans.flatMap((plan) => periods.filter((x) => x.plan_id === plan.id).map((x) => x.id));
            base.onSelectAll = everyPeriod.length < 2 ? undefined : () => go('period', everyPeriod);
            out.push(base);
        } else {
            // The teachers of the chosen subjects — else of the subjects the chosen places hold.
            const subjectsHere = sel.subject.length > 0 ? sel.subject : [...allowed.subject];
            out.push(group('teacher', p.teacher, UserRound, 'steel', teacherList
                .filter((x) => x.subject_ids === undefined || x.subject_ids.some((s) => subjectsHere.includes(s)))
                .map((x) => ({ id: x.id, name: x.name }))));
        }
    }

    return out.filter((g) => g.items.length > 0);
}

/** A status group of filter buttons (the page's own statuses): one or several. */
export function statusGroup(title: string, labels: Record<number, string>, codes: number[], active: number[] | number | null, onSelect: (codes: number[]) => void): PanelGroup {
    const chosen = chosenIds(active);

    return {
        id: 'status',
        title,
        icon: ListChecks,
        tone: 'coral',
        count: chosen.length,
        onClear: chosen.length === 0 ? undefined : () => onSelect([]),
        items: codes.map((c) => ({ key: `status-${c}`, label: labels[c], active: chosen.includes(c), onSelect: () => onSelect(toggleId(chosen, c)) })),
    };
}

/** Any other group of the page's own values (a role, a part …): one or several. */
export function choiceGroup(id: string, title: string, icon: LucideIcon, tone: string, options: Array<{ value: string; label: string }>, active: string[], onSelect: (values: string[]) => void): PanelGroup {
    return {
        id,
        title,
        icon,
        tone,
        count: active.length,
        onClear: active.length === 0 ? undefined : () => onSelect([]),
        items: options.map((o) => ({
            key: `${id}-${o.value}`,
            label: o.label,
            active: active.includes(o.value),
            onSelect: () => onSelect(active.includes(o.value) ? active.filter((x) => x !== o.value) : [...active, o.value]),
        })),
    };
}

function GradingSidePanel({ groups, current, summary = true }: { groups: PanelGroup[]; current: GradingSection; summary?: boolean }) {
    const shell = useGradingShell();

    return (
        <SystemSidePanel
            groups={groups}
            fallback={{
                id: 'sections',
                title: t().grading.panel.sections,
                icon: LayoutDashboard,
                tone: 'authority',
                items: SECTIONS.map((s) => ({ key: s.key, label: sectionLabel(s.key), active: s.key === current, onSelect: () => s.key !== current && router.visit(s.href) })),
            }}
            // «ملخص السنة» removed from every page (owner's request, 2026-12-08); `summary` stays for callers.
            totals={shell && summary && SHOW_YEAR_SUMMARY ? { title: t().grading.shell.summary, rows: shellRows(shell.totals) } : null}
        />
    );
}

/**
 * The side panel of «نظام الدرجات», shared with «النتائج» (owner's request, 2026-12-06: the same side bar, its work and
 * order): the page's filter groups as chips (the year, then the state and the places), «إلغاء التصفية», the columns of
 * its tables; a page without filters lists its sections (`fallback`). Then the summary card.
 */
export function SystemSidePanel({
    groups,
    fallback,
    totals,
    pinned = false,
    clear,
}: {
    groups: PanelGroup[];
    /** The sections card; `null` = none (the «النتائج» pages, owner's request 2026-12-09: their rail lists them). */
    fallback: PanelGroup | null;
    totals: { title: string; rows: DayTotalRow[] } | null;
    /** The sections (`fallback`) first even beside filters — not a filter itself (no «إلغاء التصفية», not printed). */
    pinned?: boolean;
    /**
     * The page's own «إلغاء التصفية» (owner's request, 2026-12-16 — «الطلاب»، «التسجيل»، «المعلمون» and their cards):
     * whether any filter is set and how to clear them all (the page's own state or URL). Shown as a labelled button,
     * always there, inactive when nothing is filtered. Without it the panel keeps its own icon (any chip, URL reset).
     */
    clear?: { active: boolean; onClear: () => void };
}) {
    const panels = useShellPanels();
    const p = t().grading.panel;
    const shown = !panels.isHidden('calendar');
    // Order of the panel (owner's request, 2026-12-05): the year, then the state and the scope, then the places.
    // Then the places (branch → subject), the scheme, its periods and the teacher, then the page's own groups.
    const ORDER = ['year', 'status', 'whole-school', 'branch', 'department', 'class', 'section', 'subject', 'plan', 'period', 'teacher'];
    const rank = (g: PanelGroup) => (ORDER.includes(g.id) ? ORDER.indexOf(g.id) : ORDER.length);
    const ordered = groups.map((g, i) => ({ g, i })).sort((a, b) => rank(a.g) - rank(b.g) || a.i - b.i).map((x) => x.g);
    const anyChosen = groups.some((g) => g.id !== 'year' && !g.id.startsWith(COLUMN_GROUP) && g.items.some((i) => i.active));
    const clearAll = () => {
        const year = new URLSearchParams(window.location.search).get('academic_year_id');
        visitWith(window.location.pathname, (year ? { academic_year_id: year } : {}) as never);
    };
    // A page without filters still lists its sections, then the columns of its tables.
    const filterGroups = ordered.filter((g) => !g.id.startsWith(COLUMN_GROUP));
    const columnGroups = ordered.filter((g) => g.id.startsWith(COLUMN_GROUP));
    const list: PanelGroup[] =
        fallback === null
            ? ordered
            : filterGroups.length > 0
              ? pinned
                  ? [fallback, ...ordered]
                  : ordered
              : [fallback, ...columnGroups];

    return (
        <>
            {/* «التصفية»'s bar: the side column's fold switch in place of the arrow, white outline, no background
                (owner's request, 2026-12-08) — it hides the whole column (a thin strip brings it back). */}
            <div className="sis-panel-head">
                <span>{p.title}</span>
                <button
                    type="button"
                    className="sis-panel-head__btn"
                    aria-expanded
                    title={`${t().shellPanels.hide}: ${p.title}`}
                    aria-label={`${t().shellPanels.hide}: ${p.title}`}
                    onClick={() => panels.set(['calendar', 'totals'], true)}
                >
                    <PanelRightClose aria-hidden className="size-4" />
                </button>
            </div>
            {shown ? (
                <div className="sis-grading-panel">
                    {clear ? (
                        <div className="sis-grading-panel__reset-row">
                            <button
                                type="button"
                                className="sis-grading-panel__clear"
                                onClick={clear.onClear}
                                disabled={!clear.active}
                                title={p.clearAll}
                                aria-label={p.clearAll}
                            >
                                <FilterX className="size-4" aria-hidden />
                                <span>{p.clearFilters}</span>
                            </button>
                        </div>
                    ) : anyChosen ? (
                        // «إلغاء التصفية» (owner's request, 2026-12-05): every group back to «الكل» at once; the year stays.
                        // An icon (owner's request, 2026-12-07): the crossed filter in red, its name in the tooltip.
                        <div className="sis-grading-panel__reset-row">
                            <button type="button" className="sis-grading-icon-btn" data-kind="reset" onClick={clearAll} title={p.clearAll} aria-label={p.clearAll}>
                                <FilterX className="size-4" aria-hidden />
                            </button>
                        </div>
                    ) : null}
                    {list.map((g) => (
                        <section key={g.id} className={`sis-grading-panel__group${g.single ? ' is-single' : ''}`} data-tone={g.tone} data-group={g.id} aria-label={g.title}>
                            <header className="sis-grading-panel__head">
                                <g.icon className={`sis-att-tone sis-att-tone--${g.tone} size-4 shrink-0`} aria-hidden />
                                <PanelTitle title={g.title} />
                                {g.count ? (
                                    <span className="sis-grading-panel__count" dir="ltr" title={p.chosen}>
                                        {g.count}
                                    </span>
                                ) : null}
                                {g.onSelectAll && !g.items.filter((i) => !i.heading).every((i) => i.active) ? (
                                    // «تحديد الكل»: every choice of the group (then one or several can be taken off again).
                                    <button type="button" className="sis-grading-icon-btn" data-kind="all" onClick={g.onSelectAll} title={`${p.selectAll} — ${p.selectAllHint}`} aria-label={p.selectAll}>
                                        <CheckCheck className="size-3.5" aria-hidden />
                                    </button>
                                ) : null}
                                {g.onClear ? (
                                    <button type="button" className="sis-grading-icon-btn" data-kind="clear" onClick={g.onClear} title={`${p.clearSelection} — ${p.clearHint}`} aria-label={p.clearSelection}>
                                        <Eraser className="size-3.5" aria-hidden />
                                    </button>
                                ) : null}
                            </header>
                            <div className="sis-grading-panel__chips">
                                {g.items.map((item) => (
                                    <button
                                        key={item.key}
                                        type="button"
                                        className={`sis-grading-chip${item.heading ? ' sis-grading-chip--heading' : ''}${(item.level ?? 0) > 0 ? ' sis-grading-chip--sub' : ''}`}
                                        style={(item.level ?? 0) > 0 ? { marginInlineStart: `${Math.min(3, item.level ?? 0) * 0.75}rem` } : undefined}
                                        aria-pressed={item.active}
                                        title={item.hint ?? item.label}
                                        onClick={item.onSelect}
                                    >
                                        {(item.level ?? 0) > 0 ? <span className="sis-grading-chip__branch" aria-hidden /> : null}
                                        {item.heading ? null : <span className="sis-grading-chip__box" aria-hidden />}
                                        <span className="sis-grading-chip__label">{item.label}</span>
                                        {item.count !== undefined ? <span className="sis-grading-chip__count" dir="ltr">{item.count}</span> : null}
                                    </button>
                                ))}
                            </div>
                        </section>
                    ))}
                </div>
            ) : null}
            {totals ? (
                <>
                    <PanelHead panel="totals" totalsTitle={totals.title} />
                    {!panels.isHidden('totals') ? (
                        <dl className="sis-att-board__totals">
                            {totals.rows.map((row) => (
                                <div key={row.id} className={`sis-att-board__total${row.main ? ' sis-att-board__total--main' : ''}`}>
                                    <dt>
                                        <row.icon className={`sis-att-tone sis-att-tone--${row.tone} size-4 shrink-0`} aria-hidden />
                                        {row.label}
                                    </dt>
                                    <dd dir="ltr">{row.value}</dd>
                                </div>
                            ))}
                        </dl>
                    ) : null}
                </>
            ) : null}
        </>
    );
}

function sectionCommands(current: GradingSection, prefix: string): PageRibbonCommand[] {
    return SECTIONS.map((s) => ({
        id: `${prefix}-${s.key}`,
        label: sectionLabel(s.key),
        icon: s.icon,
        iconTone: s.tone,
        pressed: s.key === current,
        onSelect: () => (s.key === current ? undefined : router.visit(s.href)),
    }));
}

/**
 * Every ribbon tab of a «نظام الدرجات» page (owner's request: the tab strip fully active on every page and form):
 * «الرئيسية» = the page's filters (registered by the page), «تحرير» = the page's actions + zoom + the sections,
 * «إضافة» = what the page and the user may add, «القوائم» = the sections and the page's lists, «أدوات» = the page's
 * tools + refresh / print / help, «تقارير» = the reports and exports. «ملف» / «إعدادات» / «مساعدة» keep the system's
 * own groups.
 */
export function useGradingRibbon(
    current: GradingSection,
    page: {
        edit: PageRibbonGroup[];
        add?: PageRibbonCommand[];
        lists?: PageRibbonGroup[];
        tools?: PageRibbonCommand[];
        reports?: PageRibbonCommand[];
        exportUrl?: string | null;
        /** The page's own printing (e.g. «التقارير» prints its data, not the screen); default: the page's data as shown. */
        print?: () => void;
        /** The page registers its own «ملف» commands (e.g. «نتيجة الطالب» prints its sheet). */
        ownFile?: boolean;
        /** What «طباعة البيانات» prints instead of the tables (an opened student result: the sheet as shown). */
        printView?: () => void;
    },
): void {
    const zoom = useAttendanceZoom();
    const shell = useGradingShell();
    const abilities = shell?.abilities ?? {};
    const g = t().grading;
    const { showInfo } = usePageError();
    // Pages may pass command arrays built on each render: the ribbon re-registers only when what it shows changes
    // (a fresh array every render would loop — «Maximum update depth»); a click always runs the page's latest command.
    const latest = useRef(page);
    latest.current = page;
    const stable = (list: PageRibbonCommand[] | undefined, slot: 'add' | 'tools' | 'reports'): PageRibbonCommand[] =>
        (list ?? []).map((c) => ({ ...c, onSelect: () => latest.current[slot]?.find((x) => x.id === c.id)?.onSelect() }));
    const sig = (list: PageRibbonCommand[] | undefined) =>
        (list ?? []).map((c) => `${c.id}|${c.label}|${c.disabled ?? ''}|${c.pressed ?? ''}|${c.count ?? ''}|${c.title ?? ''}`).join(';');
    const addSig = sig(page.add);
    const toolsSig = sig(page.tools);
    const reportsSig = sig(page.reports);

    const edit = useMemo(
        (): PageRibbonGroup[] => [
            // Each group stays its own box on the ribbon (owner's request, 2026-12-03: groups separated, not merged).
            // A group with more icons than its box holds becomes one folded button opening them under it — as
            // «نظام الدرجات» (owner's request, 2026-12-05).
            ...page.edit.map((group) => (group.commands.length > FOLD_AFTER && !group.custom ? { ...group, folded: true } : group)),
            zoomGroup(zoom),
            // «نظام الدرجات»: one folded box (icon, title, arrow) opening the sections under it — as «محرك الجدول» on
            // «الجدول الدراسي» (owner's request, 2026-12-04).
            { id: 'grading-sections', label: g.title, commands: sectionCommands(current, 'grading-section'), folded: true },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [page.edit, zoom, current],
    );
    useRegisterPageRibbon('edit', edit);

    const add = useMemo((): PageRibbonGroup[] => {
        const standard: PageRibbonCommand[] = [
            ...(abilities.configure
                ? [{ id: 'grading-add-scheme', label: g.schemes.new, icon: ListTree, iconTone: 'authority' as const, onSelect: () => router.visit('/exams/schemes?new=1') }]
                : []),
            ...(abilities.propose
                ? [
                      { id: 'grading-add-adjustment', label: g.decisions.newAdjustment, icon: Gavel, iconTone: 'rose' as const, onSelect: () => router.visit('/exams/results?sheet=decisions&new=1') },
                      { id: 'grading-add-exemption', label: g.decisions.newExemption, icon: ShieldMinus, iconTone: 'growth' as const, onSelect: () => router.visit('/exams/exemptions?new=1') },
                  ]
                : []),
        ];

        return [
            ...(page.add && page.add.length > 0 ? [{ id: 'grading-add-page', label: g.common.add, commands: stable(page.add, 'add') }] : []),
            ...(standard.length > 0 ? [{ id: 'grading-add-standard', label: g.title, commands: standard }] : []),
        ];
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [addSig, abilities.configure, abilities.propose]);
    useRegisterPageRibbon('add', add);

    const lists = useMemo(
        (): PageRibbonGroup[] => [
            { id: 'grading-lists-sections', label: g.common.lists, commands: sectionCommands(current, 'grading-list') },
            ...(page.lists ?? []),
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [page.lists, current],
    );
    useRegisterPageRibbon('lists', lists);

    const tools = useMemo(
        (): PageRibbonGroup[] => [
            ...(page.tools && page.tools.length > 0 ? [{ id: 'grading-tools-page', label: g.common.tools, commands: stable(page.tools, 'tools') }] : []),
            {
                id: 'grading-tools-standard',
                label: g.common.actions,
                commands: [
                    { id: 'grading-tool-format', label: g.format.title, icon: Palette, iconTone: 'rose', title: g.format.help, onSelect: () => window.dispatchEvent(new Event(FORMAT_EVENT)) },
                    { id: 'grading-tool-refresh', label: g.common.refresh, icon: RefreshCw, iconTone: 'sky', onSelect: () => router.reload() },
                    { id: 'grading-tool-print', label: g.common.printData, icon: Printer, iconTone: 'steel', onSelect: () => (latest.current.printView ?? latest.current.print ?? printGradingData)() },
                    {
                        id: 'grading-tool-help',
                        label: g.common.help,
                        icon: HelpCircle,
                        iconTone: 'authority',
                        onSelect: () => showInfo(`${g.help.flow}\n${g.help.noExams}\n${g.help.official}`),
                    },
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [toolsSig],
    );
    useRegisterPageRibbon('tools', tools);

    // «ملف» › «طباعة البيانات» (owner's request, 2026-12-05): the page's data as shown, not the page — unless the page
    // prints its own way (it registers its own «ملف» commands then).
    const ownFile = page.ownFile === true || page.print !== undefined;
    const file = useMemo(
        (): PageRibbonGroup[] =>
            ownFile
                ? []
                : [
                      {
                          id: 'grading-file-print',
                          label: g.common.print,
                          commands: [{ id: 'grading-file-print-data', label: g.common.printData, icon: Printer, iconTone: 'steel', title: g.common.printDataHelp, onSelect: () => (latest.current.printView ?? printGradingData)() }],
                      },
                  ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [ownFile],
    );
    useRegisterPageRibbon('file', file);

    const reports = useMemo(
        (): PageRibbonGroup[] => [
            ...(page.reports && page.reports.length > 0 ? [{ id: 'grading-reports-page', label: g.common.reports, commands: stable(page.reports, 'reports') }] : []),
            {
                id: 'grading-reports-standard',
                label: g.title,
                commands: [
                    ...(page.exportUrl
                        ? [{ id: 'grading-report-export', label: g.common.exportCsv, icon: FileDown, iconTone: 'ok' as const, onSelect: () => window.open(page.exportUrl ?? '', '_blank') }]
                        : []),
                    { id: 'grading-report-reports', label: g.sections.reports, icon: FileChartColumn, iconTone: 'steel', pressed: current === 'reports', onSelect: () => router.visit('/exams/reports') },
                    { id: 'grading-report-transcript', label: g.sections.transcript, icon: BookOpenCheck, iconTone: 'forest', pressed: current === 'transcript', onSelect: () => router.visit('/exams/results') },
                    { id: 'grading-report-results', label: g.common.exportCsv + ' — ' + g.sections.results, icon: FileSpreadsheet, iconTone: 'education', onSelect: () => window.open('/exams/results/export', '_blank') },
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [reportsSig, page.exportUrl, current],
    );
    useRegisterPageRibbon('reports', reports);
}

/**
 * The page messages of «نظام الدرجات» (owner's request, 2026-12-05): no «معلومة» dialogs — only errors and warnings.
 */
export function useGradingMessages(messages: Parameters<typeof useAttendanceMessages>[0], title?: string): void {
    useAttendanceMessages(messages.filter((m) => m.tone !== 'info'), title);
}

/** A new idempotency key for one write (the server replays the same key, refuses it for another request). */
export function gradingKey(prefix: string): string {
    return typeof crypto !== 'undefined' && 'randomUUID' in crypto
        ? `grading-${prefix}-${crypto.randomUUID()}`
        : `grading-${prefix}-${Date.now()}-${Math.random().toString(16).slice(2)}`;
}

/** POST through Inertia with an idempotency key; refusals come back as the localized flash (shared dialog). */
export function gradingPost(url: string, data: Record<string, unknown>, options: { onSuccess?: () => void; only?: string[] } = {}): void {
    router.post(url, data as never, {
        preserveScroll: true,
        preserveState: true,
        headers: { 'X-Idempotency-Key': gradingKey('w') },
        ...(options.only ? { only: options.only } : {}),
        // The server reports a refused write as a flash error on a normal response: the window stays open behind the
        // message (owner's request, 2026-12-04) — only a write that went through runs the page's «done» step.
        onSuccess: (page) => {
            const flash = (page.props as { flash?: { error?: string | null } }).flash;
            if (typeof flash?.error === 'string' && flash.error.trim() !== '') {
                return;
            }
            options.onSuccess?.();
        },
    });
}

export const STATUS_TONE: Record<number, number> = { 1: 0, 2: 3, 3: 3, 4: 1, 5: 4 };
export const RESULT_TONE: Record<number, number> = { 1: 1, 2: 2, 3: 3, 4: 0, 5: 2 };
export const DECISION_TONE: Record<number, number> = { 1: 3, 2: 1, 3: 2, 4: 4 };

