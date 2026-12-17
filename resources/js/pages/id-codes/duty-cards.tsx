import { Head } from '@inertiajs/react';
import { CalendarCheck2, CalendarX2, IdCard, KeyRound, UsersRound } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { CardField, DEFAULT_CARDS_PER_PAGE, IdCardsPage, perPageGroup, useCardFields, type CardsPerPage, type IdCardItem } from '@/components/sis/id-cards';
import type { FilterSpec } from '@/components/sis/ribbon-filter';
import type { SystemRailItem } from '@/components/sis/system-shell';
import { t } from '@/i18n';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

/** A duty as the «المناصب والواجبات» tab reads it (the same read — one source). */
type DutyCard = {
    id: number;
    name: string;
    detail: string | null;
    holder_status: number;
    state: string;
    code: string | null;
    category_id: number | null;
    effective_from: string | null;
    effective_to: string | null;
};

type Props = {
    cards: DutyCard[];
    categories: Array<{ id: number; name: string }>;
    link: string;
};

type Filters = Record<'post' | 'status' | 'code', string[]>;
const EMPTY: Filters = { post: [], status: [], code: [] };

/** A duty's code is printed only while it is in force. */
const codeOf = (card: DutyCard): string | null => (card.state === 'current' ? card.code : null);
const isOpen = (card: DutyCard): boolean => card.effective_to === null;

function valuesOf(card: DutyCard, key: keyof Filters): string[] {
    switch (key) {
        case 'post':
            return [card.category_id === null ? '' : String(card.category_id)];
        case 'status':
            return [isOpen(card) ? 'open' : 'ended'];
        case 'code':
            return [codeOf(card) === null ? 'without' : 'with'];
    }
}

/**
 * «البطاقات التعريفية للمناصب والواجبات» (owner's request, 2026-12-18): from «الأرقام التعريفية» › «المناصب والواجبات»
 * › «ملف», on the same cards page as the teachers' and the students' (layout, «حقول البطاقة», pagination, «ملف» ›
 * «طباعة البطاقات»). The right column filters by post, the duty's state and its code; the left rail holds the views.
 */
export default function DutyCards({ cards, categories, link }: Props) {
    const c = t().idCards;
    const k = c.duties;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().idCodes.title, href: '/id-codes?tab=duties' },
        { title: k.title, href: '/id-codes/duties/cards' },
    ];
    const [view, setView] = useState('all');
    const [chosen, setChosen] = useState<Filters>(EMPTY);
    const [page, setPage] = useState(1);
    const [perPageChoice, setPerPage] = useState<CardsPerPage>('auto');
    const [fit, setFit] = useState<number>(DEFAULT_CARDS_PER_PAGE);
    const perPage = perPageChoice === 'auto' ? fit : perPageChoice;

    const fields = useCardFields('duties', [
        { key: 'post', label: k.post },
        { key: 'dates', label: `${k.from} / ${k.to}` },
        { key: 'link', label: c.link },
        { key: 'code', label: c.codeField },
    ]);
    const show = fields.shown;

    const inView: Record<string, (card: DutyCard) => boolean> = {
        all: () => true,
        open: isOpen,
        ended: (card) => !isOpen(card),
        withCode: (card) => codeOf(card) !== null,
        noCode: (card) => codeOf(card) === null,
    };
    const matches = (card: DutyCard, except?: keyof Filters) =>
        (Object.keys(chosen) as Array<keyof Filters>).every((key) => key === except || chosen[key].length === 0 || valuesOf(card, key).some((v) => chosen[key].includes(v)));
    const filtered = cards.filter((card) => matches(card));
    const shown = filtered.filter(inView[view] ?? inView.all);
    const lastPage = Math.max(1, Math.ceil(shown.length / perPage));
    useEffect(() => setPage(1), [view, chosen, perPage]);
    const current = Math.min(page, lastPage);
    const onPage = shown.slice((current - 1) * perPage, current * perPage);

    const icons = { all: UsersRound, open: CalendarCheck2, ended: CalendarX2, withCode: IdCard, noCode: KeyRound };
    const tones = { all: 'authority', open: 'ok', ended: 'rose', withCode: 'steel', noCode: 'amber' };
    const rail: SystemRailItem[] = (Object.keys(icons) as Array<keyof typeof icons>).map((key) => ({
        key,
        label: k.views[key],
        icon: icons[key],
        tone: tones[key],
        count: filtered.filter(inView[key]).length,
        onSelect: () => setView(key),
    }));

    const specs = useMemo((): FilterSpec[] => {
        // Each choice with its number of duties among those the other filters keep (as the teachers' cards).
        const multi = (key: keyof Filters, look: string, label: string, options: Array<{ value: string; label: string }>): FilterSpec => {
            const n = new Map<string, number>();
            cards.filter((card) => matches(card, key)).forEach((card) => valuesOf(card, key).forEach((v) => n.set(v, (n.get(v) ?? 0) + 1)));

            return {
                key: look,
                type: 'multi',
                label,
                allLabel: t().teachers.filterAll,
                values: chosen[key],
                options: options.map((o) => ({ value: o.value, label: `${o.label} (${(n.get(o.value) ?? 0).toLocaleString('en-US')})` })),
                onChange: (values) => setChosen((x) => ({ ...x, [key]: values })),
            };
        };

        return [
            multi('post', 'post', k.post, categories.map((item) => ({ value: String(item.id), label: item.name }))),
            multi('status', 'status', k.state, [
                { value: 'open', label: k.views.open },
                { value: 'ended', label: k.views.ended },
            ]),
            multi('code', 'code', c.codeField, [
                { value: 'with', label: t().teachers.filterWithCode },
                { value: 'without', label: t().teachers.filterWithoutCode },
            ]),
        ];
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [cards, categories, chosen]);

    const items: IdCardItem[] = onPage.map((card) => ({
        id: card.id,
        code: codeOf(card),
        codeLabel: k.code,
        muted: !isOpen(card),
        body: (
            <>
                <CardField label={k.name} wide>
                    <bdi className="sis-id-card__name">{card.name}</bdi>
                </CardField>
                {show('post') && <CardField label={k.post} wide>{card.detail}</CardField>}
                {show('dates') && (
                    <div className="sis-id-card__row">
                        <CardField label={k.from}>{card.effective_from ? <bdi dir="ltr">{card.effective_from}</bdi> : null}</CardField>
                        <CardField label={k.to}>{card.effective_to ? <bdi dir="ltr">{card.effective_to}</bdi> : k.open}</CardField>
                    </div>
                )}
            </>
        ),
    }));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={k.title} />
            <IdCardsPage
                kind="duties"
                cards={items}
                link={link}
                show={show}
                yearId={null}
                perPage={perPage}
                onFit={perPageChoice === 'auto' ? setFit : undefined}
                clear={{
                    active: view !== 'all' || Object.values(chosen).some((values) => values.length > 0),
                    onClear: () => {
                        setChosen(EMPTY);
                        setView('all');
                    },
                }}
                rail={rail}
                current={view}
                filters={specs}
                groups={[fields.group, perPageGroup('duties', perPageChoice, setPerPage)]}
                total={shown.length}
                page={current}
                lastPage={lastPage}
                onPage={setPage}
            />
        </AppLayout>
    );
}
