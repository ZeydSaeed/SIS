import { ModuleOverview, type OverviewCard } from '@/components/sis/module-overview';
import { SECTIONS, sectionLabel, useGradingRibbon, useGradingShell } from '@/components/grading/grading-chrome';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

/** The home's ribbon: no page groups; printing prints the board (stable, so the ribbon registers once). */
const BOARD_RIBBON = { edit: [], print: () => window.print() };

/** The tones the «النتائج» board gives its cards, in turn. */
const TONES = ['submitted', 'interview', 'waitlisted', 'transfer', 'under-review', 'vocational', 'rejected'];

/**
 * Each card wears its section's colour in the left rail (owner's request, 2026-12-08: the cards as the rail shows them)
 * — the same tokens as `.sis-att-tone--*` in app.css.
 */
const TONE_COLOR: Record<string, string> = {
    ok: 'var(--sis-admission-status-4)',
    growth: 'var(--sis-admission-status-4)',
    danger: 'var(--sis-admission-status-7)',
    warning: 'var(--sis-admission-status-5)',
    amber: 'var(--sis-admission-status-5)',
    sky: 'var(--sis-admission-status-0)',
    education: 'var(--sis-admission-status-0)',
    rose: 'var(--sis-admission-status-1)',
    forest: 'var(--sis-admission-status-6)',
    authority: 'var(--sis-curriculum-chrome)',
    steel: 'var(--sis-steel)',
};

/**
 * «نظام الدرجات» home (owner's request, 2026-12-07): the «النتائج» board's layout — the share bar with its legend, then
 * one card per section with its bare icon in its own colour, each opening its page. No side panel and no rail (the
 * sections' pages keep them). The counts are the shell's (drafts to enter, sheets to review, results, open decisions).
 */
export default function GradingHome() {
    const g = t().grading;
    const breadcrumbs: BreadcrumbItem[] = [{ title: g.title, href: '/exams' }];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Board />
        </AppLayout>
    );
}

function Board() {
    const g = t().grading;
    const counts = useGradingShell()?.counts ?? {};
    // The ribbon's tabs stay active on the home page (الرئيسية، تحرير، ملف …).
    useGradingRibbon('dashboard', BOARD_RIBBON);

    // The cards in the left rail's order, «لوحة الدرجات» first, each in its rail icon and colour (owner's request,
    // 2026-12-08).
    const sections = SECTIONS;
    const total = sections.reduce((n, s) => n + (counts[s.key] ?? 0), 0);
    const cards: OverviewCard[] = sections.map((s, index) => ({
        key: s.key,
        label: sectionLabel(s.key),
        icon: s.icon,
        bareIcon: true,
        tone: TONES[index % TONES.length],
        color: TONE_COLOR[s.tone] ?? TONE_COLOR.steel,
        href: s.href,
    }));

    return (
        <ModuleOverview
            title={g.title}
            listPath="/exams"
            cards={cards}
            segments={cards.map((card) => {
                const count = counts[card.key as keyof typeof counts] ?? 0;

                return { key: card.key, label: card.label, count, tone: card.tone, share: total > 0 ? count / total : 0, color: card.color };
            })}
        />
    );
}
