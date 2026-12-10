import { Megaphone, Send } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { AttendanceTable, AttendanceWindow, selectionGroup, useAttendanceSelection, useRowViewer, type AttendanceColumn } from '@/components/attendance/attendance-chrome';
import { statusGroup, type PanelGroup } from '@/components/grading/grading-chrome';
import { RegistryListField, RegistryTextField } from '@/components/organization/registry-sheet';
import { committeePost, useCommitteeAbility, useCommitteeSections, useCommitteeShell, type CommitteeRow, type DeadlineRow, type Lookups } from '@/components/committee/committee-chrome';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import { SystemModulePage, useSystemModuleRibbon } from '@/components/sis/system-module-page';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';
import { TeacherChooser } from './committees';

type NoticeRow = { id: number; kind: number; title: string; body: string; at: string; committee: string | null; sent_by: string | null; recipients: number; read: number };
type Props = { notices: NoticeRow[]; committees: CommitteeRow[]; deadlines: DeadlineRow[]; lookups: Lookups };
type Form = { kind: string; title: string; body: string; committee: string; deadline: string; audience: string; teachers: number[] };

export default function CommitteeNotices(props: Props) {
    const c = t().committee;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: c.title, href: '/committee' },
        { title: c.sections.notices, href: '/committee/notices' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <NoticesContent {...props} />
        </AppLayout>
    );
}

/** «التبليغات»: what the committee tells the teachers (entry opens, deadline reminders, returned sheets), and who read it. */
function NoticesContent({ notices, committees, deadlines, lookups }: Props) {
    const c = t().committee;
    const col = c.cols;
    const f = c.form;
    const sections = useCommitteeSections();
    const yearId = useCommitteeShell()?.yearId ?? 0;
    const canNotify = useCommitteeAbility('notify');
    const [kinds, setKinds] = useState<number[]>([]);
    const rows = useMemo(() => notices.filter((n) => kinds.length === 0 || kinds.includes(n.kind)), [notices, kinds]);
    const [form, setForm] = useState<Form | null>(null);
    const blank = (): Form => ({ kind: '4', title: '', body: '', committee: '', deadline: '', audience: 'all', teachers: [] });
    // «تذكير المتأخرين» from the dashboard / monitor opens the reminder ready to send.
    useEffect(() => {
        if (canNotify && new URLSearchParams(window.location.search).get('late') === '1') {
            setForm({ ...blank(), kind: '2', title: c.lateTemplate.title, body: c.lateTemplate.body });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const columns: AttendanceColumn<NoticeRow>[] = [
        { id: 'title', className: 'sis-col-tint--identity', header: col.title, kind: 'name', cell: (r) => r.title },
        { id: 'kind', header: col.kind, kind: 'status', tone: (r) => ({ 1: 1, 2: 3, 3: 2, 4: 4 })[r.kind] ?? 0, cell: (r) => c.noticeKind[r.kind] },
        { id: 'body', className: 'sis-col-tint--contact', header: col.body, kind: 'text', cell: (r) => (r.body.length > 80 ? `${r.body.slice(0, 80)}…` : r.body), text: (r) => r.body },
        { id: 'recipients', className: 'sis-col-tint--count', header: col.recipients, kind: 'num', cell: (r) => <span dir="ltr">{r.recipients}</span>, sort: (r) => r.recipients },
        { id: 'read', header: col.read, kind: 'status', tone: (r) => (r.recipients > 0 && r.read === r.recipients ? 1 : r.read > 0 ? 3 : 0), cell: (r) => <span dir="ltr">{`${r.read} / ${r.recipients}`}</span>, sort: (r) => r.read },
        { id: 'committee', className: 'sis-col-tint--access', header: col.committee, kind: 'text', cell: (r) => r.committee ?? c.none },
        { id: 'by', className: 'sis-col-tint--account', header: col.sentBy, kind: 'text', cell: (r) => r.sent_by ?? c.none },
        { id: 'at', className: 'sis-col-tint--time', header: col.sent, kind: 'text', cell: (r) => <span dir="ltr">{r.at}</span> },
    ];
    const selection = useAttendanceSelection(rows, (r) => r.id, 'committee-notices');
    const viewer = useRowViewer(columns, (r) => r.title);
    const edit = useMemo(
        (): PageRibbonGroup[] => [
            selectionGroup('committee-notices-sel', selection.targets, viewer.open, null, {
                extra: [{ id: 'committee-notice-new', label: c.commands.newNotice, icon: Send, iconTone: 'ok', disabled: !canNotify, onSelect: () => setForm(blank()) }],
            }),
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets, canNotify],
    );
    useSystemModuleRibbon('committee-notices', c.title, sections, 'notices', {
        edit,
        add: canNotify ? [{ id: 'committee-notice-add', label: c.commands.newNotice, icon: Megaphone, iconTone: 'ok', onSelect: () => setForm(blank()) }] : [],
    });
    const panel: PanelGroup[] = [{ ...statusGroup(c.filters.noticeKind, c.noticeKind, [1, 2, 3, 4], kinds, setKinds), id: 'notice-kind', icon: Megaphone, tone: 'rose' }];
    const kindOptions = [1, 2, 3, 4].map((x) => ({ value: String(x), label: c.noticeKind[x] }));
    const committeeOptions = [{ value: '', label: f.noCommittee }, ...committees.filter((x) => x.status === 1).map((x) => ({ value: String(x.id), label: x.name }))];
    const deadlineOptions = [{ value: '', label: c.none }, ...deadlines.filter((d) => d.state !== 4).map((d) => ({ value: String(d.id), label: d.title }))];
    const audienceOptions = [
        { value: 'all', label: f.audienceAll },
        { value: 'chosen', label: f.audienceChosen },
    ];
    const label = (options: Array<{ value: string; label: string }>, value: string) => options.find((o) => o.value === value)?.label ?? '';

    return (
        <SystemModulePage title={c.sections.notices} homeHref="/committee" label={c.title} sections={sections} current="notices" panel={panel}>
            <AttendanceTable caption={c.sections.notices} storageKey="committee-notices" rows={rows} rowKey={(r) => r.id} columns={columns} emptyText={c.noNotices} selection={selection} onOpen={(r) => viewer.open([r])} fit={false} pageSize={20} />
            {viewer.element}
            {form !== null ? (
                <AttendanceWindow
                    title={f.noticeTitle}
                    wide
                    confirmLabel={f.send}
                    confirmDisabled={form.title.trim().length < 3 || form.body.trim().length < 3 || (form.audience === 'chosen' && form.teachers.length === 0)}
                    onConfirm={() =>
                        committeePost(
                            '/committee/notices',
                            {
                                academic_year_id: yearId,
                                kind: Number(form.kind),
                                title: form.title,
                                body: form.body,
                                committee_id: form.committee === '' ? null : Number(form.committee),
                                deadline_id: form.deadline === '' ? null : Number(form.deadline),
                                teacher_ids: form.audience === 'chosen' ? form.teachers : null,
                            },
                            () => setForm(null),
                        )
                    }
                    onClose={() => setForm(null)}
                    sections={[
                        {
                            id: 'committee-notice-form',
                            title: f.noticeTitle,
                            content: (
                                <>
                                    <RegistryListField label={f.noticeKind} editing required value={form.kind} display={label(kindOptions, form.kind)} options={kindOptions} onChange={(v) => setForm({ ...form, kind: v })} />
                                    <RegistryTextField label={f.noticeSubject} editing required value={form.title} onChange={(v) => setForm({ ...form, title: v })} />
                                    <RegistryTextField label={f.noticeBody} editing required fieldClassName="sis-branches-field--wide" value={form.body} onChange={(v) => setForm({ ...form, body: v })} />
                                    <RegistryListField label={f.committee} editing value={form.committee} display={label(committeeOptions, form.committee)} options={committeeOptions} onChange={(v) => setForm({ ...form, committee: v })} />
                                    <RegistryListField label={f.linkedDeadline} editing value={form.deadline} display={label(deadlineOptions, form.deadline)} options={deadlineOptions} onChange={(v) => setForm({ ...form, deadline: v })} />
                                    <RegistryListField label={f.audience} editing required value={form.audience} display={label(audienceOptions, form.audience)} options={audienceOptions} onChange={(v) => setForm({ ...form, audience: v })} />
                                </>
                            ),
                        },
                        ...(form.audience === 'chosen'
                            ? [{ id: 'committee-notice-teachers', title: f.teachers, content: <TeacherChooser teachers={lookups.teachers} value={form.teachers} onChange={(ids) => setForm({ ...form, teachers: ids })} /> }]
                            : []),
                    ]}
                />
            ) : null}
        </SystemModulePage>
    );
}
