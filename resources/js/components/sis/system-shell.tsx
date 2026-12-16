import { router } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode, RefObject } from 'react';
import { RailFoldToggle, useShellPanels } from '@/components/sis/shell-panels';

/**
 * The page shell of «نظام الدرجات» as one source (owner's request, 2026-12-12): the side column («التصفية»), the page,
 * and the rail — for «نظام الدرجات» itself and the base-data pages (القبول، الطلاب، التسجيل، الفروع والاختصاصات،
 * الصف والشعب، المواد، المناهج، المعلمون، الغرف الدراسية، الجدول الدراسي). Same markup, same classes (app.css
 * `sis-att-shell`), same folding (`useShellPanels`); what the columns hold is each page's own.
 */

/** One entry of the rail: a view of the page (its icon, name and count) and how to open it. */
export type SystemRailItem = {
    key: string;
    label: string;
    icon: LucideIcon;
    /** A `sis-att-tone--*` name (the rail draws icons in its text colour; kept for the markup «نظام الدرجات» had). */
    tone?: string;
    /** Absent for a view that has no count of its own. */
    count?: number | string;
    /** Where pressing it goes (an Inertia visit) … */
    href?: string;
    /** … or what it does on the page itself (e.g. the ribbon's own filter handler, keeping the other filters). */
    onSelect?: () => void;
};

/** Hover prefetch as Inertia's own `<Link prefetch>`: after a short pause (a pointer passing over does not fetch), 30 s cache. */
let prefetchTimer: ReturnType<typeof setTimeout> | undefined;
function prefetchSoon(href: string, data?: Record<string, string>): void {
    clearTimeout(prefetchTimer);
    prefetchTimer = setTimeout(() => router.prefetch(href, { method: 'get', ...(data ? { data } : {}) }, { cacheFor: '30s' }), 75);
}
function cancelPrefetch(): void {
    clearTimeout(prefetchTimer);
}

/**
 * The same hover/focus prefetch for a rail button drawn by its own page («الإجازات», «الحضور»). `data` must be what the
 * click sends, so the click finds the prefetched page. Nothing for the current view.
 */
export function railPrefetch(href: string, isCurrent: boolean, data?: Record<string, string>) {
    if (isCurrent) {
        return {};
    }

    return { onMouseEnter: () => prefetchSoon(href, data), onFocus: () => prefetchSoon(href, data), onMouseLeave: cancelPrefetch };
}

/** The rail (the dark column of «نظام الدرجات»): the page's views in order, the current one marked, each with its count. */
export function SystemRail({ label, items, current }: { label: string; items: SystemRailItem[]; current: string | null }) {
    const panels = useShellPanels();
    const collapsed = panels.isHidden('rail');

    return (
        <nav className={`sis-att-board__rail sis-rail-card${collapsed ? ' sis-att-board__rail--collapsed' : ''}`} aria-label={label}>
            <RailFoldToggle />
            <div className="sis-rail-card__list">
                {items.map((item) => {
                    const count = typeof item.count === 'number' ? item.count.toLocaleString('en-US') : item.count;
                    const isCurrent = item.key === current;

                    return (
                        <button
                            key={item.key}
                            type="button"
                            className="sis-rail-row"
                            title={count === undefined ? item.label : `${item.label}: ${count}`}
                            aria-current={isCurrent ? 'page' : undefined}
                            // 18-page-speed.mdc §3.1 (PP-012): a view with its own address is fetched on hover/focus, so the
                            // click renders from the prefetch cache (prefetches are marked in the security audit).
                            {...(item.href && !item.onSelect ? railPrefetch(item.href, isCurrent) : {})}
                            onClick={() => {
                                if (isCurrent) {
                                    return;
                                }
                                if (item.onSelect) {
                                    item.onSelect();
                                } else if (item.href) {
                                    router.visit(item.href);
                                }
                            }}
                        >
                            <item.icon className={`sis-att-tone${item.tone ? ` sis-att-tone--${item.tone}` : ''} size-4 shrink-0`} aria-hidden />
                            <span className="sis-rail-row__label">{item.label}</span>
                            {count !== undefined ? (
                                <span className="sis-rail-row__count" dir="ltr">
                                    {count}
                                </span>
                            ) : null}
                        </button>
                    );
                })}
            </div>
        </nav>
    );
}

/**
 * The three columns: the side column (its open panel, or the thin strip when folded), the page, and the rail. The
 * caller builds the side column's two states (`panel`, `strip`), so this layout depends on no system of its own.
 */
export function SystemShellLayout({
    sideLabel,
    panel,
    strip,
    rail,
    children,
    className,
    mainRef,
}: {
    sideLabel: string;
    panel: ReactNode;
    strip: ReactNode;
    rail: ReactNode;
    children: ReactNode;
    /** Extra classes of the shell (the base-data pages mark theirs). */
    className?: string;
    /** The middle column (the base-data pages read their tables' columns from it). */
    mainRef?: RefObject<HTMLDivElement | null>;
}) {
    const panels = useShellPanels();
    const hideSide = panels.isHidden('calendar') && panels.isHidden('totals');

    return (
        <div className={`sis-att-shell${className ? ` ${className}` : ''}${panels.isHidden('rail') ? ' sis-att-shell--rail-collapsed' : ''}${hideSide ? ' sis-att-shell--side-collapsed' : ''}`}>
            <aside className="sis-att-board__side" aria-label={sideLabel}>
                {hideSide ? strip : panel}
            </aside>
            <div className="sis-att-shell__main" ref={mainRef}>
                {children}
            </div>
            {rail}
        </div>
    );
}
