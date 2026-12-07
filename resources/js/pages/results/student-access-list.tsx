import { useMemo } from 'react';
import {
    AttendanceTable,
    useAttendanceHomeFilters,
    useAttendanceSelection,
    useRowViewer,
    useYearFilterSpec,
    visitWith,
    type AttendanceColumn,
} from '@/components/attendance/attendance-chrome';
import { ResultsPage, resultsSelectionGroup, useResultsEditRibbon } from '@/components/results/results-chrome';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

type Student = {
    enrollment_id: number;
    name: string;
    code: string | null;
    class: string;
    section: string;
    has_account: boolean;
    sign_ins: number;
    last_sign_in: string | null;
    remembered: boolean;
    failed_since: number;
    views: number;
    last_view: string | null;
    state: 'saved' | 'forgotten' | 'not_saved' | 'never' | 'none';
};
type Summary = { students: number; accounts: number; signed_in: number; viewed: number; saved: number; forgotten: number };
type Props = { students: Student[]; summary: Summary; state: string; filters: { academic_year_id: number | null } };

/** The ID state's tone (the shared table's 0..5): saved green, forgotten red, not saved yellow, never / none grey. */
const STATE_TONE: Record<Student['state'], number> = { saved: 1, forgotten: 4, not_saved: 2, never: 0, none: 0 };
const FILTERS = ['all', 'signed_in', 'not_signed_in', 'viewed', 'saved', 'forgotten', 'none'];
const when = (value: string | null) => (value ? value.replace('T', ' ').slice(0, 16) : '—');

/**
 * The students of «دخول الطلاب وعرض النتائج» (owner's request, 2026-12-07): name, class and section, whether they have
 * a sign-in account, how many times they signed in and when last, how many times they opened their results, and their
 * ID — saved on the device («تذكّرني»), forgotten (failed sign-ins since), not saved, never used, or no account yet.
 */
export default function StudentAccessList({ students, summary, state, filters }: Props) {
    const a = t().results.studentAccess;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: '/results' },
        { title: a.title, href: '/results/student-access' },
        { title: a.listTitle, href: '/results/student-access/students' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Content students={students} summary={summary} state={state} filters={filters} />
        </AppLayout>
    );
}

function Content({ students, state, filters }: Props) {
    const a = t().results.studentAccess;
    const rows = useMemo(() => students.map((s) => ({ ...s, id: s.enrollment_id })), [students]);
    const selection = useAttendanceSelection(rows, (row) => row.id, 'results-student-access');
    const columns: AttendanceColumn<Student & { id: number }>[] = [
        { id: 'name', header: a.name, kind: 'name', cell: (r) => <bdi>{r.name}</bdi>, text: (r) => r.name },
        { id: 'code', header: a.code, kind: 'num', cell: (r) => <span dir="ltr">{r.code ?? '—'}</span>, text: (r) => r.code ?? '' },
        { id: 'class', header: a.klass, kind: 'text', cell: (r) => r.class },
        { id: 'section', header: a.section, kind: 'num', cell: (r) => r.section },
        { id: 'account', header: a.account, kind: 'text', cell: (r) => (r.has_account ? a.yes : a.no) },
        { id: 'sign_ins', header: a.signIns, kind: 'num', cell: (r) => r.sign_ins },
        { id: 'last_sign_in', header: a.lastSignIn, kind: 'text', cell: (r) => <span dir="ltr">{when(r.last_sign_in)}</span>, text: (r) => when(r.last_sign_in) },
        { id: 'views', header: a.views, kind: 'num', cell: (r) => r.views },
        { id: 'last_view', header: a.lastView, kind: 'text', cell: (r) => <span dir="ltr">{when(r.last_view)}</span>, text: (r) => when(r.last_view) },
        { id: 'state', header: a.idState, kind: 'status', tone: (r) => STATE_TONE[r.state], cell: (r) => a.states[r.state], text: (r) => a.states[r.state] },
    ];
    const viewer = useRowViewer(columns, (r) => r.name);

    const editGroups = useMemo(
        () => [
            resultsSelectionGroup('results-student-access-selection', selection.targets, viewer.open, {
                inline: { active: false, start: null, save: () => undefined, cancel: () => undefined },
                modify: null,
                readOnlyTitle: a.listTitle,
            }),
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets],
    );
    useResultsEditRibbon('access', editGroups);

    const go = (next: Record<string, unknown>) =>
        visitWith('/results/student-access/students', { academic_year_id: filters.academic_year_id, state, ...next } as never);
    const yearSpec = useYearFilterSpec(filters.academic_year_id, (year) => go({ academic_year_id: year }));
    useAttendanceHomeFilters(
        [
            yearSpec,
            {
                key: 'status',
                type: 'single',
                label: a.stateFilter,
                value: FILTERS.includes(state) ? state : 'all',
                options: FILTERS.map((value) => ({ value, label: a.filters[value] })),
                onChange: (value: string) => value !== '' && go({ state: value }),
            },
        ],
        null,
        [filters.academic_year_id, state, yearSpec.options.length],
    );

    const title = `${a.listTitle} — ${a.filters[FILTERS.includes(state) ? state : 'all']}`;

    return (
        <ResultsPage title={title} current="access">
            <AttendanceTable
                caption={title}
                storageKey="results-student-access"
                rows={rows}
                rowKey={(r) => r.id}
                columns={columns}
                emptyText={a.empty}
                selection={selection}
                onOpen={(r) => viewer.open([r])}
            />
            {viewer.element}
        </ResultsPage>
    );
}
