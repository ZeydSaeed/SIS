import { router } from '@inertiajs/react';
import { PenLine, UserCheck } from 'lucide-react';
import { useMemo } from 'react';
import {
    AttendanceTable,
    selectionGroup,
    useAttendanceHomeFilters,
    useAttendanceMessages,
    useAttendanceSelection,
    useRowViewer,
    useYearFilterSpec,
    visitWith,
    type AttendanceColumn,
} from '@/components/attendance/attendance-chrome';
import { GradingPage, useGradingRibbon } from '@/components/grading/grading-chrome';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

type Assignment = {
    id: number;
    status: number;
    role: number;
    subject_type: number | null;
    effective_from: string;
    effective_to: string | null;
    teacher_name: string;
    subject_name: string;
    branch_name: string;
    department_name: string | null;
    class_name: string | null;
    section_name: string | null;
    active: boolean;
};
type Props = { yearId: number; rows: Assignment[]; mineOnly: boolean };

/** «تكليفات المعلمين» — who may enter which subject, place and part (read from teachers.teaching_assignments, the one source). */
export default function GradingAssignments(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().grading.title, href: '/exams' },
        { title: t().grading.assignments.title, href: '/exams/assignments' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <AssignmentsContent {...props} />
        </AppLayout>
    );
}

function AssignmentsContent({ yearId, rows, mineOnly }: Props) {
    const g = t().grading;
    const a = g.assignments;
    const selection = useAttendanceSelection(rows, (row) => row.id, 'grading-assignments');
    const columns: AttendanceColumn<Assignment>[] = [
        { id: 'teacher', header: a.teacher, kind: 'name', cell: (row) => row.teacher_name },
        { id: 'subject', header: g.common.subject, kind: 'text', cell: (row) => row.subject_name },
        { id: 'part', header: a.part, kind: 'text', cell: (row) => (row.subject_type === null ? a.whole : a.parts[row.subject_type]) },
        { id: 'branch', header: g.common.branch, kind: 'text', cell: (row) => row.branch_name },
        { id: 'department', header: g.common.specialization, kind: 'text', cell: (row) => row.department_name ?? g.common.all },
        { id: 'class', header: g.common.className, kind: 'text', cell: (row) => row.class_name ?? g.common.all },
        { id: 'section', header: g.common.sectionName, kind: 'num', cell: (row) => <span dir="ltr">{row.section_name ?? g.common.all}</span>, text: (row) => row.section_name ?? '' },
        { id: 'role', header: a.role, kind: 'text', cell: (row) => (row.role === 1 ? a.main : a.assistant) },
        { id: 'status', header: g.common.status, kind: 'status', tone: (row) => (row.active ? 1 : 4), cell: (row) => (row.active ? a.active : a.ended) },
    ];
    const viewer = useRowViewer(columns, (row) => `${row.teacher_name} — ${row.subject_name}`);
    const edit = useMemo(
        (): PageRibbonGroup[] => [
            selectionGroup('grading-assignments-selection', selection.targets, viewer.open, null, {
                extra: [{ id: 'grading-assignments-gradebook', label: g.sections.gradebook, icon: PenLine, iconTone: 'ok', onSelect: () => router.visit('/exams/gradebook') }],
            }),
            {
                id: 'grading-assignments-source',
                label: a.title,
                commands: [{ id: 'grading-assignments-teachers', label: t().modules.teachers ?? a.teacher, icon: UserCheck, iconTone: 'warning', onSelect: () => router.visit('/teachers') }],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets],
    );
    useGradingRibbon('assignments', { edit });
    const yearSpec = useYearFilterSpec(yearId, (year) => visitWith('/exams/assignments', { academic_year_id: year }));
    useAttendanceHomeFilters([yearSpec], null, [yearId, yearSpec.options.length]);
    useAttendanceMessages([{ key: 'grading-assignments-source', text: a.source, tone: 'info' }], a.title);

    return (
        <GradingPage title={mineOnly ? `${a.title} — ${g.common.mineOnly}` : a.title} current="assignments">
            <AttendanceTable caption={a.title} storageKey="grading-assignments" rows={rows} rowKey={(row) => row.id} columns={columns} emptyText={g.common.noData} selection={selection} onOpen={(row) => viewer.open([row])} />
            {viewer.element}
        </GradingPage>
    );
}
