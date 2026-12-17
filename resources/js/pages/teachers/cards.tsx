import { Head, router, usePage } from '@inertiajs/react';
import { CheckCircle2, CircleSlash, IdCard, KeyRound, UsersRound } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { CardField, CardTick, DEFAULT_CARDS_PER_PAGE, IdCardsPage, perPageGroup, useCardFields, type CardsPerPage, type IdCardItem } from '@/components/sis/id-cards';
import type { FilterSpec } from '@/components/sis/ribbon-filter';
import type { SystemRailItem } from '@/components/sis/system-shell';
import { t } from '@/i18n';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type CardSubject = { subject: string; types: number[]; class: string | null; sections: string[]; hours: number | null };
type Place = {
    branch_id: number;
    branch: string;
    department_id: number | null;
    department: string | null;
    subject_id: number;
    subject: string;
    class_id: number | null;
    class: string | null;
    section_id: number | null;
    section: string | null;
    types: number[];
};
type TeacherCard = {
    id: number;
    name: string;
    title: string | null;
    title_id: number | null;
    code: string | null;
    degree: number | null;
    specialty: string | null;
    position: string | null;
    employment: number | null;
    active: boolean;
    subjects: CardSubject[];
    places: Place[];
};

type Props = {
    cards: TeacherCard[];
    link: string;
    filters: { academic_year_id: number | null };
};

/** The subject types as on the subject's page: أساسي، اختصاص، نظري، عملي (تطبيقي). */
const TYPE_ORDER = [1, 2, 4, 3];
const NONE = '__none__';

/** The side filters: each a several-choice card (empty = all). */
type Filters = Record<'status' | 'employment' | 'degree' | 'specialty' | 'title' | 'post' | 'branch' | 'department' | 'class' | 'section' | 'subject' | 'type' | 'code', string[]>;
const EMPTY: Filters = { status: [], employment: [], degree: [], specialty: [], title: [], post: [], branch: [], department: [], class: [], section: [], subject: [], type: [], code: [] };

/** What a teacher carries for each filter (several values for the teaching places). */
function valuesOf(card: TeacherCard, key: keyof Filters): string[] {
    const many = (pick: (p: Place) => number | null) => {
        const list = [...new Set(card.places.map(pick).filter((v): v is number => v !== null).map(String))];

        return list.length === 0 ? [NONE] : list;
    };
    switch (key) {
        case 'status':
            return [card.active ? 'active' : 'inactive'];
        case 'employment':
            return [card.employment === null ? NONE : String(card.employment)];
        case 'degree':
            return [card.degree === null ? NONE : String(card.degree)];
        case 'specialty':
            return [card.specialty?.trim() || NONE];
        case 'title':
            return [card.title_id === null ? NONE : String(card.title_id)];
        case 'post':
            return [card.position?.trim() || NONE];
        case 'branch':
            return many((p) => p.branch_id);
        case 'department':
            return many((p) => p.department_id);
        case 'class':
            return many((p) => p.class_id);
        case 'section':
            return many((p) => p.section_id);
        case 'subject':
            return many((p) => p.subject_id);
        case 'type': {
            const list = [...new Set(card.places.flatMap((p) => p.types).map(String))];

            return list.length === 0 ? [NONE] : list;
        }
        case 'code':
            return [card.code === null ? 'without' : 'with'];
    }
}

/**
 * «البطاقات التعريفية للمعلمين» (owner's requests, 2026-12-15/16): from «المعلمون» › «ملف». The right column filters by
 * every detail of the teacher (status, appointment, certificate, specialty, title, post) and of what they teach
 * (branch, «الاختصاص», class, section, subject, subject type), each choice with its number of teachers; the left rail
 * holds the views; «حقول البطاقة» shows or hides each line; the cards are paginated, and «ملف» › «طباعة البطاقات»
 * prints the shown page. The roster is bounded (≤ 500), so the filtering runs here, as on the list.
 */
export default function TeacherCards({ cards, link, filters }: Props) {
    const c = t().idCards;
    const k = c.teachers;
    const tc = t().teachers;
    // Opened from «الأرقام التعريفية» too (2026-12-18): back there, with its branch / department / class / section.
    const query = typeof window !== 'undefined' ? new URLSearchParams(window.location.search) : new URLSearchParams();
    const fromIdCodes = query.get('from') === 'id-codes';
    const listHref = fromIdCodes ? '/id-codes?tab=teachers' : filters.academic_year_id ? `/teachers?academic_year_id=${filters.academic_year_id}` : '/teachers';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: fromIdCodes ? t().idCodes.title : tc.title, href: listHref },
        { title: k.title, href: '/teachers/cards' },
    ];
    const years = (usePage().props as { academicYears?: { id: number; name: string }[] }).academicYears ?? [];
    const [view, setView] = useState('all');
    const [chosen, setChosen] = useState<Filters>(() => {
        const ids = (key: string) => (query.get(key) ?? '').split(',').filter((v) => /^\d+$/.test(v));

        return { ...EMPTY, branch: ids('branch_id'), department: ids('department_id'), class: ids('class_id'), section: ids('section_id') };
    });
    const [page, setPage] = useState(1);
    const [perPageChoice, setPerPage] = useState<CardsPerPage>('auto');
    // «تلقائي»: as many as the window shows (measured by the cards page).
    const [fit, setFit] = useState<number>(DEFAULT_CARDS_PER_PAGE);
    const perPage = perPageChoice === 'auto' ? fit : perPageChoice;

    const fields = useCardFields('teachers', [
        { key: 'title', label: tc.academicTitle },
        { key: 'degree', label: k.degree },
        { key: 'specialty', label: k.specialty },
        { key: 'post', label: k.post },
        { key: 'subjects', label: k.subject },
        { key: 'types', label: k.typesField },
        { key: 'class', label: k.class },
        { key: 'section', label: k.section },
        { key: 'hours', label: k.hours },
        { key: 'link', label: c.link },
        { key: 'code', label: c.codeField },
    ]);
    const show = fields.shown;

    const inView: Record<string, (card: TeacherCard) => boolean> = {
        all: () => true,
        active: (card) => card.active,
        inactive: (card) => !card.active,
        withCode: (card) => card.code !== null,
        noCode: (card) => card.code === null,
    };
    const matches = (card: TeacherCard, except?: keyof Filters) =>
        (Object.keys(chosen) as Array<keyof Filters>).every((key) => key === except || chosen[key].length === 0 || valuesOf(card, key).some((v) => chosen[key].includes(v)));
    const filtered = cards.filter((card) => matches(card));
    const shown = filtered.filter(inView[view] ?? inView.all);
    const lastPage = Math.max(1, Math.ceil(shown.length / perPage));
    useEffect(() => setPage(1), [view, chosen, perPage]);
    const current = Math.min(page, lastPage);
    const onPage = shown.slice((current - 1) * perPage, current * perPage);

    const icons = { all: UsersRound, active: CheckCircle2, inactive: CircleSlash, withCode: IdCard, noCode: KeyRound };
    const tones = { all: 'authority', active: 'ok', inactive: 'rose', withCode: 'steel', noCode: 'amber' };
    const rail: SystemRailItem[] = (Object.keys(icons) as Array<keyof typeof icons>).map((key) => ({
        key,
        label: k.views[key],
        icon: icons[key],
        tone: tones[key],
        count: filtered.filter(inView[key]).length,
        onSelect: () => setView(key),
    }));

    const specs = useMemo((): FilterSpec[] => {
        // Each choice with its number of teachers among those the other filters keep.
        const multi = (key: keyof Filters, label: string, options: Array<{ value: string; label: string }>): FilterSpec => {
            const n = new Map<string, number>();
            cards.filter((card) => matches(card, key)).forEach((card) => valuesOf(card, key).forEach((v) => n.set(v, (n.get(v) ?? 0) + 1)));
            const list = options.filter((o) => o.value !== NONE || (n.get(NONE) ?? 0) > 0);

            return {
                key: key === 'specialty' ? 'specialization' : key,
                type: 'multi',
                label,
                allLabel: tc.filterAll,
                values: chosen[key],
                options: list.map((o) => ({ value: o.value, label: `${o.label} (${(n.get(o.value) ?? 0).toLocaleString('en-US')})` })),
                onChange: (values) => setChosen((x) => ({ ...x, [key]: values })),
            };
        };
        const distinct = (pick: (p: Place) => [number | null, string | null]) => {
            const m = new Map<string, string>();
            cards.forEach((card) => card.places.forEach((p) => {
                const [id, name] = pick(p);
                if (id !== null && name) m.set(String(id), name);
            }));

            return [...m].map(([value, label]) => ({ value, label })).sort((a, b) => a.label.localeCompare(b.label, 'ar'));
        };
        const texts = (pick: (card: TeacherCard) => string | null) =>
            [...new Set(cards.map((card) => pick(card)?.trim()).filter((v): v is string => !!v))]
                .sort((a, b) => a.localeCompare(b, 'ar'))
                .map((value) => ({ value, label: value }));
        const none = { value: NONE, label: tc.filterNone };

        return [
            {
                key: 'year',
                type: 'single',
                label: c.year,
                value: filters.academic_year_id ? String(filters.academic_year_id) : '',
                options: years.map((y) => ({ value: String(y.id), label: y.name })),
                onChange: (value) => router.get('/teachers/cards', value ? { academic_year_id: value } : {}, { preserveScroll: true }),
            },
            multi('branch', tc.branch, [...distinct((p) => [p.branch_id, p.branch]), none]),
            multi('department', tc.department, [...distinct((p) => [p.department_id, p.department]), none]),
            multi('class', k.class, [...distinct((p) => [p.class_id, p.class]), none]),
            multi('section', k.section, [...distinct((p) => [p.section_id, p.section]), none]),
            multi('subject', tc.subject, [...distinct((p) => [p.subject_id, p.subject]), none]),
            multi('type', k.typesField, [...TYPE_ORDER.map((x) => ({ value: String(x), label: k.types[x] })), none]),
            multi('specialty', tc.certificateSpecialization, [...texts((card) => card.specialty), none]),
            multi('degree', k.degree, [...Object.entries(tc.degrees).map(([value, label]) => ({ value, label })), none]),
            multi('title', tc.academicTitle, [
                ...[...new Map(cards.filter((x) => x.title_id !== null).map((x) => [String(x.title_id), x.title ?? ''])).entries()].map(([value, label]) => ({ value, label })),
                none,
            ]),
            multi('post', k.post, [...texts((card) => card.position), none]),
            multi('employment', tc.employmentType, [...Object.entries(tc.employmentTypes).map(([value, label]) => ({ value, label })), none]),
            multi('status', tc.statusColumn, [
                { value: 'active', label: tc.statusActive },
                { value: 'inactive', label: tc.statusInactive },
            ]),
            multi('code', c.codeField, [
                { value: 'with', label: tc.filterWithCode },
                { value: 'without', label: tc.filterWithoutCode },
            ]),
        ];
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [cards, chosen, filters.academic_year_id, years]);

    const items: IdCardItem[] = onPage.map((card) => ({
        id: card.id,
        code: card.code,
        codeLabel: k.code,
        muted: !card.active,
        body: (
            <>
                <CardField label={k.name} wide>
                    <bdi className="sis-id-card__name">{show('title') && card.title ? `${card.title} ${card.name}` : card.name}</bdi>
                </CardField>
                {(show('degree') || show('specialty')) && (
                    <div className="sis-id-card__row">
                        {show('degree') && <CardField label={k.degree}>{card.degree !== null ? (tc.degrees[card.degree] ?? null) : null}</CardField>}
                        {show('specialty') && <CardField label={k.specialty}>{card.specialty}</CardField>}
                    </div>
                )}
                {show('post') && card.position && <CardField label={k.post}>{card.position}</CardField>}
                {(show('subjects') || show('types') || show('class') || show('section') || show('hours')) &&
                    (card.subjects.length === 0 ? [null] : card.subjects).map((s, index) => (
                        <div key={s ? `${s.subject}-${s.class}-${s.types.join('')}-${index}` : 'none'} className="sis-id-card__part">
                            {show('subjects') && <CardField label={k.subject}>{s?.subject}</CardField>}
                            {show('types') && (
                                <div className="sis-id-card__ticks">
                                    {TYPE_ORDER.map((type) => (
                                        <CardTick key={type} label={k.types[type]} ticked={s?.types.includes(type) ?? false} />
                                    ))}
                                </div>
                            )}
                            {(show('class') || show('section') || show('hours')) && (
                                <div className="sis-id-card__row">
                                    {show('class') && <CardField label={k.class}>{s?.class}</CardField>}
                                    {show('section') && <CardField label={k.section}>{s && s.sections.length > 0 ? s.sections.join('، ') : null}</CardField>}
                                    {show('hours') && <CardField label={k.hours}>{s?.hours ?? null}</CardField>}
                                </div>
                            )}
                        </div>
                    ))}
            </>
        ),
    }));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={k.title} />
            <IdCardsPage
                kind="teachers"
                cards={items}
                link={link}
                show={show}
                yearId={filters.academic_year_id}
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
                groups={[fields.group, perPageGroup('teachers', perPageChoice, setPerPage)]}
                total={shown.length}
                page={current}
                lastPage={lastPage}
                onPage={setPage}
            />
        </AppLayout>
    );
}
