import { router, usePage } from '@inertiajs/react';
import { GraduationCap, History, KeyRound, ShieldCheck, UsersRound } from 'lucide-react';
import { useMemo } from 'react';
import type { ModuleSection } from '@/components/sis/system-module-page';
import { t } from '@/i18n';

export type UsersSection = 'list' | 'roles' | 'permissions' | 'teachers' | 'activity';

export type UsersShell = {
    counts: Record<string, number>;
    abilities: Record<string, boolean>;
};

export type RoleRow = {
    id: number;
    code: string;
    name: string;
    description: string | null;
    kind: number;
    active: boolean;
    users: number;
    permissions: number;
    sensitive: number;
    updated_at: string | null;
};

export function useUsersShell(): UsersShell | null {
    return usePage<{ usersShell?: UsersShell | null }>().props.usersShell ?? null;
}

export function useUsersAbility(ability: string): boolean {
    return useUsersShell()?.abilities[ability] === true;
}

/** The sections in the rail's order, each with its outline icon and colour and its count. */
export function useUsersSections(): ModuleSection[] {
    const counts = useUsersShell()?.counts ?? {};
    const s = t().users.sections;

    return useMemo(
        () => [
            { key: 'list', label: s.list, href: '/users/list', icon: UsersRound, tone: 'sky', count: counts.users },
            { key: 'roles', label: s.roles, href: '/users/roles', icon: ShieldCheck, tone: 'authority', count: counts.roles_active },
            { key: 'permissions', label: s.permissions, href: '/users/permissions', icon: KeyRound, tone: 'amber', count: counts.permissions },
            { key: 'teachers', label: s.teachers, href: '/users/teachers', icon: GraduationCap, tone: 'forest', count: counts.teachers_with_account },
            { key: 'activity', label: s.activity, href: '/users/activity', icon: History, tone: 'steel', count: counts.events_week },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [counts.users, counts.roles_active, counts.permissions, counts.teachers_with_account, counts.events_week],
    );
}

/** A new idempotency key for one write. */
function usersKey(): string {
    return typeof crypto !== 'undefined' && 'randomUUID' in crypto ? `users-${crypto.randomUUID()}` : `users-${Date.now()}-${Math.random().toString(16).slice(2)}`;
}

/**
 * POST through Inertia with an idempotency key; a refusal comes back as the flash error (the shared dialog) and keeps
 * the window open — only a write that went through runs `onSuccess`.
 */
export function usersPost(url: string, data: Record<string, unknown>, onSuccess?: () => void): void {
    router.post(url, data as never, {
        preserveScroll: true,
        preserveState: true,
        headers: { 'X-Idempotency-Key': usersKey() },
        onSuccess: (page) => {
            const flash = (page.props as { flash?: { error?: string | null } }).flash;
            if (typeof flash?.error === 'string' && flash.error.trim() !== '') {
                return;
            }
            onSuccess?.();
        },
    });
}

/** A list of ids in the query string (`1,4,7`), or nothing. */
export const idsParam = (ids: number[]): string | null => (ids.length === 0 ? null : ids.join(','));

/** The query keeps every other filter; `next` replaces some (null removes one). */
export function visitWith(path: string, current: Record<string, unknown>, next: Record<string, unknown>): void {
    const params: Record<string, string> = {};
    Object.entries({ ...current, ...next }).forEach(([k, v]) => {
        if (v === null || v === undefined || v === '' || (Array.isArray(v) && v.length === 0)) {
            return;
        }
        params[k] = Array.isArray(v) ? v.join(',') : String(v);
    });
    router.get(path, params, { preserveState: true, preserveScroll: true });
}
