import { useRef, type ReactNode } from 'react';
import { SideFoldStrip, specGroup, SystemSidePanel, useSmoothWindowScroll, type PanelGroup, type YearRow } from '@/components/grading/grading-chrome';
import { usePageTableColumns } from '@/components/sis/page-table-columns';
import type { FilterSpec } from '@/components/sis/ribbon-filter';
import { SystemRail, SystemShellLayout, type SystemRailItem } from '@/components/sis/system-shell';
import { t } from '@/i18n';

/**
 * A ribbon filter as a side card: a single choice whose «all» option is blank (value '') is labelled in the ribbon by
 * its placeholder («الجنس», «التسجيل» …). On the card that short word is the title (the ribbon's long label —
 * «تصفية حسب …» — does not fit a card head), and the blank option reads «الكل». The ribbon keeps its own labels.
 */
function panelSpec(spec: FilterSpec): FilterSpec {
    if (spec.type !== 'single') {
        return spec;
    }
    const blank = spec.options.find((option) => option.value === '');
    if (blank === undefined) {
        return spec;
    }

    return { ...spec, label: blank.label, options: spec.options.map((option) => (option.value === '' ? { ...option, label: t().grading.common.all } : option)) };
}

/**
 * The «نظام الدرجات» columns on a base-data page (owner's request, 2026-12-12): the rail lists the page's own views
 * (the same cards as its overview page), the side column shows the page's own filters — the very `FilterSpec`s its
 * ribbon draws, so a filter is defined once and both places follow it. Layout and look: system-shell.tsx.
 */
export function PageSystemShell({
    railLabel,
    rail,
    current,
    filters,
    groups = [],
    years = [],
    clear,
    children,
}: {
    railLabel: string;
    rail: SystemRailItem[];
    current: string | null;
    /** The page's ribbon filters, shown as side-panel cards (the year first, then the rest in the panel's order). */
    filters: FilterSpec[];
    /** Cards of the page's own beside its filters. */
    groups?: PanelGroup[];
    years?: YearRow[];
    /** «إلغاء التصفية» of the page's own filters (see SystemSidePanel). */
    clear?: { active: boolean; onClear: () => void };
    children: ReactNode;
}) {
    const mainRef = useRef<HTMLDivElement>(null);
    // «إظهار الأعمدة» of the tables the page shows (owner's request, 2026-12-12), after its filters.
    const columns = usePageTableColumns(mainRef);
    // The «نظام الدرجات» glide (owner: «سموث جدا جدا»): the side column, the rail and the page's own scrolling boxes.
    useSmoothWindowScroll();
    const panel = [...filters.map((spec) => specGroup(panelSpec(spec), years)), ...groups, ...columns];

    return (
        <SystemShellLayout
            // `sis-grading-smooth`: the area the glide serves; `sis-att-shell--page`: the side column to the page's foot.
            className="sis-att-shell--page sis-grading-smooth"
            mainRef={mainRef}
            sideLabel={t().grading.panel.title}
            strip={<SideFoldStrip groups={panel} />}
            panel={<SystemSidePanel groups={panel} fallback={null} totals={null} clear={clear} />}
            rail={<SystemRail label={railLabel} items={rail} current={current} />}
        >
            {children}
        </SystemShellLayout>
    );
}
