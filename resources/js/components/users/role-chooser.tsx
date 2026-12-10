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
