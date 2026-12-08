import { router } from '@inertiajs/react';
import { BookOpenCheck, ClipboardCheck, FileChartColumn, FilterX, FolderOpen, Gavel, LayoutGrid, ListTree, PenLine, ShieldMinus, Sigma } from 'lucide-react';
import { useMemo } from 'react';
import {
    AttendanceTable,
    selectionGroup,
    useAttendanceHomeFilters,
    useAttendanceSelection,
    useRowViewer,
    useYearFilterSpec,
    visitWith,
    type AttendanceColumn,
} from '@/components/attendance/attendance-chrome';
import {
    chosenIds,
    GradingPage,
    idsParam,
    STATUS_TONE,
    statusGroup,
    toggleId,
    useGradingRibbon,
    usePlaceFilters,
    visitFilters,
} from '@/components/grading/grading-chrome';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

type Dashboard = {
    sheets: Record<'draft' | 'submitted' | 'under_review' | 'approved' | 'locked', number>;
    results: Record<'passed' | 'failed' | 'exempt' | 'incomplete' | 'absent', number>;
    plans: { active: number; draft: number };
    adjustments_pending: number;
    exemptions_pending: number;
    students: number;
    sections: number;
    marks: number;
};
type ProgressRow = { id: number; name: string; sheets: number; draft: number; in_review: number; approved: number };
type Filters = {
    branch_id?: number[] | null;
    department_id?: number[] | null;
    class_id?: number[] | null;
    section_id?: number[] | null;
    subject_id?: number[] | null;
    plan_id?: number[] | null;
    period_id?: number[] | null;
    teacher_id?: number[] | null;
    status?: number[] | null;
};
type Props = { yearId: number; filters?: Filters; dashboard: Dashboard; reports: { progress: ProgressRow[] } };
type Kpi = { id: number; label: string; value: number; tone: number; path: string; query: Record<string, unknown> };

const PATH = '/exams/dashboard';
const PANEL_KEYS = ['branch', 'department', 'class', 'section', 'subject', 'plan', 'period', 'teacher'] as const;

/**
 * «لوحة الدرجات» (/exams/dashboard): where the year's grading stands, and the way into every section. Restored as its
 * own page, opened from the home's card (owner's request, 2026-12-08) — the page of 2026-12-05 unchanged.
 */
export default function GradingDashboard(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().grading.title, href: '/exams' },
        { title: t().grading.sections.dashboard, href: PATH },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <DashboardContent {...props} />
        </AppLayout>
    );
}

/**
 * «لوحة الدرجات» (owner's request, 2026-12-05): the side panel of every grading page (year, places, subject, scheme,
 * period, teacher, result state — each filters the counts and the progress on the server), a full «تحرير» tab
 * (selection, opening, navigation, states) and the very smooth scrolling of the grading pages.
 */
const NO_FILTERS: Filters = {};

function DashboardContent({ yearId, filters = NO_FILTERS, dashboard: d, reports }: Props) {
    const g = t().grading;
    const s = g.sheetStatus;
    const r = g.resultStatus;
    const db = g.dashboard;
    const statuses = chosenIds(filters.status);
    const go = (next: Record<string, unknown>) => visitFilters(PATH, yearId, filters as Record<string, unknown>, next);
    // A section page opens with the dashboard's filters (the same panel keys on every page).
    const withFilters = (path: string, extra: Record<string, unknown> = {}) => {
        const params: Record<string, unknown> = { academic_year_id: yearId };
        Object.entries(filters).forEach(([k, v]) => {
            params[k] = idsParam(chosenIds(v));
        });
        visitWith(path, { ...params, ...extra });
    };
    const filtered = Object.values(filters).some((v) => chosenIds(v).length > 0);

    // Memoised: a fresh array each render would change the selection's targets → the ribbon re-registers → render loop.
    const kpis = useMemo((): Kpi[] => [
        { id: 1, label: `${db.sheets} — ${s[1]}`, value: d.sheets.draft, tone: STATUS_TONE[1], path: '/exams/review', query: { status: '1' } },
        { id: 2, label: `${db.sheets} — ${s[2]}`, value: d.sheets.submitted, tone: STATUS_TONE[2], path: '/exams/review', query: { status: '2' } },
        { id: 3, label: `${db.sheets} — ${s[3]}`, value: d.sheets.under_review, tone: STATUS_TONE[3], path: '/exams/review', query: { status: '3' } },
        { id: 4, label: `${db.sheets} — ${s[4]}`, value: d.sheets.approved, tone: STATUS_TONE[4], path: '/exams/review', query: { status: '4' } },
        { id: 5, label: `${db.sheets} — ${s[5]}`, value: d.sheets.locked, tone: STATUS_TONE[5], path: '/exams/review', query: { status: '5' } },
        { id: 6, label: `${db.results} — ${r[1]}`, value: d.results.passed, tone: 1, path: '/exams/results', query: { status: '1' } },
        { id: 7, label: `${db.results} — ${r[2]}`, value: d.results.failed, tone: 2, path: '/exams/results', query: { status: '2' } },
        { id: 8, label: `${db.results} — ${r[3]}`, value: d.results.exempt, tone: 3, path: '/exams/results', query: { status: '3' } },
        { id: 9, label: `${db.results} — ${r[4]}`, value: d.results.incomplete, tone: 0, path: '/exams/results', query: { status: '4' } },
        { id: 10, label: `${db.results} — ${r[5]}`, value: d.results.absent, tone: 2, path: '/exams/results', query: { status: '5' } },
        { id: 11, label: db.schemesActive, value: d.plans.active, tone: 1, path: '/exams/schemes', query: { status: '2' } },
        { id: 12, label: db.schemesDraft, value: d.plans.draft, tone: 0, path: '/exams/schemes', query: { status: '1' } },
        { id: 13, label: db.adjustmentsPending, value: d.adjustments_pending, tone: 3, path: '/exams/adjustments', query: { status: '1' } },
        { id: 14, label: db.exemptionsPending, value: d.exemptions_pending, tone: 3, path: '/exams/exemptions', query: { status: '1' } },
        { id: 15, label: db.students, value: d.students, tone: 0, path: '/exams/transcript', query: {} },
        { id: 16, label: db.sectionsCount, value: d.sections, tone: 0, path: '/exams/transcript', query: {} },
        { id: 17, label: db.marks, value: d.marks, tone: 0, path: '/exams/gradebook', query: {} },
        // eslint-disable-next-line react-hooks/exhaustive-deps
    ], [d]);
    // The schemes and decisions pages take their own status; the others keep the panel's filters.
    const openKpi = (row: Kpi) =>
        row.path === '/exams/schemes' || row.path === '/exams/adjustments' || row.path === '/exams/exemptions'
            ? visitWith(row.path, { academic_year_id: yearId, ...row.query })
            : withFilters(row.path, row.query);
    const kpiColumns: AttendanceColumn<Kpi>[] = [
        { id: 'label', header: g.common.status, kind: 'name', cell: (row) => row.label },
        { id: 'value', header: g.common.all, kind: 'status', tone: (row) => row.tone, cell: (row) => <span dir="ltr">{row.value}</span>, sort: (row) => row.value },
    ];
    const progressColumns: AttendanceColumn<ProgressRow>[] = [
        { id: 'subject', header: g.common.subject, kind: 'name', cell: (row) => row.name },
        { id: 'sheets', header: db.sheetsCol, kind: 'num', cell: (row) => <span dir="ltr">{row.sheets}</span>, sort: (row) => row.sheets },
        { id: 'draft', header: db.draftCol, kind: 'num', cell: (row) => <span dir="ltr">{row.draft}</span>, sort: (row) => row.draft },
        { id: 'review', header: db.reviewCol, kind: 'num', cell: (row) => <span dir="ltr">{row.in_review}</span>, sort: (row) => row.in_review },
        { id: 'approved', header: db.approvedCol, kind: 'status', tone: (row) => (row.approved === row.sheets && row.sheets > 0 ? 1 : 0), cell: (row) => <span dir="ltr">{row.approved}</span>, sort: (row) => row.approved },
    ];

    const kpiSelection = useAttendanceSelection(kpis, (row) => row.id, 'grading-dashboard-kpis');
    const progressSelection = useAttendanceSelection(reports.progress, (row) => row.id, 'grading-dashboard-progress');
    const kpiViewer = useRowViewer(kpiColumns, (row) => row.label);
    const progressViewer = useRowViewer(progressColumns, (row) => row.name);
    const subjects = progressSelection.targets.map((row) => row.id);
    const bySubjects = (path: string) => withFilters(path, { subject_id: idsParam(subjects) });
    const noSubject = subjects.length === 0;

    const edit = useMemo(
        (): PageRibbonGroup[] => [
            // The progress table's rows (subjects): view, open in the register, review / results / reports of the chosen.
            selectionGroup('grading-dash-selection', progressSelection.targets, progressViewer.open, (rows) => rows[0] && bySubjectsOf(rows), {
                editLabel: db.openGradebook,
                extra: [
                    { id: 'grading-dash-sel-review', label: db.reviewSelected, icon: ClipboardCheck, iconTone: 'amber', disabled: noSubject, title: noSubject ? g.common.chooseFirst : db.reviewSelected, onSelect: () => bySubjects('/exams/review') },
                    { id: 'grading-dash-sel-results', label: db.resultsSelected, icon: Sigma, iconTone: 'education', disabled: noSubject, title: noSubject ? g.common.chooseFirst : db.resultsSelected, onSelect: () => bySubjects('/exams/results') },
                    { id: 'grading-dash-sel-reports', label: db.reportsSelected, icon: FileChartColumn, iconTone: 'steel', disabled: noSubject, title: noSubject ? g.common.chooseFirst : db.reportsSelected, onSelect: () => bySubjects('/exams/reports') },
                ],
            }),
            // The counts table's rows: view, and open the list behind the chosen count.
            selectionGroup(`grading-dash-kpi`, kpiSelection.targets, kpiViewer.open, null, {
                extra: [
                    {
                        id: 'grading-dash-kpi-open',
                        label: db.open,
                        icon: FolderOpen,
                        iconTone: 'ok',
                        disabled: kpiSelection.targets.length !== 1,
                        title: kpiSelection.targets.length !== 1 ? g.common.chooseFirst : db.open,
                        onSelect: () => kpiSelection.targets[0] && openKpi(kpiSelection.targets[0]),
                    },
                ],
            }),
            {
                id: 'grading-dashboard-actions',
                label: g.common.navigation,
                commands: [
                    { id: 'grading-dash-gradebook', label: g.sections.gradebook, icon: PenLine, iconTone: 'ok', onSelect: () => withFilters('/exams/gradebook') },
                    { id: 'grading-dash-review', label: g.sections.review, icon: ClipboardCheck, iconTone: 'amber', count: d.sheets.submitted + d.sheets.under_review, onSelect: () => withFilters('/exams/review', { status: '2,3' }) },
                    { id: 'grading-dash-results', label: g.sections.results, icon: Sigma, iconTone: 'education', onSelect: () => withFilters('/exams/results') },
                    { id: 'grading-dash-transcript', label: g.sections.transcript, icon: BookOpenCheck, iconTone: 'forest', onSelect: () => withFilters('/exams/transcript') },
                    { id: 'grading-dash-schemes', label: g.sections.schemes, icon: ListTree, iconTone: 'authority', onSelect: () => router.visit('/exams/schemes') },
                    { id: 'grading-dash-adjustments', label: g.sections.adjustments, icon: Gavel, iconTone: 'rose', count: d.adjustments_pending, onSelect: () => router.visit('/exams/adjustments?status=1') },
                    { id: 'grading-dash-exemptions', label: g.sections.exemptions, icon: ShieldMinus, iconTone: 'growth', count: d.exemptions_pending, onSelect: () => router.visit('/exams/exemptions?status=1') },
                ],
            },
            {
                id: 'grading-dashboard-statuses',
                label: g.common.status,
                commands: [
                    { id: 'grading-dash-all', label: g.common.allStatuses, icon: LayoutGrid, iconTone: 'sky', pressed: statuses.length === 0, onSelect: () => go({ status: null }) },
                    ...[1, 2, 3, 4, 5].map((code) => ({
                        id: `grading-dash-status-${code}`,
                        label: r[code],
                        icon: LayoutGrid,
                        iconTone: (code === 1 ? 'ok' : code === 2 || code === 5 ? 'danger' : 'amber') as 'ok' | 'danger' | 'amber',
                        pressed: statuses.includes(code),
                        count: [d.results.passed, d.results.failed, d.results.exempt, d.results.incomplete, d.results.absent][code - 1] || undefined,
                        onSelect: () => go({ status: toggleId(statuses, code) }),
                    })),
                    {
                        id: 'grading-dash-clear',
                        label: g.panel.clearAll,
                        icon: FilterX,
                        iconTone: 'rose',
                        disabled: !filtered,
                        onSelect: () => visitWith(PATH, { academic_year_id: yearId }),
                    },
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [d, filters, progressSelection.targets, kpiSelection.targets],
    );
    // «فتح في سجل الدرجات»: the chosen subjects in the register, at the panel's places.
    function bySubjectsOf(rows: ProgressRow[]) {
        withFilters('/exams/gradebook', { subject_id: idsParam(rows.map((row) => row.id)) });
    }
    useGradingRibbon('dashboard', { edit });
    const yearSpec = useYearFilterSpec(yearId, (year) => visitWith(PATH, { academic_year_id: year }));
    useAttendanceHomeFilters([yearSpec], null, [yearId, yearSpec.options.length]);

    const panel = [
        ...usePlaceFilters(PATH, { academic_year_id: yearId, ...filters }, [...PANEL_KEYS]),
        statusGroup(g.common.status, r, [1, 2, 3, 4, 5], statuses, (v) => go({ status: v })),
    ];

    return (
        <GradingPage title={db.title} current="dashboard" panel={panel}>
            {/* «سموث جدا جدا»: the wheel glides the page as on the student result (useSmoothWindowScroll). */}
            <div className="sis-grading-dashboard sis-grading-smooth">
                <AttendanceTable
                    caption={db.kpis}
                    storageKey="grading-dashboard-kpis"
                    rows={kpis}
                    rowKey={(row) => row.id}
                    columns={kpiColumns}
                    emptyText={g.common.noData}
                    selection={kpiSelection}
                    onOpen={openKpi}
                    fit={false}
                    pageSize={20}
                />
                <AttendanceTable
                    caption={db.progress}
                    storageKey="grading-dashboard-progress"
                    rows={reports.progress}
                    rowKey={(row) => row.id}
                    columns={progressColumns}
                    emptyText={db.noSheets}
                    fit={false}
                    selection={progressSelection}
                    onOpen={(row) => withFilters('/exams/review', { subject_id: String(row.id) })}
                />
                {kpiViewer.element}
                {progressViewer.element}
            </div>
        </GradingPage>
    );
}
