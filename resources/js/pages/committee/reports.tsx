import { router } from '@inertiajs/react';
import { Activity, AlarmClock, ClipboardX } from 'lucide-react';
import { useMemo, useState } from 'react';
import { AttendanceTable, selectionGroup, useAttendanceSelection, useRowViewer, type AttendanceColumn } from '@/components/attendance/attendance-chrome';
import { statusGroup, type PanelGroup } from '@/components/grading/grading-chrome';
import { useCommitteeSections } from '@/components/committee/committee-chrome';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import { SystemModulePage, useSystemModuleRibbon } from '@/components/sis/system-module-page';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

type TeacherRow = { id: number; name: string; code: string | null; sheets: number; approved: number; in_review: number; draft: number; late: number; corrections: number; extensions: number; percent: number };

export default function CommitteeReports({ teachers }: { teachers: TeacherRow[] }) {
    const c = t().committee;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: c.title, href: '/committee' },
        { title: c.sections.reports, href: '/committee/reports' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <ReportsContent teachers={teachers} />
        </AppLayout>
    );
}

/** «تقارير اللجنة»: each teacher's sheets, approvals, lateness, corrections asked and extensions — printable as shown. */
function ReportsContent({ teachers }: { teachers: TeacherRow[] }) {
    const c = t().committee;
    const col = c.cols;
    const sections = useCommitteeSections();
    // 1 متأخر، 2 طُلب تصحيح، 3 كل السجلات معتمدة
    const [focus, setFocus] = useState<number[]>([]);
    const rows = useMemo(
        () => teachers.filter((r) => focus.length === 0 || (focus.includes(1) && r.late > 0) || (focus.includes(2) && r.corrections > 0) || (focus.includes(3) && r.sheets > 0 && r.approved === r.sheets)),
        [teachers, focus],
    );
    const columns: AttendanceColumn<TeacherRow>[] = [
        { id: 'name', className: 'sis-col-tint--identity', header: col.teacher, kind: 'name', cell: (r) => r.name },
        { id: 'code', className: 'sis-col-tint--account', header: col.code, kind: 'text', cell: (r) => <span dir="ltr">{r.code ?? c.none}</span> },
        { id: 'sheets', className: 'sis-col-tint--count', header: col.sheets, kind: 'num', cell: (r) => <span dir="ltr">{r.sheets}</span>, sort: (r) => r.sheets },
        { id: 'approved', header: col.approved, kind: 'status', tone: () => 1, cell: (r) => <span dir="ltr">{r.approved}</span>, sort: (r) => r.approved },
        { id: 'review', header: col.inReview, kind: 'status', tone: (r) => (r.in_review > 0 ? 3 : 0), cell: (r) => <span dir="ltr">{r.in_review}</span>, sort: (r) => r.in_review },
        { id: 'draft', header: col.draft, kind: 'status', tone: (r) => (r.draft > 0 ? 4 : 0), cell: (r) => <span dir="ltr">{r.draft}</span>, sort: (r) => r.draft },
        { id: 'late', header: col.late, kind: 'status', tone: (r) => (r.late > 0 ? 2 : 0), cell: (r) => <span dir="ltr">{r.late}</span>, sort: (r) => r.late },
        { id: 'corrections', header: col.corrections, kind: 'status', tone: (r) => (r.corrections > 0 ? 2 : 0), cell: (r) => <span dir="ltr">{r.corrections}</span>, sort: (r) => r.corrections },
        { id: 'extensions', className: 'sis-col-tint--count', header: col.extensions, kind: 'num', cell: (r) => <span dir="ltr">{r.extensions}</span>, sort: (r) => r.extensions },
        { id: 'percent', header: col.approvedShare, kind: 'status', tone: (r) => (r.percent >= 100 ? 1 : r.percent >= 50 ? 3 : 2), cell: (r) => <span dir="ltr">{r.percent}%</span>, sort: (r) => r.percent },
    ];
    const selection = useAttendanceSelection(rows, (r) => r.id, 'committee-reports');
    const viewer = useRowViewer(columns, (r) => r.name);
    const one = selection.targets.length === 1 ? selection.targets[0] : null;
    const edit = useMemo(
        (): PageRibbonGroup[] => [
            selectionGroup('committee-reports-sel', selection.targets, viewer.open, null, {
                extra: [{ id: 'committee-reports-sheets', label: c.sections.monitor, icon: Activity, iconTone: 'forest', disabled: one === null, onSelect: () => one && router.visit(`/committee/monitor?teacher_id=${one.id}`) }],
            }),
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets],
    );
    useSystemModuleRibbon('committee-reports', c.title, sections, 'reports', { edit });
    const labels: Record<number, string> = { 1: c.lateYes, 2: col.corrections, 3: col.approved };
    const panel: PanelGroup[] = [{ ...statusGroup(c.filters.flag, labels, [1, 2, 3], focus, setFocus), id: 'report-flag', icon: focus.includes(2) ? ClipboardX : AlarmClock, tone: 'rose' }];

    return (
        <SystemModulePage title={c.sections.reports} homeHref="/committee" label={c.title} sections={sections} current="reports" panel={panel}>
            <AttendanceTable caption={`${c.sections.reports} (${rows.length})`} storageKey="committee-reports" rows={rows} rowKey={(r) => r.id} columns={columns} emptyText={c.noTeachers} selection={selection} onOpen={(r) => viewer.open([r])} fit={false} pageSize={25} />
            {viewer.element}
        </SystemModulePage>
    );
}
