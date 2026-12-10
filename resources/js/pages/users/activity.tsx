import { History } from 'lucide-react';
import { useMemo } from 'react';
import { AttendanceTable, selectionGroup, useAttendanceSearch, useAttendanceSelection, useRowViewer, type AttendanceColumn } from '@/components/attendance/attendance-chrome';
import { statusGroup, type PanelGroup } from '@/components/grading/grading-chrome';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import { SystemModulePage, useSystemModuleRibbon } from '@/components/sis/system-module-page';
import { idsParam, useUsersSections, visitWith } from '@/components/users/users-chrome';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

type EventRow = { id: number; at: string; action: string; result: string; target: string; actor: string | null; permission: string | null; count: number | null };
type Props = {
    filters: { kind?: number[] | null; search?: string | null };
    events: EventRow[];
    paging: { page: number; perPage: number; total: number; lastPage: number };
};

const PATH = '/users/activity';

export default function UsersActivity(props: Props) {
    const u = t().users;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: u.title, href: '/users' },
        { title: u.sections.activity, href: PATH },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <ActivityContent {...props} />
        </AppLayout>
    );
}

/** «سجل النشاط»: who changed which account, role or permission, and every refused attempt (the security audit log). */
function ActivityContent({ filters, events, paging }: Props) {
    const u = t().users;
    const c = u.cols;
    const sections = useUsersSections();
    const go = (next: Record<string, unknown>) => visitWith(PATH, filters as Record<string, unknown>, { page: null, ...next });

    const columns: AttendanceColumn<EventRow>[] = [
        { id: 'at', className: 'sis-col-tint--time', header: c.at, kind: 'text', cell: (r) => <span dir="ltr">{r.at}</span> },
        { id: 'actor', className: 'sis-col-tint--identity', header: c.actor, kind: 'name', cell: (r) => r.actor ?? u.none },
        { id: 'action', className: 'sis-col-tint--access', header: c.action, kind: 'text', cell: (r) => u.actions[r.action] ?? r.action },
        { id: 'result', header: c.result, kind: 'status', tone: (r) => (r.result === 'success' ? 1 : 2), cell: (r) => u.results[r.result] ?? r.result },
        { id: 'target', className: 'sis-col-tint--link', header: c.target, kind: 'text', cell: (r) => <span dir="ltr">{r.target || u.none}</span> },
        { id: 'permission', className: 'sis-col-tint--account', header: c.permission, kind: 'text', cell: (r) => <span dir="ltr">{r.permission ?? (r.count !== null ? String(r.count) : u.none)}</span> },
    ];
    const selection = useAttendanceSelection(events, (r) => r.id, 'users-activity');
    const viewer = useRowViewer(columns, (r) => u.actions[r.action] ?? r.action);
    const edit = useMemo(
        (): PageRibbonGroup[] => [selectionGroup('users-activity-selection', selection.targets, viewer.open, null)],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets],
    );
    useSystemModuleRibbon('users-activity', u.title, sections, 'activity', { edit });
    useAttendanceSearch(filters.search ?? '', u.search, (q) => go({ search: q }));

    const panel: PanelGroup[] = [{ ...statusGroup(u.filters.activity, u.activityKind, [1, 2, 3, 4], filters.kind ?? [], (v) => go({ kind: idsParam(v) })), id: 'activity', icon: History, tone: 'steel' }];

    return (
        <SystemModulePage title={u.sections.activity} homeHref="/users" label={u.title} sections={sections} current="activity" panel={panel}>
            <AttendanceTable
                caption={u.sections.activity}
                storageKey="users-activity"
                rows={events}
                rowKey={(r) => r.id}
                columns={columns}
                emptyText={u.noEvents}
                selection={selection}
                onOpen={(r) => viewer.open([r])}
                fit={false}
                server={{ ...paging, onPage: (page, perPage) => go({ page, per_page: perPage }) }}
            />
            {viewer.element}
        </SystemModulePage>
    );
}
