import { Head, router, usePage } from '@inertiajs/react';
import { IdCard, KeyRound, UserRound, UsersRound } from 'lucide-react';
import { useRef } from 'react';
import { CardField, IdCardsPage, perPageGroup, useCardFields, type CardsPerPage, type IdCardItem } from '@/components/sis/id-cards';
import type { FilterSpec } from '@/components/sis/ribbon-filter';
import type { SystemRailItem } from '@/components/sis/system-shell';
import { t } from '@/i18n';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type StudentCard = {
    id: number;
    name: string;
    code: string | null;
    gender: number | null;
    class_name: string;
    section_name: string | null;
    branch_name: string | null;
    department_name: string | null;
};
type Option = { id: number; name: string };
type Filters = {
    academic_year_id: number | null;
    branch_id: number[];
    department_id: number[];
    class_id: number[];
    section_id: number[];
    view: string;
    q: string;
    page: number;
    per_page: number;
};

type Props = {
    cards: StudentCard[];
    total: number;
    counts: Record<string, number>;
    options: {
        branches: Option[];
        departments: Array<Option & { branch_id: number | null }>;
        classes: Option[];
        sections: Array<Option & { class_id: number }>;
    };
    link: string;
    filters: Filters;
};

/**
 * «البطاقات التعريفية للطلاب» (owner's requests, 2026-12-15/16): from «الطلاب» and «التسجيل» › «ملف», as the
 * teachers' cards. The right column filters by branch, «الاختصاص», class and section; the left rail holds the views
 * (all, male, female, with or without a code) with their counts; «حقول البطاقة» shows or hides each line. Filtered and
 * paginated on the server; «ملف» › «طباعة البطاقات» prints the shown page.
 */
export default function StudentCards({ cards, total, counts, options, link, filters }: Props) {
    const c = t().idCards;
    const s = c.students;
    const from = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('from') : null;
    // Opened from «الطلاب», «التسجيل» or «الأرقام التعريفية» (2026-12-18): the way back follows.
    const listHref = from === 'enrollments' ? '/enrollments' : from === 'id-codes' ? '/id-codes?tab=students' : '/students';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: from === 'enrollments' ? s.enrollmentsList : from === 'id-codes' ? t().idCodes.title : s.list, href: listHref },
        { title: s.title, href: '/students/cards' },
    ];
    const years = (usePage().props as { academicYears?: Option[] }).academicYears ?? [];

    // «عدد البطاقات في الصفحة»: «تلقائي» unless a number was chosen (`size=fixed` in the address).
    const fixed = typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('size') === 'fixed';
    const perPageChoice: CardsPerPage = fixed ? filters.per_page : 'auto';
    const visit = (patch: Partial<Filters>, size: 'auto' | 'fixed' = fixed ? 'fixed' : 'auto', replace = false) => {
        const next = { ...filters, page: 1, ...patch };
        const list = (ids: number[]) => (ids.length > 0 ? ids.join(',') : undefined);
        router.get(
            '/students/cards',
            Object.fromEntries(
                Object.entries({
                    from: from ?? undefined,
                    academic_year_id: next.academic_year_id ?? undefined,
                    branch_id: list(next.branch_id),
                    department_id: list(next.department_id),
                    class_id: list(next.class_id),
                    section_id: list(next.section_id),
                    view: next.view !== 'all' ? next.view : undefined,
                    q: next.q !== '' ? next.q : undefined,
                    page: next.page > 1 ? next.page : undefined,
                    per_page: next.per_page,
                    size: size === 'fixed' ? 'fixed' : undefined,
                }).filter(([, v]) => v !== undefined),
            ),
            { preserveScroll: true, preserveState: true, replace },
        );
    };
    // «تلقائي»: the window's number of cards, asked of the server once per change (the page stays where it is).
    const lastFit = useRef<number | null>(null);
    const onFit = (n: number) => {
        if (n === filters.per_page || n === lastFit.current) {
            return;
        }
        lastFit.current = n;
        visit({ per_page: n, page: Math.max(1, Math.floor(((filters.page - 1) * filters.per_page) / n) + 1) }, 'auto', true);
    };

    const fields = useCardFields('students', [
        { key: 'branch', label: s.branch },
        { key: 'department', label: s.department },
        { key: 'class', label: s.class },
        { key: 'section', label: s.section },
        { key: 'link', label: c.link },
        { key: 'code', label: c.codeField },
    ]);
    const show = fields.shown;

    const icons = { all: UsersRound, male: UserRound, female: UserRound, with_code: IdCard, without_code: KeyRound };
    const tones = { all: 'authority', male: 'sky', female: 'rose', with_code: 'steel', without_code: 'amber' };
    const rail: SystemRailItem[] = (Object.keys(icons) as Array<keyof typeof icons>).map((key) => ({
        key,
        label: s.views[key],
        icon: icons[key],
        tone: tones[key],
        count: counts[key] ?? 0,
        onSelect: () => key !== filters.view && visit({ view: key }),
    }));

    const ids = (values: string[]) => values.map(Number).filter((n) => n > 0);
    // `look` names the side card's icon and colour (as the other pages' branch / department / class / section cards).
    const multi = (key: 'branch_id' | 'department_id' | 'class_id' | 'section_id', look: string, label: string, list: Option[], extra: Partial<Filters> = {}): FilterSpec => ({
        key: look,
        type: 'multi',
        label,
        allLabel: t().teachers.filterAll,
        values: filters[key].map(String),
        options: list.map((o) => ({ value: String(o.id), label: o.name })),
        onChange: (values) => visit({ [key]: ids(values), ...extra }),
    });
    // A branch narrows «الاختصاص», a class narrows its sections.
    const departments = filters.branch_id.length === 0 ? options.departments : options.departments.filter((d) => d.branch_id !== null && filters.branch_id.includes(d.branch_id));
    const sections = filters.class_id.length === 0 ? options.sections : options.sections.filter((x) => filters.class_id.includes(x.class_id));
    const classOf = new Map(options.classes.map((k) => [k.id, k.name]));
    const specs: FilterSpec[] = [
        {
            key: 'year',
            type: 'single',
            label: c.year,
            value: filters.academic_year_id ? String(filters.academic_year_id) : '',
            options: years.map((y) => ({ value: String(y.id), label: y.name })),
            onChange: (value) => visit({ academic_year_id: Number(value) || null, branch_id: [], department_id: [], class_id: [], section_id: [] }),
        },
        multi('branch_id', 'branch', s.branch, options.branches, { department_id: [] }),
        multi('department_id', 'department', s.department, departments),
        multi('class_id', 'class', s.class, options.classes, { section_id: [] }),
        multi(
            'section_id',
            'section',
            s.section,
            sections.map((x) => ({ id: x.id, name: filters.class_id.length === 1 ? x.name : `${classOf.get(x.class_id) ?? ''} — ${x.name}` })),
        ),
    ];

    const items: IdCardItem[] = cards.map((card) => ({
        id: card.id,
        code: card.code,
        codeLabel: s.code,
        body: (
            <>
                <CardField label={s.name} wide>
                    <bdi className="sis-id-card__name">{card.name}</bdi>
                </CardField>
                {(show('class') || show('section')) && (
                    <div className="sis-id-card__row">
                        {show('class') && <CardField label={s.class}>{card.class_name}</CardField>}
                        {show('section') && <CardField label={s.section}>{card.section_name}</CardField>}
                    </div>
                )}
                {(show('branch') || show('department')) && (
                    <div className="sis-id-card__row">
                        {show('branch') && <CardField label={s.branch}>{card.branch_name}</CardField>}
                        {show('department') && <CardField label={s.department}>{card.department_name}</CardField>}
                    </div>
                )}
            </>
        ),
    }));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={s.title} />
            <IdCardsPage
                kind="students"
                cards={items}
                link={link}
                show={show}
                yearId={filters.academic_year_id}
                perPage={filters.per_page}
                onFit={fixed ? undefined : onFit}
                clear={{
                    active:
                        filters.view !== 'all' ||
                        filters.q !== '' ||
                        filters.branch_id.length > 0 ||
                        filters.department_id.length > 0 ||
                        filters.class_id.length > 0 ||
                        filters.section_id.length > 0,
                    onClear: () => visit({ view: 'all', q: '', branch_id: [], department_id: [], class_id: [], section_id: [] }),
                }}
                rail={rail}
                current={filters.view}
                filters={specs}
                groups={[fields.group, perPageGroup('students', perPageChoice, (n) => (n === 'auto' ? visit({}, 'auto') : visit({ per_page: n }, 'fixed')))]}
                total={total}
                page={filters.page}
                lastPage={Math.max(1, Math.ceil(total / filters.per_page))}
                onPage={(p) => visit({ page: p })}
            />
        </AppLayout>
    );
}
