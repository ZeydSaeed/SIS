import { Head, router, usePage } from '@inertiajs/react';
import { Printer, RefreshCw, type LucideIcon } from 'lucide-react';
import { useMemo, useRef, type ReactNode } from 'react';
import {
    TableColumnsContext,
    TableSizingContext,
    orderedGroups,
    useAttendanceZoom,
    useHomeFilterSpecs,
    zoomGroup,
    type IconTone,
} from '@/components/attendance/attendance-chrome';
import {
    SideFoldStrip,
    SystemSidePanel,
    printGradingData,
    specGroup,
    useGradingColumns,
    useSmoothWindowScroll,
    usePrintData,
    type PanelGroup,
    type YearRow,
} from '@/components/grading/grading-chrome';
import { sisListPageClass } from '@/components/sis/page-theme';
import { useRegisterPageRibbon, type PageRibbonCommand, type PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import { useRegisterPageTitlebarHome } from '@/components/sis/page-titlebar-home-context';
import { RailFoldToggle, useShellPanels } from '@/components/sis/shell-panels';
import { t } from '@/i18n';

/** One section of a system module: its page, its outline icon and colour, its rail count. */
export type ModuleSection = { key: string; label: string; href: string; icon: LucideIcon; tone: IconTone; count?: number };

/**
 * The rail of a module's sections — the «نظام الدرجات» / «النتائج» rail (same markup and classes, one source for the
 * modules made after them: «المستخدمون والصلاحيات», «اللجنة الامتحانية»).
 */
function ModuleRail({ label, sections, current }: { label: string; sections: ModuleSection[]; current: string | null }) {
    const collapsed = useShellPanels().isHidden('rail');

    return (
        <nav className={`sis-att-board__rail sis-rail-card${collapsed ? ' sis-att-board__rail--collapsed' : ''}`} aria-label={label}>
            <RailFoldToggle />
            <div className="sis-rail-card__list">
                {sections.map((item) => (
                    <button
                        key={item.key}
                        type="button"
                        className="sis-rail-row"
                        title={item.count === undefined ? item.label : `${item.label}: ${item.count}`}
                        aria-current={item.key === current ? 'page' : undefined}
                        onClick={() => item.key !== current && router.visit(item.href)}
                    >
                        <item.icon className={`sis-att-tone sis-att-tone--${item.tone} size-4 shrink-0`} aria-hidden />
                        <span className="sis-rail-row__label">{item.label}</span>
                        {item.count !== undefined ? (
                            <span className="sis-rail-row__count" dir="ltr">
                                {item.count.toLocaleString('en-US')}
                            </span>
                        ) : null}
                    </button>
                ))}
            </div>
        </nav>
    );
}

/**
 * Page shell of a system module laid out as «نظام الدرجات» (owner's request, 2026-12-09): the side panel (the page's
 * filters as chips, its own groups, the columns of its tables), the page, and the rail of the sections. «طباعة
 * البيانات» prints the page's tables as shown. Without `shown` (no server shell) only the page shows.
 */
export function SystemModulePage({
    title,
    homeHref,
    label,
    sections,
    current,
    shown = true,
    panel = [],
    children,
}: {
    title: string;
    /** The module's home (the title bar's «back»). */
    homeHref: string;
    /** The module's name (rail, side panel). */
    label: string;
    sections: ModuleSection[];
    current: string | null;
    shown?: boolean;
    panel?: PanelGroup[];
    children: ReactNode;
}) {
    const panels = useShellPanels();
    const hideSide = panels.isHidden('calendar') && panels.isHidden('totals');
    useRegisterPageTitlebarHome(useMemo(() => ({ href: homeHref, ariaLabel: t().overview.back }), [homeHref]));
    // «سموث جدا جدا» (as «نظام الدرجات»): every table and box glides up/down and right/left (Shift + wheel, touchpad).
    useSmoothWindowScroll();
    const filters = useHomeFilterSpecs();
    const years = (usePage().props as { academicYears?: YearRow[] }).academicYears ?? [];
    const columns = useGradingColumns();
    const groups = useMemo(() => {
        const own = new Set(panel.map((group) => group.id));

        return [...filters.specs.filter((spec) => !own.has(spec.key)).map((spec) => specGroup(spec, years)), ...panel, ...columns.groups];
    }, [filters, panel, columns.groups, years]);
    const printing = usePrintData(title, groups, columns.sources);

    return (
        <TableSizingContext.Provider value="content">
            <TableColumnsContext.Provider value={columns.api}>
                <Head title={title} />
                <div className={sisListPageClass({ hiddenScroll: true, flush: true })} dir="rtl" lang="ar" data-grading-page>
                    <div className="sis-admission-page-body">
                        {shown ? (
                            <div className={`sis-att-shell${panels.isHidden('rail') ? ' sis-att-shell--rail-collapsed' : ''}${hideSide ? ' sis-att-shell--side-collapsed' : ''}`}>
                                <aside className="sis-att-board__side" aria-label={label}>
                                    {hideSide ? <SideFoldStrip groups={groups} /> : <SystemSidePanel groups={groups} fallback={null} totals={null} />}
                                </aside>
                                <div className="sis-att-shell__main">{children}</div>
                                <ModuleRail label={label} sections={sections} current={current} />
                            </div>
                        ) : (
                            children
                        )}
                    </div>
                </div>
                {printing}
            </TableColumnsContext.Provider>
        </TableSizingContext.Provider>
    );
}

/**
 * Every ribbon tab of a system module page (the tab strip fully active, as «نظام الدرجات»): «تحرير» = the page's
 * groups + zoom + the sections; «الرئيسية» / «القوائم» = the sections; «إضافة» = what the page adds; «أدوات» = the
 * page's tools + refresh / print; «ملف» = print; «تقارير» = the page's reports.
 */
export function useSystemModuleRibbon(
    prefix: string,
    label: string,
    sections: ModuleSection[],
    current: string | null,
    page: { edit: PageRibbonGroup[]; add?: PageRibbonCommand[]; tools?: PageRibbonCommand[]; reports?: PageRibbonCommand[]; print?: () => void },
): void {
    const zoom = useAttendanceZoom();
    const g = t().grading.common;
    // The latest commands run on click; the ribbon re-registers only when what it shows changes.
    const latest = useRef(page);
    latest.current = page;
    const sig = (list: PageRibbonCommand[] | undefined) => (list ?? []).map((c) => `${c.id}|${c.label}|${c.disabled ?? ''}|${c.pressed ?? ''}|${c.count ?? ''}`).join(';');
    const stable = (list: PageRibbonCommand[] | undefined, slot: 'add' | 'tools' | 'reports'): PageRibbonCommand[] =>
        (list ?? []).map((c) => ({ ...c, onSelect: () => latest.current[slot]?.find((x) => x.id === c.id)?.onSelect() }));
    const sectionSig = sections.map((s) => `${s.key}:${s.count ?? ''}`).join(',');
    const sectionCommands = (p: string): PageRibbonCommand[] =>
        sections.map((s) => ({
            id: `${p}-${s.key}`,
            label: s.label,
            icon: s.icon,
            iconTone: s.tone,
            pressed: s.key === current,
            count: s.count,
            onSelect: () => (s.key === current ? undefined : router.visit(s.href)),
        }));
    const printData: PageRibbonCommand = {
        id: `${prefix}-print-data`,
        label: g.printData,
        icon: Printer,
        iconTone: 'steel',
        title: g.printDataHelp,
        onSelect: () => (latest.current.print ?? printGradingData)(),
    };
    const refresh: PageRibbonCommand = { id: `${prefix}-refresh`, label: g.refresh, icon: RefreshCw, iconTone: 'sky', onSelect: () => router.reload() };

    const edit = useMemo(
        (): PageRibbonGroup[] => [...orderedGroups(page.edit), zoomGroup(zoom), { id: `${prefix}-sections`, label, commands: sectionCommands(`${prefix}-section`), folded: true }],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [page.edit, zoom, current, sectionSig],
    );
    useRegisterPageRibbon('edit', edit);

    const home = useMemo(
        (): PageRibbonGroup[] => [
            { id: `${prefix}-home-sections`, label, commands: sectionCommands(`${prefix}-home`) },
            { id: `${prefix}-home-actions`, label: g.actions, commands: [refresh, printData] },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [current, sectionSig],
    );
    useRegisterPageRibbon('home', home);

    const addSig = sig(page.add);
    const add = useMemo(
        (): PageRibbonGroup[] => (page.add && page.add.length > 0 ? [{ id: `${prefix}-add`, label: g.add, commands: stable(page.add, 'add') }] : []),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [addSig],
    );
    useRegisterPageRibbon('add', add);

    const lists = useMemo(
        (): PageRibbonGroup[] => [{ id: `${prefix}-lists`, label: g.lists, commands: sectionCommands(`${prefix}-list`) }],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [current, sectionSig],
    );
    useRegisterPageRibbon('lists', lists);

    const toolsSig = sig(page.tools);
    const tools = useMemo(
        (): PageRibbonGroup[] => [
            ...(page.tools && page.tools.length > 0 ? [{ id: `${prefix}-tools-page`, label: g.tools, commands: stable(page.tools, 'tools') }] : []),
            { id: `${prefix}-tools`, label: g.actions, commands: [refresh, printData] },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [toolsSig],
    );
    useRegisterPageRibbon('tools', tools);

    const file = useMemo(
        (): PageRibbonGroup[] => [{ id: `${prefix}-file-print`, label: g.print, commands: [printData] }],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [],
    );
    useRegisterPageRibbon('file', file);

    const reportsSig = sig(page.reports);
    const reports = useMemo(
        (): PageRibbonGroup[] => (page.reports && page.reports.length > 0 ? [{ id: `${prefix}-reports`, label: g.reports, commands: stable(page.reports, 'reports') }] : []),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [reportsSig],
    );
    useRegisterPageRibbon('reports', reports);
}
