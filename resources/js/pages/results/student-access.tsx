import { KeyRound, LogIn, LogOut, ShieldQuestion, UserX, ScrollText } from 'lucide-react';
import { useAttendanceHomeFilters, useYearFilterSpec, visitWith } from '@/components/attendance/attendance-chrome';
import { ResultsPage, useResultsEditRibbon } from '@/components/results/results-chrome';
import { ModuleOverview, type OverviewCard } from '@/components/sis/module-overview';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

type Summary = { students: number; accounts: number; signed_in: number; viewed: number; saved: number; forgotten: number };
type Props = { summary: Summary; filters: { academic_year_id: number | null } };

const pct = (part: number, whole: number) => (whole > 0 ? Math.round((part * 100) / whole) : 0);

/**
 * «دخول الطلاب وعرض النتائج» (owner's request, 2026-12-07): the year's figures as the «النتائج» board's cards — who
 * signed in, who opened their results, who has not, IDs saved on a device or forgotten, students without an account.
 * Each card opens its students (/results/student-access/students?state=…). From the sign-ins and result views in the
 * security audit (recorded from 2026-12-07).
 */
export default function StudentAccess({ summary, filters }: Props) {
    const a = t().results.studentAccess;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: '/results' },
        { title: a.title, href: '/results/student-access' },
    ];
    useResultsEditRibbon('access', []);
    const yearSpec = useYearFilterSpec(filters.academic_year_id, (year) => visitWith('/results/student-access', { academic_year_id: year }));
    useAttendanceHomeFilters([yearSpec], null, [filters.academic_year_id, yearSpec.options.length]);

    const total = summary.students;
    const list = (state: string) => `/results/student-access/students?state=${state}${filters.academic_year_id ? `&academic_year_id=${filters.academic_year_id}` : ''}`;
    const line = (template: string, count: number) =>
        template.replace(':count', String(count)).replace(':total', String(total)).replace(':pct', String(pct(count, total)));
    const cards: OverviewCard[] = [
        { key: 'signed_in', label: a.signedIn, lines: [a.signedIn, line(a.signedInLine, summary.signed_in)], count: summary.signed_in, icon: LogIn, tone: 'transfer', href: list('signed_in') },
        { key: 'viewed', label: a.viewed, lines: [a.viewed, line(a.viewedLine, summary.viewed)], count: summary.viewed, icon: ScrollText, tone: 'submitted', href: list('viewed') },
        {
            key: 'not_signed_in',
            label: a.notSignedIn,
            lines: [a.notSignedIn, line(a.notSignedInLine, total - summary.signed_in)],
            count: total - summary.signed_in,
            icon: LogOut,
            tone: 'under-review',
            href: list('not_signed_in'),
        },
        { key: 'saved', label: a.saved, lines: [a.saved, a.savedLine], count: summary.saved, icon: KeyRound, tone: 'interview', href: list('saved') },
        { key: 'forgotten', label: a.forgotten, lines: [a.forgotten, a.forgottenLine], count: summary.forgotten, icon: ShieldQuestion, tone: 'rejected', href: list('forgotten') },
        { key: 'none', label: a.none, lines: [a.none, a.noneLine], count: total - summary.accounts, icon: UserX, tone: 'withdrawn', href: list('none') },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <ResultsPage title={a.title} current="access">
                <ModuleOverview
                    title={a.title}
                    listPath={list('all')}
                    allLabel={a.filters.all}
                    cards={cards}
                    segments={[
                        { key: 'signed_in', label: a.signedIn, count: summary.signed_in, tone: 'transfer', share: total > 0 ? summary.signed_in / total : 0 },
                        { key: 'not_signed_in', label: a.notSignedIn, count: total - summary.signed_in, tone: 'under-review', share: total > 0 ? (total - summary.signed_in) / total : 0 },
                    ]}
                />
            </ResultsPage>
        </AppLayout>
    );
}
