import { router } from '@inertiajs/react';
import { FolderOpen, Table2 } from 'lucide-react';
import { useEffect, useMemo } from 'react';
import {
    AttendanceTable,
    selectionGroup,
    useAttendanceHomeFilters,
    useAttendanceSearch,
    useAttendanceSelection,
    useRowViewer,
    useYearFilterSpec,
    visitWith,
    type AttendanceColumn,
} from '@/components/attendance/attendance-chrome';
import { filtersQuery, GradingPage, useGradingRibbon, usePlaceFilters, visitFilters } from '@/components/grading/grading-chrome';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

type Student = { enrollment_id: number; name: string; code: string | null; class_name: string; section_name: string };
type Props = { yearId: number; filters: { enrollment_id: number | null; q: string; branch_id?: number[] | null; department_id?: number[] | null; class_id?: number[] | null; section_id?: number[] | null; plan_id?: number[] | null }; students: Student[] };

/**
 * «نتائج الطلاب» — the students of the year. A student opens «نتيجة الطالب» (/exams/transcript/{enrollment}), its own
 * page; the list's filters go with it and «إغلاق» there returns here with them.
 */
export default function GradingTranscript(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().grading.title, href: '/exams' },
        { title: t().grading.transcript.title, href: '/exams/transcript' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <TranscriptContent {...props} />
        </AppLayout>
    );
}

function TranscriptContent({ yearId, filters, students }: Props) {
    const g = t().grading;
    const tr = g.transcript;
    // «نتيجة الطالب» has its own address (owner's request, 2026-12-05); the list's filters go with it and come back.
    const query = `?academic_year_id=${yearId}${filtersQuery({ ...filters, enrollment_id: null })}`;
    const open = (row: Student) => router.visit(`/exams/transcript/${row.enrollment_id}${query}`);
    // An old link that still names a student (`?enrollment_id=`) opens that student's result.
    useEffect(() => {
        if (filters.enrollment_id) {
            router.visit(`/exams/transcript/${filters.enrollment_id}?academic_year_id=${yearId}`, { replace: true });
        }
    }, [filters.enrollment_id, yearId]);
    const selection = useAttendanceSelection(students, (row) => row.enrollment_id, 'grading-transcript');
    const studentColumns: AttendanceColumn<Student>[] = [
        { id: 'name', header: g.common.student, kind: 'name', cell: (row) => row.name },
        { id: 'code', header: g.common.code, kind: 'num', cell: (row) => <span dir="ltr">{row.code ?? '—'}</span>, text: (row) => row.code ?? '' },
        { id: 'class', header: g.common.className, kind: 'text', cell: (row) => row.class_name },
        { id: 'section', header: g.common.sectionName, kind: 'num', cell: (row) => <span dir="ltr">{row.section_name}</span>, text: (row) => row.section_name },
    ];
    const viewer = useRowViewer(studentColumns, (row) => row.name);

    const edit = useMemo(
        (): PageRibbonGroup[] => [
            selectionGroup('grading-transcript-selection', selection.targets, viewer.open, null, {
                extra: [
                    {
                        id: 'grading-transcript-open',
                        label: t().studentResult.title,
                        icon: FolderOpen,
                        iconTone: 'forest',
                        disabled: selection.targets.length !== 1,
                        onSelect: () => selection.targets[0] && open(selection.targets[0]),
                    },
                ],
            }),
            // «كشف الشعبة» (owner's request, 2026-12-07): the section sheet moved here from «النتائج» — entry included.
            {
                id: 'grading-transcript-views',
                label: tr.title,
                commands: [
                    {
                        id: 'grading-transcript-sheet',
                        label: t().results.resultsSheet.sheetTitle,
                        icon: Table2,
                        iconTone: 'education',
                        onSelect: () => router.visit(`/exams/transcript/sheet?academic_year_id=${yearId}`),
                    },
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets],
    );
    useGradingRibbon('transcript', { edit });
    useAttendanceSearch(filters.q, tr.search, (q) => visitFilters('/exams/transcript', yearId, filters, { q, enrollment_id: null }));
    const yearSpec = useYearFilterSpec(yearId, (year) => visitWith('/exams/transcript', { academic_year_id: year }));
    useAttendanceHomeFilters([yearSpec], null, [yearId, yearSpec.options.length]);

    const panel = usePlaceFilters('/exams/transcript', { academic_year_id: yearId, ...filters, enrollment_id: null }, ['branch', 'department', 'class', 'section', 'plan']);
    return (
        <GradingPage title={tr.title} current="transcript" panel={panel}>
            <AttendanceTable
                caption={tr.title}
                storageKey="grading-transcript-students"
                rows={students}
                rowKey={(row) => row.enrollment_id}
                columns={studentColumns}
                emptyText={g.common.noData}
                selection={selection}
                onOpen={open}
            />
            {viewer.element}
        </GradingPage>
    );
}
