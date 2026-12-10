import { router } from '@inertiajs/react';
import { FolderOpen, UserPlus, UsersRound } from 'lucide-react';
import { useMemo, useState } from 'react';
import { AttendanceTable, AttendanceWindow, selectionGroup, useAttendanceSearch, useAttendanceSelection, useRowViewer, type AttendanceColumn } from '@/components/attendance/attendance-chrome';
import { statusGroup, type PanelGroup } from '@/components/grading/grading-chrome';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import { SystemModulePage, useSystemModuleRibbon } from '@/components/sis/system-module-page';
import { idsParam, useUsersAbility, useUsersSections, usersPost, visitWith } from '@/components/users/users-chrome';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

type TeacherRow = {
    id: number;
    code: string | null;
    name: string;
    specialization: string | null;
    status: number;
    user_id: number | null;
    username: string | null;
    user_status: number | null;
    last_login_at: string | null;
};
type Props = { filters: { account?: number[] | null; search?: string | null }; teachers: TeacherRow[] };

const PATH = '/users/teachers';

export default function UsersTeachers(props: Props) {
    const u = t().users;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: u.title, href: '/users' },
        { title: u.sections.teachers, href: PATH },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <TeachersContent {...props} />
        </AppLayout>
    );
}

/**
 * «حسابات المعلمين» (PD-015): the school's teachers and their accounts. «إنشاء» makes an account for each one without
 * (username = identification number, role «مدرس», stopped until an administrator activates it and sets a password).
 */
function TeachersContent({ filters, teachers }: Props) {
    const u = t().users;
    const c = u.cols;
    const k = u.commands;
    const sections = useUsersSections();
    const canCreate = useUsersAbility('create') && useUsersAbility('link_teacher') && useUsersAbility('roles');
    const go = (next: Record<string, unknown>) => visitWith(PATH, filters as Record<string, unknown>, next);
    const [confirmAll, setConfirmAll] = useState(false);

    const columns: AttendanceColumn<TeacherRow>[] = [
        { id: 'name', className: 'sis-col-tint--identity', header: c.name, kind: 'name', cell: (r) => r.name },
        { id: 'code', className: 'sis-col-tint--identity', header: c.staffCode, kind: 'text', cell: (r) => <span dir="ltr">{r.code ?? u.none}</span> },
        { id: 'spec', className: 'sis-col-tint--contact', header: c.specialization, kind: 'text', cell: (r) => r.specialization ?? u.none },
        { id: 'account', header: c.account, kind: 'status', tone: (r) => (r.user_id === null ? 3 : 1), cell: (r) => (r.user_id === null ? u.accountState[2] : <span dir="ltr">{r.username}</span>) },
        { id: 'state', header: c.accountStatus, kind: 'status', tone: (r) => (r.user_status === 1 ? 1 : r.user_status === 2 ? 2 : 0), cell: (r) => (r.user_status === null ? u.none : u.status[r.user_status]) },
        { id: 'login', className: 'sis-col-tint--time', header: c.lastLogin, kind: 'text', cell: (r) => <span dir="ltr">{r.last_login_at ?? u.none}</span> },
    ];
    const selection = useAttendanceSelection(teachers, (r) => r.id, 'users-teachers');
    const viewer = useRowViewer(columns, (r) => r.name);
    const without = teachers.filter((r) => r.user_id === null);
    const chosen = selection.targets.filter((r) => r.user_id === null);
    const one = selection.targets.length === 1 ? selection.targets[0] : null;

    const edit = useMemo(
        (): PageRibbonGroup[] => [
            selectionGroup('users-teachers-selection', selection.targets, viewer.open, null, {
                extra: [
                    { id: 'users-teachers-open', label: k.openAccount, icon: FolderOpen, iconTone: 'sky', disabled: one === null || one.user_id === null, onSelect: () => one?.username && router.visit(`/users/list?search=${encodeURIComponent(one.username)}`) },
                ],
            }),
            {
                id: 'users-teachers-accounts',
                label: k.accounts,
                commands: [
                    { id: 'users-teachers-create', label: k.createAccounts, icon: UserPlus, iconTone: 'ok', count: chosen.length || undefined, disabled: !canCreate || chosen.length === 0, onSelect: () => usersPost('/users/teacher-accounts', { teacher_ids: chosen.map((r) => r.id) }) },
                    { id: 'users-teachers-create-all', label: k.createAllAccounts, icon: UsersRound, iconTone: 'forest', count: without.length || undefined, disabled: !canCreate || without.length === 0, onSelect: () => setConfirmAll(true) },
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets, teachers, canCreate],
    );
    useSystemModuleRibbon('users-teachers', u.title, sections, 'teachers', { edit });
    useAttendanceSearch(filters.search ?? '', u.search, (q) => go({ search: q }));

    const panel: PanelGroup[] = [{ ...statusGroup(u.filters.account, u.accountState, [1, 2], filters.account ?? [], (v) => go({ account: idsParam(v) })), id: 'account', icon: UsersRound, tone: 'forest' }];

    return (
        <SystemModulePage title={u.sections.teachers} homeHref="/users" label={u.title} sections={sections} current="teachers" panel={panel}>
            <AttendanceTable
                caption={`${u.sections.teachers} (${teachers.length})`}
                storageKey="users-teachers"
                rows={teachers}
                rowKey={(r) => r.id}
                columns={columns}
                emptyText={u.noTeachers}
                selection={selection}
                onOpen={(r) => viewer.open([r])}
                fit={false}
                pageSize={25}
            />
            {viewer.element}
            {confirmAll ? (
                <AttendanceWindow
                    title={`${u.teachersPage.confirmAllTitle} (${without.length})`}
                    confirmLabel={u.teachersPage.confirm}
                    onConfirm={() => usersPost('/users/teacher-accounts', {}, () => setConfirmAll(false))}
                    onClose={() => setConfirmAll(false)}
                    sections={[{ id: 'users-teachers-confirm', title: u.teachersPage.confirmAllTitle, content: <p>{u.teachersPage.confirmAll}</p> }]}
                />
            ) : null}
        </SystemModulePage>
    );
}
