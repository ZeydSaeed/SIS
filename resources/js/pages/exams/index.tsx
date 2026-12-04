import { router } from '@inertiajs/react';
import { ClipboardCheck, Gavel, ListTree, PenLine, ShieldMinus, Sigma } from 'lucide-react';
import { useMemo } from 'react';
import {
    AttendanceTable,
    useAttendanceHomeFilters,
    useYearFilterSpec,
    visitWith,
    type AttendanceColumn,
} from '@/components/attendance/attendance-chrome';
import { GradingPage, STATUS_TONE, useGradingRibbon } from '@/components/grading/grading-chrome';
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
type Props = { yearId: number; dashboard: Dashboard; reports: { progress: ProgressRow[] } };
type Kpi = { id: number; label: string; value: number; tone: number; href: string };

/** «نظام الدرجات» — the dashboard: where the year's grading stands, and the way into every section. */
export default function GradingDashboard(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [{ title: t().grading.title, href: '/exams' }];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <DashboardContent {...props} />
        </AppLayout>
    );
}

function DashboardContent({ yearId, dashboard: d, reports }: Props) {
    const g = t().grading;
    const s = g.sheetStatus;
    const r = g.resultStatus;

    const kpis: Kpi[] = [
        { id: 1, label: `${g.dashboard.sheets} — ${s[1]}`, value: d.sheets.draft, tone: STATUS_TONE[1], href: '/exams/review?status=1' },
        { id: 2, label: `${g.dashboard.sheets} — ${s[2]}`, value: d.sheets.submitted, tone: STATUS_TONE[2], href: '/exams/review?status=2' },
        { id: 3, label: `${g.dashboard.sheets} — ${s[3]}`, value: d.sheets.under_review, tone: STATUS_TONE[3], href: '/exams/review?status=3' },
        { id: 4, label: `${g.dashboard.sheets} — ${s[4]}`, value: d.sheets.approved, tone: STATUS_TONE[4], href: '/exams/review?status=4' },
        { id: 5, label: `${g.dashboard.sheets} — ${s[5]}`, value: d.sheets.locked, tone: STATUS_TONE[5], href: '/exams/review?status=5' },
        { id: 6, label: `${g.dashboard.results} — ${r[1]}`, value: d.results.passed, tone: 1, href: '/exams/results?status=1' },
        { id: 7, label: `${g.dashboard.results} — ${r[2]}`, value: d.results.failed, tone: 2, href: '/exams/results?status=2' },
        { id: 8, label: `${g.dashboard.results} — ${r[4]}`, value: d.results.incomplete, tone: 0, href: '/exams/results?status=4' },
        { id: 9, label: g.dashboard.schemesActive, value: d.plans.active, tone: 1, href: '/exams/schemes?status=2' },
        { id: 10, label: g.dashboard.schemesDraft, value: d.plans.draft, tone: 0, href: '/exams/schemes?status=1' },
        { id: 11, label: g.dashboard.adjustmentsPending, value: d.adjustments_pending, tone: 3, href: '/exams/adjustments?status=1' },
        { id: 12, label: g.dashboard.exemptionsPending, value: d.exemptions_pending, tone: 3, href: '/exams/exemptions?status=1' },
    ];
    const kpiColumns: AttendanceColumn<Kpi>[] = [
        { id: 'label', header: g.common.status, kind: 'name', cell: (row) => row.label },
        { id: 'value', header: g.common.all, kind: 'status', tone: (row) => row.tone, cell: (row) => <span dir="ltr">{row.value}</span>, sort: (row) => row.value },
    ];
    const progressColumns: AttendanceColumn<ProgressRow>[] = [
        { id: 'subject', header: g.common.subject, kind: 'name', cell: (row) => row.name },
        { id: 'sheets', header: g.dashboard.sheetsCol, kind: 'num', cell: (row) => <span dir="ltr">{row.sheets}</span>, sort: (row) => row.sheets },
        { id: 'draft', header: g.dashboard.draftCol, kind: 'num', cell: (row) => <span dir="ltr">{row.draft}</span>, sort: (row) => row.draft },
        { id: 'review', header: g.dashboard.reviewCol, kind: 'num', cell: (row) => <span dir="ltr">{row.in_review}</span>, sort: (row) => row.in_review },
        { id: 'approved', header: g.dashboard.approvedCol, kind: 'status', tone: (row) => (row.approved === row.sheets && row.sheets > 0 ? 1 : 0), cell: (row) => <span dir="ltr">{row.approved}</span>, sort: (row) => row.approved },
    ];

    const edit = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: 'grading-dashboard-actions',
                label: g.common.navigation,
                commands: [
                    { id: 'grading-dash-gradebook', label: g.sections.gradebook, icon: PenLine, iconTone: 'ok', onSelect: () => router.visit('/exams/gradebook') },
                    { id: 'grading-dash-review', label: g.sections.review, icon: ClipboardCheck, iconTone: 'amber', count: d.sheets.submitted + d.sheets.under_review, onSelect: () => router.visit('/exams/review?status=2') },
                    { id: 'grading-dash-results', label: g.sections.results, icon: Sigma, iconTone: 'education', onSelect: () => router.visit('/exams/results') },
                    { id: 'grading-dash-schemes', label: g.sections.schemes, icon: ListTree, iconTone: 'authority', onSelect: () => router.visit('/exams/schemes') },
                    { id: 'grading-dash-adjustments', label: g.sections.adjustments, icon: Gavel, iconTone: 'rose', count: d.adjustments_pending, onSelect: () => router.visit('/exams/adjustments?status=1') },
                    { id: 'grading-dash-exemptions', label: g.sections.exemptions, icon: ShieldMinus, iconTone: 'growth', count: d.exemptions_pending, onSelect: () => router.visit('/exams/exemptions?status=1') },
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [d],
    );
    useGradingRibbon('dashboard', { edit });
    const yearSpec = useYearFilterSpec(yearId, (year) => visitWith('/exams', { academic_year_id: year }));
    useAttendanceHomeFilters([yearSpec], null, [yearId, yearSpec.options.length]);

    return (
        <GradingPage title={g.dashboard.title} current="dashboard">
            <AttendanceTable
                caption={g.dashboard.title}
                storageKey="grading-dashboard-kpis"
                rows={kpis}
                rowKey={(row) => row.id}
                columns={kpiColumns}
                emptyText={g.common.noData}
                onOpen={(row) => router.visit(row.href)}
                fit={false}
                pageSize={12}
            />
            <AttendanceTable
                caption={g.dashboard.progress}
                storageKey="grading-dashboard-progress"
                rows={reports.progress}
                rowKey={(row) => row.id}
                columns={progressColumns}
                emptyText={g.dashboard.noSheets}
                onOpen={(row) => router.visit(`/exams/review?subject_id=${row.id}`)}
            />
        </GradingPage>
    );
}
