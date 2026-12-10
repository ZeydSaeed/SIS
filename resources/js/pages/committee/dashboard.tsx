import { router } from '@inertiajs/react';
import { BellRing, CalendarClock, ClipboardCheck, FolderOpen } from 'lucide-react';
import { useMemo } from 'react';
import { AttendanceTable, selectionGroup, useAttendanceSelection, useRowViewer, type AttendanceColumn } from '@/components/attendance/attendance-chrome';
import { DEADLINE_TONE, SHEET_TONE, useCommitteeAbility, useCommitteeSections, useCommitteeShell, type DeadlineRow, type SheetRow } from '@/components/committee/committee-chrome';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import { SystemModulePage, useSystemModuleRibbon } from '@/components/sis/system-module-page';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

type Props = { deadlines: DeadlineRow[]; late: SheetRow[] };
type Kpi = { id: number; label: string; value: number; tone: number; href: string };

export default function CommitteeDashboard(props: Props) {
    const c = t().committee;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: c.title, href: '/committee' },
        { title: c.sections.dashboard, href: '/committee/dashboard' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <DashboardContent {...props} />
        </AppLayout>
    );
}

/** «لوحة اللجنة»: the year's figures, the deadlines, and the sheets past their deadline (the committee's first task). */
function DashboardContent({ deadlines, late }: Props) {
    const c = t().committee;
    const k = c.kpi;
    const col = c.cols;
    const sections = useCommitteeSections();
    const counts = useCommitteeShell()?.counts ?? {};
    const canNotify = useCommitteeAbility('notify');

    const kpis = useMemo(
        (): Kpi[] => [
            { id: 1, label: k.sheets, value: counts.sheets ?? 0, tone: 0, href: '/committee/monitor' },
            { id: 2, label: k.approved, value: counts.approved ?? 0, tone: 1, href: '/committee/review?status=4,5' },
            { id: 3, label: k.inReview, value: counts.in_review ?? 0, tone: 3, href: '/committee/review?status=2,3' },
            { id: 4, label: k.draft, value: counts.draft ?? 0, tone: 4, href: '/committee/monitor?status=1' },
            { id: 5, label: k.late, value: counts.late ?? 0, tone: 2, href: '/committee/monitor?flag=1' },
            { id: 6, label: k.audited, value: counts.audited ?? 0, tone: 1, href: '/committee/review?flag=4' },
            { id: 7, label: k.correction, value: counts.correction ?? 0, tone: 2, href: '/committee/review?flag=2' },
            { id: 8, label: k.deadlinesOpen, value: counts.deadlines_open ?? 0, tone: 1, href: '/committee/deadlines' },
            { id: 9, label: k.deadlinesClosed, value: counts.deadlines_closed ?? 0, tone: 2, href: '/committee/deadlines' },
            { id: 10, label: k.extensions, value: counts.extensions ?? 0, tone: 3, href: '/committee/deadlines' },
            { id: 11, label: k.committees, value: counts.committees ?? 0, tone: 4, href: '/committee/committees' },
            { id: 12, label: k.members, value: counts.members ?? 0, tone: 0, href: '/committee/committees' },
            { id: 13, label: k.notices, value: counts.notices ?? 0, tone: 0, href: '/committee/notices' },
            { id: 14, label: k.unread, value: counts.unread ?? 0, tone: 3, href: '/committee/notices' },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [counts],
    );
    const kpiColumns: AttendanceColumn<Kpi>[] = [
        { id: 'label', className: 'sis-col-tint--identity', header: col.kpi, kind: 'name', cell: (r) => r.label },
        { id: 'value', header: col.value, kind: 'status', tone: (r) => r.tone, cell: (r) => <span dir="ltr">{r.value}</span>, sort: (r) => r.value },
    ];
    const deadlineColumns: AttendanceColumn<DeadlineRow>[] = [
        { id: 'title', className: 'sis-col-tint--identity', header: col.title, kind: 'name', cell: (r) => r.title },
        { id: 'scope', className: 'sis-col-tint--access', header: col.subject, kind: 'text', cell: (r) => [r.item, r.subject, r.class_name, r.section].filter(Boolean).join(' · ') || c.all },
        { id: 'closes', className: 'sis-col-tint--time', header: col.closes, kind: 'text', cell: (r) => <span dir="ltr">{r.closes_at}</span> },
        { id: 'state', header: col.state, kind: 'status', tone: (r) => DEADLINE_TONE[r.state], cell: (r) => c.deadlineState[r.state] },
    ];
    const lateColumns: AttendanceColumn<SheetRow>[] = [
        { id: 'teachers', className: 'sis-col-tint--identity', header: col.teachers, kind: 'name', cell: (r) => r.teachers ?? c.none },
        { id: 'subject', className: 'sis-col-tint--access', header: col.subject, kind: 'text', cell: (r) => r.subject },
        { id: 'place', className: 'sis-col-tint--link', header: col.section, kind: 'text', cell: (r) => `${r.class_name} — ${r.section}` },
        { id: 'period', header: col.period, kind: 'text', cell: (r) => r.item },
        { id: 'percent', header: col.percent, kind: 'status', tone: (r) => (r.percent >= 100 ? 1 : r.percent >= 50 ? 3 : 2), cell: (r) => <span dir="ltr">{r.percent}%</span>, sort: (r) => r.percent },
        { id: 'closes', className: 'sis-col-tint--time', header: col.closes, kind: 'text', cell: (r) => <span dir="ltr">{r.closes_at ?? c.none}</span> },
        { id: 'status', header: col.sheetStatus, kind: 'status', tone: (r) => SHEET_TONE[r.status], cell: (r) => c.sheetStatus[r.status] },
    ];

    const kpiSelection = useAttendanceSelection(kpis, (r) => r.id, 'committee-dashboard-kpis');
    const lateSelection = useAttendanceSelection(late, (r) => r.id, 'committee-dashboard-late');
    const kpiViewer = useRowViewer(kpiColumns, (r) => r.label);
    const lateViewer = useRowViewer(lateColumns, (r) => r.subject);
    const edit = useMemo(
        (): PageRibbonGroup[] => [
            selectionGroup('committee-dash-kpi', kpiSelection.targets, kpiViewer.open, null, {
                extra: [{ id: 'committee-dash-open', label: c.commands.openGradebook, icon: FolderOpen, iconTone: 'ok', disabled: kpiSelection.targets.length !== 1, onSelect: () => kpiSelection.targets[0] && router.visit(kpiSelection.targets[0].href) }],
            }),
            {
                id: 'committee-dash-actions',
                label: c.commands.navigation,
                commands: [
                    { id: 'committee-dash-late', label: c.commands.notifyLate, icon: BellRing, iconTone: 'rose', disabled: !canNotify || late.length === 0, count: late.length || undefined, onSelect: () => router.visit('/committee/notices?late=1') },
                    { id: 'committee-dash-review', label: c.sections.review, icon: ClipboardCheck, iconTone: 'ok', onSelect: () => router.visit('/committee/review?status=2,3') },
                    { id: 'committee-dash-deadlines', label: c.sections.deadlines, icon: CalendarClock, iconTone: 'amber', onSelect: () => router.visit('/committee/deadlines') },
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [kpiSelection.targets, late, canNotify],
    );
    useSystemModuleRibbon('committee-dashboard', c.title, sections, 'dashboard', { edit });

    return (
        <SystemModulePage title={c.sections.dashboard} homeHref="/committee" label={c.title} sections={sections} current="dashboard">
            <div className="sis-grading-dashboard">
                <AttendanceTable caption={c.sections.dashboard} storageKey="committee-dashboard-kpis" rows={kpis} rowKey={(r) => r.id} columns={kpiColumns} emptyText={c.noSheets} selection={kpiSelection} onOpen={(r) => router.visit(r.href)} fit={false} paged pageSize={20} />
                <AttendanceTable caption={`${k.late} (${late.length})`} storageKey="committee-dashboard-late" rows={late} rowKey={(r) => r.id} columns={lateColumns} emptyText={c.noSheets} selection={lateSelection} onOpen={(r) => lateViewer.open([r])} fit={false} paged pageSize={10} />
                <AttendanceTable caption={c.sections.deadlines} storageKey="committee-dashboard-deadlines" rows={deadlines} rowKey={(r) => r.id} columns={deadlineColumns} emptyText={c.noDeadlines} fit={false} paged pageSize={10} onOpen={() => router.visit('/committee/deadlines')} />
                {kpiViewer.element}
                {lateViewer.element}
            </div>
        </SystemModulePage>
    );
}
