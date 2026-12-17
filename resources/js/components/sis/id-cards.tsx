import { router, usePage } from '@inertiajs/react';
import { Eye, IdCard, LayoutGrid, Printer } from 'lucide-react';
import { useEffect, useLayoutEffect, useMemo, useRef, useState, type ReactNode, type RefObject } from 'react';
import { Pagination } from '@/components/attendance/attendance-chrome';
import AppLogo from '@/components/app-logo';
import type { PanelGroup, YearRow } from '@/components/grading/grading-chrome';
import { PageSystemShell } from '@/components/sis/page-system-shell';
import { useRegisterPageRibbon, type PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import type { FilterSpec } from '@/components/sis/ribbon-filter';
import type { SystemRailItem } from '@/components/sis/system-shell';
import { t } from '@/i18n';
import { printPageData } from '@/lib/print-page-data';
import { printSheet } from '@/lib/print-sheet';
import { SIS_RIBBON_LAYOUT_EVENT } from '@/lib/sis-ribbon-layout';

/**
 * «البطاقات التعريفية» (owner's requests, 2026-12-15/16): the teachers' and the students' ID cards, opened from the
 * list's «ملف» tab beside «طباعة البيانات», on a page of the app with the side bars of the lists (rail at the right,
 * filters at the left) and their glide. Printed from «ملف» › «طباعة البطاقات» only. As the owner's sample: white
 * paper, white cards in a black frame, labelled lines, and the link with «الرقم التعريفي» in a dashed frame to cut.
 * On paper: A4 portrait, even margins on the four sides, as many cards on each sheet as fit (two columns, a card
 * never split across sheets), no scrollbars (app.css `.sis-id-cards`).
 */

/** One card: its body (the holder's lines) and what goes in the frame to cut. */
export type IdCardItem = { id: number; body: ReactNode; code: string | null; codeLabel: string; muted?: boolean };

/** The paper of the printed cards: A4 portrait, 10 mm on every side. */
const CARDS_PAGE_CSS = '@page { size: A4 portrait; margin: 10mm; } html, body { overflow: visible !important; height: auto !important; }';

/**
 * The list page's «ملف» tab: «طباعة البيانات» (as on every page) and the cards page. A page that registers its own
 * «ملف» group loses the generic print box (title-bar-ribbon.tsx), so «طباعة البيانات» is repeated here.
 */
export type IdCardsKind = 'teachers' | 'students' | 'duties';

/** `href` null: the page has no cards (e.g. a settings view) — «ملف» keeps the generic print box. */
export function useIdCardsFileRibbon(prefix: string, kind: IdCardsKind, href: string | null): void {
    const c = t().idCards;
    const k = c[kind];
    const latest = useRef(href);
    latest.current = href;
    const none = href === null;
    const groups = useMemo(
        (): PageRibbonGroup[] => none ? [] : [
            {
                id: `${prefix}-file-print`,
                label: c.print,
                commands: [
                    { id: `${prefix}-file-print-data`, label: c.printData, icon: Printer, iconTone: 'steel', title: c.printDataHelp, onSelect: () => printPageData() },
                    { id: `${prefix}-file-id-cards`, label: k.ribbon, icon: IdCard, iconTone: 'education', title: k.ribbonHelp, onSelect: () => latest.current !== null && router.visit(latest.current) },
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [prefix, kind, none],
    );
    useRegisterPageRibbon('file', groups);
}

/** A label and its value; with no value the space stays blank, to fill in by hand. */
export function CardField({ label, children, wide }: { label: string; children?: ReactNode; wide?: boolean }) {
    return (
        <span className={wide ? 'sis-id-card__field sis-id-card__field--wide' : 'sis-id-card__field'}>
            <span className="sis-id-card__label">{label}:</span>
            {children !== undefined && children !== null && children !== '' ? <span className="sis-id-card__value">{children}</span> : null}
        </span>
    );
}

/** A box, ticked when the type was chosen on the subject's page; otherwise blank for the pen. */
export function CardTick({ label, ticked }: { label: string; ticked: boolean }) {
    return (
        <span className="sis-id-card__tick" data-ticked={ticked ? 'true' : undefined}>
            <span className="sis-id-card__box" aria-hidden>
                {ticked ? '✓' : ''}
            </span>
            {label}
            {ticked && <span className="sr-only">(✓)</span>}
        </span>
    );
}

/** «عدد البطاقات في الصفحة» choices (the page's pagination). */
export const CARDS_PER_PAGE = [8, 12, 24, 48, 96] as const;

/** The default «عدد البطاقات في الصفحة». */
export const DEFAULT_CARDS_PER_PAGE = 12;

/**
 * «حقول البطاقة» shared by both kinds (owner's request, 2026-12-16): the page's heading (الترويسة) and its parts, and
 * the card's own heading (logo, school, year, card title). The card's own heading starts hidden (the owner's sample).
 */
export function layoutFields(): Array<{ key: string; label: string }> {
    const f = t().idCards.layout;

    return [
        { key: 'header', label: f.header },
        { key: 'logo', label: f.logo },
        { key: 'school', label: f.school },
        { key: 'pageTitle', label: f.pageTitle },
        { key: 'count', label: f.count },
        { key: 'cardHeader', label: f.cardHeader },
        { key: 'cardLogo', label: f.cardLogo },
        { key: 'cardYear', label: f.cardYear },
        { key: 'cardTitle', label: f.cardTitle },
    ];
}

export const LAYOUT_HIDDEN_BY_DEFAULT = ['cardHeader', 'cardLogo', 'cardYear', 'cardTitle'];

/**
 * «حقول البطاقة» (owner's request, 2026-12-16): which lines the cards show — a side-panel group, remembered in this
 * browser per kind. The name is always shown.
 */
export function useCardFields(
    kind: IdCardsKind,
    own: Array<{ key: string; label: string }>,
): { shown: (key: string) => boolean; group: PanelGroup } {
    const fields = [...layoutFields(), ...own];
    // v2: the heading and the card's own heading joined the fields (2026-12-16).
    const storageKey = `sis.idCards.${kind}.hidden.v2`;
    const [hidden, setHidden] = useState<string[]>(() => {
        try {
            const raw = typeof window !== 'undefined' ? window.localStorage.getItem(storageKey) : null;
            const list: unknown = raw ? JSON.parse(raw) : LAYOUT_HIDDEN_BY_DEFAULT;

            return Array.isArray(list) ? list.filter((x): x is string => typeof x === 'string') : LAYOUT_HIDDEN_BY_DEFAULT;
        } catch {
            return LAYOUT_HIDDEN_BY_DEFAULT;
        }
    });
    useEffect(() => {
        try {
            window.localStorage.setItem(storageKey, JSON.stringify(hidden));
        } catch {
            // Storage refused: the choice lasts for this visit only.
        }
    }, [hidden, storageKey]);
    const shown = (key: string) => !hidden.includes(key);

    return {
        shown,
        group: {
            id: `id-cards-${kind}-fields`,
            title: t().idCards.fields,
            icon: Eye,
            tone: 'violet',
            count: fields.length - hidden.length,
            onSelectAll: hidden.length === 0 ? undefined : () => setHidden([]),
            onClear: hidden.length === fields.length ? undefined : () => setHidden(fields.map((f) => f.key)),
            items: fields.map((f) => ({
                key: `id-cards-field-${f.key}`,
                label: f.label,
                active: shown(f.key),
                onSelect: () => setHidden((list) => (list.includes(f.key) ? list.filter((x) => x !== f.key) : [...list, f.key])),
            })),
        },
    };
}

/** «عدد البطاقات في الصفحة»: «تلقائي» (as many as the window shows — the default) or a fixed number. */
export type CardsPerPage = number | 'auto';

/** «عدد البطاقات في الصفحة» as a side-panel group. */
export function perPageGroup(kind: string, perPage: CardsPerPage, onChange: (n: CardsPerPage) => void): PanelGroup {
    const choices: CardsPerPage[] = ['auto', ...CARDS_PER_PAGE];

    return {
        id: `id-cards-${kind}-per-page`,
        title: t().idCards.perPage,
        icon: LayoutGrid,
        tone: 'teal',
        single: true,
        items: choices.map((n) => ({
            key: `id-cards-per-page-${n}`,
            label: n === 'auto' ? t().idCards.perPageAuto : String(n),
            active: n === perPage,
            onSelect: () => n !== perPage && onChange(n),
        })),
    };
}

/**
 * «تلقائي» (owner's request, 2026-12-16): how many cards the window shows whole — the grid's columns (by the
 * window's width) times the rows that fit under the cards' top above the pager, from the tallest card shown.
 * Measured again when the window, the ribbon or the shown cards change.
 */
function useFitCards(list: RefObject<HTMLUListElement | null>, pager: RefObject<HTMLElement | null>, key: string, onFit?: (n: number) => void): void {
    const latest = useRef(onFit);
    latest.current = onFit;
    useLayoutEffect(() => {
        if (latest.current === undefined) {
            return;
        }
        let frame = 0;
        const measure = () => {
            const ul = list.current;
            if (ul === null || latest.current === undefined) {
                return;
            }
            const style = getComputedStyle(ul);
            const cols = Math.max(1, style.gridTemplateColumns.split(' ').filter((x) => x.trim() !== '').length);
            const gap = Number.parseFloat(style.rowGap) || 16;
            const heights = Array.from(ul.children).map((el) => (el as HTMLElement).getBoundingClientRect().height);
            const cardH = Math.max(120, ...heights);
            const top = ul.getBoundingClientRect().top + window.scrollY;
            const pagerH = pager.current?.getBoundingClientRect().height ?? 48;
            const room = window.innerHeight - top - pagerH - 24;
            const rows = Math.max(1, Math.floor((room + gap) / (cardH + gap)));
            latest.current(Math.min(CARDS_PER_PAGE[CARDS_PER_PAGE.length - 1], cols * rows));
        };
        const later = () => {
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(measure);
        };
        later();
        window.addEventListener('resize', later);
        window.addEventListener(SIS_RIBBON_LAYOUT_EVENT, later);

        return () => {
            cancelAnimationFrame(frame);
            window.removeEventListener('resize', later);
            window.removeEventListener(SIS_RIBBON_LAYOUT_EVENT, later);
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [key, onFit === undefined]);
}

export function IdCardsPage({
    kind,
    cards,
    link,
    rail,
    current,
    filters = [],
    groups = [],
    total,
    page,
    lastPage,
    onPage,
    perPage,
    show,
    yearId,
    onFit,
    clear,
}: {
    kind: IdCardsKind;
    cards: IdCardItem[];
    link: string;
    rail: SystemRailItem[];
    current: string | null;
    filters?: FilterSpec[];
    /** The page's own side groups (fields shown, cards per page …), after its filters. */
    groups?: PanelGroup[];
    /** All the cards the filters match (the shown page is `cards`). */
    total: number;
    page: number;
    lastPage: number;
    onPage: (page: number) => void;
    perPage: number;
    /** «حقول البطاقة»: whether a field (heading, logo, link, code …) is shown. */
    show: (key: string) => boolean;
    yearId: number | null;
    /** «تلقائي»: told how many cards the window shows (absent when the number is fixed). */
    onFit?: (n: number) => void;
    /** «إلغاء التصفية» of the page's filters and views. */
    clear: { active: boolean; onClear: () => void };
}) {
    const c = t().idCards;
    const k = c[kind];
    const sheetRef = useRef<HTMLDivElement | null>(null);
    const { schoolContext, academicYears } = usePage().props as {
        schoolContext?: { schoolId?: number | null; schools?: { id: number; name: string }[] };
        academicYears?: YearRow[];
    };
    const school = schoolContext?.schools?.find((s) => s.id === schoolContext.schoolId)?.name ?? null;
    const year = academicYears?.find((y) => y.id === yearId)?.name ?? null;
    const first = (page - 1) * perPage + 1;
    const listRef = useRef<HTMLUListElement | null>(null);
    const pagerRef = useRef<HTMLElement | null>(null);
    useFitCards(listRef, pagerRef, `${cards.map((x) => x.id).join(',')}|${perPage}|${[...'header logo school pageTitle count cardHeader cardLogo cardYear cardTitle link code'.split(' ')].map((f) => (show(f) ? 1 : 0)).join('')}`, onFit);
    // Only the cards column scrolls (app.css): a new page of cards starts at its top.
    useEffect(() => {
        pagerRef.current?.closest('.sis-att-shell__main')?.scrollTo({ top: 0 });
    }, [page]);
    const showLink = show('link');
    const hideCode = !show('code');
    const cardHeader = show('cardHeader') && (show('cardLogo') || show('school') || show('cardYear'));

    const printRef = useRef(() => undefined as void);
    printRef.current = () => printSheet(sheetRef.current, k.title, false, { pageCss: CARDS_PAGE_CSS, bodyClass: 'sis-id-cards-print' });

    // «ملف» › «طباعة البطاقات» — the only print command of the page (owner's request, 2026-12-16).
    const file = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: `id-cards-${kind}-file-print`,
                label: c.print,
                commands: [{ id: `id-cards-${kind}-print`, label: c.printCards, icon: Printer, iconTone: 'steel', title: c.printCardsHelp, disabled: cards.length === 0, onSelect: () => printRef.current() }],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [kind, cards.length === 0],
    );
    useRegisterPageRibbon('file', file);
    // «طباعة البطاقات» prints the shown page of cards (the pagination's page), as «طباعة البيانات» prints the shown rows.

    return (
        <PageSystemShell railLabel={k.title} rail={rail} current={current} filters={filters} groups={groups} years={academicYears ?? []} clear={clear}>
            <div className="sis-id-cards" dir="rtl">
                <div ref={sheetRef} className="sis-id-cards__print">
                {show('header') && (show('logo') || show('school') || show('pageTitle') || show('count')) && (
                    <header className="sis-id-cards__head">
                        <div className="sis-id-cards__brand">
                            {show('logo') && <AppLogo tone="on-light" className="sis-id-cards__logo" />}
                            {show('school') && school && <span className="sis-id-cards__school">{school}</span>}
                        </div>
                        <div className="sis-id-cards__heading">
                            {show('pageTitle') && <h1 className="sis-id-cards__title">{k.title}</h1>}
                            {show('count') && <span className="sis-id-cards__count">{c.count.replace(':n', total.toLocaleString('en-US'))}</span>}
                        </div>
                    </header>
                )}

                {cards.length === 0 ? (
                    <p className="sis-id-cards__empty">{c.empty}</p>
                ) : (
                    <div className="sis-id-cards__sheet" data-test="id-cards">
                        <ul ref={listRef} className="sis-id-cards__page">
                            {cards.map((card) => (
                                <li key={card.id} className="sis-id-card" data-muted={card.muted ? 'true' : undefined}>
                                    {cardHeader && (
                                        <div className="sis-id-card__head">
                                            {show('cardLogo') && <AppLogo tone="on-light" className="sis-id-card__logo" />}
                                            {show('school') && school && <span className="sis-id-card__school">{school}</span>}
                                            {show('cardYear') && year && (
                                                <span className="sis-id-card__year">
                                                    {c.year}: <bdi dir="ltr">{year}</bdi>
                                                </span>
                                            )}
                                        </div>
                                    )}
                                    {show('cardTitle') && <p className="sis-id-card__kind">{k.cardTitle}</p>}
                                    <div className="sis-id-card__body">{card.body}</div>
                                    {(showLink || !hideCode) && (
                                    <div className="sis-id-card__cut">
                                        {showLink && (
                                            <p className="sis-id-card__link">
                                                {c.openLink.split(':link')[0]}
                                                <bdi dir="ltr">{link}</bdi>
                                                {c.openLink.split(':link')[1] ?? ''}
                                            </p>
                                        )}
                                        {!hideCode && (
                                        <p className="sis-id-card__code">
                                            <span className="sis-id-card__label">{card.codeLabel}:</span>
                                            {card.code ? (
                                                <span className="sis-id-card__code-value" dir="ltr">
                                                    {card.code}
                                                </span>
                                            ) : (
                                                <span className="sis-id-card__code-none">{c.noCode}</span>
                                            )}
                                        </p>
                                        )}
                                    </div>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
                </div>
                {/* The pages of cards (owner's request, 2026-12-16): always shown, with the range on show. */}
                <footer ref={pagerRef} className="sis-id-cards__pager">
                    <span className="sis-id-cards__range">
                        {c.range
                            .replace(':from', (total === 0 ? 0 : first).toLocaleString('en-US'))
                            .replace(':to', (total === 0 ? 0 : first + cards.length - 1).toLocaleString('en-US'))
                            .replace(':total', total.toLocaleString('en-US'))
                            .replace(':page', String(page))
                            .replace(':pages', String(lastPage))}
                    </span>
                    <Pagination page={page} lastPage={lastPage} onPage={onPage} label={c.pages} />
                </footer>
            </div>
        </PageSystemShell>
    );
}
