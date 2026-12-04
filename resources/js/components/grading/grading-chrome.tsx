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
    type LucideIcon,
} from 'lucide-react';
import { useMemo, useRef, type ReactNode } from 'react';
import {
    useAttendanceZoom,
    zoomGroup,
    type IconTone,
} from '@/components/attendance/attendance-chrome';
import { DaySideFrame, type DayTotalRow } from '@/components/attendance/day-board';
import { usePageError } from '@/components/sis/page-error-context';
import { sisListPageClass } from '@/components/sis/page-theme';
import {
    useRegisterPageRibbon,
    type PageRibbonCommand,
    type PageRibbonGroup,
} from '@/components/sis/page-ribbon-context';
import { useRegisterPageTitlebarHome } from '@/components/sis/page-titlebar-home-context';
import {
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

function goToDate(date: string): void {
    const params: Record<string, string> = {};
    new URLSearchParams(window.location.search).forEach((value, key) => {
        params[key] = value;
    });
    params.date = date;
    router.get(window.location.pathname, params, { preserveScroll: true, preserveState: true });
}

/**
 * Page shell of every «نظام الدرجات» page — the attendance / results layout (one source): side panel (day card,
 * calendar, the year's grading summary), the page, and the rail of the sections.
 */
export function GradingPage({ title, current, children }: { title: string; current: GradingSection; children: ReactNode }) {
    const shell = useGradingShell();
    const panels = useShellPanels();
    const hideSide = panels.isHidden('calendar') && panels.isHidden('totals');
    useRegisterPageTitlebarHome(useMemo(() => ({ href: '/exams', ariaLabel: t().overview.back }), []));

    return (
        <>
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
                                    <DaySideFrame
                                        date={shell.date}
                                        today={shell.today}
                                        weekday={shell.weekday}
                                        onGo={goToDate}
                                        rows={shellRows(shell.totals)}
                                        totalsTitle={t().grading.shell.summary}
                                    />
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
            { id: 'grading-sections', label: g.title, commands: sectionCommands(current, 'grading-section') },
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
        onSuccess: options.onSuccess,
    });
}

export const STATUS_TONE: Record<number, number> = { 1: 0, 2: 3, 3: 3, 4: 1, 5: 4 };
export const RESULT_TONE: Record<number, number> = { 1: 1, 2: 2, 3: 3, 4: 0, 5: 2 };
export const DECISION_TONE: Record<number, number> = { 1: 3, 2: 1, 3: 2, 4: 4 };

