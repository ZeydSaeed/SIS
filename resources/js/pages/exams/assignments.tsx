import { router } from '@inertiajs/react';
import { Layers, PenLine, UserCheck, UsersRound } from 'lucide-react';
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
import { GradingPage, GradingWindow, statusGroup, useGradingRibbon, usePlaceFilters, type PanelGroup, useGradingMessages, chosenIds, choiceGroup, visitFilters } from '@/components/grading/grading-chrome';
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
    teacher_id: number;
    employee_code: string;
    degree: number | null;
    specialization_field: string | null;
    title_name: string | null;
    employment_type: number | null;
    teacher_status: number;
    hours: number | null;
};
/** One teacher with the assignments shown (the «المعلمون» table, owner's request 2026-12-05). */
type TeacherRow = {
    id: number;
    name: string;
    code: string;
    degree: number | null;
    specialization: string | null;
    title: string | null;
    employment: number | null;
    classes: string;
    sections: string;
    subjects: string[];
    hours: number | null;
    status: number;
    assignments: Assignment[];
};
/** Each side-panel filter: the chosen values (one or several), or null for all. */
type Filters = { branch_id: number[] | null; department_id: number[] | null; class_id: number[] | null; section_id: number[] | null; subject_id: number[] | null; part: string[] | null; role: number[] | null; status: number[] | null; plan_id?: number[] | null };
type Props = { yearId: number; rows: Assignment[]; mineOnly: boolean; filters?: Filters };

/** «تكليفات المعلمين» — who may enter which subject, place and part (read from teachers.teaching_assignments, the one source). */
/** The parts of a subject in the shared status palette: basic, specialization, practical, theory. */
const PART_TONE: Record<number, number> = { 1: 3, 2: 1, 3: 5, 4: 0 };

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

function AssignmentsContent({ yearId, rows, mineOnly, filters }: Props) {
    const g = t().grading;
    const a = g.assignments;
    const tc = t().teachers;
    const partName = (row: Assignment) => (row.subject_type === null ? '' : ` (${a.parts[row.subject_type]})`);
    // One row per teacher, as on «المعلمون»: the assignments shown give its classes, sections, subjects and hours.
    const teachers: TeacherRow[] = useMemo(() => {
        const by = new Map<number, TeacherRow>();
        for (const row of rows) {
            const t0 = by.get(row.teacher_id) ?? {
                id: row.teacher_id, name: row.teacher_name, code: row.employee_code, degree: row.degree, specialization: row.specialization_field, title: row.title_name,
                employment: row.employment_type, classes: '', sections: '', subjects: [], hours: null, status: row.teacher_status, assignments: [],
            };
            t0.assignments.push(row);
            by.set(row.teacher_id, t0);
        }
        const uniq = (list: Array<string | null>) => [...new Set(list.filter((x): x is string => x !== null && x !== ''))];
        return [...by.values()].map((x) => ({
            ...x,
            classes: uniq(x.assignments.map((r) => r.class_name ?? g.common.all)).join('، '),
            sections: uniq(x.assignments.map((r) => r.section_name ?? g.common.all)).join('، '),
            subjects: uniq(x.assignments.map((r) => `${r.subject_name}${partName(r)}`)),
            hours: x.assignments.some((r) => r.hours !== null) ? x.assignments.reduce((sum, r) => sum + (r.active ? (r.hours ?? 0) : 0), 0) : null,
        }));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [rows]);
    const selection = useAttendanceSelection(teachers, (row) => row.id, 'grading-assignments-teachers');
    const [opened, setOpened] = useState<TeacherRow | null>(null);
    const columns: AttendanceColumn<TeacherRow>[] = [
        { id: 'name', header: tc.tripleName, kind: 'name', cell: (row) => row.name },
        { id: 'code', header: tc.employeeCode, kind: 'num', cell: (row) => <span dir="ltr">{row.code}</span>, text: (row) => row.code },
        { id: 'degree', header: tc.degree, kind: 'text', cell: (row) => (row.degree === null ? '—' : (tc.degrees as Record<number, string>)[row.degree] ?? '—') },
        { id: 'specialization', header: tc.certificateSpecialization, kind: 'text', cell: (row) => row.specialization ?? '—' },
        { id: 'title', header: tc.academicTitle, kind: 'text', cell: (row) => row.title ?? '—' },
        { id: 'employment', header: tc.employmentType, kind: 'text', cell: (row) => (row.employment === null ? '—' : (tc.employmentTypes as Record<number, string>)[row.employment] ?? '—') },
        { id: 'class', header: tc.classColumn, kind: 'text', cell: (row) => row.classes || '—' },
        { id: 'section', header: tc.section, kind: 'text', cell: (row) => row.sections || '—' },
        // A teacher with no subject stands out (owner's request, 2026-12-08: the values coloured).
        { id: 'count', header: tc.subjectsCountColumn, kind: 'status', tone: (row) => (row.subjects.length === 0 ? 2 : 1), cell: (row) => <span dir="ltr">{row.subjects.length}</span>, sort: (row) => row.subjects.length },
        { id: 'subjects', header: tc.subjectsColumn, kind: 'text', cell: (row) => row.subjects.join('، ') || '—', text: (row) => row.subjects.join('، ') },
        { id: 'hours', header: tc.totalHours, kind: 'num', cell: (row) => <span dir="ltr">{row.hours ?? '—'}</span>, sort: (row) => row.hours ?? -1 },
        { id: 'status', header: tc.statusColumn, kind: 'status', tone: (row) => (row.status === 1 ? 1 : 4), cell: (row) => (row.status === 1 ? tc.statusActive : tc.statusInactive) },
    ];
    // A teacher's assignments (double click): subject, part, place, role and state of each.
    const assignmentColumns: AttendanceColumn<Assignment>[] = [
        { id: 'subject', header: g.common.subject, kind: 'name', cell: (row) => row.subject_name },
        // Each part of a subject in its own colour; the whole subject neutral (owner's request, 2026-12-08).
        { id: 'part', header: a.part, kind: 'status', tone: (row) => (row.subject_type === null ? 4 : (PART_TONE[row.subject_type] ?? 0)), cell: (row) => (row.subject_type === null ? a.whole : a.parts[row.subject_type]) },
        { id: 'branch', header: g.common.branch, kind: 'text', cell: (row) => row.branch_name },
        { id: 'department', header: g.common.specialization, kind: 'text', cell: (row) => row.department_name ?? g.common.all },
        { id: 'class', header: g.common.className, kind: 'text', cell: (row) => row.class_name ?? g.common.all },
        { id: 'section', header: g.common.sectionName, kind: 'text', cell: (row) => row.section_name ?? g.common.all },
        { id: 'role', header: a.role, kind: 'status', tone: (row) => (row.role === 1 ? 1 : 5), cell: (row) => (row.role === 1 ? a.main : a.assistant) },
        { id: 'status', header: g.common.status, kind: 'status', tone: (row) => (row.active ? 1 : 4), cell: (row) => (row.active ? a.active : a.ended) },
    ];
    const viewer = useRowViewer(columns, (row) => row.name);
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
    useGradingMessages([{ key: 'grading-assignments-source', text: a.source, tone: 'info' }], a.title);

    // «التصفية» (owner's request, 2026-12-05): everything at first, then by branch, specialization, class, section,
    // subject, part, role and state — each on the server.
    const f: Record<string, unknown> = { academic_year_id: yearId, ...(filters ?? {}) };
    // Each group a multiple choice (owner's request, 2026-12-05); the part's values are words («whole») or numbers.
    const go = (next: Record<string, unknown>) => {
        const all: Record<string, unknown> = { ...(filters ?? {}), ...next };
        if (Array.isArray(all.part)) {
            all.part = all.part.length === 0 ? null : all.part.join(',');
        }
        visitFilters('/exams/assignments', yearId, all);
    };
    const parts = (filters?.part ?? []).map(String);
    const roles = chosenIds(filters?.role).map(String);
    const panel: PanelGroup[] = [
        ...usePlaceFilters('/exams/assignments', f, ['branch', 'department', 'class', 'section', 'subject', 'plan']),
        choiceGroup('part', a.part, Layers, 'gold', [{ value: 'whole', label: a.whole }, ...Object.entries(a.parts).map(([v, label]) => ({ value: v, label }))], parts, (v) => go({ part: v })),
        choiceGroup('role', a.role, UsersRound, 'teal', [{ value: '1', label: a.main }, { value: '2', label: a.assistant }], roles, (v) => go({ role: v.map(Number) })),
        statusGroup(g.common.status, { 1: a.active, 2: a.ended }, [1, 2], filters?.status ?? null, (v) => go({ status: v })),
    ];

    return (
        <GradingPage title={mineOnly ? `${a.title} — ${g.common.mineOnly}` : a.title} current="assignments" panel={panel}>
            <AttendanceTable caption={a.title} storageKey="grading-assignments-teachers" rows={teachers} rowKey={(row) => row.id} columns={columns} emptyText={g.common.noData} selection={selection} onOpen={(row) => setOpened(row)} />
            {viewer.element}
            {opened !== null ? (
                <GradingWindow
                    title={`${a.title} — ${opened.name}`}
                    wide
                    onClose={() => setOpened(null)}
                    sections={[{ id: 'grading-teacher-assignments', title: a.title, plain: true, content: <AttendanceTable caption={a.title} storageKey="grading-teacher-assignments" rows={opened.assignments} rowKey={(row) => row.id} columns={assignmentColumns} emptyText={g.common.noData} fit={false} pageSize={100} /> }]}
                />
            ) : null}
        </GradingPage>
    );
}
