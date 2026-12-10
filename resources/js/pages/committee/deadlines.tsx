import { CalendarClock, CalendarPlus, CalendarX2, Hourglass, TimerOff } from 'lucide-react';
import { useMemo, useState } from 'react';
import { AttendanceTable, AttendanceWindow, selectionGroup, useAttendanceSelection, useRowViewer, type AttendanceColumn } from '@/components/attendance/attendance-chrome';
import { statusGroup, type PanelGroup } from '@/components/grading/grading-chrome';
import { RegistryListField, RegistryTextField } from '@/components/organization/registry-sheet';
import { DEADLINE_TONE, committeePost, toLocal, useCommitteeAbility, useCommitteeSections, useCommitteeShell, type CommitteeRow, type DeadlineRow, type Lookups } from '@/components/committee/committee-chrome';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import { SystemModulePage, useSystemModuleRibbon } from '@/components/sis/system-module-page';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';
import { TeacherChooser } from './committees';

type ExtensionRow = { id: number; deadline_id: number; deadline: string; closes_at: string; teacher_id: number; teacher: string; until: string; reason: string; status: number; granted_by: string | null; granted_at: string };
type Props = { deadlines: DeadlineRow[]; extensions: ExtensionRow[]; committees: CommitteeRow[]; lookups: Lookups };
type Form = { id: number | null; title: string; committee_id: string; item_id: string; subject_id: string; class_id: string; section_id: string; opens_at: string; closes_at: string; submit_by: string; note: string };

export default function CommitteeDeadlines(props: Props) {
    const c = t().committee;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: c.title, href: '/committee' },
        { title: c.sections.deadlines, href: '/committee/deadlines' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <DeadlinesContent {...props} />
        </AppLayout>
    );
}

/**
 * «مواعيد الإدخال» (PD-016): when the teachers may enter and must hand in their marks, by period, subject, class or
 * section; after the closing the server refuses a teacher's save unless the committee extended them.
 */
function DeadlinesContent({ deadlines, extensions, committees, lookups }: Props) {
    const c = t().committee;
    const col = c.cols;
    const k = c.commands;
    const f = c.form;
    const sections = useCommitteeSections();
    const yearId = useCommitteeShell()?.yearId ?? 0;
    const canDeadlines = useCommitteeAbility('deadlines');
    const canExtend = useCommitteeAbility('extensions');
    const [states, setStates] = useState<number[]>([1, 2, 3]);
    const rows = useMemo(() => deadlines.filter((d) => states.length === 0 || states.includes(d.state)), [deadlines, states]);

    const columns: AttendanceColumn<DeadlineRow>[] = [
        { id: 'title', className: 'sis-col-tint--identity', header: col.title, kind: 'name', cell: (r) => r.title },
        { id: 'period', className: 'sis-col-tint--access', header: col.period, kind: 'text', cell: (r) => r.item ?? c.all },
        { id: 'subject', className: 'sis-col-tint--access', header: col.subject, kind: 'text', cell: (r) => r.subject ?? c.all },
        { id: 'class', className: 'sis-col-tint--link', header: col.className, kind: 'text', cell: (r) => r.class_name ?? c.all },
        { id: 'section', className: 'sis-col-tint--link', header: col.section, kind: 'text', cell: (r) => r.section ?? c.all },
        { id: 'opens', className: 'sis-col-tint--time', header: col.opens, kind: 'text', cell: (r) => <span dir="ltr">{r.opens_at ?? c.none}</span> },
        { id: 'closes', className: 'sis-col-tint--time', header: col.closes, kind: 'text', cell: (r) => <span dir="ltr">{r.closes_at}</span> },
        { id: 'submit', className: 'sis-col-tint--time', header: col.submit, kind: 'text', cell: (r) => <span dir="ltr">{r.submit_by ?? c.none}</span> },
        { id: 'state', header: col.state, kind: 'status', tone: (r) => DEADLINE_TONE[r.state], cell: (r) => c.deadlineState[r.state] },
        { id: 'extensions', className: 'sis-col-tint--count', header: col.extensions, kind: 'num', cell: (r) => <span dir="ltr">{r.extensions}</span>, sort: (r) => r.extensions },
        { id: 'committee', className: 'sis-col-tint--contact', header: col.committee, kind: 'text', cell: (r) => r.committee ?? c.none },
    ];
    const extensionColumns: AttendanceColumn<ExtensionRow>[] = [
        { id: 'teacher', className: 'sis-col-tint--identity', header: col.teacher, kind: 'name', cell: (r) => r.teacher },
        { id: 'deadline', className: 'sis-col-tint--access', header: col.deadline, kind: 'text', cell: (r) => r.deadline },
        { id: 'closes', className: 'sis-col-tint--time', header: col.closes, kind: 'text', cell: (r) => <span dir="ltr">{r.closes_at}</span> },
        { id: 'until', header: col.until, kind: 'status', tone: () => 3, cell: (r) => <span dir="ltr">{r.until}</span> },
        { id: 'reason', className: 'sis-col-tint--contact', header: col.reason, kind: 'text', cell: (r) => r.reason },
        { id: 'status', header: col.status, kind: 'status', tone: (r) => (r.status === 1 ? 1 : 0), cell: (r) => c.extensionStatus[r.status] },
        { id: 'by', className: 'sis-col-tint--account', header: col.grantedBy, kind: 'text', cell: (r) => r.granted_by ?? c.none },
    ];
    const selection = useAttendanceSelection(rows, (r) => r.id, 'committee-deadlines');
    const extSelection = useAttendanceSelection(extensions, (r) => r.id, 'committee-extensions');
    const viewer = useRowViewer(columns, (r) => r.title);
    const extViewer = useRowViewer(extensionColumns, (r) => r.teacher);
    const one = selection.targets.length === 1 ? selection.targets[0] : null;
    const cancellable = selection.targets.filter((d) => d.state !== 4).map((d) => d.id);
    const revocable = extSelection.targets.filter((e) => e.status === 1).map((e) => e.id);

    const [form, setForm] = useState<Form | null>(null);
    const [extending, setExtending] = useState<{ deadline: string; teachers: number[]; until: string; reason: string } | null>(null);
    const blank = (): Form => ({ id: null, title: '', committee_id: '', item_id: '', subject_id: '', class_id: '', section_id: '', opens_at: '', closes_at: '', submit_by: '', note: '' });
    const fromRow = (d: DeadlineRow): Form => ({
        id: d.id,
        title: d.title,
        committee_id: d.committee_id ? String(d.committee_id) : '',
        item_id: d.item_id ? String(d.item_id) : '',
        subject_id: d.subject_id ? String(d.subject_id) : '',
        class_id: d.class_id ? String(d.class_id) : '',
        section_id: d.section_id ? String(d.section_id) : '',
        opens_at: toLocal(d.opens_at),
        closes_at: toLocal(d.closes_at),
        submit_by: toLocal(d.submit_by),
        note: d.note ?? '',
    });

    const edit = useMemo(
        (): PageRibbonGroup[] => [
            selectionGroup('committee-deadlines-sel', selection.targets, viewer.open, canDeadlines ? (list) => list[0] && setForm(fromRow(list[0])) : null, { editLabel: k.editDeadline, editDisabled: one === null || one.state === 4 }),
            {
                id: 'committee-deadlines-actions',
                label: k.deadlineGroup,
                commands: [
                    { id: 'committee-deadline-new', label: k.newDeadline, icon: CalendarPlus, iconTone: 'ok', disabled: !canDeadlines, onSelect: () => setForm(blank()) },
                    { id: 'committee-deadline-cancel', label: k.cancelDeadline, icon: CalendarX2, iconTone: 'danger', disabled: !canDeadlines || cancellable.length === 0, onSelect: () => committeePost('/committee/deadlines/cancel', { deadline_ids: cancellable }) },
                ],
            },
            {
                id: 'committee-extensions-actions',
                label: k.extensionGroup,
                commands: [
                    { id: 'committee-extension-grant', label: k.grantExtension, icon: Hourglass, iconTone: 'amber', disabled: !canExtend || one === null || one.state === 4, onSelect: () => one && setExtending({ deadline: String(one.id), teachers: [], until: '', reason: '' }) },
                    { id: 'committee-extension-revoke', label: k.revokeExtension, icon: TimerOff, iconTone: 'rose', disabled: !canExtend || revocable.length === 0, count: revocable.length || undefined, onSelect: () => committeePost('/committee/extensions/revoke', { extension_ids: revocable }) },
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets, extSelection.targets, canDeadlines, canExtend],
    );
    useSystemModuleRibbon('committee-deadlines', c.title, sections, 'deadlines', {
        edit,
        add: canDeadlines ? [{ id: 'committee-deadline-add', label: k.newDeadline, icon: CalendarClock, iconTone: 'ok', onSelect: () => setForm(blank()) }] : [],
    });

    const panel: PanelGroup[] = [{ ...statusGroup(c.filters.deadlineState, c.deadlineState, [1, 2, 3, 4], states, setStates), id: 'deadline-state', icon: CalendarClock, tone: 'amber' }];
    const any = { value: '', label: f.anyOption };
    const opts = (list: Array<{ id: number; name?: string; title?: string; class_name?: string }>, label: (x: { id: number; name?: string; title?: string; class_name?: string }) => string) => [any, ...list.map((x) => ({ value: String(x.id), label: label(x) }))];
    const periodOptions = opts(lookups.periods, (x) => x.title ?? '');
    const subjectOptions = opts(lookups.subjects, (x) => x.name ?? '');
    const classOptions = opts(lookups.classes, (x) => x.name ?? '');
    const sectionOptions = form ? opts(lookups.sections.filter((s) => form.class_id === '' || String(s.class_id) === form.class_id), (x) => `${x.class_name ?? ''} — ${x.name ?? ''}`) : [any];
    const committeeOptions = [{ value: '', label: f.noCommittee }, ...committees.filter((x) => x.status === 1).map((x) => ({ value: String(x.id), label: x.name }))];
    const label = (options: Array<{ value: string; label: string }>, value: string) => options.find((o) => o.value === value)?.label ?? f.anyOption;
    const id = (v: string) => (v === '' ? null : Number(v));

    return (
        <SystemModulePage title={c.sections.deadlines} homeHref="/committee" label={c.title} sections={sections} current="deadlines" panel={panel}>
            <AttendanceTable caption={c.sections.deadlines} storageKey="committee-deadlines" rows={rows} rowKey={(r) => r.id} columns={columns} emptyText={c.noDeadlines} selection={selection} onOpen={(r) => viewer.open([r])} fit={false} paged pageSize={15} />
            <AttendanceTable caption={`${col.extensions} (${extensions.length})`} storageKey="committee-extensions" rows={extensions} rowKey={(r) => r.id} columns={extensionColumns} emptyText={c.noExtensions} selection={extSelection} onOpen={(r) => extViewer.open([r])} fit={false} paged pageSize={15} />
            {viewer.element}
            {extViewer.element}

            {form !== null ? (
                <AttendanceWindow
                    title={form.id === null ? k.newDeadline : k.editDeadline}
                    columns={2}
                    confirmLabel={f.save}
                    confirmDisabled={form.title.trim().length < 3 || form.closes_at === ''}
                    onConfirm={() =>
                        committeePost(
                            form.id === null ? '/committee/deadlines' : `/committee/deadlines/${form.id}`,
                            {
                                academic_year_id: yearId,
                                title: form.title,
                                committee_id: id(form.committee_id),
                                item_id: id(form.item_id),
                                subject_id: id(form.subject_id),
                                class_id: id(form.class_id),
                                section_id: id(form.section_id),
                                opens_at: form.opens_at || null,
                                closes_at: form.closes_at,
                                submit_by: form.submit_by || null,
                                note: form.note || null,
                            },
                            () => setForm(null),
                        )
                    }
                    onClose={() => setForm(null)}
                    sections={[
                        {
                            id: 'committee-deadline-scope',
                            title: f.scope,
                            content: (
                                <>
                                    <RegistryTextField label={f.title} editing required value={form.title} onChange={(v) => setForm({ ...form, title: v })} />
                                    <RegistryListField label={f.period} editing value={form.item_id} display={label(periodOptions, form.item_id)} options={periodOptions} onChange={(v) => setForm({ ...form, item_id: v })} />
                                    <RegistryListField label={f.subject} editing value={form.subject_id} display={label(subjectOptions, form.subject_id)} options={subjectOptions} onChange={(v) => setForm({ ...form, subject_id: v })} />
                                    <RegistryListField label={f.className} editing value={form.class_id} display={label(classOptions, form.class_id)} options={classOptions} onChange={(v) => setForm({ ...form, class_id: v, section_id: '' })} />
                                    <RegistryListField label={f.section} editing value={form.section_id} display={label(sectionOptions, form.section_id)} options={sectionOptions} onChange={(v) => setForm({ ...form, section_id: v })} />
                                    <RegistryListField label={f.committee} editing value={form.committee_id} display={label(committeeOptions, form.committee_id)} options={committeeOptions} onChange={(v) => setForm({ ...form, committee_id: v })} />
                                </>
                            ),
                        },
                        {
                            id: 'committee-deadline-times',
                            title: f.enforce,
                            content: (
                                <>
                                    <RegistryTextField label={f.opens} editing type="datetime-local" dir="ltr" value={form.opens_at} onChange={(v) => setForm({ ...form, opens_at: v })} />
                                    <RegistryTextField label={f.closes} editing required type="datetime-local" dir="ltr" value={form.closes_at} onChange={(v) => setForm({ ...form, closes_at: v })} />
                                    <RegistryTextField label={f.submit} editing type="datetime-local" dir="ltr" value={form.submit_by} onChange={(v) => setForm({ ...form, submit_by: v })} />
                                    <RegistryTextField label={f.note} editing value={form.note} onChange={(v) => setForm({ ...form, note: v })} />
                                </>
                            ),
                        },
                    ]}
                />
            ) : null}

            {extending !== null ? (
                <AttendanceWindow
                    title={f.extensionTitle}
                    wide
                    confirmLabel={f.save}
                    confirmDisabled={extending.teachers.length === 0 || extending.until === '' || extending.reason.trim().length < 3}
                    onConfirm={() => committeePost('/committee/extensions', { deadline_id: Number(extending.deadline), teacher_ids: extending.teachers, until: extending.until, reason: extending.reason }, () => setExtending(null))}
                    onClose={() => setExtending(null)}
                    sections={[
                        {
                            id: 'committee-extension-form',
                            title: deadlines.find((d) => String(d.id) === extending.deadline)?.title ?? f.deadline,
                            content: (
                                <>
                                    <RegistryTextField label={f.until} editing required type="datetime-local" dir="ltr" value={extending.until} onChange={(v) => setExtending({ ...extending, until: v })} />
                                    <RegistryTextField label={f.reason} editing required value={extending.reason} onChange={(v) => setExtending({ ...extending, reason: v })} />
                                </>
                            ),
                        },
                        { id: 'committee-extension-teachers', title: f.teachers, content: <TeacherChooser teachers={lookups.teachers} value={extending.teachers} onChange={(ids) => setExtending({ ...extending, teachers: ids })} /> },
                    ]}
                />
            ) : null}
        </SystemModulePage>
    );
}
