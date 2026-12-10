import { router } from '@inertiajs/react';
import { BadgeCheck, Ban, CheckCheck, Eraser, KeyRound, Layers, PencilLine, ShieldPlus, UsersRound } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { AttendanceTable, AttendanceWindow, selectionGroup, useAttendanceSelection, useRowViewer, type AttendanceColumn } from '@/components/attendance/attendance-chrome';
import { statusGroup, type PanelGroup } from '@/components/grading/grading-chrome';
import { RegistryListField, RegistryTextField } from '@/components/organization/registry-sheet';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import { SystemModulePage, useSystemModuleRibbon } from '@/components/sis/system-module-page';
import { useUsersAbility, useUsersSections, usersPost, type RoleRow } from '@/components/users/users-chrome';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

export type CatalogPermission = { code: string; name: string; module: string; group: string; sensitive: boolean; fine: boolean; roles: number; routes: number };
export type Catalog = { modules: Array<{ key: string; name: string; icon: string }>; permissions: CatalogPermission[] };
type Props = { roles: RoleRow[]; catalog: Catalog; opened: { id: number; codes: string[] } | null };
type RoleForm = { id: number | null; name: string; description: string; copy: string };

const PATH = '/users/roles';
const ADMIN_KIND = 1;

export default function UsersRoles(props: Props) {
    const u = t().users;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: u.title, href: '/users' },
        { title: u.sections.roles, href: PATH },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <RolesContent {...props} />
        </AppLayout>
    );
}

function RolesContent({ roles, catalog, opened }: Props) {
    const u = t().users;
    const c = u.cols;
    const k = u.commands;
    const sections = useUsersSections();
    const canManage = useUsersAbility('roles_manage');
    const canPermissions = useUsersAbility('roles_permissions');
    // The page's filters are on the client: at most a few dozen roles.
    const [kinds, setKinds] = useState<number[]>([]);
    const [states, setStates] = useState<number[]>([]);
    // Memoised: a fresh array each render changes the selection → the ribbon re-registers → render loop (React #185).
    const rows = useMemo(
        () => roles.filter((r) => (kinds.length === 0 || kinds.includes(r.kind)) && (states.length === 0 || states.includes(r.active ? 1 : 2))),
        [roles, kinds, states],
    );

    const columns: AttendanceColumn<RoleRow>[] = [
        { id: 'name', className: 'sis-col-tint--identity', header: c.role, kind: 'name', cell: (r) => r.name },
        { id: 'kind', header: c.roleKind, kind: 'status', tone: (r) => (r.kind === ADMIN_KIND ? 2 : r.kind === 2 ? 1 : r.kind === 4 ? 3 : 0), cell: (r) => u.roleKind[r.kind] },
        { id: 'users', className: 'sis-col-tint--count', header: c.holders, kind: 'num', cell: (r) => <span dir="ltr">{r.users}</span>, sort: (r) => r.users },
        { id: 'perms', className: 'sis-col-tint--count', header: c.permissionsCount, kind: 'num', cell: (r) => <span dir="ltr">{r.permissions}</span>, sort: (r) => r.permissions },
        { id: 'sensitive', header: c.sensitiveCount, kind: 'status', tone: (r) => (r.sensitive > 0 ? 3 : 0), cell: (r) => <span dir="ltr">{r.sensitive}</span>, sort: (r) => r.sensitive },
        { id: 'status', header: c.status, kind: 'status', tone: (r) => (r.active ? 1 : 2), cell: (r) => u.status[r.active ? 1 : 2] },
        { id: 'desc', className: 'sis-col-tint--contact', header: c.description, kind: 'text', cell: (r) => r.description ?? u.none },
        { id: 'code', className: 'sis-col-tint--account', header: c.code, kind: 'text', cell: (r) => <span dir="ltr">{r.code}</span> },
        { id: 'updated', className: 'sis-col-tint--time', header: c.updated, kind: 'text', cell: (r) => <span dir="ltr">{r.updated_at ?? u.none}</span> },
    ];
    const selection = useAttendanceSelection(rows, (r) => r.id, 'users-roles');
    const viewer = useRowViewer(columns, (r) => r.name);
    const targets = selection.targets;
    const one = targets.length === 1 ? targets[0] : null;
    const ids = targets.map((r) => r.id);

    const [form, setForm] = useState<RoleForm | null>(null);
    const [matrix, setMatrix] = useState<{ role: RoleRow; codes: string[]; filter: string } | null>(null);
    // «الصلاحيات»: the role's permissions come from the server (?role=), then the window opens on them.
    const [waiting, setWaiting] = useState<number | null>(null);
    useEffect(() => {
        if (waiting !== null && opened?.id === waiting) {
            const role = roles.find((r) => r.id === waiting);
            if (role) {
                setMatrix({ role, codes: opened.codes, filter: '' });
            }
            setWaiting(null);
        }
    }, [opened, waiting, roles]);
    const openMatrix = (role: RoleRow) => {
        setWaiting(role.id);
        router.reload({ only: ['opened'], data: { role: role.id } });
    };

    const edit = useMemo(
        (): PageRibbonGroup[] => [
            selectionGroup('users-roles-selection', targets, viewer.open, canManage ? (list) => list[0] && setForm({ id: list[0].id, name: list[0].name, description: list[0].description ?? '', copy: '' }) : null, {
                editLabel: k.editRole,
                editDisabled: one === null || one.kind === ADMIN_KIND,
                extra: [
                    { id: 'users-roles-permissions', label: k.permissions, icon: KeyRound, iconTone: 'amber', disabled: one === null, onSelect: () => one && openMatrix(one) },
                    { id: 'users-roles-holders', label: k.roleUsers, icon: UsersRound, iconTone: 'sky', disabled: one === null, onSelect: () => one && router.visit(`/users/list?role_id=${one.id}`) },
                ],
            }),
            {
                id: 'users-roles-state',
                label: k.state,
                commands: [
                    { id: 'users-roles-new', label: k.newRole, icon: ShieldPlus, iconTone: 'ok', disabled: !canManage, onSelect: () => setForm({ id: null, name: '', description: '', copy: '' }) },
                    { id: 'users-roles-activate', label: k.activateRole, icon: BadgeCheck, iconTone: 'ok', disabled: ids.length === 0 || !canManage, onSelect: () => usersPost('/users/roles/status', { role_ids: ids, active: true }) },
                    { id: 'users-roles-deactivate', label: k.deactivateRole, icon: Ban, iconTone: 'danger', disabled: ids.length === 0 || !canManage, onSelect: () => usersPost('/users/roles/status', { role_ids: ids, active: false }) },
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [targets, canManage],
    );
    useSystemModuleRibbon('users-roles', u.title, sections, 'roles', {
        edit,
        add: canManage ? [{ id: 'users-roles-add', label: k.newRole, icon: ShieldPlus, iconTone: 'ok', onSelect: () => setForm({ id: null, name: '', description: '', copy: '' }) }] : [],
    });

    const panel: PanelGroup[] = [
        { ...statusGroup(u.filters.roleKind, u.roleKind, [1, 2, 3, 4], kinds, setKinds), id: 'role-kind', icon: Layers, tone: 'authority' },
        statusGroup(u.filters.status, u.status, [1, 2], states, setStates),
    ];

    const rf = u.roleForm;
    const copyOptions = [{ value: '', label: rf.noCopy }, ...roles.map((r) => ({ value: String(r.id), label: r.name }))];

    return (
        <SystemModulePage title={u.sections.roles} homeHref="/users" label={u.title} sections={sections} current="roles" panel={panel}>
            <AttendanceTable
                caption={u.sections.roles}
                storageKey="users-roles"
                rows={rows}
                rowKey={(r) => r.id}
                columns={columns}
                emptyText={u.noRoles}
                selection={selection}
                onOpen={(r) => openMatrix(r)}
                fit={false}
                pageSize={25}
            />
            {viewer.element}

            {form !== null ? (
                <AttendanceWindow
                    title={form.id === null ? rf.newTitle : rf.editTitle}
                    confirmLabel={rf.save}
                    confirmDisabled={form.name.trim().length < 2}
                    onConfirm={() =>
                        usersPost(
                            form.id === null ? '/users/roles' : `/users/roles/${form.id}`,
                            { name: form.name, description: form.description || null, copy_from_role_id: form.copy === '' ? null : Number(form.copy) },
                            () => setForm(null),
                        )
                    }
                    onClose={() => setForm(null)}
                    sections={[
                        {
                            id: 'users-role-form',
                            title: form.id === null ? rf.newTitle : rf.editTitle,
                            content: (
                                <>
                                    <RegistryTextField label={rf.name} editing required value={form.name} onChange={(v) => setForm({ ...form, name: v })} />
                                    <RegistryTextField label={rf.description} editing value={form.description} onChange={(v) => setForm({ ...form, description: v })} />
                                    {form.id === null ? (
                                        <RegistryListField
                                            label={rf.copyFrom}
                                            editing
                                            value={form.copy}
                                            display={copyOptions.find((o) => o.value === form.copy)?.label ?? rf.noCopy}
                                            options={copyOptions}
                                            onChange={(v) => setForm({ ...form, copy: v })}
                                        />
                                    ) : null}
                                </>
                            ),
                        },
                    ]}
                />
            ) : null}

            {matrix !== null ? (
                <PermissionMatrix
                    role={matrix.role}
                    catalog={catalog}
                    codes={matrix.codes}
                    filter={matrix.filter}
                    editable={canPermissions && matrix.role.kind !== ADMIN_KIND}
                    onChange={(codes, filter) => setMatrix({ ...matrix, codes, filter })}
                    onClose={() => setMatrix(null)}
                />
            ) : null}
        </SystemModulePage>
    );
}

/** «صلاحيات الدور»: every module of the catalog, its groups and permissions as chips (ticked = held). */
function PermissionMatrix({
    role,
    catalog,
    codes,
    filter,
    editable,
    onChange,
    onClose,
}: {
    role: RoleRow;
    catalog: Catalog;
    codes: string[];
    filter: string;
    editable: boolean;
    onChange: (codes: string[], filter: string) => void;
    onClose: () => void;
}) {
    const u = t().users;
    const m = u.matrix;
    const held = new Set(codes);
    const needle = filter.trim().toLowerCase();
    const shown = catalog.permissions.filter((p) => needle === '' || p.name.toLowerCase().includes(needle) || p.code.includes(needle) || p.group.toLowerCase().includes(needle));
    const set = (list: string[], on: boolean) => {
        const next = new Set(codes);
        list.forEach((code) => (on ? next.add(code) : next.delete(code)));
        onChange([...next], filter);
    };

    return (
        <AttendanceWindow
            title={`${m.title}: ${role.name} (${codes.length} / ${catalog.permissions.length})`}
            wide
            confirmLabel={m.save}
            confirmDisabled={!editable}
            closeLabel={editable ? undefined : u.passwordWindow.close}
            onConfirm={() => usersPost(`/users/roles/${role.id}/permissions`, { codes }, onClose)}
            onClose={onClose}
            sections={[
                {
                    id: 'users-matrix-head',
                    title: role.kind === ADMIN_KIND ? m.admin : m.hint,
                    content: <RegistryTextField label={m.filter} editing value={filter} onChange={(v) => onChange(codes, v)} />,
                },
                ...catalog.modules
                    .map((mod) => ({ mod, list: shown.filter((p) => p.module === mod.key) }))
                    .filter(({ list }) => list.length > 0)
                    .map(({ mod, list }) => {
                        const groups = [...new Set(list.map((p) => p.group))];
                        const chosen = list.filter((p) => held.has(p.code)).length;

                        return {
                            id: `users-matrix-${mod.key}`,
                            title: `${mod.name} — ${m.selected} ${chosen} / ${list.length}`,
                            content: (
                                <div className="sis-users-matrix">
                                    {editable ? (
                                        <div className="sis-grading-panel__reset-row">
                                            <button type="button" className="sis-grading-icon-btn" data-kind="all" title={m.all} aria-label={m.all} onClick={() => set(list.map((p) => p.code), true)}>
                                                <CheckCheck className="size-3.5" aria-hidden />
                                            </button>
                                            <button type="button" className="sis-grading-icon-btn" data-kind="clear" title={m.none} aria-label={m.none} onClick={() => set(list.map((p) => p.code), false)}>
                                                <Eraser className="size-3.5" aria-hidden />
                                            </button>
                                        </div>
                                    ) : null}
                                    {groups.map((group) => (
                                        <div key={group} className="sis-grading-panel__chips">
                                            <span className="sis-grading-chip sis-grading-chip--heading">
                                                <PencilLine className="size-3.5" aria-hidden />
                                                <span className="sis-grading-chip__label">{group}</span>
                                            </span>
                                            {list
                                                .filter((p) => p.group === group)
                                                .map((p) => (
                                                    <button
                                                        key={p.code}
                                                        type="button"
                                                        className="sis-grading-chip"
                                                        aria-pressed={held.has(p.code)}
                                                        disabled={!editable}
                                                        title={`${p.code}${p.sensitive ? ` — ${u.cols.sensitive}` : ''}`}
                                                        onClick={() => set([p.code], !held.has(p.code))}
                                                    >
                                                        <span className="sis-grading-chip__box" aria-hidden />
                                                        <span className="sis-grading-chip__label">{p.sensitive ? `${p.name} ⚠` : p.name}</span>
                                                    </button>
                                                ))}
                                        </div>
                                    ))}
                                </div>
                            ),
                        };
                    }),
            ]}
        />
    );
}
