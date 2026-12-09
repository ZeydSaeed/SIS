import {
    ChartPie,
    ClipboardPen,
    FileChartColumn,
    Eye,
    FileCog,
    GraduationCap,
    Link2,
    Megaphone,
    MessageCircleQuestion,
    ShieldCheck,
    UserCheck,
    UserCog,
    type LucideIcon,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useResultsEditRibbon } from '@/components/results/results-chrome';
import { ModuleOverview, type OverviewCard } from '@/components/sis/module-overview';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

/** The tones the «المناهج» overview gives its cards, in turn. */
const TONES = ['submitted', 'interview', 'waitlisted', 'transfer', 'under-review', 'vocational', 'rejected'];

/** A card's own colour, as each curriculum's on «المناهج» (golden-angle hue by its place). */
const colorOf = (place: number): string => `hsl(${Math.round((place * 137.508) % 360)} 70% 45%)`;

/**
 * «النتائج» (owner's request, 2026-11-28): the cyber_security control panel's items, laid out exactly like the
 * «المناهج» overview — the share bar with its legend, then one card per item with its bare icon in its own colour.
 * Pictures, bars, styling and order only: nothing is read (no teachers, subjects, curricula, grades or students), so
 * every share is 0. Only «إدخال الدرجات» opens a page (/results/entry-window, design only); the others open nothing. The other results pages (/results/show, /term, /transcript,
 * /publications) are unchanged.
 */
export default function ResultsIndex() {
    const i18n = t();
    const b = i18n.results.board;
    const breadcrumbs: BreadcrumbItem[] = [{ title: i18n.modules.results, href: '/results' }];
    const items: Array<{ key: string; lines: string[]; icon: LucideIcon; href?: string }> = [
        { key: 'entry', lines: [b.entry, b.entrySubtitle], icon: ClipboardPen, href: '/results/entry-window' },
        { key: 'links', lines: [b.links], icon: Link2, href: '/results/links' },
        { key: 'teachers', lines: [b.teachers], icon: UserCog, href: '/results/teacher-access' },
        { key: 'students', lines: [b.students], icon: GraduationCap, href: '/results/student-view' },
        { key: 'permissions', lines: [b.permissions], icon: ShieldCheck, href: '/results/teacher-permissions' },
        { key: 'appeals', lines: [b.appeals], icon: MessageCircleQuestion, href: '/results/appeals' },
        { key: 'card', lines: [b.card], icon: FileCog, href: '/results/card-settings' },
        { key: 'teacher-view', lines: [b.teacherView], icon: Eye, href: '/results/teacher-view' },
        { key: 'subjects', lines: [b.subjects], icon: ChartPie, href: '/results/entry-progress' },
        { key: 'access', lines: [b.access], icon: UserCheck, href: '/results/student-access' },
        { key: 'publish', lines: [b.publish], icon: Megaphone, href: '/results/grading-publications' },
        // «تقارير الطلاب» (owner's request, 2026-12-08): results, ranking, exemptions, sign-ins, objections …
        { key: 'student-reports', lines: [b.studentReports], icon: FileChartColumn, href: '/results/reports' },
    ];
    const cards: OverviewCard[] = items.map((item, index) => ({
        key: item.key,
        label: item.lines.join(' — '),
        lines: item.lines,
        icon: item.icon,
        bareIcon: true,
        tone: TONES[index % TONES.length],
        color: colorOf(index + 1),
        href: item.href,
    }));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <ResultsBoard>
            <ModuleOverview
                title={i18n.modules.results}
                listPath="/results"
                cards={cards}
                segments={cards.map((card) => ({
                    key: card.key,
                    label: card.lines?.[0] ?? card.label,
                    count: 0,
                    tone: card.tone,
                    share: 0,
                    color: card.color,
                }))}
            />
            </ResultsBoard>
        </AppLayout>
    );
}

const NO_GROUPS: never[] = [];
const printBoard = () => window.print();

/**
 * The board's ribbon (owner's request, 2026-12-07): the tabs stay active (الرئيسية، تحرير، ملف › طباعة البيانات …);
 * no side panel and no rail on the home page — the sections' pages keep them.
 */
function ResultsBoard({ children }: { children: ReactNode }) {
    useResultsEditRibbon(null, NO_GROUPS, printBoard);

    return <>{children}</>;
}
