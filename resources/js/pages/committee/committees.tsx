import { Ban, BadgeCheck, CheckCheck, Eraser, PencilLine, UserMinus, UserPlus, UsersRound } from 'lucide-react';
import { useMemo, useState } from 'react';
import { AttendanceTable, AttendanceWindow, selectionGroup, useAttendanceSelection, useRowViewer, type AttendanceColumn } from '@/components/attendance/attendance-chrome';
import { statusGroup, type PanelGroup } from '@/components/grading/grading-chrome';
import { RegistryListField, RegistryTextField } from '@/components/organization/registry-sheet';
import { committeePost, useCommitteeAbility, useCommitteeSections, useCommitteeShell, type CommitteeRow, type Lookups } from '@/components/committee/committee-chrome';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import { SystemModulePage, useSystemModuleRibbon } from '@/components/sis/system-module-page';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

type MemberRow = { id: number; committee_id: number; committee: string; teacher_id: number | null; name: string; code: string | null; role: number; from: string; to: string | null };
type Props = { committees: CommitteeRow[]; members: MemberRow[]; lookups: Lookups };
type Form = { id: number | null; name: string; kind: string; decree_no: string; formed_on: string; notes: string };

export default function CommitteeCommittees(props: Props) {
    const c = t().committee;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: c.title, href: '/committee' },
        { title: c.sections.committees, href: '/committee/committees' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <CommitteesContent {...props} />
        </AppLayout>
    );
}

/** A several-choice list of teachers with a search, «الكل» and «لا شيء». */
export function TeacherChooser({ teachers, value, onChange }: { teachers: Array<{ id: number; name: string }>; value: number[]; onChange: (ids: number[]) => void }) {
    const [query, setQuery] = useState('');
    const p = t().grading.panel;
    const shown = teachers.filter((x) => query.trim() === '' || x.name.includes(query.trim()));

    return (
        <div className="sis-users-role-groups" data-tone="add">
            <div className="sis-grading-panel__reset-row">
                <span className="sis-users-role-group__count" dir="ltr">
                    {value.length} / {teachers.length}
                </span>
                <button type="button" className="sis-grading-icon-btn" data-kind="all" title={p.selectAll} aria-label={p.selectAll} onClick={() => onChange([...new Set([...value, ...shown.map((x) => x.id)])])}>
                    <CheckCheck className="size-3.5" aria-hidden />
                </button>
                <button type="button" className="sis-grading-icon-btn" data-kind="clear" title={p.clearSelection} aria-label={p.clearSelection} onClick={() => onChange(value.filter((id) => !shown.some((x) => x.id === id)))}>
                    <Eraser className="size-3.5" aria-hidden />
                </button>
            </div>
            <RegistryTextField label={t().committee.search} editing value={query} onChange={setQuery} />
            <div className="sis-users-role-group">
                <div className="sis-grading-panel__chips">
                    {shown.map((x) => {
                        const on = value.includes(x.id);

                        return (
                            <button key={x.id} type="button" className="sis-grading-chip" aria-pressed={on} onClick={() => onChange(on ? value.filter((id) => id !== x.id) : [...value, x.id])}>
                                <span className="sis-grading-chip__box" aria-hidden />
                                <span className="sis-grading-chip__label">{x.name}</span>
                            </button>
                        );
                    })}
                </div>
            </div>
        </div>
    );
}

function CommitteesContent({ committees, members, lookups }: Props) {
    const c = t().committee;
    const col = c.cols;
    const k = c.commands;
    const f = c.form;
    const sections = useCommitteeSections();
    const yearId = useCommitteeShell()?.yearId ?? 0;
    const canManage = useCommitteeAbility('manage');
    const [kinds, setKinds] = useState<number[]>([]);
    const [states, setStates] = useState<number[]>([1]);
    const [memberStates, setMemberStates] = useState<number[]>([1]);
    const [roles, setRoles] = useState<number[]>([]);
    const rows = useMemo(() => committees.filter((r) => (kinds.length === 0 || kinds.includes(r.kind)) && (states.length === 0 || states.includes(r.status))), [committees, kinds, states]);

    const columns: AttendanceColumn<CommitteeRow>[] = [
        { id: 'name', className: 'sis-col-tint--identity', header: col.name, kind: 'name', cell: (r) => r.name },
        { id: 'kind', header: col.kind, kind: 'status', tone: (r) => (r.kind === 1 ? 4 : 3), cell: (r) => c.kind[r.kind] },
        { id: 'chair', className: 'sis-col-tint--access', header: col.chair, kind: 'text', cell: (r) => r.chair ?? c.none },
        { id: 'members', className: 'sis-col-tint--count', header: col.members, kind: 'num', cell: (r) => <span dir="ltr">{r.members}</span>, sort: (r) => r.members },
        { id: 'decree', className: 'sis-col-tint--account', header: col.decree, kind: 'text', cell: (r) => <span dir="ltr">{r.decree_no ?? c.none}</span> },
        { id: 'formed', className: 'sis-col-tint--time', header: col.formed, kind: 'text', cell: (r) => <span dir="ltr">{r.formed_on}</span> },
        { id: 'status', header: col.status, kind: 'status', tone: (r) => (r.status === 1 ? 1 : 2), cell: (r) => c.committeeStatus[r.status] },
        { id: 'notes', className: 'sis-col-tint--contact', header: col.notes, kind: 'text', cell: (r) => r.notes ?? c.none },
    ];
    const selection = useAttendanceSelection(rows, (r) => r.id, 'committee-committees');
    const viewer = useRowViewer(columns, (r) => r.name);
    const chosenIds = selection.targets.map((r) => r.id);
    const shownMembers = useMemo(
        () =>
            members.filter(
                (m) =>
                    (chosenIds.length === 0 || chosenIds.includes(m.committee_id)) &&
                    (memberStates.length === 0 || memberStates.includes(m.to === null ? 1 : 2)) &&
                    (roles.length === 0 || roles.includes(m.role)),
            ),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [members, selection.targets, memberStates, roles],
    );
    const memberColumns: AttendanceColumn<MemberRow>[] = [
        { id: 'name', className: 'sis-col-tint--identity', header: col.member, kind: 'name', cell: (r) => r.name },
        { id: 'code', className: 'sis-col-tint--account', header: col.code, kind: 'text', cell: (r) => <span dir="ltr">{r.code ?? c.none}</span> },
        { id: 'role', header: col.role, kind: 'status', tone: (r) => (r.role === 1 ? 4 : r.role === 2 ? 3 : r.role === 4 ? 1 : 0), cell: (r) => c.role[r.role] },
        { id: 'committee', className: 'sis-col-tint--access', header: col.committee, kind: 'text', cell: (r) => r.committee },
        { id: 'from', className: 'sis-col-tint--time', header: col.from, kind: 'text', cell: (r) => <span dir="ltr">{r.from}</span> },
        { id: 'to', className: 'sis-col-tint--time', header: col.to, kind: 'status', tone: (r) => (r.to === null ? 1 : 0), cell: (r) => (r.to === null ? c.memberState[1] : <span dir="ltr">{r.to}</span>) },
    ];
    const memberSelection = useAttendanceSelection(shownMembers, (r) => r.id, 'committee-members');
    const memberViewer = useRowViewer(memberColumns, (r) => r.name);

    const [form, setForm] = useState<Form | null>(null);
    const [adding, setAdding] = useState<{ committee: string; role: string; teachers: number[] } | null>(null);
    const one = selection.targets.length === 1 ? selection.targets[0] : null;
    const endable = memberSelection.targets.filter((m) => m.to === null);
    const blank = (): Form => ({ id: null, name: '', kind: '1', decree_no: '', formed_on: new Date().toISOString().slice(0, 10), notes: '' });

    const edit = useMemo(
        (): PageRibbonGroup[] => [
            selectionGroup('committee-list', selection.targets, viewer.open, canManage ? (list) => list[0] && setForm({ id: list[0].id, name: list[0].name, kind: String(list[0].kind), decree_no: list[0].decree_no ?? '', formed_on: list[0].formed_on, notes: list[0].notes ?? '' }) : null, {
                editLabel: k.editCommittee,
                editDisabled: one === null,
            }),
            {
                id: 'committee-list-state',
                label: k.committeeGroup,
                commands: [
                    { id: 'committee-new', label: k.newCommittee, icon: PencilLine, iconTone: 'ok', disabled: !canManage, onSelect: () => setForm(blank()) },
                    { id: 'committee-dissolve', label: k.dissolve, icon: Ban, iconTone: 'danger', disabled: !canManage || chosenIds.length === 0, onSelect: () => committeePost('/committee/committees/status', { committee_ids: chosenIds, status: 2 }) },
                    { id: 'committee-reactivate', label: k.reactivate, icon: BadgeCheck, iconTone: 'ok', disabled: !canManage || chosenIds.length === 0, onSelect: () => committeePost('/committee/committees/status', { committee_ids: chosenIds, status: 1 }) },
                ],
            },
            {
                id: 'committee-list-members',
                label: k.membersGroup,
                commands: [
                    { id: 'committee-add-members', label: k.addMembers, icon: UserPlus, iconTone: 'forest', disabled: !canManage || one === null || one.status !== 1, onSelect: () => one && setAdding({ committee: String(one.id), role: '3', teachers: [] }) },
                    {
                        id: 'committee-end-members',
                        label: k.endMembers,
                        icon: UserMinus,
                        iconTone: 'rose',
                        disabled: !canManage || endable.length === 0,
                        count: endable.length || undefined,
                        onSelect: () => {
                            const byCommittee = new Map<number, number[]>();
                            endable.forEach((m) => byCommittee.set(m.committee_id, [...(byCommittee.get(m.committee_id) ?? []), m.id]));
                            byCommittee.forEach((ids, committeeId) => committeePost('/committee/members/end', { committee_id: committeeId, member_ids: ids }));
                        },
                    },
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets, memberSelection.targets, canManage],
    );
    useSystemModuleRibbon('committee-committees', c.title, sections, 'committees', {
        edit,
        add: canManage ? [{ id: 'committee-add', label: k.newCommittee, icon: UsersRound, iconTone: 'ok', onSelect: () => setForm(blank()) }] : [],
    });

    const panel: PanelGroup[] = [
        { ...statusGroup(c.filters.committeeStatus, c.committeeStatus, [1, 2], states, setStates), id: 'status' },
        { ...statusGroup(c.filters.kind, c.kind, [1, 2], kinds, setKinds), id: 'kind', icon: UsersRound, tone: 'authority' },
        { ...statusGroup(c.filters.role, c.role, [1, 2, 3, 4], roles, setRoles), id: 'role', icon: UserPlus, tone: 'forest' },
        { ...statusGroup(c.filters.memberState, c.memberState, [1, 2], memberStates, setMemberStates), id: 'member-state', icon: UserMinus, tone: 'rose' },
    ];
    const kindOptions = [1, 2].map((x) => ({ value: String(x), label: c.kind[x] }));
    const roleOptions = [1, 2, 3, 4].map((x) => ({ value: String(x), label: c.role[x] }));
    const committeeOptions = committees.filter((x) => x.status === 1).map((x) => ({ value: String(x.id), label: x.name }));

    return (
        <SystemModulePage title={c.sections.committees} homeHref="/committee" label={c.title} sections={sections} current="committees" panel={panel}>
            <AttendanceTable caption={c.sections.committees} storageKey="committee-committees" rows={rows} rowKey={(r) => r.id} columns={columns} emptyText={c.noCommittees} selection={selection} onOpen={(r) => viewer.open([r])} fit={false} paged pageSize={10} />
            <AttendanceTable caption={`${col.members}${one ? ` — ${one.name}` : ''} (${shownMembers.length})`} storageKey="committee-members" rows={shownMembers} rowKey={(r) => r.id} columns={memberColumns} emptyText={c.noMembers} selection={memberSelection} onOpen={(r) => memberViewer.open([r])} fit={false} paged pageSize={15} />
            {viewer.element}
            {memberViewer.element}

            {form !== null ? (
                <AttendanceWindow
                    title={form.id === null ? k.newCommittee : k.editCommittee}
                    columns={2}
                    confirmLabel={f.save}
                    confirmDisabled={form.name.trim().length < 3}
                    onConfirm={() =>
                        committeePost(form.id === null ? '/committee/committees' : `/committee/committees/${form.id}`, { academic_year_id: yearId, name: form.name, kind: Number(form.kind), decree_no: form.decree_no || null, formed_on: form.formed_on || null, notes: form.notes || null }, () => setForm(null))
                    }
                    onClose={() => setForm(null)}
                    sections={[
                        {
                            id: 'committee-form',
                            title: f.committeeTitle,
                            content: (
                                <>
                                    <RegistryTextField label={f.name} editing required value={form.name} onChange={(v) => setForm({ ...form, name: v })} />
                                    <RegistryListField label={f.kind} editing required value={form.kind} display={c.kind[Number(form.kind)]} options={kindOptions} onChange={(v) => setForm({ ...form, kind: v })} />
                                    <RegistryTextField label={f.decree} editing dir="ltr" value={form.decree_no} onChange={(v) => setForm({ ...form, decree_no: v })} />
                                    <RegistryTextField label={f.formed} editing type="date" dir="ltr" value={form.formed_on} onChange={(v) => setForm({ ...form, formed_on: v })} />
                                    <RegistryTextField label={f.notes} editing fieldClassName="sis-branches-field--wide" value={form.notes} onChange={(v) => setForm({ ...form, notes: v })} />
                                </>
                            ),
                        },
                    ]}
                />
            ) : null}

            {adding !== null ? (
                <AttendanceWindow
                    title={f.membersTitle}
                    wide
                    confirmLabel={f.save}
                    confirmDisabled={adding.teachers.length === 0}
                    onConfirm={() => committeePost('/committee/members', { committee_id: Number(adding.committee), role: Number(adding.role), teacher_ids: adding.teachers }, () => setAdding(null))}
                    onClose={() => setAdding(null)}
                    sections={[
                        {
                            id: 'committee-members-form',
                            title: f.membersTitle,
                            content: (
                                <>
                                    <RegistryListField label={f.committee} editing required value={adding.committee} display={committeeOptions.find((o) => o.value === adding.committee)?.label ?? ''} options={committeeOptions} onChange={(v) => setAdding({ ...adding, committee: v })} />
                                    <RegistryListField label={f.role} editing required value={adding.role} display={c.role[Number(adding.role)]} options={roleOptions} onChange={(v) => setAdding({ ...adding, role: v })} />
                                </>
                            ),
                        },
                        { id: 'committee-members-teachers', title: f.teachers, content: <TeacherChooser teachers={lookups.teachers} value={adding.teachers} onChange={(ids) => setAdding({ ...adding, teachers: ids })} /> },
                    ]}
                />
            ) : null}
        </SystemModulePage>
    );
}
