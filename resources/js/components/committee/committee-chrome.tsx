import { usePage } from '@inertiajs/react';
import { Activity, CalendarClock, ClipboardCheck, FileChartColumn, FileSignature, Inbox, LayoutDashboard, Megaphone, UsersRound } from 'lucide-react';
import { useMemo } from 'react';
import type { ModuleSection } from '@/components/sis/system-module-page';
import { t } from '@/i18n';

export { idsParam, usersPost as committeePost, visitWith } from '@/components/users/users-chrome';

export type CommitteeShell = { counts: Record<string, number>; abilities: Record<string, boolean>; yearId: number };

export type Lookups = {
    subjects: Array<{ id: number; name: string }>;
    classes: Array<{ id: number; name: string }>;
    sections: Array<{ id: number; name: string; class_id: number; class_name: string }>;
    periods: Array<{ id: number; plan_id: number; title: string; heading?: string | null }>;
    teachers: Array<{ id: number; name: string }>;
};

export type CommitteeRow = {
    id: number;
    name: string;
    kind: number;
    decree_no: string | null;
    formed_on: string;
    status: number;
    notes: string | null;
    created_by: string | null;
    members: number;
    chair: string | null;
};

export type DeadlineRow = {
    id: number;
    title: string;
    committee_id: number | null;
    committee: string | null;
    item_id: number | null;
    item: string | null;
    subject_id: number | null;
    subject: string | null;
    class_id: number | null;
    class_name: string | null;
    section_id: number | null;
    section: string | null;
    opens_at: string | null;
    closes_at: string;
    submit_by: string | null;
    state: number;
    note: string | null;
    extensions: number;
};

export type SheetRow = {
    id: number;
    status: number;
    lock_version: number;
    item_id: number;
    subject_id: number;
    section_id: number;
    class_id: number;
    item: string;
    subject: string;
    section: string;
    class_name: string;
    teachers: string | null;
    students: number;
    entered: number;
    expected: number;
    percent: number;
    closes_at: string | null;
    late: boolean;
    updated_at: string;
    submitted_at: string | null;
    approved_at: string | null;
    last_note: string | null;
    audit: { verdict: number; note: string | null; at: string; auditor: string | null } | null;
};

/** The status-cell tones (0 plain · 1 green · 2 red · 3 amber · 4 blue) of the shared palette. */
export const SHEET_TONE: Record<number, number> = { 1: 0, 2: 3, 3: 3, 4: 1, 5: 4 };
export const DEADLINE_TONE: Record<number, number> = { 1: 4, 2: 1, 3: 2, 4: 0 };

export function useCommitteeShell(): CommitteeShell | null {
    return usePage<{ committeeShell?: CommitteeShell | null }>().props.committeeShell ?? null;
}

export function useCommitteeAbility(ability: string): boolean {
    return useCommitteeShell()?.abilities[ability] === true;
}

/** The sections in the rail's order, each with its outline icon and colour and its count. */
export function useCommitteeSections(): ModuleSection[] {
    const counts = useCommitteeShell()?.counts ?? {};
    const s = t().committee.sections;

    return useMemo(
        () => [
            { key: 'dashboard', label: s.dashboard, href: '/committee/dashboard', icon: LayoutDashboard, tone: 'sky', count: counts.late },
            { key: 'committees', label: s.committees, href: '/committee/committees', icon: UsersRound, tone: 'authority', count: counts.committees },
            { key: 'deadlines', label: s.deadlines, href: '/committee/deadlines', icon: CalendarClock, tone: 'amber', count: counts.deadlines_open },
            { key: 'monitor', label: s.monitor, href: '/committee/monitor', icon: Activity, tone: 'forest', count: counts.draft },
            { key: 'review', label: s.review, href: '/committee/review', icon: ClipboardCheck, tone: 'ok', count: counts.in_review },
            { key: 'notices', label: s.notices, href: '/committee/notices', icon: Megaphone, tone: 'rose', count: counts.notices },
            { key: 'reports', label: s.reports, href: '/committee/reports', icon: FileChartColumn, tone: 'steel' },
            { key: 'minutes', label: s.minutes, href: '/committee/minutes', icon: FileSignature, tone: 'authority' },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [counts.late, counts.committees, counts.deadlines_open, counts.draft, counts.in_review, counts.notices],
    );
}

/** The teacher's own page (no committee rights): one section. */
export function useInboxSections(): ModuleSection[] {
    return useMemo(() => [{ key: 'inbox', label: t().committee.sections.inbox, href: '/committee/inbox', icon: Inbox, tone: 'rose' }], []);
}

/** A `datetime-local` field's value from the server's «YYYY-MM-DD HH:MM». */
export const toLocal = (value: string | null | undefined): string => (value ? value.replace(' ', 'T').slice(0, 16) : '');
