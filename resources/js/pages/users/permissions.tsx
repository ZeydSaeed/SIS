import { router } from '@inertiajs/react';
import { KeyRound, Layers, ShieldAlert } from 'lucide-react';
import { useMemo, useState } from 'react';
import { AttendanceTable, selectionGroup, useAttendanceSearch, useAttendanceSelection, useRowViewer, type AttendanceColumn } from '@/components/attendance/attendance-chrome';
import { choiceGroup, statusGroup, type PanelGroup } from '@/components/grading/grading-chrome';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import { SystemModulePage, useSystemModuleRibbon } from '@/components/sis/system-module-page';
import { useUsersSections, type RoleRow } from '@/components/users/users-chrome';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';
import type { Catalog, CatalogPermission } from './roles';

type Props = { catalog: Catalog; roles: RoleRow[] };
type Row = CatalogPermission & { id: number; moduleName: string };

const PATH = '/users/permissions';

export default function UsersPermissions(props: Props) {
    const u = t().users;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: u.title, href: '/users' },
        { title: u.sections.permissions, href: PATH },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <PermissionsContent {...props} />
        </AppLayout>
    );
}

/**
 * «دليل الصلاحيات» (owner's request, 2026-12-09): every permission of the system — its module, group, what it allows,
 * whether it is sensitive, how many protected actions it guards and how many active roles hold it. Read only; the
 * roles page grants them.
 */
function PermissionsContent({ catalog }: Props) {
    const u = t().users;
    const c = u.cols;
    const sections = useUsersSections();
    const names = useMemo(() => Object.fromEntries(catalog.modules.map((m) => [m.key, m.name])), [catalog.modules]);
    const all: Row[] = useMemo(() => catalog.permissions.map((p, i) => ({ ...p, id: i + 1, moduleName: names[p.module] ?? p.module })), [catalog.permissions, names]);
    const [modules, setModules] = useState<string[]>([]);
    const [sensitive, setSensitive] = useState<number[]>([]);
    const [scope, setScope] = useState<number[]>([]);
    const [search, setSearch] = useState('');
    const needle = search.trim().toLowerCase();
    // Memoised: a fresh array each render changes the selection → the ribbon re-registers → render loop (React #185).
    const rows = useMemo(
        () =>
            all.filter(
                (p) =>
                    (modules.length === 0 || modules.includes(p.module)) &&
                    (sensitive.length === 0 || sensitive.includes(p.sensitive ? 1 : 2)) &&
                    (scope.length === 0 || scope.includes(p.fine ? 1 : 2)) &&
                    (needle === '' || p.name.toLowerCase().includes(needle) || p.code.includes(needle) || p.group.toLowerCase().includes(needle)),
            ),
        [all, modules, sensitive, scope, needle],
    );

    const columns: AttendanceColumn<Row>[] = [
        { id: 'module', className: 'sis-col-tint--identity', header: c.module, kind: 'text', cell: (p) => p.moduleName },
        { id: 'group', className: 'sis-col-tint--access', header: c.group, kind: 'text', cell: (p) => p.group },
        { id: 'name', className: 'sis-col-tint--identity', header: c.permission, kind: 'name', cell: (p) => p.name },
        { id: 'code', className: 'sis-col-tint--account', header: c.code, kind: 'text', cell: (p) => <span dir="ltr">{p.code}</span> },
        { id: 'scope', header: c.scope, kind: 'status', tone: (p) => (p.fine ? 1 : 0), cell: (p) => (p.fine ? u.fineScope : u.moduleScope) },
        { id: 'sensitive', header: c.sensitive, kind: 'status', tone: (p) => (p.sensitive ? 2 : 0), cell: (p) => (p.sensitive ? u.yes : u.no) },
        { id: 'routes', className: 'sis-col-tint--count', header: c.routes, kind: 'num', cell: (p) => <span dir="ltr">{p.routes}</span>, sort: (p) => p.routes },
        { id: 'roles', className: 'sis-col-tint--count', header: c.rolesHolding, kind: 'num', cell: (p) => <span dir="ltr">{p.roles}</span>, sort: (p) => p.roles },
    ];
    const selection = useAttendanceSelection(rows, (p) => p.id, 'users-permissions');
    const viewer = useRowViewer(columns, (p) => p.name);
    const edit = useMemo(
        (): PageRibbonGroup[] => [
            selectionGroup('users-permissions-selection', selection.targets, viewer.open, null, {
                extra: [{ id: 'users-permissions-roles', label: u.commands.roles, icon: KeyRound, iconTone: 'authority', onSelect: () => router.visit('/users/roles') }],
            }),
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets],
    );
    useSystemModuleRibbon('users-permissions', u.title, sections, 'permissions', { edit });
    useAttendanceSearch(search, u.matrix.filter, setSearch, setSearch);

    const panel: PanelGroup[] = [
        choiceGroup('module', u.filters.module, Layers, 'authority', catalog.modules.map((m) => ({ value: m.key, label: `${m.name} (${all.filter((p) => p.module === m.key).length})` })), modules, setModules),
        { ...statusGroup(u.filters.scope, { 1: u.fineScope, 2: u.moduleScope }, [1, 2], scope, setScope), id: 'scope', icon: KeyRound, tone: 'amber' },
        { ...statusGroup(u.filters.sensitive, { 1: u.cols.sensitive, 2: u.no }, [1, 2], sensitive, setSensitive), id: 'sensitive', icon: ShieldAlert, tone: 'danger' },
    ];

    return (
        <SystemModulePage title={u.sections.permissions} homeHref="/users" label={u.title} sections={sections} current="permissions" panel={panel}>
            <AttendanceTable
                caption={`${u.sections.permissions} (${rows.length})`}
                storageKey="users-permissions"
                rows={rows}
                rowKey={(p) => p.id}
                columns={columns}
                emptyText={u.noPermissions}
                selection={selection}
                onOpen={(p) => viewer.open([p])}
                fit={false}
                pageSize={30}
            />
            {viewer.element}
        </SystemModulePage>
    );
}
