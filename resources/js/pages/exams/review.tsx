import { router } from '@inertiajs/react';
import { CheckCheck, FolderOpen, LayoutGrid, Lock, LockOpen, SearchCheck, Undo2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import {
    AttendanceTable,
    selectionGroup,
    useAttendanceHomeFilters,
    useAttendanceSelection,
    useRowViewer,
    useYearFilterSpec,
    visitWith,
    type AttendanceColumn,
} from '@/components/attendance/attendance-chrome';
import { chosenIds, GradingPage, GradingWindow, gradingPost, STATUS_TONE, toggleId, useGradingRibbon, statusGroup, usePlaceFilters, visitFilters } from '@/components/grading/grading-chrome';
import { RegistryTextField } from '@/components/organization/registry-sheet';
import { usePageError } from '@/components/sis/page-error-context';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

type SheetRow = {
    id: number;
    status: number;
    academic_year_id: number;
    item_id: number;
    subject_id: number;
    section_id: number;
    item_title: string;
    subject_name: string;
    /** The teachers of the sheet's subject there (2026-12-07). */
    teacher_names: string | null;
    section_name: string;
    class_name: string;
    plan_name: string;
    submitted_name: string | null;
    approved_name: string | null;
    submitted_at: string | null;
    approved_at: string | null;
    updated_at: string;
    last_note: string | null;
};
/**
 * «الإجراءات» of the review (owner's request, 2026-12-05): each button sets a state on the selected sheets at once —
 * forward (دققت ← مُرسل، معتمد ← مُرسل / قيد المراجعة، مقفل ← معتمد) or back with a reason (معتمد ← مقفل،
 * دققت ← معتمد / مقفل، إعادة إرسال: مُرسل / قيد المراجعة ← مسودة، غير معتمد: معتمد / مقفل ← مسودة).
 * `forward` / `back` are the states each button takes a sheet from (the server checks every sheet again).
 */
const REVIEW_ACTIONS = [
    { action: 'take', target: 3, forward: [2], back: [4, 5] },
    { action: 'approve', target: 4, forward: [2, 3], back: [5] },
    { action: 'lock', target: 5, forward: [4], back: [] },
    { action: 'return', target: 1, forward: [], back: [2, 3] },
    { action: 'reopen', target: 1, forward: [], back: [4, 5] },
] as const;
type ReviewAction = (typeof REVIEW_ACTIONS)[number]['action'];
type Lookups = { sections: Array<{ id: number; name: string; class_name: string }>; subjects: Array<{ id: number; name: string }> };
/** Each side-panel filter: the chosen ids (one or several), or null for all. */
type Ids = number[] | null;
type Props = { yearId: number; filters: { status: Ids; section_id: Ids; subject_id: Ids; branch_id?: Ids; department_id?: Ids; class_id?: Ids; plan_id?: Ids; period_id?: Ids; teacher_id?: Ids }; sheets: SheetRow[]; lookups: Lookups };

/** «المراجعة والاعتماد» — every gradebook sheet of the year by status; open one to review, approve or return it. */
export default function GradingReview(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().grading.title, href: '/exams' },
        { title: t().grading.review.title, href: '/exams/review' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <ReviewContent {...props} />
        </AppLayout>
    );
}

function ReviewContent({ yearId, filters, sheets }: Props) {
    const g = t().grading;
    const open = (row: SheetRow) =>
        router.visit(`/exams/gradebook?academic_year_id=${row.academic_year_id}&section_id=${row.section_id}&subject_id=${row.subject_id}&item_id=${row.item_id}`);
    const selection = useAttendanceSelection(sheets, (row) => row.id, 'grading-review');
    const columns: AttendanceColumn<SheetRow>[] = [
        { id: 'subject', header: g.common.subject, kind: 'name', cell: (row) => row.subject_name },
        // «المدرس» right after the subject (owner's request, 2026-12-07).
        { id: 'teacher', header: g.panel.teacher, kind: 'text', cell: (row) => row.teacher_names ?? '—', text: (row) => row.teacher_names ?? '' },
        { id: 'period', header: g.common.period, kind: 'text', cell: (row) => row.item_title },
        { id: 'class', header: g.common.className, kind: 'text', cell: (row) => row.class_name },
        { id: 'section', header: g.common.sectionName, kind: 'num', cell: (row) => <span dir="ltr">{row.section_name}</span>, text: (row) => row.section_name },
        { id: 'status', header: g.common.status, kind: 'status', tone: (row) => STATUS_TONE[row.status] ?? 0, cell: (row) => g.sheetStatus[row.status] },
        { id: 'submitted', header: g.review.submittedBy, kind: 'text', cell: (row) => row.submitted_name ?? '—' },
        { id: 'approved', header: g.review.approvedBy, kind: 'text', cell: (row) => row.approved_name ?? '—' },
        { id: 'updated', header: g.common.updatedAt, kind: 'text', cell: (row) => <span dir="ltr">{row.updated_at.slice(0, 16)}</span>, text: (row) => row.updated_at },
        { id: 'note', header: g.common.note, kind: 'text', cell: (row) => row.last_note ?? '—' },
    ];
    const viewer = useRowViewer(columns, (row) => `${row.subject_name} — ${row.item_title}`);
    const { showInfo } = usePageError();
    const rv = g.review;
    // A click sets the state on every selected sheet it fits; going back asks for the reason first.
    const [asking, setAsking] = useState<ReviewAction | null>(null);
    const [note, setNote] = useState('');
    const spec = (a: ReviewAction) => REVIEW_ACTIONS.find((x) => x.action === a)!;
    const fits = (a: ReviewAction) => selection.targets.filter((row) => ([...spec(a).forward, ...spec(a).back] as number[]).includes(row.status));
    const goesBack = (a: ReviewAction) => selection.targets.some((row) => (spec(a).back as readonly number[]).includes(row.status));
    const apply = (a: ReviewAction, reason: string | null) => {
        const ids = fits(a).map((row) => row.id);
        if (ids.length === 0) {
            showInfo(selection.targets.length === 0 ? rv.pickSheets : rv.noneFits);

            return;
        }
        if (goesBack(a) && reason === null) {
            setNote('');
            setAsking(a);

            return;
        }
        gradingPost('/exams/review/apply', { academic_year_id: yearId, target: spec(a).target, sheet_ids: ids, note: reason }, { onSuccess: () => {
            setAsking(null);
            selection.clear();
        } });
    };
    const actionIcons = { take: SearchCheck, approve: CheckCheck, return: Undo2, lock: Lock, reopen: LockOpen } as const;
    const actionTones = { take: 'amber', approve: 'ok', return: 'warning', lock: 'steel', reopen: 'rose' } as const;
    const counts = useMemo(() => {
        const out: Record<number, number> = {};
        sheets.forEach((row) => {
            out[row.status] = (out[row.status] ?? 0) + 1;
        });

        return out;
    }, [sheets]);

    const go = (next: Partial<Props['filters']>) => visitFilters('/exams/review', yearId, filters, next);
    const statuses = chosenIds(filters.status);
    const edit = useMemo(
        (): PageRibbonGroup[] => [
            selectionGroup('grading-review-selection', selection.targets, viewer.open, null, {
                extra: [
                    {
                        id: 'grading-review-open',
                        label: g.review.open,
                        icon: FolderOpen,
                        iconTone: 'ok',
                        disabled: selection.targets.length !== 1,
                        title: selection.targets.length !== 1 ? g.common.chooseFirst : g.review.open,
                        onSelect: () => selection.targets[0] && open(selection.targets[0]),
                    },
                ],
            }),
            {
                id: 'grading-review-actions',
                label: rv.actions,
                commands: REVIEW_ACTIONS.map(({ action: a }) => ({
                    id: `grading-review-action-${a}`,
                    label: rv.action[a],
                    icon: actionIcons[a],
                    iconTone: actionTones[a],
                    disabled: fits(a).length === 0,
                    count: fits(a).length || undefined,
                    title: rv.actionHelp[a],
                    onSelect: () => apply(a, null),
                })),
            },
            {
                id: 'grading-review-statuses',
                label: g.common.status,
                commands: [
                    { id: 'grading-review-all', label: g.common.allStatuses, icon: LayoutGrid, iconTone: 'sky', pressed: statuses.length === 0, count: sheets.length, onSelect: () => go({ status: null }) },
                    ...[1, 2, 3, 4, 5].map((s) => ({
                        id: `grading-review-status-${s}`,
                        label: g.sheetStatus[s],
                        icon: LayoutGrid,
                        iconTone: (s === 4 ? 'ok' : s === 1 ? 'amber' : s === 5 ? 'steel' : 'education') as 'ok' | 'amber' | 'steel' | 'education',
                        pressed: statuses.includes(s),
                        count: counts[s],
                        onSelect: () => go({ status: toggleId(statuses, s) }),
                    })),
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets, filters, sheets],
    );
    useGradingRibbon('review', { edit });
    const yearSpec = useYearFilterSpec(yearId, (year) => visitWith('/exams/review', { academic_year_id: year }));
    // The place, subject, scheme, period and teacher are chosen in the side panel («التصفية»), several at a time.
    useAttendanceHomeFilters([yearSpec], null, [yearId, yearSpec.options.length]);

    const panel = [
        ...usePlaceFilters('/exams/review', { academic_year_id: yearId, ...filters }, ['branch', 'department', 'class', 'section', 'subject', 'plan', 'period', 'teacher']),
        statusGroup(g.common.status, g.sheetStatus, [1, 2, 3, 4, 5], statuses, (v) => go({ status: v })),
    ];
    return (
        <GradingPage title={g.review.title} current="review" panel={panel}>
            <AttendanceTable
                caption={g.review.title}
                storageKey="grading-review"
                rows={sheets}
                rowKey={(row) => row.id}
                columns={columns}
                emptyText={g.review.empty}
                selection={selection}
                onOpen={open}
            />
            {viewer.element}
            {asking !== null ? (
                <GradingWindow
                    title={`${rv.action[asking]} — ${fits(asking).length}`}
                    confirmLabel={rv.action[asking]}
                    confirmDisabled={note.trim() === ''}
                    onConfirm={() => apply(asking, note.trim())}
                    onClose={() => setAsking(null)}
                    sections={[{ id: 'review-apply-note', title: rv.reason, content: <RegistryTextField label={rv.reason} editing value={note} onChange={setNote} required /> }]}
                />
            ) : null}
        </GradingPage>
    );
}
