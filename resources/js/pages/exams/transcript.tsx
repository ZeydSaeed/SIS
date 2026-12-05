import { FolderOpen, Printer } from 'lucide-react';
import { useMemo } from 'react';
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
import { GradingPage, RESULT_TONE, useGradingRibbon, usePlaceFilters, FormattedMark, useGradingMessages, visitFilters } from '@/components/grading/grading-chrome';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

type Student = { enrollment_id: number; name: string; code: string | null; class_name: string; section_name: string };
type Result = { id: number; subject_name: string; raw_score: string | null; adjustment_total: string | null; final_score: string | null; max_score: string; pass_score: string; status: number };
type Transcript = {
    student: { full_name: string; student_code: string | null; class_name: string; section_name: string; branch_name: string | null; department_name: string | null; year_name: string | null } | null;
    results: Result[];
};
type Props = { yearId: number; filters: { enrollment_id: number | null; q: string; branch_id?: number[] | null; department_id?: number[] | null; class_id?: number[] | null; section_id?: number[] | null; plan_id?: number[] | null }; students: Student[]; transcript: Transcript | null };

/** «كشف الطالب» — one student's recorded subject results of the year (from grading.subject_results only). */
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

function TranscriptContent({ yearId, filters, students, transcript }: Props) {
    const g = t().grading;
    const tr = g.transcript;
    const open = (row: Student) => visitFilters('/exams/transcript', yearId, filters, { enrollment_id: row.enrollment_id });
    const selection = useAttendanceSelection(students, (row) => row.enrollment_id, 'grading-transcript');
    const studentColumns: AttendanceColumn<Student>[] = [
        { id: 'name', header: g.common.student, kind: 'name', cell: (row) => row.name },
        { id: 'code', header: g.common.code, kind: 'num', cell: (row) => <span dir="ltr">{row.code ?? '—'}</span>, text: (row) => row.code ?? '' },
        { id: 'class', header: g.common.className, kind: 'text', cell: (row) => row.class_name },
        { id: 'section', header: g.common.sectionName, kind: 'num', cell: (row) => <span dir="ltr">{row.section_name}</span>, text: (row) => row.section_name },
    ];
    const viewer = useRowViewer(studentColumns, (row) => row.name);
    const resultColumns: AttendanceColumn<Result>[] = [
        { id: 'subject', header: g.common.subject, kind: 'name', cell: (row) => row.subject_name },
        { id: 'raw', header: g.results.raw, kind: 'num', cell: (row) => <FormattedMark value={row.raw_score} max={row.max_score} /> },
        { id: 'adj', header: g.results.adjustments, kind: 'num', cell: (row) => <span dir="ltr">{row.adjustment_total ?? '—'}</span> },
        { id: 'final', header: g.results.final, kind: 'num', cell: (row) => <FormattedMark value={row.final_score} max={row.max_score} /> },
        { id: 'max', header: g.common.max, kind: 'num', cell: (row) => <span dir="ltr">{row.max_score}</span> },
        { id: 'status', header: g.common.status, kind: 'status', tone: (row) => RESULT_TONE[row.status] ?? 0, cell: (row) => g.resultStatus[row.status] },
    ];
    const results = transcript?.results ?? [];
    const passed = results.filter((r) => r.status === 1).length;
    const failed = results.filter((r) => r.status === 2 || r.status === 5).length;
    const scored = results.filter((r) => r.final_score !== null);
    const average = scored.length === 0 ? null : (scored.reduce((sum, r) => sum + (Number(r.final_score) / Number(r.max_score)) * 100, 0) / scored.length).toFixed(2);

    const edit = useMemo(
        (): PageRibbonGroup[] => [
            selectionGroup('grading-transcript-selection', selection.targets, viewer.open, null, {
                extra: [
                    { id: 'grading-transcript-open', label: tr.title, icon: FolderOpen, iconTone: 'forest', disabled: selection.targets.length !== 1, onSelect: () => selection.targets[0] && open(selection.targets[0]) },
                    { id: 'grading-transcript-print', label: g.common.print, icon: Printer, iconTone: 'steel', disabled: transcript === null, onSelect: () => window.print() },
                ],
            }),
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets, transcript],
    );
    useGradingRibbon('transcript', { edit });
    useAttendanceSearch(filters.q, tr.search, (q) => visitFilters('/exams/transcript', yearId, filters, { q, enrollment_id: null }));
    const yearSpec = useYearFilterSpec(yearId, (year) => visitWith('/exams/transcript', { academic_year_id: year }));
    useAttendanceHomeFilters([yearSpec], null, [yearId, yearSpec.options.length]);
    useGradingMessages(
        transcript === null
            ? [{ key: 'grading-transcript-pick', text: tr.pick, tone: 'info' }]
            : transcript.student === null
              ? [{ key: 'grading-transcript-missing', text: g.not_found, tone: 'warning' }]
              : [],
        tr.title,
    );

    const s = transcript?.student;
    const caption = s
        ? `${s.full_name}${s.student_code ? ` (${s.student_code})` : ''} — ${s.class_name} ${s.section_name}${s.department_name ? ` · ${s.department_name}` : ''}${s.branch_name ? ` · ${s.branch_name}` : ''} — ${tr.passed}: ${passed} · ${tr.failed}: ${failed}${average ? ` · ${tr.average}: ${average}%` : ''}`
        : tr.title;

    const panel = usePlaceFilters('/exams/transcript', { academic_year_id: yearId, ...filters, enrollment_id: null }, ['branch', 'department', 'class', 'section', 'plan']);
    return (
        <GradingPage title={tr.title} current="transcript" panel={panel}>
            {transcript !== null ? (
                <AttendanceTable caption={caption} storageKey="grading-transcript-results" rows={results} rowKey={(row) => row.id} columns={resultColumns} emptyText={tr.empty} fit={false} pageSize={100} />
            ) : null}
            <AttendanceTable
                caption={g.common.student}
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
