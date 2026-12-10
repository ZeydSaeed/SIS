import { ModuleOverview, type OverviewCard } from '@/components/sis/module-overview';
import { useSystemModuleRibbon } from '@/components/sis/system-module-page';
import { useUsersSections, useUsersShell } from '@/components/users/users-chrome';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

/** The home's ribbon: no page groups; printing prints the board. */
const HOME_RIBBON = { edit: [], print: () => window.print() };

/** The tones the board gives its cards, in turn (as «نظام الدرجات»). */
const TONES = ['submitted', 'interview', 'waitlisted', 'transfer', 'under-review', 'vocational', 'rejected'];

/** Each card wears its section's colour (the tokens of `.sis-att-tone--*`, as the grading home). */
const TONE_COLOR: Record<string, string> = {
    sky: 'var(--sis-admission-status-0)',
    authority: 'var(--sis-curriculum-chrome)',
    amber: 'var(--sis-admission-status-5)',
    forest: 'var(--sis-admission-status-6)',
    steel: 'var(--sis-steel)',
    ok: 'var(--sis-admission-status-4)',
    danger: 'var(--sis-admission-status-7)',
};

/**
 * «المستخدمون والصلاحيات» home (owner's request, 2026-12-09): as «نظام الدرجات» — one card per section with its
 * outline icon in its own colour beside the share bar: how the school's accounts stand (active, stopped, waiting
 * for a password change, teachers still without an account).
 */
export default function UsersHome() {
    const u = t().users;
    const breadcrumbs: BreadcrumbItem[] = [{ title: u.title, href: '/users' }];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Board />
        </AppLayout>
    );
}

function Board() {
    const u = t().users;
    const counts = useUsersShell()?.counts ?? {};
    const sections = useUsersSections();
    // A stable page (a fresh `edit` array on each render would re-register the ribbon forever).
    useSystemModuleRibbon('users-home', u.title, sections, null, HOME_RIBBON);

    const cards: OverviewCard[] = sections.map((s, index) => ({
        key: s.key,
        label: s.label,
        icon: s.icon,
        bareIcon: true,
        count: s.count,
        tone: TONES[index % TONES.length],
        color: TONE_COLOR[s.tone] ?? TONE_COLOR.steel,
        href: s.href,
    }));
    const withoutAccount = Math.max(0, (counts.teachers ?? 0) - (counts.teachers_with_account ?? 0));
    const parts = [
        { key: 'active', label: u.segments.active, count: (counts.active ?? 0) - (counts.must_change ?? 0), tone: 'submitted', color: TONE_COLOR.ok },
        { key: 'must-change', label: u.segments.mustChange, count: Math.min(counts.must_change ?? 0, counts.active ?? 0), tone: 'waitlisted', color: TONE_COLOR.amber },
        { key: 'inactive', label: u.segments.inactive, count: counts.inactive ?? 0, tone: 'rejected', color: TONE_COLOR.danger },
        { key: 'teachers-without', label: u.segments.teachersWithout, count: withoutAccount, tone: 'transfer', color: TONE_COLOR.steel },
    ].map((p) => ({ ...p, count: Math.max(0, p.count) }));
    const total = parts.reduce((n, p) => n + p.count, 0);

    return <ModuleOverview title={u.title} listPath="/users/list" cards={cards} segments={parts.map((p) => ({ ...p, share: total > 0 ? p.count / total : 0 }))} />;
}
