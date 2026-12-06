import { Head, router, usePage } from "@inertiajs/react";
import {
    BookOpen,
    Building2,
    CalendarDays,
    CalendarRange,
    CircleDot,
    ClipboardList,
    LayoutDashboard,
    Printer,
    RefreshCw,
    SlidersHorizontal,
    ChartPie,
    ClipboardPen,
    Eye,
    FileChartColumn,
    Megaphone,
    FileCog,
    GraduationCap,
    Layers,
    Link2,
    MessageCircleQuestion,
    PencilLine,
    Percent,
    Rows3,
    Save,
    ScrollText,
    ShieldCheck,
    UserCog,
    UsersRound,
    X,
    type LucideIcon,
} from "lucide-react";
import { useMemo, useRef, type ReactNode } from "react";
import {
    TableColumnsContext,
    orderedGroups,
    selectionGroup,
    useAttendanceZoom,
    useHomeFilterSpecs,
    zoomGroup,
} from "@/components/attendance/attendance-chrome";
import { type DayTotalRow } from "@/components/attendance/day-board";
import {
    SystemSidePanel,
    printGradingData,
    useGradingColumns,
    usePrintData,
    type PanelGroup,
} from "@/components/grading/grading-chrome";
import type { FilterSpec } from "@/components/sis/ribbon-filter";
import type { IconTone } from "@/components/attendance/attendance-chrome";
import { sisListPageClass } from "@/components/sis/page-theme";
import {
    useRegisterPageRibbon,
    type PageRibbonCommand,
    type PageRibbonGroup,
} from "@/components/sis/page-ribbon-context";
import { useRegisterPageTitlebarHome } from "@/components/sis/page-titlebar-home-context";
import {
    SideStrip,
    useRailTitlebarToggle,
    useShellPanels,
} from "@/components/sis/shell-panels";
import { t } from "@/i18n";

/** The «النتائج» sections, in the board's order (/results), each with its own icon and colour. */
export type ResultsSection =
    | "entry"
    | "links"
    | "teachers"
    | "students"
    | "permissions"
    | "appeals"
    | "card"
    | "teacher-view"
    | "subjects"
    | "results"
    | "reports"
    | "publish";

const SECTIONS: Array<{
    key: ResultsSection;
    href: string;
    icon: LucideIcon;
    tone: IconTone;
}> = [
    {
        key: "entry",
        href: "/results/entry-window",
        icon: ClipboardPen,
        tone: "ok",
    },
    { key: "links", href: "/results/links", icon: Link2, tone: "education" },
    {
        key: "teachers",
        href: "/results/teacher-access",
        icon: UserCog,
        tone: "amber",
    },
    {
        key: "students",
        href: "/results/student-view",
        icon: GraduationCap,
        tone: "sky",
    },
    {
        key: "permissions",
        href: "/results/teacher-permissions",
        icon: ShieldCheck,
        tone: "rose",
    },
    {
        key: "appeals",
        href: "/results/appeals",
        icon: MessageCircleQuestion,
        tone: "growth",
    },
    {
        key: "card",
        href: "/results/card-settings",
        icon: FileCog,
        tone: "authority",
    },
    {
        key: "teacher-view",
        href: "/results/teacher-view",
        icon: Eye,
        tone: "warning",
    },
    {
        key: "subjects",
        href: "/results/entry-progress",
        icon: ChartPie,
        tone: "forest",
    },
    {
        key: "results",
        href: "/results/sheet",
        icon: ScrollText,
        tone: "danger",
    },
    {
        key: "reports",
        href: "/results/reports",
        icon: FileChartColumn,
        tone: "steel",
    },
    // «نشر النتائج للطلاب» from «نظام الدرجات» (DEC-077 phase 4).
    {
        key: "publish",
        href: "/results/grading-publications",
        icon: Megaphone,
        tone: "education",
    },
];

type ResultsShell = {
    date: string;
    today: string;
    weekday: number;
    totals: {
        classes: number;
        sections: number;
        students: number;
        published: number;
    };
    counts: Partial<Record<ResultsSection, number>>;
};

/** The section's label: the board's wording. */
export function sectionLabel(key: ResultsSection): string {
    const b = t().results.board;

    return {
        entry: b.entry,
        links: b.links,
        teachers: b.teachers,
        students: b.students,
        permissions: b.permissions,
        appeals: b.appeals,
        card: b.card,
        "teacher-view": b.teacherView,
        subjects: b.subjects,
        results: b.results,
        reports: b.reports,
        publish: b.publish,
    }[key];
}

/** The rail of the «النتائج» sections — the attendance rail (same markup and classes). */
function ResultsRail({ current }: { current: ResultsSection | null }) {
    const collapsed = useShellPanels().isHidden("rail");
    useRailTitlebarToggle();
    const counts =
        usePage<{ resultsShell?: ResultsShell | null }>().props.resultsShell
            ?.counts ?? {};

    return (
        <nav
            className={`sis-att-board__rail sis-rail-card${collapsed ? " sis-att-board__rail--collapsed" : ""}`}
            aria-label={t().modules.results}
        >
            <div className="sis-rail-card__list">
                {SECTIONS.map((item) => {
                    const label = sectionLabel(item.key);
                    const count = counts[item.key] ?? 0;

                    return (
                        <button
                            key={item.key}
                            type="button"
                            className="sis-rail-row"
                            title={`${label}: ${count}`}
                            aria-current={
                                item.key === current ? "page" : undefined
                            }
                            onClick={() =>
                                item.key !== current && router.visit(item.href)
                            }
                        >
                            <item.icon
                                className={`sis-att-tone sis-att-tone--${item.tone} size-4 shrink-0`}
                                aria-hidden
                            />
                            <span className="sis-rail-row__label">{label}</span>
                            <span
                                className="sis-rail-row__count"
                                dir="ltr"
                                aria-label={`${label}: ${count}`}
                            >
                                {count > 999 ? "999+" : count}
                            </span>
                        </button>
                    );
                })}
            </div>
        </nav>
    );
}

/** The totals card: the year's results summary (sections published, classes, sections, students). */
function resultsRows(totals: ResultsShell["totals"]): DayTotalRow[] {
    const s = t().results.shell;

    return [
        {
            id: "published",
            label: s.published,
            value: `${totals.published} / ${totals.sections}`,
            icon: Percent,
            tone: "ok",
            main: true,
        },
        {
            id: "classes",
            label: s.classes,
            value: totals.classes,
            icon: Layers,
            tone: "education",
        },
        {
            id: "sections",
            label: s.sections,
            value: totals.sections,
            icon: Rows3,
            tone: "sky",
        },
        {
            id: "students",
            label: s.students,
            value: totals.students,
            icon: UsersRound,
            tone: "forest",
        },
    ];
}

/** A filter of the page (`useAttendanceHomeFilters`) as a side-panel group: one chip per choice, as «نظام الدرجات». */
const SPEC_LOOK: Record<string, { icon: LucideIcon; tone: string }> = {
    year: { icon: CalendarRange, tone: "authority" },
    view: { icon: Eye, tone: "sky" },
    term: { icon: CalendarDays, tone: "education" },
    period: { icon: CalendarDays, tone: "education" },
    type: { icon: ClipboardList, tone: "growth" },
    branch: { icon: Building2, tone: "forest" },
    department: { icon: Layers, tone: "education" },
    class: { icon: Layers, tone: "education" },
    section: { icon: Rows3, tone: "sky" },
    subject: { icon: BookOpen, tone: "forest" },
    status: { icon: CircleDot, tone: "rose" },
};

function specGroup(spec: FilterSpec): PanelGroup {
    const look = SPEC_LOOK[spec.key] ?? { icon: SlidersHorizontal, tone: "steel" };
    if (spec.type === "single") {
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
 * Page shell of every «النتائج» page (owner's request, 2026-12-06: the side bar of «نظام الدرجات» — its work and
 * order): the side panel with the page's filters as chips (the same filters stay in «الرئيسية»), the page's own
 * groups, the columns of its tables (show / hide) and the results summary; the page; the rail of the sections.
 * «طباعة البيانات» prints the page's tables as shown. Without the server's summary only the page shows.
 */
export function ResultsPage({
    title,
    current,
    children,
    panel = [],
}: {
    title: string;
    current: ResultsSection | null;
    children: ReactNode;
    /** The page's own side-panel groups (the sheet's «المكوّنات»). */
    panel?: PanelGroup[];
}) {
    const shell = usePage<{ resultsShell?: ResultsShell | null }>().props
        .resultsShell;
    const panels = useShellPanels();
    const hideSide = panels.isHidden("calendar") && panels.isHidden("totals");
    useRegisterPageTitlebarHome(
        useMemo(() => ({ href: "/results", ariaLabel: t().overview.back }), []),
    );
    const filters = useHomeFilterSpecs();
    const columns = useGradingColumns();
    const groups = useMemo(() => {
        // A page group stands for the filter of the same key (the sheet's «المكوّنات» with its counts).
        const own = new Set(panel.map((group) => group.id));

        return [
            ...filters.specs.filter((spec) => !own.has(spec.key)).map(specGroup),
            ...panel,
            ...columns.groups,
        ];
    }, [filters, panel, columns.groups]);
    const printing = usePrintData(title, groups, columns.sources);

    return (
        <TableColumnsContext.Provider value={columns.api}>
            <Head title={title} />
            <div
                className={sisListPageClass({
                    hiddenScroll: true,
                    flush: true,
                })}
                dir="rtl"
                lang="ar"
            >
                <div className="sis-admission-page-body">
                    {shell ? (
                        <div
                            className={`sis-att-shell${panels.isHidden("rail") ? " sis-att-shell--rail-collapsed" : ""}${hideSide ? " sis-att-shell--side-collapsed" : ""}`}
                        >
                            <aside
                                className="sis-att-board__side"
                                aria-label={t().results.shell.side}
                            >
                                {hideSide ? (
                                    <SideStrip />
                                ) : (
                                    <SystemSidePanel
                                        groups={groups}
                                        fallback={{
                                            id: "sections",
                                            title: t().modules.results,
                                            icon: LayoutDashboard,
                                            tone: "authority",
                                            items: SECTIONS.map((s) => ({
                                                key: s.key,
                                                label: sectionLabel(s.key),
                                                active: s.key === current,
                                                onSelect: () => s.key !== current && router.visit(s.href),
                                            })),
                                        }}
                                        totals={{
                                            title: t().results.shell.summary,
                                            rows: resultsRows(shell.totals),
                                        }}
                                    />
                                )}
                            </aside>
                            <div className="sis-att-shell__main">
                                {children}
                            </div>
                            <ResultsRail current={current} />
                        </div>
                    ) : (
                        children
                    )}
                </div>
            </div>
            {printing}
        </TableColumnsContext.Provider>
    );
}

/** The in-table editing of a page: whether it is on, how it starts on the selected rows, saves and cancels. */
export type ResultsInlineEdit<T> = {
    active: boolean;
    /** null = nothing of this table is edited here (the reason in `readOnlyTitle`). */
    start: ((rows: T[]) => void) | null;
    save: () => void;
    cancel: () => void;
};

/**
 * «المحدد» of every «النتائج» page (owner's request, 2026-11-30): «عرض», «تحرير» — the selected rows' cells become
 * editable in the table, then «حفظ» / «إلغاء» — and «تعديل» — the same rows in the page's window. Both end in the
 * page's own save (its checks and requests), so neither path bypasses them.
 */
export function resultsSelectionGroup<T>(
    id: string,
    targets: T[],
    onView: (rows: T[]) => void,
    options: {
        inline: ResultsInlineEdit<T>;
        modify: ((rows: T[]) => void) | null;
        readOnlyTitle?: string;
        editLabel?: string;
        modifyLabel?: string;
        extra?: PageRibbonCommand[];
    },
): PageRibbonGroup {
    const e = t().results.editing;
    const c = t().attendanceSystem.chrome;
    const { inline, modify } = options;
    const none = targets.length === 0;
    const base = selectionGroup(id, targets, onView, inline.start, {
        editLabel: options.editLabel ?? e.edit,
        editTitle:
            inline.start === null
                ? (options.readOnlyTitle ?? c.readOnly)
                : e.editTitle,
    });
    const [view, edit] = base.commands ?? [];
    const editing: PageRibbonCommand = inline.active
        ? {
              ...edit,
              disabled: false,
              pressed: true,
              title: e.editingTitle,
              onSelect: inline.save,
          }
        : edit;
    const modifyCommand: PageRibbonCommand = {
        id: `${id}-modify`,
        label: options.modifyLabel ?? e.modify,
        icon: PencilLine,
        iconTone: "education",
        disabled: none || modify === null || inline.active,
        title: none
            ? c.needsSelection
            : modify === null
              ? (options.readOnlyTitle ?? c.readOnly)
              : e.modifyTitle,
        onSelect: () => !none && !inline.active && modify?.(targets),
    };
    const inlineCommands: PageRibbonCommand[] = inline.active
        ? [
              {
                  id: `${id}-inline-save`,
                  label: e.save,
                  icon: Save,
                  iconTone: "ok",
                  title: e.saveTitle,
                  onSelect: inline.save,
              },
              {
                  id: `${id}-inline-cancel`,
                  label: e.cancel,
                  icon: X,
                  iconTone: "danger",
                  title: e.cancelTitle,
                  onSelect: inline.cancel,
              },
          ]
        : [];

    return {
        ...base,
        commands: [
            view,
            editing,
            modifyCommand,
            ...inlineCommands,
            ...(options.extra ?? []),
        ],
    };
}

/** Keeps the table's row click / double-click / Enter from acting while a cell's control is used. */
const keepInCell = {
    onClick: (event: { stopPropagation: () => void }) =>
        event.stopPropagation(),
    onDoubleClick: (event: { stopPropagation: () => void }) =>
        event.stopPropagation(),
    onKeyDown: (event: { stopPropagation: () => void }) =>
        event.stopPropagation(),
};

/** An editable cell (text / number / date) — the attendance sheet's in-cell input. */
export function ResultsCellInput({
    value,
    onChange,
    label,
    type = "text",
    width,
}: {
    value: string;
    onChange: (value: string) => void;
    label: string;
    type?: "text" | "number" | "date";
    width?: string;
}) {
    return (
        <input
            type={type}
            dir={type === "text" ? undefined : "ltr"}
            className="sis-att-cell-input"
            style={width ? { width } : undefined}
            aria-label={label}
            value={value}
            onChange={(event) => onChange(event.target.value)}
            {...keepInCell}
        />
    );
}

/** An editable cell with a list of choices — the same in-cell control. */
export function ResultsCellSelect({
    value,
    onChange,
    label,
    options,
}: {
    value: string;
    onChange: (value: string) => void;
    label: string;
    options: Array<{ value: string; label: string }>;
}) {
    return (
        <select
            className="sis-att-cell-input"
            aria-label={label}
            value={value}
            onChange={(event) => onChange(event.target.value)}
            {...keepInCell}
        >
            {options.map((option) => (
                <option key={option.value} value={option.value}>
                    {option.label}
                </option>
            ))}
        </select>
    );
}

/** «تحرير» — as `useAttendanceEditRibbon`: the page's own groups, the tables' zoom, then the results sections. */
export function useResultsEditRibbon(
    current: ResultsSection | null,
    pageGroups: PageRibbonGroup[],
): void {
    const zoom = useAttendanceZoom();
    const sectionCommands = (prefix: string): PageRibbonCommand[] =>
        SECTIONS.map((s): PageRibbonCommand => ({
            id: `${prefix}-${s.key}`,
            label: sectionLabel(s.key),
            icon: s.icon,
            iconTone: s.tone,
            pressed: s.key === current,
            onSelect: () =>
                s.key === current ? undefined : router.visit(s.href),
        }));
    const groups = useMemo((): PageRibbonGroup[] => {
        const sections: PageRibbonGroup = {
            id: "results-sections",
            label: t().modules.results,
            commands: sectionCommands("results-section"),
            // As «نظام الدرجات»: one folded box opening the sections under it (owner's request, 2026-12-06).
            folded: true,
        };

        return [...orderedGroups(pageGroups), zoomGroup(zoom), sections];
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [current, pageGroups, zoom]);
    useRegisterPageRibbon("edit", groups);

    // «الصفحة الرئيسية», «ملف», «أدوات», «قوائم» active on every «النتائج» page (owner's request, 2026-12-06) — as
    // «نظام الدرجات»: the page's filters (registered by the page) beside the sections and «طباعة البيانات».
    const g = t().grading.common;
    const printData: PageRibbonCommand = {
        id: "results-print-data",
        label: g.printData,
        icon: Printer,
        iconTone: "steel",
        title: g.printDataHelp,
        onSelect: printGradingData,
    };
    const refresh: PageRibbonCommand = {
        id: "results-refresh",
        label: g.refresh,
        icon: RefreshCw,
        iconTone: "sky",
        onSelect: () => router.reload(),
    };
    const home = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: "results-home-sections",
                label: t().modules.results,
                commands: sectionCommands("results-home"),
                folded: true,
            },
            { id: "results-home-actions", label: g.actions, commands: [refresh, printData] },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [current],
    );
    useRegisterPageRibbon("home", home);
    const file = useMemo(
        (): PageRibbonGroup[] => [{ id: "results-file-print", label: g.print, commands: [printData] }],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [],
    );
    useRegisterPageRibbon("file", file);
    const tools = useMemo(
        (): PageRibbonGroup[] => [{ id: "results-tools", label: g.actions, commands: [refresh, printData] }],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [],
    );
    useRegisterPageRibbon("tools", tools);
    const lists = useMemo(
        (): PageRibbonGroup[] => [{ id: "results-lists", label: g.lists, commands: sectionCommands("results-list") }],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [current],
    );
    useRegisterPageRibbon("lists", lists);
}

/**
 * The stored settings of a «النتائج» page (owner's request, 2026-12-01: «احفظها») — per school and academic year,
 * read from the shared `resultsSettings` prop and saved on every change (results.finalize; each version kept). A save
 * is sent only when the settings differ from the last stored ones, so reloading after a save never loops.
 */
export function useStoredResultsSettings(page: string) {
    const stored =
        usePage<{
            resultsSettings?: {
                settings: Record<string, unknown>;
                version: number;
            } | null;
        }>().props.resultsSettings ?? null;
    const last = useRef(JSON.stringify(stored?.settings ?? null));
    const version = useRef<number | null>(stored?.version ?? null);
    version.current = stored?.version ?? version.current;

    const save = (settings: Record<string, unknown>) => {
        const body = JSON.stringify(settings);
        if (body === last.current) {
            return;
        }
        last.current = body;
        router.post(
            `/results/settings/${page}`,
            { settings: settings as never, version: version.current },
            {
                preserveScroll: true,
                preserveState: true,
                only: ["resultsSettings", "flash"],
                headers: {
                    "X-Idempotency-Key":
                        typeof crypto !== "undefined" && "randomUUID" in crypto
                            ? `results-settings-${crypto.randomUUID()}`
                            : `results-settings-${Date.now()}-${Math.random().toString(16).slice(2)}`,
                },
                onError: () => {
                    last.current = "";
                },
            },
        );
    };

    return { stored: stored?.settings ?? null, save };
}
