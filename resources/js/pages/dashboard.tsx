import { Head, Link, usePage } from '@inertiajs/react';
import { ScrollText } from 'lucide-react';
import { useMemo, useState, type CSSProperties } from 'react';
import AppLayout from '@/layouts/app-layout';
import { sisListPageClass } from '@/components/sis/page-theme';
import { useRegisterPageTitlebarSearch } from '@/components/sis/page-titlebar-search-context';
import { getSisModuleNavItems, type SisModuleNavItem } from '@/nav/sis-module-nav';
import { t } from '@/i18n';

/**
 * «لوحة التحكم» (owner's request, 2026-12-18): laid out like a module's overview («/students/overview») — same page
 * shell, same cards, five to a row, scrolling with a hidden scrollbar — and each card drawn as «/exams» draws its
 * sections: the bare icon in the card's own colour, which also tints the card and its edge. The colours are the
 * «/exams» cards' tokens, one per card in turn.
 */
const CARD_COLORS = [
    'var(--sis-admission-status-0)',
    'var(--sis-admission-status-4)',
    'var(--sis-admission-status-5)',
    'var(--sis-admission-status-1)',
    'var(--sis-admission-status-6)',
    'var(--sis-admission-status-7)',
    'var(--sis-curriculum-chrome)',
    'var(--sis-steel)',
] as const;

/** The overview's tone classes (its defaults under the card's own colour), in turn — as «/exams». */
const CARD_TONES = ['submitted', 'interview', 'waitlisted', 'transfer', 'under-review', 'vocational', 'rejected'] as const;

/** The «/exams» bare icon: no filled circle, the icon alone in the card's colour. */
const BARE_ICON: CSSProperties = {
    background: 'transparent',
    boxShadow: 'none',
    color: 'var(--card-hue, var(--follow-up-tone))',
    width: '3rem',
    height: '3rem',
};

function normalizeSearch(value: string): string {
    return value.trim().toLocaleLowerCase('ar');
}

function tileMatchesQuery(item: SisModuleNavItem, query: string): boolean {
    if (query === '') {
        return true;
    }

    const needle = normalizeSearch(query);

    return normalizeSearch(item.title).includes(needle) || normalizeSearch(item.href).includes(needle);
}

/** Must render inside AppLayout so titlebar search context is an ancestor. */
function DashboardWorkspace() {
    const i18n = t();
    const [searchQuery, setSearchQuery] = useState('');
    // R-09 (EXAMIS): a portal-only account (student / guardian) gets «نتائجي» instead of the staff modules.
    const portalOnly = usePage<{ portalNav?: { portalOnly?: boolean } }>().props.portalNav?.portalOnly === true;
    const allTiles = useMemo<SisModuleNavItem[]>(
        () =>
            portalOnly
                ? [{ title: i18n.portalResults.title, href: '/portal/results', icon: ScrollText, disabled: true }]
                : getSisModuleNavItems().filter((item) => !item.sidebarOnly && !item.noDashboardTile),
        [portalOnly, i18n.portalResults.title],
    );

    const titlebarSearch = useMemo(
        () => ({
            committedQuery: searchQuery,
            label: i18n.dashboard.searchAria,
            placeholder: i18n.dashboard.search,
            onDraftChange: (query: string) => {
                setSearchQuery(query);
            },
            onCommit: (query: string) => {
                setSearchQuery(query);
            },
        }),
        [i18n.dashboard.search, i18n.dashboard.searchAria, searchQuery],
    );

    useRegisterPageTitlebarSearch(titlebarSearch);

    const tiles = useMemo(() => allTiles.filter((item) => tileMatchesQuery(item, searchQuery)), [allTiles, searchQuery]);

    return (
        <div className={sisListPageClass({ extra: 'sis-follow-up-page sis-dashboard-overview', hiddenScroll: true })} dir="rtl" lang="ar">
            <div className="sis-follow-up-overview">
                <h1 className="sr-only">{i18n.dashboard.searchAria}</h1>
                <section aria-label="وحدات النظام" className="sis-follow-up-overview__stage">
                    <div className="sis-follow-up-overview__inner">
                        {tiles.length === 0 ? (
                            <p className="sis-dashboard-launch__empty" role="status">
                                {i18n.dashboard.emptySearch}
                            </p>
                        ) : (
                            <div className="sis-follow-up-cards">
                                {tiles.map((item, index) => {
                                    const Icon = item.icon;
                                    const color = CARD_COLORS[index % CARD_COLORS.length];
                                    const className = `sis-follow-up-card sis-follow-up-tone--${CARD_TONES[index % CARD_TONES.length]}`;
                                    // Its own colour feeds the card's background, edge and icon (the overview's --card-* rules).
                                    const style = { '--card-hue': color, '--card-fill': color } as CSSProperties;
                                    const body = (
                                        <>
                                            <span className="sis-follow-up-card__avatar" aria-hidden style={BARE_ICON}>
                                                <Icon className="size-10" strokeWidth={1.75} />
                                            </span>
                                            <span className="sis-follow-up-card__label">{item.title}</span>
                                        </>
                                    );

                                    // Name and icon only when the module's page was removed: the card opens nothing.
                                    return item.disabled ? (
                                        <div
                                            key={item.href}
                                            className={className}
                                            style={{ ...style, cursor: 'default' }}
                                            role="group"
                                            aria-label={item.title}
                                            aria-disabled="true"
                                        >
                                            {body}
                                        </div>
                                    ) : (
                                        <Link key={item.href} href={item.href} prefetch className={className} style={style}>
                                            {body}
                                        </Link>
                                    );
                                })}
                            </div>
                        )}
                    </div>
                </section>
            </div>
        </div>
    );
}

export default function Dashboard() {
    return (
        <AppLayout breadcrumbs={[]}>
            <Head title="Student Information System" />
            <DashboardWorkspace />
        </AppLayout>
    );
}
