import { Head, router, usePage } from '@inertiajs/react';
import {
    BookOpenCheck,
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
    ScrollText,
    ShieldMinus,
    Sigma,
    UserCheck,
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
    type LucideIcon,
} from 'lucide-react';
import { createContext, useCallback, useContext, useEffect, useId, useMemo, useRef, useState, type ComponentProps, type ReactNode } from 'react';
import {
    AttendanceTable,
    AttendanceWindow,
    useAttendanceMessages,
    useAttendanceZoom,
    visitWith,
    zoomGroup,
    type IconTone,
} from '@/components/attendance/attendance-chrome';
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
    SideStrip,
    useRailTitlebarToggle,
    useShellPanels,
} from '@/components/sis/shell-panels';
import { t } from '@/i18n';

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

const SECTIONS: Array<{ key: GradingSection; href: string; icon: LucideIcon; tone: IconTone }> = [
    { key: 'dashboard', href: '/exams', icon: LayoutDashboard, tone: 'sky' },
    { key: 'schemes', href: '/exams/schemes', icon: ListTree, tone: 'authority' },
    { key: 'gradebook', href: '/exams/gradebook', icon: PenLine, tone: 'ok' },
    { key: 'review', href: '/exams/review', icon: ClipboardCheck, tone: 'amber' },
    { key: 'results', href: '/exams/results', icon: Sigma, tone: 'education' },
    { key: 'adjustments', href: '/exams/adjustments', icon: Gavel, tone: 'rose' },
    { key: 'exemptions', href: '/exams/exemptions', icon: ShieldMinus, tone: 'growth' },
    { key: 'transcript', href: '/exams/transcript', icon: ScrollText, tone: 'forest' },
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

function GradingRail({ current }: { current: GradingSection }) {
    const collapsed = useShellPanels().isHidden('rail');
    useRailTitlebarToggle();
    const counts = useGradingShell()?.counts ?? {};

    return (
        <nav
            className={`sis-att-board__rail sis-rail-card${collapsed ? ' sis-att-board__rail--collapsed' : ''}`}
            aria-label={t().grading.title}
        >
            <div className="sis-rail-card__list">
                {SECTIONS.map((item) => {
                    const label = sectionLabel(item.key);
                    const count = counts[item.key];

                    return (
                        <button
                            key={item.key}
                            type="button"
                            className="sis-rail-row"
                            title={count === undefined ? label : `${label}: ${count}`}
                            aria-current={item.key === current ? 'page' : undefined}
                            onClick={() => item.key !== current && router.visit(item.href)}
                        >
                            <item.icon className={`sis-att-tone sis-att-tone--${item.tone} size-4 shrink-0`} aria-hidden />
                            <span className="sis-rail-row__label">{label}</span>
                            {count !== undefined ? (
                                <span className="sis-rail-row__count" dir="ltr">
                                    {count > 999 ? '999+' : count}
                                </span>
                            ) : null}
                        </button>
                    );
                })}
            </div>
        </nav>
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
export function GradingPage({ title, current, children, panel = [] }: { title: string; current: GradingSection; children: ReactNode; panel?: PanelGroup[] }) {
    const shell = useGradingShell();
    const panels = useShellPanels();
    const hideSide = panels.isHidden('calendar') && panels.isHidden('totals');
    useRegisterPageTitlebarHome(useMemo(() => ({ href: '/exams', ariaLabel: t().overview.back }), []));
    useSmoothWindowScroll();
    const [formatOpen, setFormatOpen] = useState(false);
    const pageYear = Number(usePage<{ yearId?: number }>().props.yearId ?? 0);
    useEffect(() => {
        const open = () => setFormatOpen(true);
        window.addEventListener(FORMAT_EVENT, open);

        return () => window.removeEventListener(FORMAT_EVENT, open);
    }, []);

    return (
        <WindowTrailProvider>
            <Head title={title} />
            <div className={sisListPageClass({ hiddenScroll: true, flush: true })} dir="rtl" lang="ar">
                <div className="sis-admission-page-body">
                    {shell ? (
                        <div
                            className={`sis-att-shell${panels.isHidden('rail') ? ' sis-att-shell--rail-collapsed' : ''}${hideSide ? ' sis-att-shell--side-collapsed' : ''}`}
                        >
                            <aside className="sis-att-board__side" aria-label={t().grading.shell.side}>
                                {hideSide ? (
                                    <SideStrip />
                                ) : (
                                    <GradingSidePanel groups={panel} current={current} />
                                )}
                            </aside>
                            <div className="sis-att-shell__main">{children}</div>
                            <GradingRail current={current} />
                        </div>
                    ) : (
                        children
                    )}
                </div>
            </div>
            {formatOpen && shell ? <FormatWindow yearId={pageYear} onClose={() => setFormatOpen(false)} /> : null}
        </WindowTrailProvider>
    );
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

    return <AttendanceWindow {...props} className={[className ?? '', windowClass(id)].filter(Boolean).join(' ')} />;
}

/**
 * «نظام الدرجات» windows (owner's request, 2026-12-04): no scrollbar (CSS `.sis-grading-windows`) and a very smooth
 * wheel — each turn eases the nearest scrolling box toward its target instead of jumping.
 */
function useSmoothWindowScroll(): void {
    useEffect(() => {
        document.body.classList.add('sis-grading-windows');
        if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) {
            return () => document.body.classList.remove('sis-grading-windows');
        }
        const state = new WeakMap<HTMLElement, { target: number; frame: number }>();
        const scroller = (from: EventTarget | null, down: boolean): HTMLElement | null => {
            let el = from instanceof Element ? from : null;
            while (el !== null) {
                if (el instanceof HTMLElement && el.scrollHeight > el.clientHeight + 1) {
                    const overflow = getComputedStyle(el).overflowY;
                    const room = down ? el.scrollTop < el.scrollHeight - el.clientHeight - 1 : el.scrollTop > 0;
                    if ((overflow === 'auto' || overflow === 'scroll') && room) {
                        return el;
                    }
                }
                if (el.classList.contains('sis-registry-sheet')) {
                    return null;
                }
                el = el.parentElement;
            }

            return null;
        };
        const onWheel = (event: WheelEvent) => {
            if (event.ctrlKey || event.shiftKey || Math.abs(event.deltaX) > Math.abs(event.deltaY) || !(event.target instanceof Element) || !event.target.closest('.sis-registry-sheet')) {
                return;
            }
            const el = scroller(event.target, event.deltaY > 0);
            if (el === null) {
                return;
            }
            event.preventDefault();
            const delta = event.deltaY * (event.deltaMode === 1 ? 18 : event.deltaMode === 2 ? el.clientHeight : 1);
            const s = state.get(el) ?? { target: el.scrollTop, frame: 0 };
            if (s.frame === 0) {
                s.target = el.scrollTop;
            }
            s.target = Math.max(0, Math.min(el.scrollHeight - el.clientHeight, s.target + delta));
            state.set(el, s);
            if (s.frame === 0) {
                const step = () => {
                    const diff = s.target - el.scrollTop;
                    if (Math.abs(diff) < 0.6) {
                        el.scrollTop = s.target;
                        s.frame = 0;

                        return;
                    }
                    el.scrollTop += diff * 0.14;
                    s.frame = requestAnimationFrame(step);
                };
                s.frame = requestAnimationFrame(step);
            }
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

/** A mark shown with the conditional formatting. */
export function FormattedMark({ value, max }: { value: string | null | undefined; max: string | number | null | undefined }) {
    const format = useGradeFormat();

    return (
        <span dir="ltr" className={format.className(value, max)}>
            {value ?? '—'}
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
export type PanelItem = { key: string; label: string; active: boolean; onSelect: () => void; count?: number; heading?: boolean; level?: number; hint?: string };
export type PanelGroup = { id: string; title: string; icon: LucideIcon; tone: string; items: PanelItem[]; onClear?: () => void };

/**
 * The page's filter buttons by place — branch, specialization, class, section, subject (each page chooses its keys),
 * every click filters the page on the server. `values` are the page's current filters.
 */
export function usePlaceFilters(path: string, values: Record<string, unknown>, keys: Array<'branch' | 'department' | 'class' | 'section' | 'subject'>): PanelGroup[] {
    const lookups = useGradingShell()?.lookups;
    const years = ((usePage().props as { academicYears?: Array<{ id: number; name: string; code?: string }> }).academicYears ?? []);
    const p = t().grading.panel;
    if (!lookups) {
        return [];
    }
    // The order of the panel (owner's request, 2026-12-04): السنة ← الفرع ← الاختصاص ← الصف ← الشعبة ← المادة.
    // A choice clears every narrower one under it; «الكل» of a group shows everything of it again.
    const order = ['academic_year_id', 'branch_id', 'department_id', 'class_id', 'section_id', 'subject_id'];
    const go = (key: string, value: number | null) => {
        const params: Record<string, unknown> = { ...values, [key]: value };
        order.slice(order.indexOf(key) + 1).forEach((k) => {
            if (k !== 'subject_id' || key === 'academic_year_id') {
                params[k] = null;
            }
        });
        visitWith(path, params as never);
    };
    const current = (key: string) => (values[key] === null || values[key] === undefined || values[key] === '' ? null : Number(values[key]));
    const group = (id: string, key: string, title: string, icon: LucideIcon, tone: string, options: Array<{ id: number; name: string }>, clearable = true): PanelGroup => ({
        id,
        title,
        icon,
        tone,
        onClear: !clearable || current(key) === null ? undefined : () => go(key, null),
        items: options.map((o) => ({ key: `${id}-${o.id}`, label: o.name, active: current(key) === o.id, onSelect: () => (clearable || current(key) !== o.id ? go(key, current(key) === o.id ? null : o.id) : undefined) })),
    });
    const branch = current('branch_id');
    const department = current('department_id');
    const klass = current('class_id');
    const section = current('section_id');
    // Only what the curricula hold («المناهج», owner's request 2026-12-05), each level narrowed by the ones above it:
    // a branch's specializations, their classes, those classes' sections (a curriculum without a section covers
    // every section of its class) and the subjects of the matching curricula.
    const curricula = lookups.curricula ?? [];
    const match = (c: (typeof curricula)[number], upTo: 'branch' | 'department' | 'class' | 'section') =>
        (upTo === 'branch' || branch === null || c.branch_id === branch)
        && (upTo === 'branch' || upTo === 'department' || department === null || c.department_id === department)
        && (upTo !== 'section' || klass === null || c.class_id === klass);
    const ids = (list: Array<number | null>) => new Set(list.filter((x): x is number => x !== null));
    const branchIds = ids(curricula.map((c) => c.branch_id));
    const departmentIds = ids(curricula.filter((c) => match(c, 'department')).map((c) => c.department_id));
    const classIds = ids(curricula.filter((c) => match(c, 'class')).map((c) => c.class_id));
    const sectionCurricula = curricula.filter((c) => match(c, 'section') && c.class_id !== null);
    const sections = lookups.sections.filter((x) => (klass === null || x.class_id === klass) && sectionCurricula.some((c) => c.class_id === x.class_id && (c.section_id === null || c.section_id === x.id)));
    const subjectIds = ids(curricula
        .filter((c) => match(c, 'section') && (section === null || c.section_id === null || c.section_id === section))
        .flatMap((c) => c.subject_ids));
    const classes = lookups.classes.filter((x) => classIds.has(x.id));
    const subjects = lookups.subjects.filter((x) => subjectIds.has(x.id));
    const out: PanelGroup[] = [];
    if (years.length > 0 && values.academic_year_id !== undefined) {
        // The chosen year and the two before and after it, by their numbers only (the panel stays short).
        const at = Math.max(0, years.findIndex((y) => y.id === current('academic_year_id')));
        const near = years.slice(Math.max(0, at - 2), at + 3);
        out.push(group('year', 'academic_year_id', p.year, CalendarRange, 'authority', near.map((y) => ({ id: y.id, name: (y.name.match(/\d{4}\s*[-–/]\s*\d{4}/)?.[0] ?? y.name).replace(/\s+/g, '') })), false));
    }
    for (const k of keys) {
        if (k === 'branch') {
            out.push(group('branch', 'branch_id', p.branch, GitBranch, 'education', lookups.branches.filter((b) => branchIds.has(b.id))));
        } else if (k === 'department') {
            out.push(group('department', 'department_id', p.department, Shapes, 'growth', lookups.departments.filter((d) => departmentIds.has(d.id))));
        } else if (k === 'class') {
            out.push(group('class', 'class_id', p.class, School, 'sky', classes));
        } else if (k === 'section') {
            // A section by its letter only (A, B …), once a class is chosen (the same letter is in every class).
            out.push(group('section', 'section_id', p.section, Rows3, 'amber', klass === null ? [] : sections.map((x) => ({ id: x.id, name: x.name }))));
        } else {
            out.push(group('subject', 'subject_id', p.subject, BookOpen, 'rose', subjects));
        }
    }

    return out.filter((g) => g.items.length > 0);
}

/** A status group of filter buttons (the page's own statuses). */
export function statusGroup(title: string, labels: Record<number, string>, codes: number[], active: number | null, onSelect: (code: number | null) => void): PanelGroup {
    return {
        id: 'status',
        title,
        icon: ListChecks,
        tone: 'coral',
        onClear: active === null ? undefined : () => onSelect(null),
        items: codes.map((c) => ({ key: `status-${c}`, label: labels[c], active: active === c, onSelect: () => onSelect(active === c ? null : c) })),
    };
}

function GradingSidePanel({ groups, current }: { groups: PanelGroup[]; current: GradingSection }) {
    const shell = useGradingShell();
    const panels = useShellPanels();
    const p = t().grading.panel;
    const shown = !panels.isHidden('calendar');
    // Order of the panel (owner's request, 2026-12-05): the year, then the state and the scope, then the places.
    const rank = (g: PanelGroup) => (g.id === 'year' ? 0 : g.id === 'status' ? 1 : g.id === 'whole-school' ? 2 : 3);
    const ordered = groups.map((g, i) => ({ g, i })).sort((a, b) => rank(a.g) - rank(b.g) || a.i - b.i).map((x) => x.g);
    const list: PanelGroup[] =
        groups.length > 0
            ? ordered
            : [
                  {
                      id: 'sections',
                      title: p.sections,
                      icon: LayoutDashboard,
                      tone: 'authority',
                      items: SECTIONS.map((s) => ({ key: s.key, label: sectionLabel(s.key), active: s.key === current, onSelect: () => s.key !== current && router.visit(s.href) })),
                  },
              ];

    return (
        <>
            <PanelHead panel="calendar" calendarTitle={p.title} />
            {shown ? (
                <div className="sis-grading-panel">
                    {list.map((g) => (
                        <section key={g.id} className="sis-grading-panel__group" data-tone={g.tone} aria-label={g.title}>
                            <header className="sis-grading-panel__head">
                                <g.icon className={`sis-att-tone sis-att-tone--${g.tone} size-4 shrink-0`} aria-hidden />
                                <span className="sis-grading-panel__title">{g.title}</span>
                                {g.onClear ? (
                                    <button type="button" className="sis-grading-panel__clear" onClick={g.onClear}>
                                        {p.all}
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
                                        <span className="sis-grading-chip__label">{item.label}</span>
                                        {item.count !== undefined ? <span className="sis-grading-chip__count" dir="ltr">{item.count}</span> : null}
                                    </button>
                                ))}
                            </div>
                        </section>
                    ))}
                </div>
            ) : null}
            {shell ? (
                <>
                    <PanelHead panel="totals" totalsTitle={t().grading.shell.summary} />
                    {!panels.isHidden('totals') ? (
                        <dl className="sis-att-board__totals">
                            {shellRows(shell.totals).map((row) => (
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
            ...page.edit,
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
                      { id: 'grading-add-adjustment', label: g.decisions.newAdjustment, icon: Gavel, iconTone: 'rose' as const, onSelect: () => router.visit('/exams/adjustments?new=1') },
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
                    { id: 'grading-tool-print', label: g.common.print, icon: Printer, iconTone: 'steel', onSelect: () => window.print() },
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
                    { id: 'grading-report-transcript', label: g.sections.transcript, icon: BookOpenCheck, iconTone: 'forest', pressed: current === 'transcript', onSelect: () => router.visit('/exams/transcript') },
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

