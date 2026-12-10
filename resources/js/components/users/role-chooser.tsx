import {
    Boxes,
    Briefcase,
    BriefcaseBusiness,
    Building2,
    CheckCheck,
    ClipboardCheck,
    ClipboardList,
    Crown,
    Eraser,
    Gavel,
    GraduationCap,
    Package,
    PenLine,
    Shapes,
    ShieldCheck,
    Sparkles,
    UsersRound,
    type LucideIcon,
} from 'lucide-react';
import type { CSSProperties } from 'react';
import type { PanelGroup } from '@/components/grading/grading-chrome';
import type { RoleRow } from '@/components/users/users-chrome';
import { t } from '@/i18n';

/** Each job role's outline icon and colour; the made roles and the module bundles share theirs. */
const ROLE_ICON: Record<string, [LucideIcon, string]> = {
    system_admin: [ShieldCheck, 'danger'],
    academic_assistant: [GraduationCap, 'education'],
    administrative_assistant: [Briefcase, 'steel'],
    student_affairs_assistant: [UsersRound, 'forest'],
    department_head: [Building2, 'authority'],
    teacher: [PenLine, 'ok'],
    clerk: [ClipboardList, 'amber'],
    exam_committee_chair: [Gavel, 'rose'],
    exam_committee_member: [ClipboardCheck, 'rose'],
};

/** The kinds in their order, each with its icon and colour: administrator, job roles, made roles, module bundles. */
const KINDS: Array<{ kind: number; icon: LucideIcon; tone: string }> = [
    { kind: 1, icon: Crown, tone: 'danger' },
    { kind: 2, icon: BriefcaseBusiness, tone: 'authority' },
    { kind: 4, icon: Sparkles, tone: 'sky' },
    { kind: 3, icon: Boxes, tone: 'steel' },
];

export function roleIcon(role: RoleRow): [LucideIcon, string] {
    return ROLE_ICON[role.code] ?? (role.kind === 4 ? [Shapes, 'sky'] : [Package, 'steel']);
}

const toggle = (list: number[], ids: number[], on: boolean) => (on ? [...new Set([...list, ...ids])] : list.filter((x) => !ids.includes(x)));

/**
 * The roles as a several-choice list (owner's request, 2026-12-09): one, several, all or none — grouped by kind, each
 * group with its count and its own «الكل» / «لا شيء», each role with its outline icon in its colour.
 */
export function RoleChooser({ roles, value, onChange, tone }: { roles: RoleRow[]; value: number[]; onChange: (ids: number[]) => void; tone?: 'add' | 'remove' }) {
    const u = t().users;
    const p = t().grading.panel;
    const all = roles.map((r) => r.id);

    return (
        <div className="sis-users-role-groups" data-tone={tone}>
            <div className="sis-grading-panel__reset-row">
                <span className="sis-users-role-group__count" dir="ltr">
                    {value.length} / {roles.length}
                </span>
                <button type="button" className="sis-grading-icon-btn" data-kind="all" title={p.selectAll} aria-label={p.selectAll} disabled={value.length === roles.length} onClick={() => onChange(all)}>
                    <CheckCheck className="size-3.5" aria-hidden />
                </button>
                <button type="button" className="sis-grading-icon-btn" data-kind="clear" title={p.clearSelection} aria-label={p.clearSelection} disabled={value.length === 0} onClick={() => onChange([])}>
                    <Eraser className="size-3.5" aria-hidden />
                </button>
            </div>
            {KINDS.map(({ kind, icon: Icon, tone: kindTone }) => {
                const list = roles.filter((r) => r.kind === kind);
                if (list.length === 0) {
                    return null;
                }
                const ids = list.map((r) => r.id);
                const chosen = ids.filter((id) => value.includes(id)).length;

                return (
                    <section key={kind} className="sis-users-role-group" aria-label={u.roleKind[kind]}>
                        <header className="sis-users-role-group__head">
                            <Icon className={`sis-att-tone sis-att-tone--${kindTone} size-4`} aria-hidden />
                            <span>{u.roleKind[kind]}</span>
                            <span className="sis-users-role-group__count" dir="ltr">
                                {chosen} / {list.length}
                            </span>
                            <button type="button" className="sis-grading-icon-btn" data-kind="all" title={`${p.selectAll} — ${u.roleKind[kind]}`} aria-label={p.selectAll} disabled={chosen === list.length} onClick={() => onChange(toggle(value, ids, true))}>
                                <CheckCheck className="size-3.5" aria-hidden />
                            </button>
                            <button type="button" className="sis-grading-icon-btn" data-kind="clear" title={`${p.clearSelection} — ${u.roleKind[kind]}`} aria-label={p.clearSelection} disabled={chosen === 0} onClick={() => onChange(toggle(value, ids, false))}>
                                <Eraser className="size-3.5" aria-hidden />
                            </button>
                        </header>
                        <div className="sis-grading-panel__chips">
                            {list.map((r) => {
                                const [RoleIcon, roleTone] = roleIcon(r);
                                const on = value.includes(r.id);

                                return (
                                    <button key={r.id} type="button" className="sis-grading-chip" aria-pressed={on} title={r.description ?? r.name} onClick={() => onChange(toggle(value, [r.id], !on))}>
                                        <span className="sis-grading-chip__box" aria-hidden />
                                        <RoleIcon className={`sis-att-tone sis-att-tone--${roleTone} size-3.5`} aria-hidden />
                                        <span className="sis-grading-chip__label">{r.name}</span>
                                        {r.users > 0 ? (
                                            <span className="sis-grading-chip__count" dir="ltr">
                                                {r.users}
                                            </span>
                                        ) : null}
                                    </button>
                                );
                            })}
                        </div>
                    </section>
                );
            })}
        </div>
    );
}

/** The side panel's «الدور» filter: the roles in use, by kind (headings), with «تحديد الكل» and «إلغاء التحديد». */
export function roleFilterGroup(roles: RoleRow[], active: number[], onSelect: (ids: number[]) => void): PanelGroup {
    const u = t().users;
    const used = roles.filter((r) => r.active && r.users > 0);
    const items = KINDS.flatMap(({ kind }) => {
        const list = used.filter((r) => r.kind === kind);

        return list.length === 0
            ? []
            : [
                  { key: `role-kind-${kind}`, label: u.roleKind[kind], active: false, heading: true, onSelect: () => onSelect(toggle(active, list.map((r) => r.id), true)) },
                  ...list.map((r) => ({
                      key: `role-${r.id}`,
                      label: r.name,
                      count: r.users,
                      level: 1,
                      active: active.includes(r.id),
                      onSelect: () => onSelect(toggle(active, [r.id], !active.includes(r.id))),
                  })),
              ];
    });

    return {
        id: 'role',
        title: u.filters.role,
        icon: ShieldCheck,
        tone: 'authority',
        count: active.length,
        items,
        onSelectAll: active.length === used.length ? undefined : () => onSelect(used.map((r) => r.id)),
        onClear: active.length === 0 ? undefined : () => onSelect([]),
    };
}

/**
 * A user's roles as an ordered list (owner's request, 2026-12-10): in the catalog's order (administrator, job roles,
 * made roles, module bundles), each with its outline icon in its colour; an ended or stopped role is marked.
 */
const MAX_BUBBLES = 4;

export function RoleList({ held, roles }: { held: Array<{ role_id: number; name: string; active: boolean }>; roles: RoleRow[] }) {
    const u = t().users;
    if (held.length === 0) {
        return <>{u.none}</>;
    }
    const order = new Map(roles.map((r, i) => [r.id, i]));
    const byId = new Map(roles.map((r) => [r.id, r]));
    // One line a role (a role held in two schools, or ended and given again, shows once — active when either is).
    const once = new Map<number, { role_id: number; name: string; active: boolean }>();
    held.forEach((x) => once.set(x.role_id, { ...x, active: x.active || (once.get(x.role_id)?.active ?? false) }));
    const list = [...once.values()].sort((a, b) => (order.get(a.role_id) ?? 9999) - (order.get(b.role_id) ?? 9999) || a.name.localeCompare(b.name, 'ar'));

    // One line of four at most (owner's request, 2026-12-11): every row of the table the same height, so the page shows
    // exactly the rows it holds; more roles than that end in a «+N» bubble naming the rest.
    const shown = list.length > MAX_BUBBLES ? list.slice(0, MAX_BUBBLES - 1) : list;
    const rest = list.slice(shown.length);

    return (
        <ol className="sis-users-role-list" style={{ '--role-cols': Math.min(MAX_BUBBLES, list.length) } as CSSProperties}>
            {shown.map((x) => {
                const role = byId.get(x.role_id);

                // A small black dot as the bullet (owner's request, 2026-12-11).
                return (
                    <li key={x.role_id} className={x.active ? undefined : 'is-off'} title={role?.description ? `${x.name} — ${role.description}` : x.name}>
                        <span className="sis-users-role-list__dot" aria-hidden />
                        <span className="sis-users-role-list__name">{x.name}</span>
                        {x.active ? null : <span className="sis-users-role-list__off">{u.status[2]}</span>}
                    </li>
                );
            })}
            {rest.length > 0 ? (
                <li className="sis-users-role-list__more" title={rest.map((x) => x.name).join('، ')}>
                    <span className="sis-users-role-list__name" dir="ltr">
                        +{rest.length}
                    </span>
                    <span className="sis-users-role-list__name">{u.moreRoles}</span>
                </li>
            ) : null}
        </ol>
    );
}

/**
 * «الأقسام» of an account (PD-018): each branch a group with its departments as chips — one, several, all or none
 * (none = the whole school).
 */
export function DepartmentChooser({ departments, value, onChange }: { departments: Array<{ id: number; name: string; branch_id: number; branch: string }>; value: number[]; onChange: (ids: number[]) => void }) {
    const p = t().grading.panel;
    const branches = [...new Map(departments.map((d) => [d.branch_id, d.branch])).entries()];

    return (
        <div className="sis-users-role-groups" data-tone="add">
            <div className="sis-grading-panel__reset-row">
                <span className="sis-users-role-group__count" dir="ltr">
                    {value.length} / {departments.length}
                </span>
                <button type="button" className="sis-grading-icon-btn" data-kind="all" title={p.selectAll} aria-label={p.selectAll} disabled={value.length === departments.length} onClick={() => onChange(departments.map((d) => d.id))}>
                    <CheckCheck className="size-3.5" aria-hidden />
                </button>
                <button type="button" className="sis-grading-icon-btn" data-kind="clear" title={p.clearSelection} aria-label={p.clearSelection} disabled={value.length === 0} onClick={() => onChange([])}>
                    <Eraser className="size-3.5" aria-hidden />
                </button>
            </div>
            {branches.map(([branchId, branch]) => {
                const list = departments.filter((d) => d.branch_id === branchId);
                const ids = list.map((d) => d.id);
                const chosen = ids.filter((id) => value.includes(id)).length;

                return (
                    <section key={branchId} className="sis-users-role-group" aria-label={branch}>
                        <header className="sis-users-role-group__head">
                            <Building2 className="sis-att-tone sis-att-tone--forest size-4" aria-hidden />
                            <span>{branch}</span>
                            <span className="sis-users-role-group__count" dir="ltr">
                                {chosen} / {list.length}
                            </span>
                            <button type="button" className="sis-grading-icon-btn" data-kind="all" title={`${p.selectAll} — ${branch}`} aria-label={p.selectAll} disabled={chosen === list.length} onClick={() => onChange(toggle(value, ids, true))}>
                                <CheckCheck className="size-3.5" aria-hidden />
                            </button>
                            <button type="button" className="sis-grading-icon-btn" data-kind="clear" title={`${p.clearSelection} — ${branch}`} aria-label={p.clearSelection} disabled={chosen === 0} onClick={() => onChange(toggle(value, ids, false))}>
                                <Eraser className="size-3.5" aria-hidden />
                            </button>
                        </header>
                        <div className="sis-grading-panel__chips">
                            {list.map((d) => {
                                const on = value.includes(d.id);

                                return (
                                    <button key={d.id} type="button" className="sis-grading-chip" aria-pressed={on} title={`${branch} — ${d.name}`} onClick={() => onChange(toggle(value, [d.id], !on))}>
                                        <span className="sis-grading-chip__box" aria-hidden />
                                        <span className="sis-grading-chip__label">{d.name}</span>
                                    </button>
                                );
                            })}
                        </div>
                    </section>
                );
            })}
        </div>
    );
}
