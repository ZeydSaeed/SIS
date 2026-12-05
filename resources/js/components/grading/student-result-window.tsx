import { Download, Printer } from 'lucide-react';
import type { ReactNode } from 'react';
import { AttendanceTable, type AttendanceColumn } from '@/components/attendance/attendance-chrome';
import { FormattedMark, GradingWindow, RESULT_TONE } from '@/components/grading/grading-chrome';
import { Button } from '@/components/ui/button';
import { t } from '@/i18n';

export type StudentResultData = {
    student: {
        enrollment_id: number;
        full_name: string;
        student_code: string | null;
        branch_name: string | null;
        department_name: string | null;
        class_name: string;
        section_name: string;
        year_name: string | null;
        serial: number | null;
        section_size: number;
    };
    subjects: Subject[];
    summary: {
        subjects: number;
        counted: number;
        total: string | null;
        max_total: string | null;
        average: string | null;
        passed: number;
        failed: Array<{ subject_id: number; subject_name: string }>;
        section_rank: number | null;
        section_ranked: number;
        class_rank: number | null;
        class_ranked: number;
        calculated_at: string | null;
    };
    exemptions: { individual: ExemptionRow[]; general: ExemptionRow[] };
};
type Subject = {
    subject_id: number;
    subject_name: string;
    teachers: string[];
    raw_score: string | null;
    adjustment_total: string | null;
    final_score: string | null;
    max_score: string;
    pass_score: string;
    status: number;
    exemption: { id: number; kind: 'individual' | 'general' | null; level: string | null; method: number | null; score: string | null } | null;
};
type ExemptionRow = { id: number; subject_name: string; level: string; method: number; score: string | null; reason: string | null; reference: string | null; decided_at: string | null; applied: boolean };
type ExemptionLine = ExemptionRow & { kind: 'individual' | 'general'; subject: Subject | null };
type Stat = { id: number; label: string; value: ReactNode };

const LTR = ({ children }: { children: ReactNode }) => <span dir="ltr">{children}</span>;
const dash = (v: string | number | null | undefined) => (v === null || v === undefined || v === '' ? '—' : v);
const isZero = (v: string | null) => v === null || Number(v) === 0;
const signed = (v: string) => (Number(v) > 0 ? `+${v}` : v);

/**
 * «نتيجة الطالب» — the system window («نظام الدرجات» GradingWindow: logo header, banners, smooth scroll) over
 * «نتائج الطلاب»: the student, a table of subjects (ت، المادة، الدرجة، الحالة، اسم المدرس), the result's statistics one
 * under the other, then the decision marks and the exemption marks. Closing returns to the list.
 */
export function StudentResultWindow({ result, exportUrl, onClose }: { result: StudentResultData; exportUrl: string; onClose: () => void }) {
    const g = t().grading;
    const sr = t().studentResult;
    const { student, subjects, summary, exemptions } = result;
    const status = (s: Subject) => g.resultStatus[s.status] ?? '—';

    // «من» reads right to left: «36 من 55» stays in the window's direction (an LTR box would show «36 55 من»).
    const ofText = (n: number | null, of: number, none: string) => (n === null ? none : `${n} ${sr.student.of} ${of}`);
    type St = StudentResultData['student'];
    const studentColumns: AttendanceColumn<St>[] = [
        { id: 'name', header: sr.student.name, kind: 'name', cell: (x) => x.full_name, sort: false },
        { id: 'code', header: sr.student.code, kind: 'num', cell: (x) => <LTR>{dash(x.student_code)}</LTR>, sort: false },
        { id: 'serial', header: sr.student.serial, kind: 'num', cell: (x) => ofText(x.serial, x.section_size, '—'), sort: false },
        { id: 'branch', header: sr.student.branch, kind: 'text', cell: (x) => dash(x.branch_name), sort: false },
        { id: 'department', header: sr.student.specialization, kind: 'text', cell: (x) => dash(x.department_name), sort: false },
        { id: 'class', header: sr.student.className, kind: 'text', cell: (x) => x.class_name, sort: false },
        { id: 'section', header: sr.student.section, kind: 'num', cell: (x) => <LTR>{x.section_name}</LTR>, sort: false },
        // The header already says «السنة الدراسية»: the cell keeps the years only (2026-2027), on one line.
        { id: 'year', header: sr.student.year, kind: 'num', cell: (x) => <LTR>{dash(x.year_name?.replace(/^السنة الدراسية\s*/, '') ?? null)}</LTR>, sort: false },
    ];

    const subjectColumns: AttendanceColumn<Subject>[] = [
        { id: 'subject', header: sr.subjects.subject, kind: 'name', cell: (s) => s.subject_name },
        { id: 'final', header: sr.subjects.mark, kind: 'num', cell: (s) => <FormattedMark value={s.final_score} max={s.max_score} />, sort: (s) => Number(s.final_score ?? -1) },
        { id: 'status', header: sr.subjects.status, kind: 'status', tone: (s) => RESULT_TONE[s.status] ?? 0, cell: status, sort: (s) => s.status },
        { id: 'teacher', header: sr.subjects.teacher, kind: 'text', cell: (s) => (s.teachers.length === 0 ? sr.subjects.noTeacher : s.teachers.join('، ')) },
    ];

    const decided = subjects.filter((s) => !isZero(s.adjustment_total));
    const decisionColumns: AttendanceColumn<Subject>[] = [
        { id: 'subject', header: sr.subjects.subject, kind: 'name', cell: (s) => s.subject_name },
        { id: 'before', header: sr.decisions.before, kind: 'num', cell: (s) => <FormattedMark value={s.raw_score} max={s.max_score} /> },
        { id: 'amount', header: sr.decisions.amount, kind: 'num', cell: (s) => <LTR>{signed(s.adjustment_total as string)}</LTR> },
        { id: 'after', header: sr.decisions.after, kind: 'num', cell: (s) => <FormattedMark value={s.final_score} max={s.max_score} /> },
        { id: 'status', header: sr.subjects.status, kind: 'status', tone: (s) => RESULT_TONE[s.status] ?? 0, cell: status },
    ];

    const bySubject = new Map(subjects.map((s) => [s.subject_name, s]));
    const exempted: ExemptionLine[] = [
        ...exemptions.individual.map((x) => ({ ...x, kind: 'individual' as const, subject: bySubject.get(x.subject_name) ?? null })),
        ...exemptions.general.map((x) => ({ ...x, kind: 'general' as const, subject: bySubject.get(x.subject_name) ?? null })),
    ];
    const exemptionColumns: AttendanceColumn<ExemptionLine>[] = [
        { id: 'subject', header: sr.subjects.subject, kind: 'name', cell: (x) => x.subject_name },
        {
            id: 'kind',
            header: sr.exemptions.type,
            kind: 'text',
            cell: (x) => (x.kind === 'general' ? `${sr.exemptions.kind.general} (${sr.exemptions.levels[x.level] ?? x.level})` : sr.exemptions.kind.individual),
        },
        { id: 'method', header: sr.exemptions.method, kind: 'text', cell: (x) => sr.exemptions.methods[x.method] ?? '—' },
        { id: 'before', header: sr.decisions.before, kind: 'num', cell: (x) => (x.subject ? <FormattedMark value={x.subject.raw_score} max={x.subject.max_score} /> : '—') },
        {
            id: 'after',
            header: sr.decisions.after,
            kind: 'num',
            cell: (x) => (!x.applied || !x.subject ? '—' : x.subject.final_score === null ? sr.exemptions.excluded : <FormattedMark value={x.subject.final_score} max={x.subject.max_score} />),
        },
        { id: 'applied', header: sr.exemptions.applied, kind: 'status', tone: (x) => (x.applied ? 1 : 3), cell: (x) => (x.applied ? sr.exemptions.appliedYes : sr.exemptions.appliedNo) },
        { id: 'reason', header: sr.exemptions.reason, kind: 'text', cell: (x) => [x.reason, x.reference].filter(Boolean).join(' — ') || '—' },
    ];

    // The result's statistics, one under the other (البيان | القيمة).
    const stats: Stat[] = [
        { label: sr.summary.total, value: <LTR>{summary.total === null ? '—' : `${summary.total} / ${summary.max_total}`}</LTR> },
        { label: sr.summary.average, value: <LTR>{summary.average === null ? '—' : `${summary.average}%`}</LTR> },
        { label: sr.summary.sectionRank, value: ofText(summary.section_rank, summary.section_ranked, sr.summary.notRanked) },
        { label: sr.summary.classRank, value: ofText(summary.class_rank, summary.class_ranked, sr.summary.notRanked) },
        { label: sr.summary.subjects, value: <LTR>{summary.subjects}</LTR> },
        { label: sr.summary.passed, value: <LTR>{summary.passed}</LTR> },
        { label: sr.summary.failedCount, value: <LTR>{summary.failed.length}</LTR> },
        { label: sr.summary.failed, value: summary.failed.length === 0 ? sr.summary.noFailed : summary.failed.map((f) => f.subject_name).join('، ') },
    ].map((x, i) => ({ id: i + 1, ...x }));
    const statColumns: AttendanceColumn<Stat>[] = [
        { id: 'label', header: sr.summary.item, kind: 'name', cell: (x) => x.label, sort: false },
        { id: 'value', header: sr.summary.value, kind: 'text', cell: (x) => x.value, sort: false },
    ];

    return (
        <GradingWindow
            title={`${sr.title} — ${student.full_name}`}
            wide
            // The system's fitted window: every part keeps its height and the window scrolls (no part under the buttons).
            fit
            // The sticky buttons stay above the tables' sticky headers while the window scrolls under them.
            // (the bar is the window form's last child; «_» in a Tailwind selector means a space, so no class name here).
            className="[&_article>div:last-child]:z-20!"
            onClose={onClose}
            closeLabel={sr.close}
            footer={
                <>
                    <Button type="button" onClick={() => window.print()}>
                        <Printer aria-hidden />
                        {g.common.print}
                    </Button>
                    <Button type="button" variant="outline" onClick={() => window.open(exportUrl, '_blank')}>
                        <Download aria-hidden />
                        {sr.download}
                    </Button>
                </>
            }
            sections={[
                {
                    id: 'student-result-student',
                    title: sr.student.caption,
                    content: <AttendanceTable caption={sr.student.caption} storageKey="student-result-student" rows={[student]} rowKey={(x) => x.enrollment_id} columns={studentColumns} emptyText={g.common.noData} fit={false} />,
                },
                {
                    id: 'student-result-marks',
                    title: sr.subjects.caption,
                    content: <AttendanceTable caption={sr.subjects.caption} storageKey="student-result-marks" rows={subjects} rowKey={(x) => x.subject_id} columns={subjectColumns} emptyText={sr.empty} fit={false} pageSize={100} />,
                },
                {
                    id: 'student-result-stats',
                    title: sr.summary.caption,
                    content: <AttendanceTable caption={sr.summary.caption} storageKey="student-result-stats" rows={stats} rowKey={(x) => x.id} columns={statColumns} emptyText={g.common.noData} fit={false} pageSize={20} />,
                },
                {
                    id: 'student-result-decisions',
                    title: sr.decisions.caption,
                    content: <AttendanceTable caption={sr.decisions.caption} storageKey="student-result-decisions" rows={decided} rowKey={(x) => x.subject_id} columns={decisionColumns} emptyText={sr.decisions.none} fit={false} pageSize={100} />,
                },
                {
                    id: 'student-result-exemptions',
                    title: sr.exemptions.caption,
                    content: <AttendanceTable caption={sr.exemptions.caption} storageKey="student-result-exemptions" rows={exempted} rowKey={(x) => x.id} columns={exemptionColumns} emptyText={sr.exemptions.none} fit={false} pageSize={100} />,
                },
            ]}
        />
    );
}
