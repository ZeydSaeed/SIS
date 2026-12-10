import { ModuleOverview, type OverviewCard } from '@/components/sis/module-overview';
import { useSystemModuleRibbon } from '@/components/sis/system-module-page';
import { useCommitteeSections, useCommitteeShell } from '@/components/committee/committee-chrome';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

/** The home's ribbon: no page groups; printing prints the board (stable — a fresh object would loop). */
const HOME_RIBBON = { edit: [], print: () => window.print() };

const TONES = ['submitted', 'interview', 'waitlisted', 'transfer', 'under-review', 'vocational', 'rejected'];

const TONE_COLOR: Record<string, string> = {
    sky: 'var(--sis-admission-status-0)',
    authority: 'var(--sis-curriculum-chrome)',
    amber: 'var(--sis-admission-status-5)',
    forest: 'var(--sis-admission-status-6)',
    ok: 'var(--sis-admission-status-4)',
    rose: 'var(--sis-admission-status-1)',
    steel: 'var(--sis-steel)',
    danger: 'var(--sis-admission-status-7)',
};

/**
 * «اللجنة الامتحانية» home (owner's request, 2026-12-09): as «نظام الدرجات» — a card per section with its outline icon
 * in its colour, beside the bar of how the year's gradebook sheets stand (approved, in review, being entered, late).
 */
export default function CommitteeHome() {
    const c = t().committee;
    const breadcrumbs: BreadcrumbItem[] = [{ title: c.title, href: '/committee' }];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Board />
        </AppLayout>
    );
}

function Board() {
    const c = t().committee;
    const counts = useCommitteeShell()?.counts ?? {};
    const sections = useCommitteeSections();
    useSystemModuleRibbon('committee-home', c.title, sections, null, HOME_RIBBON);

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
    const late = Math.min(counts.late ?? 0, counts.draft ?? 0);
    const parts = [
        { key: 'approved', label: c.segments.approved, count: counts.approved ?? 0, tone: 'submitted', color: TONE_COLOR.ok },
        { key: 'in-review', label: c.segments.inReview, count: counts.in_review ?? 0, tone: 'waitlisted', color: TONE_COLOR.amber },
        { key: 'draft', label: c.segments.draft, count: Math.max(0, (counts.draft ?? 0) - late), tone: 'interview', color: TONE_COLOR.sky },
        { key: 'late', label: c.segments.late, count: late, tone: 'rejected', color: TONE_COLOR.danger },
    ];
    const total = parts.reduce((n, p) => n + p.count, 0);

    return <ModuleOverview title={c.title} listPath="/committee/dashboard" cards={cards} segments={parts.map((p) => ({ ...p, share: total > 0 ? p.count / total : 0 }))} />;
}
