import { router } from '@inertiajs/react';
import { BarChart3, ClipboardList, Rows3, Users } from 'lucide-react';
import { useMemo, useState } from 'react';
import {
    AttendanceTable,
    useAttendanceHomeFilters,
    useYearFilterSpec,
    visitWith,
    type AttendanceColumn,
} from '@/components/attendance/attendance-chrome';
import { GradingPage, useGradingRibbon } from '@/components/grading/grading-chrome';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

type SubjectRow = { id: number; name: string; students: number; passed: number; failed: number; exempt: number; incomplete: number; average: number | null; b0: number; b50: number; b60: number; b70: number; b80: number; b90: number };
type SectionRow = { id: number; name: string; class_name: string; results: number; passed: number; failed: number; average: number | null };
type ProgressRow = { id: number; name: string; sheets: number; draft: number; in_review: number; approved: number };
type TeacherRow = { id: number; name: string; entries: number; current: number; corrections: number; last_entry: string | null };
type RankRow = { id: number; name: string; code: string | null; class_name: string; section_name: string; subjects: number; passed: number; failed: number; average: number | null; section_rank: number; school_rank: number };
type Props = { yearId: number; reports: { subjects: SubjectRow[]; sections: SectionRow[]; progress: ProgressRow[]; teachers: TeacherRow[]; ranking: RankRow[] } };
type View = 'subjects' | 'distribution' | 'sections' | 'ranking' | 'progress' | 'teachers';

const n = (v: number | null | undefined) => <span dir="ltr">{v ?? '—'}</span>;
const rate = (passed: number, total: number) => (total === 0 ? '—' : `${((passed / total) * 100).toFixed(1)}%`);

/** «التقارير» — pass / fail by subject and section, the mark distribution, entry progress and entry activity. */
export default function GradingReports(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().grading.title, href: '/exams' },
        { title: t().grading.reports.title, href: '/exams/reports' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <ReportsContent {...props} />
        </AppLayout>
    );
}

function ReportsContent({ yearId, reports }: Props) {
    const g = t().grading;
    const rp = g.reports;
    const [view, setView] = useState<View>('subjects');

    const subjectColumns: AttendanceColumn<SubjectRow>[] = [
        { id: 'name', header: g.common.subject, kind: 'name', cell: (r) => r.name },
        { id: 'students', header: g.shell.students, kind: 'num', cell: (r) => n(r.students), sort: (r) => r.students },
        { id: 'passed', header: g.resultStatus[1], kind: 'num', cell: (r) => n(r.passed), sort: (r) => r.passed },
        { id: 'failed', header: g.resultStatus[2], kind: 'num', cell: (r) => n(r.failed), sort: (r) => r.failed },
        { id: 'exempt', header: g.resultStatus[3], kind: 'num', cell: (r) => n(r.exempt), sort: (r) => r.exempt },
        { id: 'incomplete', header: g.resultStatus[4], kind: 'num', cell: (r) => n(r.incomplete), sort: (r) => r.incomplete },
        { id: 'rate', header: rp.passRate, kind: 'status', tone: (r) => (r.students > 0 && r.passed / r.students >= 0.5 ? 1 : 2), cell: (r) => <span dir="ltr">{rate(r.passed, r.students)}</span>, sort: (r) => (r.students === 0 ? 0 : r.passed / r.students) },
        { id: 'avg', header: rp.average, kind: 'num', cell: (r) => n(r.average), sort: (r) => r.average ?? -1 },
    ];
    const distributionColumns: AttendanceColumn<SubjectRow>[] = [
        { id: 'name', header: g.common.subject, kind: 'name', cell: (r) => r.name },
        ...(['b0', 'b50', 'b60', 'b70', 'b80', 'b90'] as const).map(
            (k, i): AttendanceColumn<SubjectRow> => ({
                id: k,
                header: ['< 50', '50–59', '60–69', '70–79', '80–89', '≥ 90'][i],
                kind: 'num',
                cell: (r) => n(r[k]),
                sort: (r) => r[k],
            }),
        ),
    ];
    const sectionColumns: AttendanceColumn<SectionRow>[] = [
        { id: 'class', header: g.common.className, kind: 'name', cell: (r) => r.class_name },
        { id: 'section', header: g.common.sectionName, kind: 'num', cell: (r) => <span dir="ltr">{r.name}</span>, text: (r) => r.name },
        { id: 'results', header: g.dashboard.results, kind: 'num', cell: (r) => n(r.results), sort: (r) => r.results },
        { id: 'passed', header: g.resultStatus[1], kind: 'num', cell: (r) => n(r.passed), sort: (r) => r.passed },
        { id: 'failed', header: g.resultStatus[2], kind: 'num', cell: (r) => n(r.failed), sort: (r) => r.failed },
        { id: 'rate', header: rp.passRate, kind: 'status', tone: (r) => (r.results > 0 && r.passed / r.results >= 0.5 ? 1 : 2), cell: (r) => <span dir="ltr">{rate(r.passed, r.results)}</span> },
        { id: 'avg', header: rp.average, kind: 'num', cell: (r) => n(r.average), sort: (r) => r.average ?? -1 },
    ];
    const progressColumns: AttendanceColumn<ProgressRow>[] = [
        { id: 'name', header: g.common.subject, kind: 'name', cell: (r) => r.name },
        { id: 'sheets', header: g.dashboard.sheetsCol, kind: 'num', cell: (r) => n(r.sheets), sort: (r) => r.sheets },
        { id: 'draft', header: g.dashboard.draftCol, kind: 'num', cell: (r) => n(r.draft), sort: (r) => r.draft },
        { id: 'review', header: g.dashboard.reviewCol, kind: 'num', cell: (r) => n(r.in_review), sort: (r) => r.in_review },
        { id: 'approved', header: g.dashboard.approvedCol, kind: 'status', tone: (r) => (r.approved === r.sheets && r.sheets > 0 ? 1 : 0), cell: (r) => n(r.approved), sort: (r) => r.approved },
    ];
    const teacherColumns: AttendanceColumn<TeacherRow>[] = [
        { id: 'name', header: g.assignments.teacher, kind: 'name', cell: (r) => r.name },
        { id: 'entries', header: rp.entries, kind: 'num', cell: (r) => n(r.entries), sort: (r) => r.entries },
        { id: 'current', header: rp.current, kind: 'num', cell: (r) => n(r.current), sort: (r) => r.current },
        { id: 'corrections', header: rp.corrections, kind: 'num', cell: (r) => n(r.corrections), sort: (r) => r.corrections },
        { id: 'last', header: rp.lastEntry, kind: 'text', cell: (r) => <span dir="ltr">{r.last_entry?.slice(0, 16) ?? '—'}</span>, text: (r) => r.last_entry ?? '' },
    ];

    const rankColumns: AttendanceColumn<RankRow>[] = [
        { id: 'student', header: g.common.student, kind: 'name', cell: (r) => r.name },
        { id: 'class', header: g.common.className, kind: 'text', cell: (r) => `${r.class_name} — ${r.section_name}` },
        { id: 'subjects', header: g.common.subject, kind: 'num', cell: (r) => n(r.subjects), sort: (r) => r.subjects },
        { id: 'passed', header: g.resultStatus[1], kind: 'num', cell: (r) => n(r.passed), sort: (r) => r.passed },
        { id: 'failed', header: g.resultStatus[2], kind: 'status', tone: (r) => (r.failed > 0 ? 2 : 1), cell: (r) => n(r.failed), sort: (r) => r.failed },
        { id: 'avg', header: rp.average, kind: 'num', cell: (r) => n(r.average), sort: (r) => r.average ?? -1 },
        { id: 'section_rank', header: rp.sectionRank, kind: 'num', cell: (r) => n(r.section_rank), sort: (r) => r.section_rank },
        { id: 'school_rank', header: rp.schoolRank, kind: 'num', cell: (r) => n(r.school_rank), sort: (r) => r.school_rank },
    ];

    const views: Array<{ key: View; label: string; icon: typeof BarChart3; tone: 'education' | 'sky' | 'forest' | 'amber' | 'steel' }> = [
        { key: 'subjects', label: rp.bySubject, icon: BarChart3, tone: 'education' },
        { key: 'distribution', label: rp.distribution, icon: BarChart3, tone: 'sky' },
        { key: 'sections', label: rp.bySection, icon: Rows3, tone: 'forest' },
        { key: 'ranking', label: rp.ranking, icon: Users, tone: 'education' },
        { key: 'progress', label: rp.progress, icon: ClipboardList, tone: 'amber' },
        { key: 'teachers', label: rp.teachers, icon: Users, tone: 'steel' },
    ];
    const viewCommands = views.map((v) => ({ id: `grading-report-view-${v.key}`, label: v.label, icon: v.icon, iconTone: v.tone, pressed: view === v.key, onSelect: () => setView(v.key) }));
    const edit = useMemo((): PageRibbonGroup[] => [{ id: 'grading-reports-views', label: rp.title, commands: viewCommands }], [view]); // eslint-disable-line react-hooks/exhaustive-deps
    useGradingRibbon('reports', { edit, reports: viewCommands, exportUrl: `/exams/results/export?academic_year_id=${yearId}` });
    const yearSpec = useYearFilterSpec(yearId, (year) => visitWith('/exams/reports', { academic_year_id: year }));
    useAttendanceHomeFilters([yearSpec], null, [yearId, yearSpec.options.length]);
    const label = views.find((v) => v.key === view)?.label ?? rp.title;

    return (
        <GradingPage title={`${rp.title} — ${label}`} current="reports">
            {view === 'subjects' ? <AttendanceTable caption={label} storageKey="grading-report-subjects" rows={reports.subjects} rowKey={(r) => r.id} columns={subjectColumns} emptyText={g.results.empty} onOpen={(r) => router.visit(`/exams/results?subject_id=${r.id}`)} /> : null}
            {view === 'distribution' ? <AttendanceTable caption={label} storageKey="grading-report-distribution" rows={reports.subjects} rowKey={(r) => r.id} columns={distributionColumns} emptyText={g.results.empty} /> : null}
            {view === 'sections' ? <AttendanceTable caption={label} storageKey="grading-report-sections" rows={reports.sections} rowKey={(r) => r.id} columns={sectionColumns} emptyText={g.results.empty} onOpen={(r) => router.visit(`/exams/results?section_id=${r.id}`)} /> : null}
            {view === 'ranking' ? <AttendanceTable caption={label} storageKey="grading-report-ranking" rows={reports.ranking} rowKey={(r) => r.id} columns={rankColumns} emptyText={g.results.empty} onOpen={(r) => router.visit(`/exams/transcript?enrollment_id=${r.id}`)} /> : null}
            {view === 'progress' ? <AttendanceTable caption={label} storageKey="grading-report-progress" rows={reports.progress} rowKey={(r) => r.id} columns={progressColumns} emptyText={g.dashboard.noSheets} onOpen={(r) => router.visit(`/exams/review?subject_id=${r.id}`)} /> : null}
            {view === 'teachers' ? <AttendanceTable caption={label} storageKey="grading-report-teachers" rows={reports.teachers} rowKey={(r) => r.id} columns={teacherColumns} emptyText={g.common.noData} /> : null}
        </GradingPage>
    );
}
