import { Head, router, usePage } from '@inertiajs/react';
import {
    BarChart3,
    BellRing,
    CalendarClock,
    ChevronLeft,
    ChevronRight,
    ClipboardCheck,
    Eye,
    FileCheck2,
    FilterX,
    LayoutDashboard,
    ListChecks,
    Pencil,
    RotateCcw,
    Settings2,
    UserCheck,
    ZoomIn,
    ZoomOut,
    type LucideIcon,
} from 'lucide-react';
import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
    useSyncExternalStore,
    type CSSProperties,
    type ReactNode,
} from 'react';
import type { AttendanceAbilities } from '@/components/attendance/attendance-ui';

/**
 * How the tables under a page size their columns. `fill` (default): longest text, squeezed towards the header when
 * the room is short, spare room to the name column. `content` («نظام الدرجات», owner's request 2026-12-05): every
 * column as wide as its content and never squeezed — a wider table scrolls sideways; spare room is shared in
 * proportion to each column's content.
 */
export const TableSizingContext = createContext<'fill' | 'content'>('fill');

/**
 * Show / hide columns from a side panel (owner's request, 2026-12-05: «نظام الدرجات», every page): a page frame provides
 * it; each table under it registers its columns (by `storageKey`) and leaves out the ones the frame keeps hidden.
 * No provider (every other page) = every column shown, nothing registered.
 */
export type TableColumnsApi = {
    register: (key: string, caption: string, columns: Array<{ id: string; label: string }>, print: () => TablePrintSource) => () => void;
    hidden: Record<string, string[]>;
};

/** What a table prints (owner's request, 2026-12-05): its caption, the shown columns and every row in the shown order. */
// eslint-disable-next-line @typescript-eslint/no-explicit-any
export type TablePrintSource = { caption: string; columns: AttendanceColumn<any>[]; rows: unknown[] };
export const TableColumnsContext = createContext<TableColumnsApi | null>(null);

/**
 * «طباعة البيانات» prints the page as it is (owner's request, 2026-12-08): while it copies the page, every table shows
 * all its rows (not one page of them); then the tables return to their pages.
 */
let printAllRows = false;
const printAllListeners = new Set<() => void>();
export function setTablesPrintAll(on: boolean): void {
    printAllRows = on;
    printAllListeners.forEach((listener) => listener());
}
function usePrintAllRows(): boolean {
    return useSyncExternalStore(
        (listener) => {
            printAllListeners.add(listener);

            return () => printAllListeners.delete(listener);
        },
        () => printAllRows,
        () => false,
    );
}

/** The plain text of a column header (a string, or the text inside an element). */
export function headerText(node: ReactNode): string {
    if (node === null || node === undefined || typeof node === 'boolean') {
        return '';
    }
    if (typeof node === 'string' || typeof node === 'number') {
        return String(node);
    }
    if (Array.isArray(node)) {
        return node.map(headerText).join('');
    }
    if (typeof node === 'object' && 'props' in node) {
        return headerText((node.props as { children?: ReactNode }).children);
    }

    return '';
}
import {
    AttendanceRail,
    DaySidePanel,
    type Totals,
} from '@/components/attendance/day-board';
import { RegistrySheetDialog } from '@/components/organization/registry-sheet';
import { SheetSection } from '@/components/sis/admission-sheet';
import { sisListPageClass } from '@/components/sis/page-theme';
import {
    SisContextMenu,
    isContextMenuKey,
    useContextMenu,
    type ContextMenuItem,
} from '@/components/sis/context-menu';
import {
    formatAcademicYearOptionLabel,
    type YearOption,
} from '@/components/sis/ops-year-filter';
import { usePageError } from '@/components/sis/page-error-context';
import {
    ariaSort,
    cellSortValue,
    SortButton,
    useTableSort,
    type SortValue,
} from '@/components/sis/table-sort';
import {
    useRegisterPageRibbon,
    type PageRibbonCommand,
    type PageRibbonGroup,
} from '@/components/sis/page-ribbon-context';
import { useRegisterPageTitlebarSearch } from '@/components/sis/page-titlebar-search-context';
import {
    RIBBON_FILTER_TRIGGER,
    RibbonFilterField,
    type FilterSpec,
} from '@/components/sis/ribbon-filter';
import {
    tableActionIds,
    toggleTableRowChecked,
    toggleTableSelectAll,
} from '@/components/sis/table-row-selection';
import { Button } from '@/components/ui/button';
import { useFitTablePageSize } from '@/hooks/use-fit-table-page-size';
import { columnHeaderCells, useResizableTableColumns } from '@/hooks/use-resizable-table-columns';
import { useResizableTableRows } from '@/hooks/use-resizable-table-rows';
import { useSmoothVerticalScroll } from '@/hooks/use-smooth-vertical-scroll';
import { t } from '@/i18n';
import { searchIncludes, searchNeedle } from '@/lib/search-normalize';
import { useDebouncedFitPageSync } from '@/lib/sis-ribbon-layout';
import {
    SideStrip,
    useShellPanels,
} from '@/components/sis/shell-panels';
import { tableStatusCellClass } from '@/components/sis/table-status-badge';

/** The 0..5 tone of a status column → tone of the shared table theme (`sis-follow-up-tone--*`): grey neutral, green good, yellow pending, blue informed, red bad, orange needs action. */
const STATUS_TONES: Record<number, string> = {
    0: 'withdrawn',
    1: 'transfer',
    2: 'under-review',
    3: 'submitted',
    4: 'rejected',
    5: 'waitlisted',
};

export type SectionKey =
    | 'my'
    | 'review'
    | 'dashboard'
    | 'staff'
    | 'excuses'
    | 'reports'
    | 'alerts'
    | 'settings'
    | 'sessions';
export type IconTone = NonNullable<PageRibbonCommand['iconTone']>;

/** The attendance sections («أقسام الحضور») — one icon, colour and shape per section, on the «تحرير» tab of every page. */
const SECTIONS: Array<{
    key: SectionKey;
    href: string;
    icon: LucideIcon;
    tone: IconTone;
    show: (a: AttendanceAbilities) => boolean;
}> = [
    {
        key: 'my',
        href: '/attendance/my',
        icon: CalendarClock,
        tone: 'education',
        show: () => true,
    },
    {
        key: 'sessions',
        href: '/attendance',
        icon: ListChecks,
        tone: 'growth',
        show: () => true,
    },
    {
        key: 'review',
        href: '/attendance/review',
        icon: ClipboardCheck,
        tone: 'amber',
        show: (a) => a.review_sheet,
    },
    {
        key: 'dashboard',
        href: '/attendance/dashboard',
        icon: LayoutDashboard,
        tone: 'sky',
        show: (a) => a.view_reports,
    },
    {
        key: 'staff',
        href: '/attendance/staff',
        icon: UserCheck,
        tone: 'forest',
        show: () => true,
    },
    {
        key: 'excuses',
        href: '/attendance/excuses',
        icon: FileCheck2,
        tone: 'rose',
        show: (a) => a.submit_excuse || a.review_excuse,
    },
    {
        key: 'reports',
        href: '/attendance/reports',
        icon: BarChart3,
        tone: 'steel',
        show: (a) => a.view_reports,
    },
    {
        key: 'alerts',
        href: '/attendance/alerts',
        icon: BellRing,
        tone: 'warning',
        show: (a) => a.manage_alerts,
    },
    {
        key: 'settings',
        href: '/attendance/settings',
        icon: Settings2,
        tone: 'authority',
        show: () => true,
    },
];

// ── Zoom («العرض»): one level for every attendance table, kept in this browser ──────────────────────────────────────
const ZOOM_KEY = 'sis.attendance.zoom';
const ZOOM_STEPS = [0.8, 0.9, 1, 1.1, 1.25, 1.4, 1.6];
const zoomListeners = new Set<() => void>();
let zoomLevel = (() => {
    try {
        const stored =
            typeof window === 'undefined'
                ? NaN
                : Number(window.localStorage.getItem(ZOOM_KEY));

        return ZOOM_STEPS.includes(stored) ? stored : 1;
    } catch {
        return 1;
    }
})();

function setZoom(next: number): void {
    zoomLevel = next;
    try {
        window.localStorage.setItem(ZOOM_KEY, String(next));
    } catch {
        // private mode — the zoom lasts for this page only
    }
    zoomListeners.forEach((listener) => listener());
}

export function useAttendanceZoom(): number {
    return useSyncExternalStore(
        (listener) => {
            zoomListeners.add(listener);

            return () => zoomListeners.delete(listener);
        },
        () => zoomLevel,
        () => 1,
    );
}

export function zoomGroup(zoom: number): PageRibbonGroup {
    const c = t().attendanceSystem.chrome;
    const index = ZOOM_STEPS.indexOf(zoom);

    return {
        id: 'attendance-zoom',
        label: c.zoom,
        commands: [
            {
                id: 'attendance-zoom-in',
                label: c.zoomIn,
                icon: ZoomIn,
                iconTone: 'sky',
                disabled: index >= ZOOM_STEPS.length - 1,
                onSelect: () =>
                    setZoom(
                        ZOOM_STEPS[Math.min(ZOOM_STEPS.length - 1, index + 1)],
                    ),
            },
            {
                id: 'attendance-zoom-out',
                label: c.zoomOut,
                icon: ZoomOut,
                iconTone: 'sky',
                disabled: index <= 0,
                onSelect: () => setZoom(ZOOM_STEPS[Math.max(0, index - 1)]),
            },
            {
                id: 'attendance-zoom-reset',
                label: `${Math.round(zoom * 100)}%`,
                icon: RotateCcw,
                iconTone: 'steel',
                title: c.zoomReset,
                disabled: zoom === 1,
                onSelect: () => setZoom(1),
            },
        ],
    };
}

/**
 * Same order as the other pages: «عرض» / «تحرير» first, then the page's actions — the «المحدد» commands open the
 * page's actions group (one group «الإجراءات»).
 */
export function orderedGroups(groups: PageRibbonGroup[]): PageRibbonGroup[] {
    const c = t().attendanceSystem.chrome;
    const selection = groups.find((g) => g.id.endsWith('-selection'));
    if (selection === undefined) {
        return groups;
    }
    const actions = groups.find((g) => g.id.endsWith('-actions'));
    const merged: PageRibbonGroup = {
        ...(actions ?? selection),
        label: c.actions,
        commands: [...(selection.commands ?? []), ...(actions?.commands ?? [])],
    };

    return [merged, ...groups.filter((g) => g !== selection && g !== actions)];
}

/** «تحرير»: the page's own command groups, the zoom of its tables, then the attendance sections. */
export function useAttendanceEditRibbon(
    current: SectionKey,
    abilities: AttendanceAbilities,
    pageGroups: PageRibbonGroup[],
    options: { zoom?: boolean } = {},
): void {
    const zoom = useAttendanceZoom();
    const withZoom = options.zoom !== false;
    const groups = useMemo((): PageRibbonGroup[] => {
        const n = t().attendanceSystem.nav;
        const sections: PageRibbonGroup = {
            id: 'attendance-sections',
            label: n.label,
            commands: SECTIONS.filter((s) => s.show(abilities)).map(
                (s): PageRibbonCommand => ({
                    id: `attendance-section-${s.key}`,
                    label: n[s.key === 'my' ? 'myDay' : s.key],
                    icon: s.icon,
                    iconTone: s.tone,
                    pressed: s.key === current,
                    onSelect: () =>
                        s.key === current ? undefined : router.visit(s.href),
                }),
            ),
        };

        return [
            ...orderedGroups(pageGroups),
            ...(withZoom ? [zoomGroup(zoom)] : []),
            sections,
        ];
    }, [abilities, current, pageGroups, withZoom, zoom]);
    useRegisterPageRibbon('edit', groups);
}

// ── Selection («تحديد» / «تحديد الكل») and the «عرض» / «تحرير» commands of the selected rows ────────────────────────
export type AttendanceSelection<T> = {
    checkedIds: number[];
    selectedId: number | null;
    /** The rows actions apply to: the checked rows, else the clicked row. */
    targets: T[];
    select: (id: number) => void;
    toggle: (id: number) => void;
    toggleAll: (ids: number[]) => void;
    clear: () => void;
};

const SELECTION_KEY = 'sis.attendance.selection:';

function readSelection(key: string): {
    checkedIds: number[];
    selectedId: number | null;
} {
    try {
        const raw =
            typeof window === 'undefined'
                ? null
                : window.sessionStorage.getItem(SELECTION_KEY + key);
        const parsed =
            raw === null
                ? null
                : (JSON.parse(raw) as {
                      checkedIds?: unknown;
                      selectedId?: unknown;
                  });
        const checkedIds = Array.isArray(parsed?.checkedIds)
            ? parsed.checkedIds.filter(
                  (id): id is number => typeof id === 'number',
              )
            : [];

        return {
            checkedIds,
            selectedId:
                typeof parsed?.selectedId === 'number'
                    ? parsed.selectedId
                    : null,
        };
    } catch {
        return { checkedIds: [], selectedId: null };
    }
}

/**
 * The table selection stays as the user left it — through filters, paging, saves and reloads of the page (kept for
 * the tab in sessionStorage, per page) — until the user changes it. Actions apply to the selected rows on screen.
 */
export function useAttendanceSelection<T>(
    rows: T[],
    rowKey: (row: T) => number,
    scope?: string,
): AttendanceSelection<T> {
    const key =
        scope ??
        (typeof window === 'undefined' ? '' : window.location.pathname);
    const [state, setState] = useState(() => readSelection(key));
    const keyRef = useRef(rowKey);
    keyRef.current = rowKey;

    const update = (next: {
        checkedIds: number[];
        selectedId: number | null;
    }) => {
        setState(next);
        try {
            window.sessionStorage.setItem(
                SELECTION_KEY + key,
                JSON.stringify(next),
            );
        } catch {
            // private mode — the selection lasts while the page is open
        }
    };

    const targets = useMemo(() => {
        const wanted = tableActionIds(state.checkedIds, state.selectedId);

        return rows.filter((row) => wanted.includes(keyRef.current(row)));
    }, [rows, state]);

    return {
        checkedIds: state.checkedIds,
        selectedId: state.selectedId,
        targets,
        select: (id) => update({ selectedId: id, checkedIds: [id] }),
        toggle: (id) => update(toggleTableRowChecked(state.checkedIds, id)),
        toggleAll: (visible) =>
            update(
                toggleTableSelectAll(
                    state.checkedIds,
                    visible,
                    state.selectedId,
                ),
            ),
        clear: () => update({ checkedIds: [], selectedId: null }),
    };
}

/**
 * The «المحدد» group: «عرض» and «تحرير» for one or several selected rows (+ the page's own extra commands).
 * `onEdit` null = the table is read-only here (the command stays visible, disabled, with the reason).
 */
export function selectionGroup<T>(
    id: string,
    targets: T[],
    onView: (rows: T[]) => void,
    onEdit: ((rows: T[]) => void) | null,
    options: {
        editLabel?: string;
        editDisabled?: boolean;
        editTitle?: string;
        extra?: PageRibbonCommand[];
    } = {},
): PageRibbonGroup {
    const c = t().attendanceSystem.chrome;
    const none = targets.length === 0;

    return {
        id,
        label: none ? c.selection : `${c.selection} (${targets.length})`,
        commands: [
            {
                id: `${id}-view`,
                label: c.view,
                icon: Eye,
                iconTone: 'sky',
                disabled: none,
                title: none ? c.needsSelection : c.view,
                onSelect: () => !none && onView(targets),
            },
            {
                id: `${id}-edit`,
                label: options.editLabel ?? c.edit,
                icon: Pencil,
                iconTone: 'amber',
                tone: 'edit',
                disabled:
                    none || onEdit === null || options.editDisabled === true,
                title: none
                    ? c.needsSelection
                    : onEdit === null
                      ? (options.editTitle ?? c.readOnly)
                      : (options.editTitle ?? options.editLabel ?? c.edit),
                onSelect: () => !none && onEdit?.(targets),
            },
            ...(options.extra ?? []),
        ],
    };
}

// ── Messages (guidance, warnings, empty results) as a dialog, once per page visit ────────────────────────────────
export type AttendanceMessage = {
    key: string;
    text: string;
    tone?: 'info' | 'warning' | 'error';
};
type ShowMessage = ReturnType<typeof usePageError>['showMessage'];
const shownMessages = new Set<string>();
let pendingMessages: {
    messages: AttendanceMessage[];
    title?: string;
    show: ShowMessage;
} | null = null;

/** Messages raised by the same render (page + its tables) are merged into one dialog. */
function enqueueMessages(
    show: ShowMessage,
    messages: AttendanceMessage[],
    title?: string,
): void {
    if (pendingMessages === null) {
        pendingMessages = { messages: [], title, show };
        queueMicrotask(() => {
            const batch = pendingMessages;
            pendingMessages = null;
            if (batch === null || batch.messages.length === 0) {
                return;
            }
            const all = batch.messages;
            const tone = all.some((m) => m.tone === 'error')
                ? 'error'
                : all.some((m) => m.tone === 'warning')
                  ? 'warning'
                  : 'info';
            batch.show({
                tone,
                title: batch.title ?? t().attendanceSystem.chrome.notice,
                description: all[0].text,
                details: all.slice(1).map((m) => m.text),
            });
        });
    }
    pendingMessages.messages.push(...messages);
    pendingMessages.title ??= title;
}

/**
 * Every guidance / warning / empty-result message of the page opens in the shared message dialog (never as text on
 * the page). A message set is shown once per URL; a flash (success / error) of the same visit takes precedence.
 */
export function useAttendanceMessages(
    messages: AttendanceMessage[],
    title?: string,
): void {
    const page = usePage();
    const { showMessage } = usePageError();
    const flash = (
        page.props as {
            flash?: { success?: string | null; error?: string | null };
        }
    ).flash;
    const signature = messages.map((m) => m.key).join('|');

    useEffect(() => {
        if (messages.length === 0 || flash?.success || flash?.error) {
            return;
        }
        // Paging (incl. the fit-to-height `per_page` sync) is the same visit for the user: never re-shown for it.
        const visit = page.url
            .replace(/([?&])(per_page|page)=[^&]*/g, '$1')
            .replace(/[?&]+$/, '');
        const key = `${visit}#${signature}`;
        if (shownMessages.has(key)) {
            return;
        }
        shownMessages.add(key);
        enqueueMessages(showMessage, messages, title);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [page.url, signature]);
}

/** A date field of the filter strip — same trigger look as the list filters. */
export function RibbonDateField({
    label,
    value,
    onChange,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
}) {
    return (
        <div className="sis-ribbon__filter-field" dir="rtl">
            <input
                type="date"
                dir="ltr"
                aria-label={label}
                title={label}
                className={RIBBON_FILTER_TRIGGER}
                value={value}
                onChange={(event) =>
                    event.target.value !== '' && onChange(event.target.value)
                }
            />
        </div>
    );
}

type FilterInput =
    | FilterSpec
    | {
          key: string;
          date: true;
          label: string;
          value: string;
          onChange: (value: string) => void;
      };

/**
 * The page's filters as last registered by `useAttendanceHomeFilters` (owner's request, 2026-12-06): a side panel that
 * shows them as chips («النتائج», like «نظام الدرجات») reads them here; the ribbon keeps showing them too.
 */
type HomeFilters = { specs: FilterSpec[]; onClear: (() => void) | null };
const NO_HOME_FILTERS: HomeFilters = { specs: [], onClear: null };
let homeFilters: HomeFilters = NO_HOME_FILTERS;
const homeFilterListeners = new Set<() => void>();
function publishHomeFilters(next: HomeFilters): void {
    homeFilters = next;
    homeFilterListeners.forEach((listener) => listener());
}
export function useHomeFilterSpecs(): HomeFilters {
    return useSyncExternalStore(
        (listener) => {
            homeFilterListeners.add(listener);

            return () => homeFilterListeners.delete(listener);
        },
        () => homeFilters,
        () => NO_HOME_FILTERS,
    );
}

/** «الصفحة الرئيسية»: the page's filters in three columns (year first when the page has one), plus a clear button. */
export function useAttendanceHomeFilters(
    specs: FilterInput[],
    onClear: (() => void) | null,
    deps: unknown[],
): void {
    const groups = useMemo((): PageRibbonGroup[] => {
        const a = t().attendanceSystem.chrome;
        if (specs.length === 0) {
            return [];
        }
        // Three columns × two rows per group (the height the ribbon shows in full); more filters open the next group
        // beside it — every group always shown, never folded.
        const chunks: FilterInput[][] = [];
        for (let i = 0; i < specs.length; i += 6) {
            chunks.push(specs.slice(i, i + 6));
        }

        return chunks.map((chunk, index) => ({
            id:
                index === 0
                    ? 'attendance-filters'
                    : `attendance-filters-${index + 1}`,
            label: a.filters,
            commands: [],
            custom: (
                <div
                    className="sis-ribbon__filters"
                    aria-label={a.filters}
                    dir="rtl"
                >
                    <div
                        className="sis-ribbon__filters-stack sis-ribbon__filters-stack--attendance"
                        style={{
                            gridTemplateColumns: `repeat(${Math.min(3, Math.ceil(chunk.length / 2))}, var(--att-filter-w))`,
                        }}
                    >
                        {chunk.map((spec) =>
                            'date' in spec ? (
                                <RibbonDateField
                                    key={spec.key}
                                    label={spec.label}
                                    value={spec.value}
                                    onChange={spec.onChange}
                                />
                            ) : (
                                <RibbonFilterField key={spec.key} spec={spec} />
                            ),
                        )}
                    </div>
                    {onClear !== null && index === chunks.length - 1 ? (
                        <button
                            type="button"
                            className="sis-ribbon__item sis-ribbon__item--filter-clear"
                            data-item-id="attendance-filters-clear"
                            aria-label={a.clear}
                            title={a.clear}
                            onClick={onClear}
                        >
                            <FilterX className="sis-ribbon__icon" aria-hidden />
                            <span className="sis-ribbon__label">{a.clear}</span>
                        </button>
                    ) : null}
                </div>
            ),
        }));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, deps);
    useRegisterPageRibbon('home', groups);
    // The same filters for a side panel (the date fields stay in the ribbon only).
    useEffect(() => {
        publishHomeFilters({
            specs: specs.filter((spec): spec is FilterSpec => !('date' in spec)),
            onClear,
        });

        return () => publishHomeFilters(NO_HOME_FILTERS);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, deps);
}

/** The academic-year single filter (shared prop `academicYears`). */
export function useYearFilterSpec(
    yearId: number | null,
    onChange: (yearId: number) => void,
): FilterSpec {
    const years = ((usePage().props as { academicYears?: YearOption[] })
        .academicYears ?? []) as YearOption[];

    return {
        key: 'year',
        type: 'single',
        label: t().attendanceSystem.chrome.year,
        value: yearId === null ? '' : String(yearId),
        options: years.map((y) => ({
            value: String(y.id),
            label: formatAcademicYearOptionLabel(y.name, y.code),
        })),
        onChange: (value: string) => value !== '' && onChange(Number(value)),
    };
}

/** Title-bar search wired to a server query parameter (or a local filter). */
export function useAttendanceSearch(
    query: string,
    label: string,
    onCommit: (query: string) => void,
    onDraft?: (query: string) => void,
): void {
    const search = useMemo(
        () => ({
            committedQuery: query,
            label,
            placeholder: label,
            onDraftChange: onDraft ?? (() => undefined),
            onCommit,
        }),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [query, label],
    );
    useRegisterPageTitlebarSearch(search);
}

/** Page shell — the same layout classes as «الغرف الدراسية» / «المعلمون»; scrolls with a hidden scrollbar. */
export function AttendancePage({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    const shell = usePage<{
        attendanceShell?: AttendanceShell | null;
    }>().props.attendanceShell;
    const panels = useShellPanels();
    const hideSide = panels.isHidden('calendar') && panels.isHidden('totals');

    return (
        <>
            <Head title={title} />
            <div
                className={sisListPageClass({ hiddenScroll: true, flush: true })}
                dir="rtl"
                lang="ar"
            >
                <div className="sis-admission-page-body">
                    {shell ? (
                        <div
                            className={`sis-att-shell${panels.isHidden('rail') ? ' sis-att-shell--rail-collapsed' : ''}${hideSide ? ' sis-att-shell--side-collapsed' : ''}`}
                        >
                            <aside
                                className="sis-att-board__side"
                                aria-label={t().attendanceSystem.dashboard.board.side}
                            >
                                {hideSide ? (
                                    <SideStrip />
                                ) : (
                                <DaySidePanel
                                    date={shell.date}
                                    today={shell.today}
                                    weekday={shell.weekday}
                                    now={shell.now}
                                    totals={shell.totals}
                                    onGo={goToDate}
                                />
                                )}
                            </aside>
                            <div className="sis-att-shell__main">{children}</div>
                            <AttendanceRail
                                abilities={shell.abilities}
                                date={
                                    shell.date === shell.today
                                        ? null
                                        : shell.date
                                }
                            />
                        </div>
                    ) : (
                        children
                    )}
                </div>
            </div>
        </>
    );
}

/** The fixed attendance shell's server payload (one source: AttendanceShellData). */
type AttendanceShell = {
    date: string;
    today: string;
    now: string;
    weekday: number;
    totals: Totals;
    abilities: AttendanceAbilities;
};

/** A day picked in the side calendar: the same page, the same filters, another `date`. */
function goToDate(date: string): void {
    const params: Record<string, string | string[]> = {};
    new URLSearchParams(window.location.search).forEach((_, key) => {
        params[key] = new URLSearchParams(window.location.search).getAll(key);
    });
    // Every page reads the day it needs: the day board / staff list use `date`, the sheet lists and reports a range.
    params.date = date;
    params.date_from = date;
    params.date_to = date;
    router.get(window.location.pathname, params, {
        preserveScroll: true,
        preserveState: true,
    });
}

/** The smallest font scale of a squeezed column (below it the text is clipped as before). */
const MIN_FIT_SCALE = 0.62;

let measureCanvas: HTMLCanvasElement | null = null;

/** The width a header cell needs to show its text on one line (canvas metrics + the cell padding). */
function headerTextWidth(cell: HTMLElement): number {
    const ctx = (measureCanvas ??= document.createElement('canvas')).getContext(
        '2d',
    );
    const style = getComputedStyle(cell);
    if (ctx === null) {
        return cell.scrollWidth;
    }
    ctx.font = `${style.fontStyle} ${style.fontWeight} ${style.fontSize} ${style.fontFamily}`;

    return Math.ceil(
        ctx.measureText((cell.textContent ?? '').trim()).width +
            (Number.parseFloat(style.paddingLeft) || 0) +
            (Number.parseFloat(style.paddingRight) || 0) +
            14,
    );
}

export type AttendanceColumn<T> = {
    id: string;
    header: ReactNode;
    cell: (row: T, index: number) => ReactNode;
    /** num = narrow centred number · name = the main text column · text = nowrap scrolling text · status = coloured status cell */
    kind?: 'num' | 'name' | 'text' | 'status' | 'plain';
    /** For kind=status: 0..5 tone of the shared status palette. */
    tone?: (row: T) => number;
    /** For kind=status: the status' ribbon icon tone — the cell takes exactly that colour as its background. */
    iconTone?: (row: T) => string | undefined;
    /** Value for the «عرض» window (defaults to the cell). */
    text?: (row: T) => ReactNode;
    /** Header-click sort value (defaults to the cell's text); `false` = not sortable (default for kind=plain). */
    sort?: ((row: T) => SortValue) | false;
    /** Extra class on the column's header and body cells (e.g. a light tint for a block of columns). */
    className?: string;
    /**
     * The header text's direction — horizontal, vertical top to bottom, vertical bottom to top. Once set, the column is
     * exactly as wide as its header text (fixed, not hand-resizable).
     */
    headerDir?: 'h' | 'down' | 'up';
};

/** Server-side paging: the page size follows the visible height and is sent back as `per_page`. */
export type ServerPaging = {
    page: number;
    perPage: number;
    total: number;
    lastPage: number;
    onPage: (page: number, perPage: number) => void;
};

/**
 * The standard SIS table (same markup and classes as the rooms / teachers rosters): «تحديد» + «تحديد الكل»,
 * click to select, double-click / Enter to open, right-click / Shift+F10 for the row's menu; columns resized on the
 * header edges, rows on their bottom edges, everything scaled by the ribbon zoom; the page size fits the visible
 * height (server paging when `server` is given, else client paging) with the shared pagination below.
 */
const SELECT_COLUMN_PX = 52;

export function AttendanceTable<T>({
    caption,
    storageKey,
    rows,
    rowKey,
    columns: allColumns,
    emptyText,
    selection,
    canSelect,
    onOpen,
    rowClassName,
    selectColumnPx,
    columnGroups,
    className,
    activeHeader,
    onHeaderSelect,
    menuItems,
    menuLabel,
    server,
    fit = true,
    paged = false,
    pageSize = 10,
    emptyAsDialog = false,
    columnsPanel = true,
    after = null,
}: {
    caption: string;
    /** Saved column widths / row height key. */
    storageKey: string;
    rows: T[];
    rowKey: (row: T) => number;
    columns: AttendanceColumn<T>[];
    emptyText: string;
    selection?: AttendanceSelection<T>;
    /** Rows that may be checked (default: all). */
    canSelect?: (row: T) => boolean;
    onOpen?: (row: T) => void;
    /** A class of its own on a row (e.g. a tree's headings and items in their own tint). */
    rowClassName?: (row: T) => string | undefined;
    /** Width of the selection column in px (default 52). */
    selectColumnPx?: number;
    /** A header row above the columns: column id → its group's label (consecutive columns of a group share one cell). */
    columnGroups?: Record<string, string | null>;
    /** A class of its own on the table's card (a page's styling of this one table). */
    className?: string;
    /** The column header picked for a header command (e.g. its text direction), shown as chosen. */
    activeHeader?: string | null;
    /** A header cell was pressed (the sort still runs): the page may pick that column for a command. */
    onHeaderSelect?: (columnId: string) => void;
    menuItems?: (row: T) => ContextMenuItem[];
    menuLabel?: string;
    server?: ServerPaging;
    /** Fit the page size to the visible height (main table); false in windows. */
    fit?: boolean;
    /** With fit=false: pages of `pageSize` rows (tables stacked on one page) instead of every row at once. */
    paged?: boolean;
    pageSize?: number;
    emptyAsDialog?: boolean;
    /** Listed in the frame's «الأعمدة» panel (default); false = the page shows / hides its columns itself. */
    columnsPanel?: boolean;
    /** Drawn under the table and its pages, inside the table's frame, so the rows fit above it (sheet tabs, 2026-12-07). */
    after?: ReactNode;
}) {
    const columnsApi = useContext(TableColumnsContext);
    const columnsShared = columnsPanel ? columnsApi : null;
    const columnsSig = allColumns.map((c) => `${c.id}${headerText(c.header)}`).join('');
    const registerColumns = columnsShared?.register;
    // The latest print source (set once the rows are filtered and sorted, below): read when «طباعة البيانات» runs.
    const printSourceRef = useRef<TablePrintSource>({ caption, columns: allColumns, rows });
    useEffect(
        () =>
            registerColumns
                ? registerColumns(
                      storageKey,
                      caption,
                      allColumns.map((c) => ({ id: c.id, label: headerText(c.header) || c.id })),
                      () => printSourceRef.current,
                  )
                : undefined,
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [registerColumns, storageKey, caption, columnsSig],
    );
    const hiddenIds = columnsShared?.hidden[storageKey];
    // At least one column always stays.
    const shownColumns = hiddenIds && hiddenIds.length > 0 ? allColumns.filter((c) => !hiddenIds.includes(c.id)) : allColumns;
    const columns = shownColumns.length > 0 ? shownColumns : allColumns.slice(0, 1);
    const i18n = t();
    const zoom = useAttendanceZoom();
    const menu = useContextMenu<T>();
    const cardRef = useRef<HTMLDivElement | null>(null);
    const scrollerRef = useRef<HTMLDivElement | null>(null);
    const sizing = useContext(TableSizingContext);
    const printingAll = usePrintAllRows();
    /** Each column's width when its text is at full size (set by the last measure): the font shrinks only below it. */
    const neededRef = useRef<number[]>([]);
    const tableRef = useRef<HTMLTableElement | null>(null);
    const selectAllRef = useRef<HTMLInputElement | null>(null);
    const [clientPage, setClientPage] = useState(1);
    const sortable = (c: AttendanceColumn<T>): boolean =>
        c.sort !== undefined ? c.sort !== false : c.kind !== 'plain';

    // The titlebar search of the page (a page that registers its own search later wins): filters the rows here,
    // on the text of every column; the placeholder names what is searched.
    const [tableQuery, setTableQuery] = useState('');
    const searchable = fit && server === undefined;
    const searchConfig = useMemo(() => {
        if (!searchable) {
            return null;
        }
        const names = columns
            .map((c) => c.header)
            .filter((h): h is string => typeof h === 'string' && h !== '')
            .slice(0, 5)
            .join('، ');
        const placeholder = i18n.chrome.searchTable
            .replace(':caption', caption)
            .replace(':columns', names);

        return {
            committedQuery: tableQuery,
            label: placeholder,
            placeholder,
            onDraftChange: setTableQuery,
            onCommit: setTableQuery,
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [searchable, tableQuery, caption, columns.length]);
    useRegisterPageTitlebarSearch(searchConfig);
    const filteredRows = useMemo(() => {
        const q = searchNeedle(tableQuery);
        if (!searchable || q === '') {
            return rows;
        }

        return rows.filter((row) =>
            columns.some((c) => {
                const value = c.text ? c.text(row) : c.cell(row, 0);

                return searchIncludes(String(cellSortValue(value)), q);
            }),
        );
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [rows, tableQuery, searchable]);

    const { rows: sortedRows, sort } = useTableSort(filteredRows, (row, key) => {
        const column = columns.find((c) => c.id === key);
        if (!column) {
            return null;
        }

        return typeof column.sort === 'function'
            ? column.sort(row)
            : cellSortValue(
                  column.text ? column.text(row) : column.cell(row, 0),
              );
    });

    printSourceRef.current = { caption, columns, rows: sortedRows };

    const fitSize = useFitTablePageSize(scrollerRef, {
        fallbackRows: server?.perPage ?? pageSize,
        enabled: fit,
        remountKey: rows.length === 0 ? 'empty' : 'rows',
    });
    // In a window (fit=false) the table shows every row and scrolls vertically — no pages, no horizontal scroll.
    const size = fit ? fitSize : paged ? Math.max(1, pageSize) : Math.max(1, rows.length);
    const syncServer = useCallback(
        (perPage: number) => server?.onPage(server.page, perPage),
        [server],
    );
    useDebouncedFitPageSync(
        fitSize,
        server?.perPage ?? fitSize,
        syncServer,
        fit && server !== undefined && server.total > 0,
    );

    const lastPage = server
        ? Math.max(
              1,
              server.total > 0
                  ? Math.ceil(server.total / size)
                  : server.lastPage,
          )
        : Math.max(1, Math.ceil(filteredRows.length / size));
    const page = server ? server.page : Math.min(clientPage, lastPage);
    const shown = server
        ? sortedRows.slice(0, size)
        : printingAll
          ? sortedRows
          : sortedRows.slice((page - 1) * size, page * size);
    const offset = printingAll && !server ? 0 : (page - 1) * (server ? server.perPage : size);

    // A window's table is measured again when its rows arrive (the student record loads after the window opens).
    // The room the table has changes when the sidebar, the section rail or the side cards open or fold (or the window is
    // resized): the width is read again once it settles (the folding animates) and the columns are fitted to it.
    const [roomWidth, setRoomWidth] = useState(0);
    const hasRows = shown.length > 0;
    useEffect(() => {
        const scroller = scrollerRef.current;
        if (!fit || scroller === null) {
            return;
        }
        let timer = 0;
        const observer = new ResizeObserver(() => {
            window.clearTimeout(timer);
            timer = window.setTimeout(
                () => setRoomWidth(Math.round(scroller.clientWidth / 4) * 4),
                160,
            );
        });
        observer.observe(scroller);

        return () => {
            observer.disconnect();
            window.clearTimeout(timer);
        };
    }, [fit, hasRows]);
    // A page table is fitted again whenever the rows on screen change (page, filter, sort, data).
    const columnSignature = `v6:${sizing}:${selection ? 'sel' : 'ro'}:${columns.map((c) => c.id).join(',')}${fit ? `:p${page}:${shown.length}:${JSON.stringify(shown).length}:w${roomWidth}` : `:n${rows.length}`}`;
    const kinds = [
        ...(selection ? ['select'] : []),
        'num',
        ...columns.map((c) => c.kind ?? 'text'),
    ];
    /**
     * Initial widths: each column as wide as the longest text it shows (its header or any cell of the page; button
     * columns: their buttons). When the columns do not all fit, they shrink in proportion — never below their header
     * — so every column is on screen; the room left over goes to the main text column(s).
     */
    // Columns fixed to their header text («اتجاه النص»): measured below, kept out of the shrink / grow here.
    const [headFixed, setHeadFixed] = useState<Record<number, number>>({});
    const measureWidths = useCallback(
        (cells: HTMLTableCellElement[]): number[] => {
            // Layout sizes only (offsetWidth / canvas text) — never the on-screen rectangles, which a window's open
            // animation scales. The table is measured in automatic layout: each column then takes its longest text.
            const table = tableRef.current;
            cells.forEach((cell) => {
                cell.style.width = '';
                cell.style.minWidth = '';
                cell.style.maxWidth = '';
            });
            if (table) {
                // The <col>s (a table with a group row) hold the last widths: cleared, or they would be measured back.
                table.querySelectorAll<HTMLTableColElement>(':scope > colgroup > col').forEach((col) => {
                    col.style.width = '';
                });
                table.style.tableLayout = '';
                table.style.minWidth = '';
                table.style.maxWidth = '';
                // The stylesheet stretches tables to 100%: measure the content width instead.
                table.style.setProperty('width', 'max-content', 'important');
            }
            // Measured at full font size: the squeeze (below) is taken off first.
            table
                ?.querySelectorAll<HTMLElement>('th, td')
                .forEach((c) => c.style.removeProperty('--fit-scale'));
            const headers = cells.map((cell, index) =>
                Math.max(
                    headerTextWidth(cell),
                    kinds[index] === 'select' || kinds[index] === 'num'
                        ? 36
                        : 48,
                ),
            );
            // Button columns: their buttons plus the same space on both sides.
            const needed = cells.map((cell, index) =>
                Math.max(
                    headers[index],
                    cell.offsetWidth + (kinds[index] === 'plain' ? 24 : 0),
                ),
            );
            Object.entries(headFixed).forEach(([i, w]) => {
                if (Number(i) < needed.length) {
                    needed[Number(i)] = w;
                    headers[Number(i)] = w;
                }
            });
            neededRef.current = needed.slice();
            table?.style.removeProperty('width');
            const room =
                (scrollerRef.current?.clientWidth ?? 0) - cells.length - 4;
            const total = needed.reduce((sum, w) => sum + w, 0);
            // Content sizing: never squeezed. Wider than the room → a window grows (up to the screen) and the table
            // scrolls sideways; narrower → the spare room is shared in proportion to each column's content.
            if (sizing === 'content') {
                if (room > 0 && total > room && !fit) {
                    const dialog = scrollerRef.current?.closest<HTMLElement>('.sis-admission-sheet-dialog');
                    dialog?.style.setProperty('--sis-sheet-w', `min(96vw, ${Math.ceil(total + (dialog.offsetWidth - room) + 4)}px)`);
                }
                // Each column exactly as wide as its content (owner's request, 2026-12-08: «بعرض مناسب للمحتوى»): the spare
                // room is not shared out — the table is as wide as its columns.
                return needed;
            }
            // Too narrow: the columns shrink in proportion (never below their header) so the whole table is on screen.
            if (room > 0 && total > room) {
                // Shrink the text columns towards their header width, in proportion to what they can give.
                const give = needed.map((w, i) =>
                    kinds[i] === 'select' ||
                    kinds[i] === 'num' ||
                    kinds[i] === 'plain'
                        ? 0
                        : w - headers[i],
                );
                const spare = give.reduce((sum, g) => sum + g, 0);
                const cut = Math.min(spare, total - room);

                const shrunk = needed.map((w, i) =>
                    spare > 0 ? Math.floor(w - (give[i] * cut) / spare) : w,
                );
                const left = shrunk.reduce((sum, w) => sum + w, 0);
                // A page table that overflows even squeezed scrolls sideways anyway: keep every text whole instead.
                if (fit && left > room) {
                    return needed;
                }
                // In a window: the window grows (up to the screen) so every column keeps at least its header width.
                if (!fit && left > room) {
                    const dialog = scrollerRef.current?.closest<HTMLElement>(
                        '.sis-admission-sheet-dialog',
                    );
                    dialog?.style.setProperty(
                        '--sis-sheet-w',
                        `min(96vw, ${Math.ceil(left + (dialog.offsetWidth - room) + 4)}px)`,
                    );
                }

                return shrunk;
            }
            const grow = kinds
                .map((k, i) => (k === 'name' ? i : -1))
                .filter((i) => i >= 0);
            const targets =
                grow.length > 0
                    ? grow
                    : kinds
                          .map((k, i) => (k === 'text' ? i : -1))
                          .filter((i) => i >= 0);
            const widths = needed.slice();
            if (room > total && targets.length > 0) {
                targets.forEach(
                    (i) =>
                        (widths[i] += Math.floor(
                            (room - total) / targets.length,
                        )),
                );
            }

            return widths;
        },
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [columnSignature, headFixed],
    );
    const measure = useCallback(
        (cells: HTMLTableCellElement[]): number[] => {
            // Measured with text on one line (the wrapping window cells would report the narrowest possible width).
            const probe = tableRef.current;
            // A table sized to its content is measured in automatic layout (the stylesheet's fixed layout and caps would
            // give a column less than its text — owner's request, 2026-12-09: «عرض يناسب المحتوى»).
            const classes = sizing === 'content' ? ['sis-attendance-table--measuring', 'sis-table--cols-measuring'] : ['sis-attendance-table--measuring'];
            probe?.classList.add(...classes);
            try {
                return measureWidths(cells);
            } finally {
                probe?.classList.remove(...classes);
            }
        },
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [columnSignature, headFixed],
    );
    // «تحديد»: a wider fixed column (scaled with the zoom like the checkbox itself).
    // A table sized to its content (every «نظام الدرجات» table): the «تحديد» column fits its checkbox (2026-12-08).
    const selectWidth = Math.round((selectColumnPx ?? (sizing === 'content' ? 34 : SELECT_COLUMN_PX)) * zoom);
    // A column with a chosen header direction: exactly its header text's width (the text kept on one line) + padding.
    const dirKey = columns.map((c) => `${c.id}:${c.headerDir ?? ''}`).join('|');
    useLayoutEffect(() => {
        const table = tableRef.current;
        const next: Record<number, number> = {};
        if (table !== null) {
            const lead = (selection ? 1 : 0) + 1;
            columns.forEach((c, i) => {
                if (!c.headerDir) {
                    return;
                }
                const th = table.querySelector<HTMLElement>(`thead th[data-col="${CSS.escape(c.id)}"]`);
                const text = th?.querySelector<HTMLElement>('.sis-th-text');
                if (!th || !text) {
                    return;
                }
                const style = getComputedStyle(th);
                next[lead + i] = Math.ceil(text.offsetWidth + (Number.parseFloat(style.paddingLeft) || 0) + (Number.parseFloat(style.paddingRight) || 0) + 2);
            });
        }
        setHeadFixed((now) => (JSON.stringify(now) === JSON.stringify(next) ? now : next));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [dirKey, zoom, shown.length]);
    useResizableTableColumns(tableRef, {
        storageKey: `attendance.${storageKey}`,
        columnSignature,
        enabled: shown.length > 0 || !fit,
        measure,
        // A page table opens with every column as wide as its longest text (saved widths would cut longer text).
        fitToContent: fit,
        fixedColumns: selection || Object.keys(headFixed).length > 0 ? (selection ? { ...headFixed, 0: selectWidth } : headFixed) : undefined,
    });
    // A column squeezed below its text gets a smaller font so the text stays whole; back to full size when it is wide enough.
    const applyFitScale = () => {
        const table = tableRef.current;
        const head = table ? columnHeaderCells(table) : undefined;
        if (!fit || table === null || !head) {
            return;
        }
        const scales = Array.from(head).map((cell, index) => {
            const needed = neededRef.current[index];
            if (!needed) {
                return 1;
            }
            const style = getComputedStyle(cell);
            const pad =
                Number.parseFloat(style.paddingLeft) +
                Number.parseFloat(style.paddingRight) +
                1;
            const have = cell.offsetWidth - pad;
            const want = needed - pad;
            if (want <= 0 || have >= want) {
                return 1;
            }

            return Math.max(MIN_FIT_SCALE, Math.round((have / want) * 100) / 100);
        });
        Array.from(table.rows).forEach((row) => {
            if (row.cells.length !== head.length) {
                return;
            }
            Array.from(row.cells).forEach((cell, index) => {
                const scale = scales[index] ?? 1;
                if (scale >= 1) {
                    cell.style.removeProperty('--fit-scale');
                } else {
                    cell.style.setProperty('--fit-scale', String(scale));
                }
            });
        });
    };
    useLayoutEffect(() => {
        applyFitScale();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [columnSignature, shown.length]);
    useEffect(() => {
        const table = tableRef.current;
        if (!fit || table === null) {
            return;
        }
        let frame = 0;
        const observer = new ResizeObserver(() => {
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(applyFitScale);
        });
        observer.observe(table);

        return () => {
            observer.disconnect();
            cancelAnimationFrame(frame);
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [fit, hasRows]);
    // Wider room (the sidebar or the section rail folded): a page table stretches to its card, and the browser spreads the
    // extra width over the columns at once; the columns are measured again when the width settles (see `roomWidth`).
    useLayoutEffect(() => {
        const table = tableRef.current;
        if (fit && table !== null && table.style.tableLayout === 'fixed') {
            table.style.setProperty('width', '100%');
        }
    }, [fit, columnSignature, shown.length]);
    useResizableTableRows(tableRef, cardRef, {
        storageKey: `attendance.${storageKey}`,
        zoom,
        enabled: shown.length > 0,
    });
    useSmoothVerticalScroll(scrollerRef, shown.length > 0);

    // After saved / hand-set widths and on every zoom: every column at least as wide as its header text, and the
    // table no wider than its card — what does not fit is taken back from the main text column(s), never below their
    // header. Works on the intended widths (style), not offsetWidth (cell borders would inflate it on every pass).
    useLayoutEffect(() => {
        const table = tableRef.current;
        const cells = table ? columnHeaderCells(table) : [];
        if (
            table === null ||
            cells.length === 0 ||
            table.style.tableLayout !== 'fixed'
        ) {
            return;
        }
        const kindOf = [
            ...(selection ? ['select'] : []),
            'num',
            ...columns.map((c) => c.kind ?? 'text'),
        ];
        const minOf = cells.map((cell, index) =>
            kindOf[index] === 'select' || headFixed[index] !== undefined ? 0 : headerTextWidth(cell),
        );
        const widths = cells.map((cell, index) =>
            headFixed[index] ??
            Math.max(
                Number.parseFloat(cell.style.width) || cell.offsetWidth,
                minOf[index],
            ),
        );
        const room = (scrollerRef.current?.clientWidth ?? 0) - cells.length - 4;
        let over = widths.reduce((sum, w) => sum + w, 0) - room;
        // Only when giving the name column back brings the table inside its card; otherwise it scrolls anyway.
        const canGive = kindOf.reduce((sum, kind, index) => sum + (kind === 'name' ? Math.max(0, widths[index] - minOf[index]) : 0), 0);
        // A table sized to its content is never squeezed: a wider one scrolls sideways (owner's request, 2026-12-09).
        if (sizing !== 'content' && room > 0 && over > 0 && canGive >= over) {
            kindOf.forEach((kind, index) => {
                if (kind === 'name' && over > 0) {
                    const give = Math.min(over, widths[index] - minOf[index]);
                    widths[index] -= give;
                    over -= give;
                }
            });
        }
        let changed = false;
        cells.forEach((cell, index) => {
            const width = `${Math.round(widths[index])}px`;
            if (cell.style.width !== width) {
                cell.style.width = width;
                cell.style.minWidth = width;
                cell.style.maxWidth = width;
                changed = true;
            }
        });
        // A table with a group row takes its widths from the <col>s: keep them in step.
        const cols = table.querySelectorAll<HTMLTableColElement>(':scope > colgroup > col');
        if (cols.length === widths.length) {
            cols.forEach((col, index) => {
                const width = `${Math.round(widths[index])}px`;
                if (col.style.width !== width) {
                    col.style.width = width;
                }
            });
        }
        const total = `${Math.round(widths.reduce((sum, w) => sum + w, 0))}px`;
        if (changed || table.style.width !== total) {
            table.style.width = total;
            table.style.minWidth = total;
        }
    });

    useEffect(() => setClientPage(1), [rows.length, tableQuery]);

    const selectableIds = selection
        ? shown.filter((row) => canSelect?.(row) ?? true).map(rowKey)
        : [];
    const allChecked =
        selectableIds.length > 0 &&
        selectableIds.every((id) => selection?.checkedIds.includes(id));
    const someChecked =
        !allChecked &&
        selectableIds.some((id) => selection?.checkedIds.includes(id));
    useEffect(() => {
        if (selectAllRef.current) {
            selectAllRef.current.indeterminate = someChecked;
        }
    }, [someChecked]);

    useAttendanceMessages(
        emptyAsDialog && rows.length === 0
            ? [{ key: `empty:${storageKey}`, text: emptyText }]
            : [],
    );

    const cellClass = (
        kind: AttendanceColumn<T>['kind'],
    ): string | undefined =>
        kind === 'num'
            ? 'sis-admission-drafts-table__num'
            : kind === 'name'
              ? 'sis-admission-drafts-table__name'
              : kind === 'text'
                ? 'sis-admission-drafts-table__text sis-students-table__nowrap'
                : kind === 'plain'
                  ? 'sis-attendance-table__plain'
                  : undefined;

    const goTo = (next: number) =>
        server ? server.onPage(next, size) : setClientPage(next);

    return (
        <section aria-label={caption} className="flex min-h-0 flex-1 flex-col">
            <div
                ref={cardRef}
                className={`sis-admission-periods-table sis-admission-drafts-table sis-attendance-table${fit ? '' : ' sis-attendance-table--embedded'}${className ? ` ${className}` : ''}`}
                style={{ '--att-zoom': zoom } as CSSProperties}
            >
                <div
                    className="sis-admission-drafts-table__scroller"
                    ref={scrollerRef}
                >
                    <table ref={tableRef}>
                        <caption className="sr-only">{caption}</caption>
                        {columnGroups ? (
                            // A fixed-layout table takes its widths from the first row; with a group row on top the
                            // <col>s carry them instead (sized by the resize hook).
                            <colgroup>
                                {selection ? <col /> : null}
                                <col />
                                {columns.map((c) => (
                                    <col key={`col-${c.id}`} />
                                ))}
                            </colgroup>
                        ) : null}
                        <thead>
                            {(() => {
                                // With `columnGroups`: a column under no group spans both header rows (merged with the
                                // empty cell above it); grouped columns sit under their group's cell.
                                const span = columnGroups ? 2 : undefined;
                                const selectHead = selection ? (
                                    <th className="sis-admission-drafts-table__select" rowSpan={span}>
                                        <input
                                            ref={selectAllRef}
                                            type="checkbox"
                                            checked={allChecked}
                                            disabled={selectableIds.length === 0}
                                            aria-label={t().attendanceSystem.review.selectAll}
                                            onChange={() => selection.toggleAll(selectableIds)}
                                        />
                                    </th>
                                ) : null;
                                const numHead = (
                                    <th className="sis-admission-drafts-table__num" rowSpan={span}>
                                        #
                                    </th>
                                );
                                const colHead = (c: AttendanceColumn<T>, rowSpan?: number) => {
                                    const label = c.headerDir ? <span className={`sis-th-text sis-th-text--${c.headerDir}`}>{c.header}</span> : c.header;

                                    return (
                                        <th
                                            key={c.id}
                                            data-col={c.id}
                                            rowSpan={rowSpan}
                                            className={
                                                [
                                                    c.kind === 'num'
                                                        ? 'sis-admission-drafts-table__num'
                                                        : c.kind === 'name'
                                                          ? 'sis-admission-drafts-table__name-head'
                                                          : '',
                                                    c.className ?? '',
                                                    c.headerDir ? `sis-th-dir sis-th-dir--${c.headerDir}` : '',
                                                    activeHeader === c.id ? 'is-active-head' : '',
                                                ]
                                                    .filter(Boolean)
                                                    .join(' ') || undefined
                                            }
                                            aria-sort={sortable(c) ? ariaSort(sort, c.id) : undefined}
                                            onPointerDown={onHeaderSelect ? () => onHeaderSelect(c.id) : undefined}
                                        >
                                            {sortable(c) ? (
                                                <SortButton sort={sort} column={c.id}>
                                                    {label}
                                                </SortButton>
                                            ) : (
                                                label
                                            )}
                                        </th>
                                    );
                                };
                                if (!columnGroups) {
                                    return (
                                        <tr>
                                            {selectHead}
                                            {numHead}
                                            {columns.map((c) => colHead(c))}
                                        </tr>
                                    );
                                }
                                const runs = columns.reduce<Array<{ label: string | null; cols: AttendanceColumn<T>[] }>>((out, c) => {
                                    const label = columnGroups[c.id] ?? null;
                                    const last = out[out.length - 1];
                                    if (label !== null && last && last.label === label) {
                                        last.cols.push(c);
                                    } else {
                                        out.push({ label, cols: [c] });
                                    }

                                    return out;
                                }, []);

                                return (
                                    <>
                                        <tr className="sis-attendance-table__groups">
                                            {selectHead}
                                            {numHead}
                                            {runs.map((run) =>
                                                run.label === null ? (
                                                    colHead(run.cols[0], 2)
                                                ) : (
                                                    <th
                                                        key={`g-${run.cols[0].id}`}
                                                        colSpan={run.cols.length}
                                                        className={['sis-attendance-table__group', run.cols[0].className ?? ''].filter(Boolean).join(' ')}
                                                        scope="colgroup"
                                                    >
                                                        {run.label}
                                                    </th>
                                                ),
                                            )}
                                        </tr>
                                        <tr className="sis-attendance-table__subheads">
                                            {runs.flatMap((run) => (run.label === null ? [] : run.cols.map((c) => colHead(c))))}
                                        </tr>
                                    </>
                                );
                            })()}
                        </thead>
                        <tbody>
                            {rows.length === 0 && !emptyAsDialog ? (
                                <tr className="sis-attendance-table__empty">
                                    <td
                                        colSpan={
                                            columns.length + (selection ? 2 : 1)
                                        }
                                    >
                                        {emptyText}
                                    </td>
                                </tr>
                            ) : null}
                            {shown.map((row, index) => {
                                const id = rowKey(row);
                                const checked =
                                    selection?.checkedIds.includes(id) ?? false;
                                const selected =
                                    selection?.selectedId === id || checked;

                                return (
                                    <tr
                                        key={id}
                                        tabIndex={0}
                                        className={
                                            [selected ? 'sis-admission-periods-table__row--selected' : '', rowClassName?.(row) ?? '']
                                                .filter(Boolean)
                                                .join(' ') || undefined
                                        }
                                        aria-selected={selected}
                                        onClick={() => selection?.select(id)}
                                        onDoubleClick={() => onOpen?.(row)}
                                        onContextMenu={(event) => {
                                            if (menuItems) {
                                                if (!checked) {
                                                    selection?.select(id);
                                                }
                                                menu.open(event, row);
                                            }
                                        }}
                                        onKeyDown={(event) => {
                                            if (
                                                menuItems &&
                                                isContextMenuKey(event)
                                            ) {
                                                event.preventDefault();
                                                if (!checked) {
                                                    selection?.select(id);
                                                }
                                                menu.openAt(
                                                    event.currentTarget,
                                                    row,
                                                );
                                            } else if (event.key === 'Enter') {
                                                onOpen?.(row);
                                            }
                                        }}
                                    >
                                        {selection ? (
                                            <td className="sis-admission-drafts-table__select">
                                                {(canSelect?.(row) ?? true) ? (
                                                    <input
                                                        type="checkbox"
                                                        checked={checked}
                                                        aria-label={`${t().attendanceSystem.review.select}: ${id}`}
                                                        onClick={(event) =>
                                                            event.stopPropagation()
                                                        }
                                                        onChange={() =>
                                                            selection.toggle(id)
                                                        }
                                                    />
                                                ) : null}
                                            </td>
                                        ) : null}
                                        <td className="sis-admission-drafts-table__num">
                                            <span dir="ltr">
                                                {offset + index + 1}
                                            </span>
                                        </td>
                                        {columns.map((c) =>
                                            c.kind === 'status' ? (
                                                <td
                                                    key={c.id}
                                                    className={`${tableStatusCellClass(
                                                        STATUS_TONES[c.tone?.(row) ?? 0] ??
                                                            'withdrawn',
                                                    )}${c.className ? ` ${c.className}` : ''}`}
                                                >
                                                    <div className="sis-students-table__cell-scroll">
                                                        {c.cell(row, index)}
                                                    </div>
                                                </td>
                                            ) : (
                                                <td
                                                    key={c.id}
                                                    className={
                                                        [cellClass(c.kind), c.className]
                                                            .filter(Boolean)
                                                            .join(' ') || undefined
                                                    }
                                                >
                                                    {c.kind === 'plain' ||
                                                    c.kind === 'num' ? (
                                                        c.cell(row, index)
                                                    ) : (
                                                        <div className="sis-students-table__cell-scroll">
                                                            {c.cell(row, index)}
                                                        </div>
                                                    )}
                                                </td>
                                            ),
                                        )}
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            </div>
            {lastPage > 1 ? (
                <Pagination
                    page={page}
                    lastPage={lastPage}
                    onPage={goTo}
                    label={i18n.common.page}
                />
            ) : null}
            {after}
            {menuItems ? (
                <SisContextMenu
                    controller={menu}
                    items={menuItems}
                    label={menuLabel ?? caption}
                />
            ) : null}
        </section>
    );
}

function visiblePages(current: number, total: number): number[] {
    const start = Math.max(1, Math.min(current - 2, total - 4));
    const end = Math.min(total, start + 4);

    return Array.from({ length: end - start + 1 }, (_, i) => start + i);
}

export function Pagination({
    page,
    lastPage,
    onPage,
    label,
}: {
    page: number;
    lastPage: number;
    onPage: (page: number) => void;
    label: string;
}) {
    const i18n = t();

    return (
        <nav className="sis-admission-drafts-pagination" aria-label={label}>
            <ul className="sis-admission-pagination" dir="ltr">
                <li className="sis-admission-pagination__item">
                    <button
                        type="button"
                        className="sis-admission-pagination__link"
                        aria-label={i18n.common.previous}
                        disabled={page <= 1}
                        onClick={() => onPage(page - 1)}
                    >
                        <span aria-hidden="true">&laquo;</span>
                    </button>
                </li>
                {visiblePages(page, lastPage).map((p) => (
                    <li key={p} className="sis-admission-pagination__item">
                        <button
                            type="button"
                            className={
                                p === page
                                    ? 'sis-admission-pagination__link sis-admission-pagination__link--active'
                                    : 'sis-admission-pagination__link'
                            }
                            aria-current={p === page ? 'page' : undefined}
                            onClick={() => onPage(p)}
                        >
                            {p}
                        </button>
                    </li>
                ))}
                <li className="sis-admission-pagination__item">
                    <button
                        type="button"
                        className="sis-admission-pagination__link"
                        aria-label={i18n.common.next}
                        disabled={page >= lastPage}
                        onClick={() => onPage(page + 1)}
                    >
                        <span aria-hidden="true">&raquo;</span>
                    </button>
                </li>
            </ul>
        </nav>
    );
}

/**
 * A window (same chrome as the rooms / teachers sheets): sections of fields, then «إلغاء» + the primary action.
 * `columns={2}` lays the fields out in two columns (wide fields span both). Closing with unsaved input asks first.
 */
export function AttendanceWindow({
    title,
    sections,
    confirmLabel,
    onConfirm,
    onClose,
    pending = false,
    confirmDisabled = false,
    columns = 1,
    wide = false,
    danger = false,
    footer,
    fit = false,
    className,
    closeLabel,
}: {
    title: string;
    /** The closing button's label (default «إلغاء»); a read-only window may say «إغلاق». */
    closeLabel?: string;
    /** Extra window class (e.g. a three-column layout). */
    className?: string;
    /** Size the window to its content (width grows until nothing is clipped, height fits, the form scrolls). */
    fit?: boolean;
    /** `plain`: the content is part of the window itself (a table) — no section banner, no inner card. */
    sections: Array<{
        id: string;
        title: string;
        content: ReactNode;
        plain?: boolean;
    }>;
    confirmLabel?: string;
    onConfirm?: () => void;
    onClose: () => void;
    pending?: boolean;
    confirmDisabled?: boolean;
    /** Unsaved input (informative; closing never asks). */
    dirty?: boolean;
    columns?: 1 | 2;
    /** Room for a table (62rem). */
    wide?: boolean;
    danger?: boolean;
    /** Extra buttons before «إلغاء» (e.g. previous / next of a multi-row «عرض»). */
    footer?: ReactNode;
}) {
    const close = () => {
        if (pending) {
            return;
        }
        // No «unsaved changes» question: closing a window is the user's explicit choice.
        onClose();
    };

    return (
        <RegistrySheetDialog
            title={title}
            className={[
                'sis-branches-sheet',
                columns === 2 ? 'sis-attendance-two' : '',
                wide ? 'sis-attendance-wide' : '',
                columns === 1 && !wide ? 'sis-narrow-form' : '',
                fit ? 'sis-leave-window' : '',
                className ?? '',
            ]
                .filter(Boolean)
                .join(' ')}
            onClose={close}
        >
            {sections.map((s) =>
                s.plain ? (
                    <div
                        key={s.id}
                        className="sis-attendance-window__plain"
                        role="group"
                        aria-label={s.title}
                    >
                        {s.content}
                    </div>
                ) : (
                    <SheetSection key={s.id} id={s.id} title={s.title}>
                        <div className="sis-admission-sheet__row sis-admission-sheet__row--full sis-branches-sheet__row">
                            {s.content}
                        </div>
                    </SheetSection>
                ),
            )}
            <div className="sis-admission-sheet__actions">
                {footer}
                <Button
                    type="button"
                    variant="outline"
                    disabled={pending}
                    onClick={close}
                >
                    {closeLabel ?? t().dialog.cancel}
                </Button>
                {confirmLabel && onConfirm ? (
                    <Button
                        type="button"
                        variant={danger ? 'destructive' : 'default'}
                        disabled={pending || confirmDisabled}
                        onClick={onConfirm}
                    >
                        {pending ? t().dialog.working : confirmLabel}
                    </Button>
                ) : null}
            </div>
        </RegistrySheetDialog>
    );
}

/** A multi-line field with the registry field look. */
export function WindowTextArea({
    label,
    value,
    onChange,
    required = false,
    editing = true,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    required?: boolean;
    editing?: boolean;
}) {
    return (
        <label className="sis-admission-sheet__field sis-branches-field--wide">
            <span className="sis-admission-sheet__label">
                {label}
                {required ? <span aria-hidden="true"> *</span> : null}
            </span>
            {editing ? (
                <textarea
                    className={`sis-admission-sheet__control min-h-20 ${value.trim() !== '' ? 'sis-admission-draft-field--filled' : ''}`}
                    value={value}
                    required={required}
                    maxLength={2000}
                    onChange={(event) => onChange(event.target.value)}
                />
            ) : (
                <div className="sis-admission-sheet__control sis-admission-draft-readonly">
                    {value.trim() === '' ? '—' : value}
                </div>
            )}
        </label>
    );
}

/** Read-only fact in a window (same look as a read-only registry field). */
export function WindowFact({
    label,
    value,
    wide = false,
}: {
    label: string;
    value: ReactNode;
    wide?: boolean;
}) {
    return (
        <div
            className={`sis-admission-sheet__field ${wide ? 'sis-branches-field--wide' : ''}`.trim()}
        >
            <span className="sis-admission-sheet__label">{label}</span>
            <div className="sis-admission-sheet__control sis-admission-draft-readonly">
                {value}
            </div>
        </div>
    );
}

/** A time field (hh:mm) with the registry field look. */
export function WindowTimeField({
    label,
    value,
    onChange,
    editing = true,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    editing?: boolean;
}) {
    return (
        <label className="sis-admission-sheet__field">
            <span className="sis-admission-sheet__label">{label}</span>
            <input
                className={`sis-admission-sheet__control ${value !== '' ? 'sis-admission-draft-field--filled' : ''}`}
                type="time"
                dir="ltr"
                disabled={!editing}
                value={value}
                onChange={(event) => onChange(event.target.value)}
            />
        </label>
    );
}

/**
 * «عرض»: every column of the selected row(s) in a two-column window; several rows are stepped through with
 * «السابق» / «التالي». `extra` adds page-specific facts / actions for the row shown.
 */
export function useRowViewer<T>(
    columns: AttendanceColumn<T>[],
    titleOf: (row: T) => string,
    extra?: (row: T) => ReactNode,
) {
    const [state, setState] = useState<{ rows: T[]; index: number } | null>(
        null,
    );
    const c = t().attendanceSystem.chrome;
    const row = state === null ? null : (state.rows[state.index] ?? null);

    const element =
        state !== null && row !== null ? (
            <AttendanceWindow
                title={
                    state.rows.length > 1
                        ? `${titleOf(row)} (${state.index + 1} / ${state.rows.length})`
                        : titleOf(row)
                }
                columns={2}
                onClose={() => setState(null)}
                footer={
                    state.rows.length > 1 ? (
                        <>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={state.index === 0}
                                onClick={() =>
                                    setState({
                                        ...state,
                                        index: state.index - 1,
                                    })
                                }
                            >
                                <ChevronRight aria-hidden />
                                {c.previous}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={state.index >= state.rows.length - 1}
                                onClick={() =>
                                    setState({
                                        ...state,
                                        index: state.index + 1,
                                    })
                                }
                            >
                                {c.next}
                                <ChevronLeft aria-hidden />
                            </Button>
                        </>
                    ) : null
                }
                sections={[
                    {
                        id: 'att-row-view',
                        title: c.details,
                        content: (
                            <>
                                {columns.map((col) => (
                                    <WindowFact
                                        key={col.id}
                                        label={
                                            typeof col.header === 'string'
                                                ? col.header
                                                : col.id
                                        }
                                        value={(
                                            col.text ??
                                            ((r: T) => col.cell(r, state.index))
                                        )(row)}
                                    />
                                ))}
                                {extra?.(row)}
                            </>
                        ),
                    },
                ]}
            />
        ) : null;

    return {
        open: (rows: T[]) => rows.length > 0 && setState({ rows, index: 0 }),
        close: () => setState(null),
        element,
    };
}

/**
 * One server action for each selected row, one after the other (each with its own idempotency key); stops at the
 * first refusal (its error opens in the dialog). `onDone` runs after the last success.
 */
export function postEach<T>(
    items: T[],
    request: (item: T) => {
        url: string;
        data: Record<string, unknown>;
        key: string;
    },
    callbacks: {
        onError: (errors: Record<string, string>) => void;
        onDone: () => void;
        onFinish?: () => void;
    },
): void {
    const step = (index: number) => {
        if (index >= items.length) {
            callbacks.onDone();
            callbacks.onFinish?.();

            return;
        }
        const { url, data, key } = request(items[index]);
        router.post(url, data as never, {
            preserveScroll: true,
            preserveState: true,
            headers: { 'X-Idempotency-Key': key },
            onSuccess: (page) => {
                // A domain refusal comes back as a redirect with flash.error (shown by the page's message dialog).
                if (
                    (page.props as { flash?: { error?: string | null } }).flash
                        ?.error
                ) {
                    callbacks.onFinish?.();

                    return;
                }
                step(index + 1);
            },
            onError: (errors) => {
                callbacks.onError(errors);
                callbacks.onFinish?.();
            },
            onNetworkError: () => {
                callbacks.onFinish?.();

                return true;
            },
        });
    };
    step(0);
}

/** Visit the current page with merged query parameters (server filters / pagination). */
export function visitWith(path: string, params: Record<string, unknown>): void {
    const clean: Record<string, string | string[]> = {};
    for (const [key, value] of Object.entries(params)) {
        if (
            value === null ||
            value === undefined ||
            value === '' ||
            value === false
        ) {
            continue;
        }
        if (Array.isArray(value)) {
            clean[key] = value.map(String);
            continue;
        }
        clean[key] =
            value === true
                ? '1'
                : typeof value === 'object'
                  ? JSON.stringify(value)
                  : String(value as string | number);
    }
    router.get(path, clean, { preserveScroll: true, preserveState: true });
}
