import { router } from '@inertiajs/react';
import { MailCheck } from 'lucide-react';
import { useMemo } from 'react';
import { AttendanceTable, selectionGroup, useAttendanceMessages, useAttendanceSelection, useRowViewer, type AttendanceColumn } from '@/components/attendance/attendance-chrome';
import { DEADLINE_TONE, useInboxSections, type DeadlineRow } from '@/components/committee/committee-chrome';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import { SystemModulePage, useSystemModuleRibbon } from '@/components/sis/system-module-page';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

type Notice = { id: number; kind: number; title: string; body: string; at: string; committee: string | null; read: boolean };
type Props = { inbox: { notices: Notice[]; deadlines: DeadlineRow[] }; isTeacher: boolean };

export default function CommitteeInbox(props: Props) {
    const c = t().committee;
    const breadcrumbs: BreadcrumbItem[] = [{ title: c.inboxTitle, href: '/committee/inbox' }];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <InboxContent {...props} />
        </AppLayout>
    );
}

/** «تبليغاتي»: the teacher's notices from the committee and the year's entry deadlines. */
function InboxContent({ inbox, isTeacher }: Props) {
    const c = t().committee;
    const col = c.cols;
    const sections = useInboxSections();
    useAttendanceMessages(isTeacher ? [] : [{ key: 'committee-inbox-not-teacher', text: c.inbox.notTeacher, tone: 'warning' }]);
    const columns: AttendanceColumn<Notice>[] = [
        { id: 'title', className: 'sis-col-tint--identity', header: col.title, kind: 'name', cell: (r) => r.title },
        { id: 'kind', header: col.kind, kind: 'status', tone: (r) => ({ 1: 1, 2: 3, 3: 2, 4: 4 })[r.kind] ?? 0, cell: (r) => c.noticeKind[r.kind] },
        { id: 'body', className: 'sis-col-tint--contact', header: col.body, kind: 'text', cell: (r) => r.body, text: (r) => r.body },
        { id: 'read', header: col.status, kind: 'status', tone: (r) => (r.read ? 0 : 3), cell: (r) => c.readState[r.read ? 1 : 2] },
        { id: 'at', className: 'sis-col-tint--time', header: col.sent, kind: 'text', cell: (r) => <span dir="ltr">{r.at}</span> },
    ];
    const deadlineColumns: AttendanceColumn<DeadlineRow>[] = [
        { id: 'title', className: 'sis-col-tint--identity', header: col.title, kind: 'name', cell: (r) => r.title },
        { id: 'scope', className: 'sis-col-tint--access', header: col.subject, kind: 'text', cell: (r) => [r.item, r.subject, r.class_name, r.section].filter(Boolean).join(' · ') || c.all },
        { id: 'closes', className: 'sis-col-tint--time', header: col.closes, kind: 'text', cell: (r) => <span dir="ltr">{r.closes_at}</span> },
        { id: 'state', header: col.state, kind: 'status', tone: (r) => DEADLINE_TONE[r.state], cell: (r) => c.deadlineState[r.state] },
    ];
    const selection = useAttendanceSelection(inbox.notices, (r) => r.id, 'committee-inbox');
    const viewer = useRowViewer(columns, (r) => r.title);
    const unread = selection.targets.filter((n) => !n.read).map((n) => n.id);
    const markRead = (ids: number[]) => ids.length > 0 && router.post('/committee/inbox/read', { notice_ids: ids }, { preserveScroll: true, preserveState: true });
    const edit = useMemo(
        (): PageRibbonGroup[] => [
            selectionGroup('committee-inbox-sel', selection.targets, (rows) => {
                viewer.open(rows);
                markRead(rows.filter((n) => !n.read).map((n) => n.id));
            }, null, {
                extra: [{ id: 'committee-inbox-read', label: c.commands.markRead, icon: MailCheck, iconTone: 'ok', disabled: unread.length === 0, onSelect: () => markRead(unread) }],
            }),
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets],
    );
    useSystemModuleRibbon('committee-inbox', c.inboxTitle, sections, 'inbox', { edit });

    return (
        <SystemModulePage title={c.inboxTitle} homeHref="/committee/inbox" label={c.inboxTitle} sections={sections} current="inbox">
            <AttendanceTable caption={c.inbox.notices} storageKey="committee-inbox" rows={inbox.notices} rowKey={(r) => r.id} columns={columns} emptyText={c.noNotices} selection={selection} onOpen={(r) => { viewer.open([r]); markRead(r.read ? [] : [r.id]); }} fit={false} paged pageSize={15} />
            <AttendanceTable caption={c.inbox.deadlines} storageKey="committee-inbox-deadlines" rows={inbox.deadlines} rowKey={(r) => r.id} columns={deadlineColumns} emptyText={c.noDeadlines} fit={false} paged pageSize={10} />
            {viewer.element}
        </SystemModulePage>
    );
}
