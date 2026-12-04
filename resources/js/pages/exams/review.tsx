import { router } from '@inertiajs/react';
import { FolderOpen, LayoutGrid } from 'lucide-react';
import { useMemo } from 'react';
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
import { GradingPage, STATUS_TONE, useGradingRibbon, statusGroup, usePlaceFilters } from '@/components/grading/grading-chrome';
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
type Lookups = { sections: Array<{ id: number; name: string; class_name: string }>; subjects: Array<{ id: number; name: string }> };
type Props = { yearId: number; filters: { status: number | null; section_id: number | null; subject_id: number | null }; sheets: SheetRow[]; lookups: Lookups };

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

function ReviewContent({ yearId, filters, sheets, lookups }: Props) {
    const g = t().grading;
    const open = (row: SheetRow) =>
        router.visit(`/exams/gradebook?academic_year_id=${row.academic_year_id}&section_id=${row.section_id}&subject_id=${row.subject_id}&item_id=${row.item_id}`);
    const selection = useAttendanceSelection(sheets, (row) => row.id, 'grading-review');
    const columns: AttendanceColumn<SheetRow>[] = [
        { id: 'subject', header: g.common.subject, kind: 'name', cell: (row) => row.subject_name },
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
    const counts = useMemo(() => {
        const out: Record<number, number> = {};
        sheets.forEach((row) => {
            out[row.status] = (out[row.status] ?? 0) + 1;
        });

        return out;
    }, [sheets]);

    const go = (next: Partial<Props['filters']>) => visitWith('/exams/review', { academic_year_id: yearId, ...filters, ...next });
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
                id: 'grading-review-statuses',
                label: g.common.status,
                commands: [
                    { id: 'grading-review-all', label: g.common.allStatuses, icon: LayoutGrid, iconTone: 'sky', pressed: filters.status === null, count: sheets.length, onSelect: () => go({ status: null }) },
                    ...[1, 2, 3, 4, 5].map((s) => ({
                        id: `grading-review-status-${s}`,
                        label: g.sheetStatus[s],
                        icon: LayoutGrid,
                        iconTone: (s === 4 ? 'ok' : s === 1 ? 'amber' : s === 5 ? 'steel' : 'education') as 'ok' | 'amber' | 'steel' | 'education',
                        pressed: filters.status === s,
                        count: counts[s],
                        onSelect: () => go({ status: s }),
                    })),
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets, filters, sheets],
    );
    useGradingRibbon('review', { edit });
    const yearSpec = useYearFilterSpec(yearId, (year) => visitWith('/exams/review', { academic_year_id: year }));
    useAttendanceHomeFilters(
        [
            yearSpec,
            {
                key: 'section',
                type: 'single',
                label: g.common.section,
                value: filters.section_id === null ? '' : String(filters.section_id),
                options: lookups.sections.map((s) => ({ value: String(s.id), label: `${s.class_name} — ${s.name}` })),
                onChange: (v: string) => go({ section_id: v === '' ? null : Number(v) }),
            },
            {
                key: 'subject',
                type: 'single',
                label: g.common.subject,
                value: filters.subject_id === null ? '' : String(filters.subject_id),
                options: lookups.subjects.map((s) => ({ value: String(s.id), label: s.name })),
                onChange: (v: string) => go({ subject_id: v === '' ? null : Number(v) }),
            },
        ],
        filters.section_id !== null || filters.subject_id !== null ? () => go({ section_id: null, subject_id: null }) : null,
        [yearId, filters, lookups, yearSpec.options.length],
    );

    const panel = [...usePlaceFilters('/exams/review', { academic_year_id: yearId, ...filters }, ['branch', 'department', 'class', 'section', 'subject']), statusGroup(g.common.status, g.sheetStatus, [1, 2, 3, 4, 5], filters.status, (v) => go({ status: v }))];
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
        </GradingPage>
    );
}
