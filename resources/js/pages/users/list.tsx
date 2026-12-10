import { router, usePage } from '@inertiajs/react';
import { BadgeCheck, Ban, Building2, Copy, KeyRound, LogOut, ShieldCheck, UserPlus, UsersRound } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import {
    AttendanceTable,
    AttendanceWindow,
    selectionGroup,
    useAttendanceSearch,
    useAttendanceSelection,
    useRowViewer,
    type AttendanceColumn,
} from '@/components/attendance/attendance-chrome';
import { statusGroup, type PanelGroup } from '@/components/grading/grading-chrome';
import { DepartmentChooser, RoleChooser, RoleList, roleFilterGroup } from '@/components/users/role-chooser';
import { RegistryListField, RegistryTextField } from '@/components/organization/registry-sheet';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import { SystemModulePage, useSystemModuleRibbon } from '@/components/sis/system-module-page';
import { idsParam, useUsersAbility, useUsersSections, usersPost, visitWith, type RoleRow } from '@/components/users/users-chrome';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

type UserRole = { id: number; role_id: number; name: string; active: boolean; all_schools: boolean; from: string };
type UserRow = {
    id: number;
    name: string;
    username: string | null;
    email: string | null;
    phone: string | null;
    staff_code: string | null;
    status: number;
    must_change_password: boolean;
    last_login_at: string | null;
    created_at: string | null;
    teacher: { id: number; name: string; code: string } | null;
    roles: UserRole[];
    departments: Array<{ id: number; name: string; branch: string }>;
};
type DepartmentOption = { id: number; name: string; branch_id: number; branch: string };
type TeacherOption = { id: number; code: string | null; name: string };
type Filters = { status?: number[] | null; role_id?: number[] | null; kind?: number[] | null; search?: string | null };
type Props = {
    filters: Filters;
    users: UserRow[];
    paging: { page: number; perPage: number; total: number; lastPage: number };
    roles: RoleRow[];
    departments: DepartmentOption[];
    teachers: TeacherOption[];
};
type Form = {
    id: number | null;
    name: string;
    username: string;
    email: string;
    phone: string;
    staff_code: string;
    password: string;
    must_change_password: string;
    teacher_id: string;
    role_ids: number[];
};
type Secret = { name: string; username: string; password: string };

const PATH = '/users/list';

export default function UsersList(props: Props) {
    const u = t().users;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: u.title, href: '/users' },
        { title: u.sections.list, href: PATH },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <ListContent {...props} />
        </AppLayout>
    );
}

function ListContent({ filters, users, paging, roles, departments, teachers }: Props) {
    const u = t().users;
    const c = u.cols;
    const sections = useUsersSections();
    const can = {
        create: useUsersAbility('create'),
        update: useUsersAbility('update'),
        status: useUsersAbility('status'),
        password: useUsersAbility('password'),
        roles: useUsersAbility('roles'),
        link: useUsersAbility('link_teacher'),
        sessions: useUsersAbility('sessions'),
    };
    const go = (next: Record<string, unknown>) => visitWith(PATH, filters as Record<string, unknown>, { page: null, ...next });
    const statuses = filters.status ?? [];
    const kinds = filters.kind ?? [];
    const roleIds = filters.role_id ?? [];

    const [form, setForm] = useState<Form | null>(null);
    const [password, setPassword] = useState<{ ids: number[]; mode: string; value: string; mustChange: string } | null>(null);
    const [roleEdit, setRoleEdit] = useState<{ ids: number[]; add: number[]; remove: number[] } | null>(null);
    const [departmentEdit, setDepartmentEdit] = useState<{ ids: number[]; value: number[] } | null>(null);
    const flashSecrets = (usePage().props as { flash?: { usersSecrets?: Secret[] | null } }).flash?.usersSecrets ?? null;
    const [secrets, setSecrets] = useState<Secret[] | null>(null);
    useEffect(() => {
        if (flashSecrets && flashSecrets.length > 0) {
            setSecrets(flashSecrets);
        }
    }, [flashSecrets]);

    const columns: AttendanceColumn<UserRow>[] = [
        { id: 'name', className: 'sis-col-tint--identity', header: c.name, kind: 'name', cell: (r) => r.name },
        { id: 'username', className: 'sis-col-tint--account', header: c.username, kind: 'text', cell: (r) => <span dir="ltr">{r.username ?? u.none}</span> },
        { id: 'staff', className: 'sis-col-tint--identity', header: c.staffCode, kind: 'text', cell: (r) => <span dir="ltr">{r.staff_code ?? u.none}</span> },
        { id: 'phone', className: 'sis-col-tint--contact', header: c.phone, kind: 'text', cell: (r) => <span dir="ltr">{r.phone ?? u.none}</span> },
        { id: 'email', className: 'sis-col-tint--contact', header: c.email, kind: 'text', cell: (r) => <span dir="ltr">{r.email ?? u.none}</span> },
        {
            id: 'roles',
            className: 'sis-col-tint--access',
            header: c.roles,
            kind: 'text',
            cell: (r) => <RoleList held={r.roles} roles={roles} />,
            text: (r) => (r.roles.length === 0 ? u.none : r.roles.map((x) => (x.active ? x.name : `${x.name} (${u.status[2]})`)).join('، ')),
            sort: (r) => r.roles.length,
        },
        {
            id: 'departments',
            className: 'sis-col-tint--place',
            header: c.departments,
            kind: 'text',
            cell: (r) => (r.departments.length === 0 ? u.departmentsWindow.whole : r.departments.map((d) => d.name).join('، ')),
            sort: (r) => r.departments.length,
        },
        { id: 'teacher', className: 'sis-col-tint--link', header: c.teacher, kind: 'text', cell: (r) => (r.teacher ? r.teacher.name : u.none) },
        { id: 'status', header: c.status, kind: 'status', tone: (r) => (r.status === 1 ? 1 : 2), cell: (r) => u.status[r.status] ?? r.status },
        { id: 'must', header: c.mustChange, kind: 'status', tone: (r) => (r.must_change_password ? 3 : 0), cell: (r) => (r.must_change_password ? u.yes : u.no) },
        { id: 'login', className: 'sis-col-tint--time', header: c.lastLogin, kind: 'text', cell: (r) => <span dir="ltr">{r.last_login_at ?? u.none}</span> },
        { id: 'created', className: 'sis-col-tint--time', header: c.created, kind: 'text', cell: (r) => <span dir="ltr">{r.created_at ?? u.none}</span> },
    ];
    const selection = useAttendanceSelection(users, (r) => r.id, 'users-list');
    const viewer = useRowViewer(columns, (r) => r.name);
    const targets = selection.targets;
    const ids = targets.map((r) => r.id);
    const none = ids.length === 0;
    const k = u.commands;

    const blank = (): Form => ({ id: null, name: '', username: '', email: '', phone: '', staff_code: '', password: '', must_change_password: '1', teacher_id: '', role_ids: [] });
    const openEdit = (r: UserRow) =>
        setForm({
            id: r.id,
            name: r.name,
            username: r.username ?? '',
            email: r.email ?? '',
            phone: r.phone ?? '',
            staff_code: r.staff_code ?? '',
            password: '',
            must_change_password: r.must_change_password ? '1' : '0',
            teacher_id: r.teacher ? String(r.teacher.id) : '',
            role_ids: [],
        });

    const edit = useMemo(
        (): PageRibbonGroup[] => [
            selectionGroup('users-selection', targets, viewer.open, can.update ? (rows) => rows[0] && openEdit(rows[0]) : null, {
                editLabel: k.edit,
                editDisabled: targets.length !== 1,
                extra: [
                    ...(can.create ? [{ id: 'users-new', label: k.add, icon: UserPlus, iconTone: 'ok' as const, onSelect: () => setForm(blank()) }] : []),
                ],
            }),
            {
                id: 'users-state',
                label: k.state,
                commands: [
                    { id: 'users-activate', label: k.activate, icon: BadgeCheck, iconTone: 'ok', disabled: none || !can.status, title: none ? t().grading.common.chooseFirst : k.activate, onSelect: () => usersPost('/users/accounts/status', { user_ids: ids, status: 1 }) },
                    { id: 'users-deactivate', label: k.deactivate, icon: Ban, iconTone: 'danger', disabled: none || !can.status, title: none ? t().grading.common.chooseFirst : k.deactivate, onSelect: () => usersPost('/users/accounts/status', { user_ids: ids, status: 2 }) },
                ],
            },
            {
                id: 'users-security',
                label: k.security,
                commands: [
                    { id: 'users-password', label: k.password, icon: KeyRound, iconTone: 'amber', disabled: none || !can.password, onSelect: () => setPassword({ ids, mode: 'generate', value: '', mustChange: '1' }) },
                    { id: 'users-sessions', label: k.sessions, icon: LogOut, iconTone: 'rose', disabled: none || !can.sessions, onSelect: () => usersPost('/users/accounts/sessions', { user_ids: ids }) },
                ],
            },
            {
                id: 'users-roles',
                label: k.roleActions,
                commands: [
                    { id: 'users-roles-edit', label: k.roles, icon: ShieldCheck, iconTone: 'authority', disabled: none || !can.roles, onSelect: () => setRoleEdit({ ids, add: [], remove: [] }) },
                    {
                        id: 'users-departments-edit',
                        label: k.departments,
                        icon: Building2,
                        iconTone: 'forest',
                        disabled: none || !can.roles,
                        onSelect: () => setDepartmentEdit({ ids, value: targets.length === 1 ? targets[0].departments.map((d) => d.id) : [] }),
                    },
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [targets, can.create, can.update, can.status, can.password, can.roles],
    );
    useSystemModuleRibbon('users-list', u.title, sections, 'list', {
        edit,
        add: can.create ? [{ id: 'users-add', label: k.add, icon: UserPlus, iconTone: 'ok', onSelect: () => setForm(blank()) }] : [],
    });
    useAttendanceSearch(filters.search ?? '', u.search, (q) => go({ search: q }));

    const activeRoles = roles.filter((r) => r.active);
    const panel: PanelGroup[] = [
        statusGroup(u.filters.status, u.status, [1, 2], statuses, (v) => go({ status: idsParam(v) })),
        { ...statusGroup(u.filters.kind, u.kind, [1, 2], kinds, (v) => go({ kind: idsParam(v) })), id: 'kind', icon: UsersRound, tone: 'forest' },
        roleFilterGroup(roles, roleIds, (v) => go({ role_id: idsParam(v) })),
    ];

    const f = u.form;
    const set = (patch: Partial<Form>) => form && setForm({ ...form, ...patch });
    const teacherOptions = [
        { value: '', label: f.noTeacher },
        ...(form?.id ? users.find((r) => r.id === form.id)?.teacher ? [{ value: String(users.find((r) => r.id === form.id)?.teacher?.id), label: users.find((r) => r.id === form.id)?.teacher?.name ?? '' }] : [] : []),
        ...teachers.map((x) => ({ value: String(x.id), label: x.code ? `${x.name} — ${x.code}` : x.name })),
    ];
    const submitForm = () => {
        if (!form) {
            return;
        }
        const data: Record<string, unknown> = {
            name: form.name,
            username: form.username,
            email: form.email || null,
            phone: form.phone || null,
            staff_code: form.staff_code || null,
            password: form.password || null,
            must_change_password: form.must_change_password === '1',
            teacher_id: form.teacher_id === '' ? null : Number(form.teacher_id),
            role_ids: form.id === null ? form.role_ids : [],
        };
        usersPost(form.id === null ? '/users/accounts' : `/users/accounts/${form.id}`, data, () => setForm(null));
    };
    // The roles the selected users hold today (what «إنهاء الدور» offers).
    const heldRoles = useMemo(() => {
        const held = new Set<number>();
        users.filter((r) => roleEdit?.ids.includes(r.id)).forEach((r) => r.roles.forEach((x) => held.add(x.role_id)));

        return roles.filter((r) => held.has(r.id));
    }, [users, roles, roleEdit]);
    // A new account takes job, made or administrator roles (the module bundles stay on «الأدوار»).
    const formRoles = activeRoles.filter((r) => r.kind !== 3);

    return (
        <SystemModulePage title={u.sections.list} homeHref="/users" label={u.title} sections={sections} current="list" panel={panel}>
            <AttendanceTable
                caption={u.sections.list}
                storageKey="users-list"
                rows={users}
                rowKey={(r) => r.id}
                columns={columns}
                emptyText={u.noUsers}
                selection={selection}
                onOpen={(r) => (can.update ? openEdit(r) : viewer.open([r]))}
                // A page of rows that scrolls up and down inside the table, both scrollbars hidden (owner's request,
                // 2026-12-11), with the pages under it.
                className="sis-users-table"
                fit={false}
                paged
                pageSize={paging.perPage}
                server={{ ...paging, onPage: (page, perPage) => go({ page, per_page: perPage }) }}
            />
            {viewer.element}

            {form !== null ? (
                <AttendanceWindow
                    title={form.id === null ? f.newTitle : f.editTitle}
                    columns={2}
                    confirmLabel={f.save}
                    confirmDisabled={form.name.trim() === '' || form.username.trim() === '' || (form.id === null && form.password === '')}
                    onConfirm={submitForm}
                    onClose={() => setForm(null)}
                    sections={[
                        {
                            id: 'users-form-identity',
                            title: f.identity,
                            content: (
                                <>
                                    <RegistryTextField label={f.name} editing required value={form.name} onChange={(v) => set({ name: v })} />
                                    <RegistryTextField label={f.staffCode} editing dir="ltr" value={form.staff_code} onChange={(v) => set({ staff_code: v })} />
                                    <RegistryTextField label={f.phone} editing dir="ltr" type="tel" value={form.phone} onChange={(v) => set({ phone: v })} />
                                    <RegistryTextField label={f.email} editing dir="ltr" type="email" value={form.email} onChange={(v) => set({ email: v })} />
                                    {can.link ? (
                                        <RegistryListField
                                            label={f.teacher}
                                            editing
                                            value={form.teacher_id}
                                            display={teacherOptions.find((o) => o.value === form.teacher_id)?.label ?? f.noTeacher}
                                            options={teacherOptions}
                                            onChange={(v) => set({ teacher_id: v })}
                                        />
                                    ) : null}
                                </>
                            ),
                        },
                        {
                            id: 'users-form-access',
                            title: f.access,
                            content: (
                                <>
                                    <RegistryTextField label={`${f.username} — ${f.usernameHint}`} editing required dir="ltr" value={form.username} onChange={(v) => set({ username: v.toLowerCase() })} />
                                    <RegistryTextField
                                        label={`${form.id === null ? f.password : f.passwordKeep} — ${f.passwordHint}`}
                                        editing
                                        required={form.id === null}
                                        dir="ltr"
                                        type="password"
                                        value={form.password}
                                        onChange={(v) => set({ password: v })}
                                    />
                                    <RegistryListField
                                        label={f.mustChange}
                                        editing
                                        value={form.must_change_password}
                                        display={form.must_change_password === '1' ? u.yes : u.no}
                                        options={[{ value: '1', label: u.yes }, { value: '0', label: u.no }]}
                                        onChange={(v) => set({ must_change_password: v })}
                                    />
                                    {form.id === null && can.roles ? (
                                        <div className="sis-admission-sheet__field sis-branches-field--wide">
                                            <span className="sis-admission-sheet__label">{f.roles}</span>
                                            <RoleChooser roles={formRoles} value={form.role_ids} onChange={(ids) => set({ role_ids: ids })} />
                                        </div>
                                    ) : null}
                                </>
                            ),
                        },
                    ]}
                />
            ) : null}

            {password !== null ? (
                <AttendanceWindow
                    title={`${u.passwordWindow.title} (${password.ids.length})`}
                    confirmLabel={u.passwordWindow.confirm}
                    confirmDisabled={password.mode === 'typed' && password.value.length < 8}
                    onConfirm={() =>
                        usersPost(
                            '/users/accounts/password',
                            { user_ids: password.ids, password: password.mode === 'typed' ? password.value : null, must_change_password: password.mustChange === '1' },
                            () => setPassword(null),
                        )
                    }
                    onClose={() => setPassword(null)}
                    sections={[
                        {
                            id: 'users-password',
                            title: u.passwordWindow.note,
                            content: (
                                <>
                                    <RegistryListField
                                        label={u.passwordWindow.mode}
                                        editing
                                        value={password.mode}
                                        display={password.mode === 'typed' ? u.passwordWindow.typed : u.passwordWindow.generate}
                                        options={[
                                            { value: 'generate', label: u.passwordWindow.generate },
                                            ...(password.ids.length === 1 ? [{ value: 'typed', label: u.passwordWindow.typed }] : []),
                                        ]}
                                        onChange={(v) => setPassword({ ...password, mode: v })}
                                    />
                                    {password.mode === 'typed' ? (
                                        <RegistryTextField label={`${u.form.password} — ${u.form.passwordHint}`} editing required dir="ltr" type="password" value={password.value} onChange={(v) => setPassword({ ...password, value: v })} />
                                    ) : null}
                                    <RegistryListField
                                        label={u.form.mustChange}
                                        editing
                                        value={password.mustChange}
                                        display={password.mustChange === '1' ? u.yes : u.no}
                                        options={[{ value: '1', label: u.yes }, { value: '0', label: u.no }]}
                                        onChange={(v) => setPassword({ ...password, mustChange: v })}
                                    />
                                </>
                            ),
                        },
                    ]}
                />
            ) : null}

            {roleEdit !== null ? (
                <AttendanceWindow
                    title={`${u.rolesWindow.title} (${roleEdit.ids.length})`}
                    wide
                    confirmLabel={u.rolesWindow.confirm}
                    confirmDisabled={roleEdit.add.length === 0 && roleEdit.remove.length === 0}
                    onConfirm={() => usersPost('/users/accounts/roles', { user_ids: roleEdit.ids, add_role_ids: roleEdit.add, remove_role_ids: roleEdit.remove }, () => setRoleEdit(null))}
                    onClose={() => setRoleEdit(null)}
                    sections={[
                        {
                            id: 'users-roles-add',
                            title: u.rolesWindow.add,
                            content: (
                                <RoleChooser
                                    roles={activeRoles}
                                    value={roleEdit.add}
                                    tone="add"
                                    onChange={(add) => setRoleEdit({ ...roleEdit, add, remove: roleEdit.remove.filter((x) => !add.includes(x)) })}
                                />
                            ),
                        },
                        {
                            id: 'users-roles-remove',
                            title: `${u.rolesWindow.remove} — ${u.rolesWindow.note}`,
                            content:
                                heldRoles.length === 0 ? (
                                    u.none
                                ) : (
                                    <RoleChooser
                                        roles={heldRoles}
                                        value={roleEdit.remove}
                                        tone="remove"
                                        onChange={(remove) => setRoleEdit({ ...roleEdit, remove, add: roleEdit.add.filter((x) => !remove.includes(x)) })}
                                    />
                                ),
                        },
                    ]}
                />
            ) : null}

            {departmentEdit !== null ? (
                <AttendanceWindow
                    title={`${u.departmentsWindow.title} (${departmentEdit.ids.length})`}
                    wide
                    confirmLabel={u.departmentsWindow.confirm}
                    onConfirm={() => usersPost('/users/accounts/departments', { user_ids: departmentEdit.ids, department_ids: departmentEdit.value }, () => setDepartmentEdit(null))}
                    onClose={() => setDepartmentEdit(null)}
                    sections={[
                        {
                            id: 'users-departments',
                            title: u.departmentsWindow.note,
                            content: <DepartmentChooser departments={departments} value={departmentEdit.value} onChange={(value) => setDepartmentEdit({ ...departmentEdit, value })} />,
                        },
                    ]}
                />
            ) : null}

            {secrets !== null ? (
                <AttendanceWindow
                    title={u.passwordWindow.secretsTitle}
                    wide
                    closeLabel={u.passwordWindow.close}
                    confirmLabel={u.passwordWindow.copy}
                    onConfirm={() => void navigator.clipboard?.writeText(secrets.map((s) => `${s.name}\t${s.username}\t${s.password}`).join('\n'))}
                    onClose={() => {
                        setSecrets(null);
                        router.reload({ only: ['users'] });
                    }}
                    sections={[
                        {
                            id: 'users-secrets',
                            title: u.passwordWindow.secretsNote,
                            plain: true,
                            content: (
                                <table className="sis-admission-drafts-table">
                                    <thead>
                                        <tr>
                                            <th>{c.name}</th>
                                            <th>{c.username}</th>
                                            <th>
                                                <Copy className="inline size-3.5" aria-hidden /> {u.form.password}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {secrets.map((s) => (
                                            <tr key={s.username}>
                                                <td>{s.name}</td>
                                                <td dir="ltr">{s.username}</td>
                                                <td dir="ltr">
                                                    {s.password}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            ),
                        },
                    ]}
                />
            ) : null}
        </SystemModulePage>
    );
}
