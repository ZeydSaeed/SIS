import { router } from '@inertiajs/react';
import { ArrowRight, Calculator, CheckCheck, ChevronLeft, ChevronRight, FolderOpen, Gavel, LayoutGrid, Printer, Route, ScrollText, Sigma, Table2 } from 'lucide-react';
import { useMemo, useRef, useState, type ReactNode } from 'react';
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
import { useAdjustmentsSheet, type Adjustment, type DecisionStudent } from '@/components/grading/adjustments-sheet';
import { DecisionDistributionWindow, type DecisionPreview, type DecisionSettings } from '@/components/grading/decision-distribution-window';
import { FinalStudentSheet, printStudentSheet, type FinalStudentResult } from '@/components/grading/final-student-sheet';
import { GradingPage, GradingWindow, gradingPost, RESULT_TONE, useGradingAbility, useGradingRibbon, useGradingShell, statusGroup, usePlaceFilters, FormattedMark, useGradingMessages, chosenIds, filtersQuery, oneId, toggleId, visitFilters } from '@/components/grading/grading-chrome';
import type { PageRibbonCommand, PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import { resolveUiMessage } from '@/lib/resolve-ui-message';
import type { BreadcrumbItem } from '@/types';

type Result = {
    id: number;
    enrollment_id: number;
    subject_id: number;
    student_name: string;
    student_code: string | null;
    subject_name: string;
    section_name: string;
    class_name: string;
    raw_score: string | null;
    adjustment_total: string | null;
    final_score: string | null;
    max_score: string;
    pass_score: string;
    status: number;
    calculated_at: string;
};
type FinalStudent = {
    enrollment_id: number;
    student_name: string;
    student_code: string | null;
    class_name: string;
    section_name: string;
    section_id: number;
    subjects: Result[];
    verdict: number;
    failed: Array<{ subject_id: number; name: string; final: string | null; max: string }>;
    approvers: string[];
};
type PreviewRow = {
    enrollment_id: number;
    name: string;
    code: string | null;
    raw_score: string | null;
    adjustment_total: string;
    final_score: string | null;
    max_score: string;
    pass_score: string;
    status: number;
    failed_components: string[];
};
type TraceNode = { id: number; title: string; kind: number; aggregation: number | null; weight: string | null; max: string; score: string | null; state: string; pass: string | null };
type Detail = Result & { trace: { nodes: TraceNode[] }; fingerprint: string; run_id: number };
type Lookups = { sections: Array<{ id: number; name: string; class_name: string }>; subjects: Array<{ id: number; name: string }> };
type Sheet = 'students' | 'subjects' | 'decisions' | 'transcript';
/** A student of the year («نتائج الطلاب», merged here 2026-12-08). */
type RosterRow = { enrollment_id: number; name: string; code: string | null; class_name: string; section_name: string };
type Filters = {
    section_id: number[] | null;
    subject_id: number[] | null;
    status: number[] | null;
    verdict?: number[] | null;
    branch_id?: number[] | null;
    department_id?: number[] | null;
    class_id?: number[] | null;
    plan_id?: number[] | null;
};
type Props = {
    yearId: number;
    sheet: Sheet;
    /** Each side-panel filter: the chosen ids (one or several), or null for all. */
    filters: Filters;
    final: { students: FinalStudent[]; more: boolean } | null;
    results: Result[];
    preview: { rows: PreviewRow[]; counts: Record<string, number>; not_final: number } | null;
    previewError: string | null;
    detail: Detail | null;
    decisions: Adjustment[];
    lookups: Lookups;
    students?: DecisionStudent[];
    decisionSettings: DecisionSettings;
    decisionPreview?: DecisionPreview;
    yearCalculation: { status: 'queued' | 'running' | 'done'; sections?: number; done?: number; skipped?: number; written?: number } | null;
    /** A student opened by a double-click: their result shown in this page (`student=` in the address). */
    student: FinalStudentResult | null;
    /** «نتائج الطلاب»: the year's students (search `q`, the place filters). */
    roster: RosterRow[];
    q: string;
};

const SHEETS: Sheet[] = ['students', 'subjects', 'decisions', 'transcript'];
/** ناجح green, مكمل amber, راسب rose, غير مكتمل neutral (the shared status palette). */
const VERDICT_TONE: Record<number, number> = { 1: 1, 2: 3, 3: 2, 4: 0 };
const FAILED = new Set([2, 5]);
const FINAL_LIMIT = 600;

const num = (v: string | null) => <span dir="ltr">{v ?? '—'}</span>;

/**
 * «النتائج النهائية للطلاب» (DEC-078; renamed 2026-12-08) — «النتائج والاحتساب», «القرارات والإضافات» and «نتائج الطلاب»
 * in one page, four sheets under the table.
 */
export default function GradingResults(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().grading.title, href: '/exams' },
        { title: t().grading.results.title, href: '/exams/results' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <ResultsContent {...props} />
        </AppLayout>
    );
}

/** One subject's mark of a student: before the decisions → after them, the difference, red when not passed. */
function SubjectMark({ row }: { row: Result | undefined }) {
    const g = t().grading;
    if (row === undefined) {
        return <span className="sis-decision-mark">—</span>;
    }
    if (row.status === 3 || row.status === 4) {
        return <span>{g.resultStatus[row.status]}</span>;
    }
    const delta = row.adjustment_total === null ? 0 : Number(row.adjustment_total);
    const after = FAILED.has(row.status) ? (
        <span dir="ltr" className="sis-decision-delta is-down">
            {row.final_score ?? '—'}
        </span>
    ) : (
        <FormattedMark value={row.final_score} max={row.max_score} />
    );

    return delta === 0 ? (
        after
    ) : (
        <span className="sis-decision-after" title={g.final.cellHelp}>
            <span dir="ltr" className="sis-decision-mark">{row.raw_score ?? '—'}</span>
            <span aria-hidden>←</span>
            {after}
            <span dir="ltr" className={`sis-decision-delta ${delta > 0 ? 'is-up' : 'is-down'}`}>
                {delta > 0 ? '+' : '−'}
                {Math.abs(delta).toFixed(2)}
            </span>
        </span>
    );
}

const markText = (row: Result | undefined): string => {
    if (row === undefined) {
        return '';
    }
    if (row.status === 3 || row.status === 4) {
        return t().grading.resultStatus[row.status];
    }
    const delta = row.adjustment_total === null ? 0 : Number(row.adjustment_total);

    return delta === 0 ? (row.final_score ?? '') : `${row.raw_score ?? '—'} ← ${row.final_score ?? '—'}`;
};

/** «نتائج الطلاب»'s search (name or number, on the server) — only on that sheet; the other sheets keep the table's own. */
function RosterSearch({ q, onCommit }: { q: string; onCommit: (q: string) => void }) {
    useAttendanceSearch(q, t().grading.transcript.search, onCommit);

    return null;
}

function ResultsContent({ yearId, sheet, filters, final, results, preview, previewError, detail, decisions, lookups, students, decisionSettings, decisionPreview, yearCalculation, student, roster, q }: Props) {
    const g = t().grading;
    const r = g.results;
    const f = g.final;
    const canCalculate = useGradingAbility('calculate');
    const canDecide = useGradingAbility('decide');
    const pendingDecisions = useGradingShell()?.counts.adjustments;
    // A preview / commit is one section's subject: only when exactly one of each is chosen.
    const oneSection = oneId(filters.section_id);
    const oneSubject = oneId(filters.subject_id);
    const scoped = oneSection !== null && oneSubject !== null;
    const statuses = chosenIds(filters.status);
    const verdicts = chosenIds(filters.verdict);
    // «نتائج الطلاب» keeps its search with every filter; the other sheets have none.
    const keep = sheet === 'transcript' && q !== '' ? { q } : {};
    const go = (next: Record<string, unknown>) => visitFilters('/exams/results', yearId, { ...filters, sheet, ...keep }, next);
    // Another sheet: its own status filter (the subjects' result states ≠ the decisions' states).
    const toSheet = (next: Sheet) => next !== sheet && visitFilters('/exams/results', yearId, { ...filters, status: null, verdict: null }, { sheet: next });
    const [distributing, setDistributing] = useState(false);

    // ── «النتائج النهائية»: one row per student, a column per subject ─────────────────────────────────────────────
    const finalRows = useMemo(() => final?.students ?? [], [final]);
    const finalSelection = useAttendanceSelection(finalRows, (row) => row.enrollment_id, 'grading-final');
    const subjectColumns = useMemo(() => {
        const seen = new Map<number, string>();
        finalRows.forEach((s) => s.subjects.forEach((x) => seen.set(x.subject_id, x.subject_name)));

        return [...seen.entries()].sort((a, b) => a[1].localeCompare(b[1], 'ar'));
    }, [finalRows]);
    const finalColumns: AttendanceColumn<FinalStudent>[] = [
        { id: 'student', header: g.common.student, kind: 'name', cell: (row) => row.student_name },
        { id: 'code', header: f.code, kind: 'text', cell: (row) => <span dir="ltr">{row.student_code ?? '—'}</span>, text: (row) => row.student_code ?? '' },
        { id: 'place', header: f.place, kind: 'text', cell: (row) => `${row.class_name} — ${row.section_name}` },
        ...subjectColumns.map(
            ([id, name]): AttendanceColumn<FinalStudent> => ({
                id: `subject-${id}`,
                header: name,
                kind: 'plain',
                className: 'sis-decision-mark-col',
                cell: (row) => <SubjectMark row={row.subjects.find((x) => x.subject_id === id)} />,
                text: (row) => markText(row.subjects.find((x) => x.subject_id === id)),
                sort: (row) => Number(row.subjects.find((x) => x.subject_id === id)?.final_score ?? -1),
            }),
        ),
        { id: 'verdict', header: f.verdict, kind: 'status', tone: (row) => VERDICT_TONE[row.verdict] ?? 0, cell: (row) => f.verdicts[row.verdict], sort: (row) => row.verdict },
        { id: 'failed-count', header: f.notPassedCount, kind: 'num', cell: (row) => num(String(row.failed.length)), sort: (row) => row.failed.length },
        {
            id: 'failed',
            header: f.notPassed,
            kind: 'plain',
            cell: (row) =>
                row.failed.length === 0 ? (
                    '—'
                ) : (
                    <span className="sis-decision-after">
                        {row.failed.map((x) => (
                            <span key={x.subject_id} className="sis-decision-delta is-down">
                                {x.name} <span dir="ltr">{x.final ?? '—'}</span>
                            </span>
                        ))}
                    </span>
                ),
            text: (row) => row.failed.map((x) => `${x.name} ${x.final ?? '—'}`).join('، '),
            sort: (row) => row.failed.length,
        },
        { id: 'approvers', header: f.approvers, kind: 'text', cell: (row) => (row.approvers.length > 0 ? row.approvers.join('، ') : '—') },
    ];
    const finalViewer = useRowViewer(finalColumns, (row) => row.student_name);
    // Double-click: the student's result in this page (owner's request, 2026-12-08); the list's filters stay.
    const openStudent = (enrollmentId: number | null) => go({ student: enrollmentId });
    const studentSheetRef = useRef<HTMLElement | null>(null);
    const openedId = student?.result.student.enrollment_id ?? null;
    const openedAt = openedId === null ? -1 : finalRows.findIndex((row) => row.enrollment_id === openedId);
    const verdictCounts = useMemo(() => {
        const out: Record<number, number> = {};
        finalRows.forEach((row) => {
            out[row.verdict] = (out[row.verdict] ?? 0) + 1;
        });

        return out;
    }, [finalRows]);

    // ── «نتائج المواد والاحتساب»: the subject results (preview, commit, trace) ───────────────────────────────────
    const selection = useAttendanceSelection(results, (row) => row.id, 'grading-results');
    const columns: AttendanceColumn<Result>[] = [
        { id: 'student', header: g.common.student, kind: 'name', cell: (row) => row.student_name },
        { id: 'subject', header: g.common.subject, kind: 'text', cell: (row) => row.subject_name },
        { id: 'class', header: g.common.className, kind: 'text', cell: (row) => `${row.class_name} — ${row.section_name}` },
        { id: 'raw', header: r.raw, kind: 'num', cell: (row) => <FormattedMark value={row.raw_score} max={row.max_score} />, sort: (row) => Number(row.raw_score ?? -1) },
        { id: 'adj', header: r.adjustments, kind: 'num', cell: (row) => num(row.adjustment_total), sort: (row) => Number(row.adjustment_total ?? 0) },
        { id: 'final', header: r.final, kind: 'num', cell: (row) => <FormattedMark value={row.final_score} max={row.max_score} />, sort: (row) => Number(row.final_score ?? -1) },
        { id: 'max', header: g.common.max, kind: 'num', cell: (row) => num(row.max_score) },
        { id: 'pass', header: g.common.pass, kind: 'num', cell: (row) => num(row.pass_score) },
        { id: 'status', header: g.common.status, kind: 'status', tone: (row) => RESULT_TONE[row.status] ?? 0, cell: (row) => g.resultStatus[row.status] },
        { id: 'at', header: r.calculatedAt, kind: 'text', cell: (row) => <span dir="ltr">{row.calculated_at.slice(0, 16)}</span>, text: (row) => row.calculated_at },
    ];
    const viewer = useRowViewer(columns, (row) => `${row.student_name} — ${row.subject_name}`);
    const previewColumns: AttendanceColumn<PreviewRow>[] = [
        { id: 'student', header: g.common.student, kind: 'name', cell: (row) => row.name },
        { id: 'raw', header: r.raw, kind: 'num', cell: (row) => <FormattedMark value={row.raw_score} max={row.max_score} /> },
        { id: 'adj', header: r.adjustments, kind: 'num', cell: (row) => num(row.adjustment_total) },
        { id: 'final', header: r.final, kind: 'num', cell: (row) => <FormattedMark value={row.final_score} max={row.max_score} /> },
        { id: 'max', header: g.common.max, kind: 'num', cell: (row) => num(row.max_score) },
        { id: 'status', header: g.common.status, kind: 'status', tone: (row) => RESULT_TONE[row.status] ?? 0, cell: (row) => g.resultStatus[row.status] },
        { id: 'failed', header: r.failedParts, kind: 'text', cell: (row) => (row.failed_components.length > 0 ? row.failed_components.join('، ') : '—') },
    ];
    const traceColumns: AttendanceColumn<TraceNode>[] = [
        { id: 'node', header: r.node, kind: 'name', cell: (n) => n.title },
        { id: 'kind', header: g.schemes.kind, kind: 'text', cell: (n) => g.itemKind[n.kind] },
        { id: 'agg', header: g.schemes.aggregationLabel, kind: 'text', cell: (n) => (n.aggregation ? g.aggregation[n.aggregation] : '—') },
        { id: 'weight', header: r.weight, kind: 'num', cell: (n) => num(n.weight) },
        { id: 'score', header: r.score, kind: 'num', cell: (n) => num(n.score) },
        { id: 'max', header: g.common.max, kind: 'num', cell: (n) => num(n.max) },
        { id: 'pass', header: g.common.pass, kind: 'num', cell: (n) => num(n.pass) },
        { id: 'state', header: r.state, kind: 'text', cell: (n) => n.state },
    ];
    const counts = useMemo(() => {
        const out: Record<number, number> = {};
        results.forEach((row) => {
            out[row.status] = (out[row.status] ?? 0) + 1;
        });

        return out;
    }, [results]);

    // ── «نتائج الطلاب»: the year's students; a student opens «نتيجة الطالب» (its own page, as before) ──────────────
    const rosterSelection = useAttendanceSelection(roster, (row) => row.enrollment_id, 'grading-transcript');
    const rosterColumns: AttendanceColumn<RosterRow>[] = [
        { id: 'name', header: g.common.student, kind: 'name', cell: (row) => row.name },
        { id: 'code', header: g.common.code, kind: 'num', cell: (row) => <span dir="ltr">{row.code ?? '—'}</span>, text: (row) => row.code ?? '' },
        { id: 'class', header: g.common.className, kind: 'text', cell: (row) => row.class_name },
        { id: 'section', header: g.common.sectionName, kind: 'num', cell: (row) => <span dir="ltr">{row.section_name}</span>, text: (row) => row.section_name },
    ];
    const rosterViewer = useRowViewer(rosterColumns, (row) => row.name);
    // «نتيجة الطالب» takes the list's filters and its «إغلاق» comes back to this sheet with them.
    const openResultPage = (row: RosterRow) => router.visit(`/exams/transcript/${row.enrollment_id}?academic_year_id=${yearId}${filtersQuery({ q, branch_id: filters.branch_id, department_id: filters.department_id, class_id: filters.class_id, section_id: filters.section_id, plan_id: filters.plan_id })}`);

    // ── «القرارات والإضافات» ─────────────────────────────────────────────────────────────────────────────────────
    const adjustments = useAdjustmentsSheet({
        rows: decisions,
        statuses: sheet === 'decisions' ? statuses : [],
        subjects: lookups.subjects,
        students,
        onStatus: (codes) => go({ status: codes }),
        refreshKey: `${sheet}|${JSON.stringify(filters)}`,
    });

    const commitButton = {
        id: 'grading-results-commit',
        label: r.commit,
        icon: CheckCheck,
        iconTone: 'ok' as const,
        disabled: !scoped || !canCalculate,
        title: scoped ? r.commitTitle : r.pickPreview,
        onSelect: () => gradingPost('/exams/results/commit', { academic_year_id: yearId, section_id: oneSection, subject_id: oneSubject }),
    };
    const calculateAll = {
        id: 'grading-results-calculate-all',
        label: r.calculateAll,
        icon: Sigma,
        iconTone: 'education' as const,
        disabled: !canCalculate || yearCalculation?.status === 'queued' || yearCalculation?.status === 'running',
        title: r.calculateAllTitle,
        onSelect: () => gradingPost('/exams/results/calculate-all', { academic_year_id: yearId }),
    };
    const distribute = {
        id: 'grading-results-distribute',
        label: f.addDecision,
        icon: Gavel,
        iconTone: 'rose' as const,
        disabled: !canDecide,
        title: f.addDecisionHelp,
        onSelect: () => setDistributing(true),
    };

    const edit = useMemo((): PageRibbonGroup[] => {
        if (sheet === 'transcript') {
            return [
                selectionGroup('grading-transcript-selection', rosterSelection.targets, rosterViewer.open, null, {
                    extra: [
                        {
                            id: 'grading-transcript-open',
                            label: t().studentResult.title,
                            icon: FolderOpen,
                            iconTone: 'forest',
                            disabled: rosterSelection.targets.length !== 1,
                            onSelect: () => rosterSelection.targets[0] && openResultPage(rosterSelection.targets[0]),
                        },
                    ],
                }),
                // «كشف الشعبة» (2026-12-07), as it was on «نتائج الطلاب».
                {
                    id: 'grading-transcript-views',
                    label: f.sheets.transcript,
                    commands: [
                        { id: 'grading-transcript-sheet', label: t().results.resultsSheet.sheetTitle, icon: Table2, iconTone: 'education', onSelect: () => router.visit(`/exams/transcript/sheet?academic_year_id=${yearId}`) },
                    ],
                },
            ];
        }
        if (sheet === 'decisions') {
            return adjustments.edit;
        }
        if (sheet === 'subjects') {
            return [
                selectionGroup('grading-results-selection', selection.targets, viewer.open, null, {
                    extra: [
                        {
                            id: 'grading-results-trace',
                            label: r.trace,
                            icon: Route,
                            iconTone: 'education',
                            disabled: selection.targets.length !== 1,
                            title: selection.targets.length !== 1 ? g.common.chooseFirst : r.trace,
                            onSelect: () => selection.targets[0] && go({ result: selection.targets[0].id }),
                        },
                    ],
                }),
                {
                    id: 'grading-results-actions',
                    label: g.common.actions,
                    commands: [
                        { id: 'grading-results-preview', label: r.preview, icon: Calculator, iconTone: 'sky', disabled: !scoped, title: scoped ? r.preview : r.pickPreview, onSelect: () => go({ preview: 1 }) },
                        calculateAll,
                        commitButton,
                    ],
                },
                {
                    id: 'grading-results-statuses',
                    label: g.common.status,
                    commands: [
                        { id: 'grading-results-all', label: g.common.allStatuses, icon: LayoutGrid, iconTone: 'sky', pressed: statuses.length === 0, count: results.length, onSelect: () => go({ status: null }) },
                        ...[1, 2, 3, 4, 5].map((s) => ({
                            id: `grading-results-status-${s}`,
                            label: g.resultStatus[s],
                            icon: LayoutGrid,
                            iconTone: (s === 1 ? 'ok' : s === 2 || s === 5 ? 'danger' : 'amber') as 'ok' | 'danger' | 'amber',
                            pressed: statuses.includes(s),
                            count: counts[s],
                            onSelect: () => go({ status: toggleId(statuses, s) }),
                        })),
                    ],
                },
            ];
        }

        if (student !== null) {
            const sg = f.student;

            return [
                {
                    id: 'grading-final-opened',
                    label: sg.group,
                    commands: [
                        { id: 'grading-final-student-back', label: sg.back, icon: ArrowRight, iconTone: 'sky', onSelect: () => openStudent(null) },
                        { id: 'grading-final-student-previous', label: sg.previous, icon: ChevronRight, iconTone: 'steel', disabled: openedAt <= 0, onSelect: () => openStudent(finalRows[openedAt - 1].enrollment_id) },
                        { id: 'grading-final-student-next', label: sg.next, icon: ChevronLeft, iconTone: 'steel', disabled: openedAt < 0 || openedAt >= finalRows.length - 1, onSelect: () => openStudent(finalRows[openedAt + 1].enrollment_id) },
                        { id: 'grading-final-student-print', label: sg.print, icon: Printer, iconTone: 'steel', onSelect: () => printStudentSheet(studentSheetRef.current, `${t().studentResult.title} — ${student.result.student.full_name}`) },
                    ],
                },
                { id: 'grading-final-actions', label: g.common.actions, commands: [distribute, calculateAll] },
            ];
        }

        return [
            selectionGroup('grading-final-selection', finalSelection.targets, finalViewer.open, null, {
                extra: [
                    {
                        id: 'grading-final-student',
                        label: f.openStudent,
                        icon: ScrollText,
                        iconTone: 'forest',
                        disabled: finalSelection.targets.length !== 1,
                        title: finalSelection.targets.length !== 1 ? g.common.chooseFirst : f.openStudent,
                        onSelect: () => finalSelection.targets[0] && openStudent(finalSelection.targets[0].enrollment_id),
                    },
                ],
            }),
            { id: 'grading-final-actions', label: g.common.actions, commands: [distribute, calculateAll] },
            {
                id: 'grading-final-verdicts',
                label: f.verdict,
                commands: [
                    { id: 'grading-final-all', label: g.common.allStatuses, icon: LayoutGrid, iconTone: 'sky', pressed: verdicts.length === 0, count: verdicts.length === 0 ? finalRows.length : undefined, onSelect: () => go({ verdict: null }) },
                    ...[1, 2, 3, 4].map((v) => ({
                        id: `grading-final-verdict-${v}`,
                        label: f.verdicts[v],
                        icon: LayoutGrid,
                        iconTone: (v === 1 ? 'ok' : v === 2 ? 'amber' : v === 3 ? 'danger' : 'steel') as 'ok' | 'amber' | 'danger' | 'steel',
                        pressed: verdicts.includes(v),
                        count: verdicts.length === 0 ? verdictCounts[v] : undefined,
                        onSelect: () => go({ verdict: toggleId(verdicts, v) }),
                    })),
                ],
            },
        ];
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [sheet, selection.targets, finalSelection.targets, adjustments.edit, filters, results, finalRows, canCalculate, canDecide, yearCalculation, openedId, rosterSelection.targets]);
    const add: PageRibbonCommand[] = [...(canDecide ? [distribute] : []), ...(adjustments.add ? [adjustments.add] : [])];
    const exportUrl = sheet === 'subjects' ? `/exams/results/export?academic_year_id=${yearId}${filtersQuery(filters)}` : null;
    useGradingRibbon('results', { edit, add, exportUrl });
    const yearSpec = useYearFilterSpec(yearId, (year) => visitWith('/exams/results', { academic_year_id: year, sheet }));
    // The place, subject and scheme are chosen in the side panel («التصفية»), several at a time.
    useAttendanceHomeFilters([yearSpec], null, [yearId, yearSpec.options.length]);
    const yearText = (template: string) =>
        template
            .replace(':sections', String(yearCalculation?.sections ?? 0))
            .replace(':done', String(yearCalculation?.done ?? 0))
            .replace(':skipped', String(yearCalculation?.skipped ?? 0))
            .replace(':written', String(yearCalculation?.written ?? 0));
    useGradingMessages(
        yearCalculation !== null && yearCalculation.status !== 'done'
            ? [{ key: `res-year-${yearCalculation.status}-${yearCalculation.done ?? 0}`, text: yearText(yearCalculation.status === 'queued' ? r.yearQueued : r.yearRunning), tone: 'info' }]
            : [],
        r.title,
    );
    useGradingMessages(
        previewError !== null
            ? [{ key: `res-err-${previewError}`, text: resolveUiMessage(previewError), tone: 'error' }]
            : preview !== null && preview.not_final > 0
              ? [{ key: `res-not-final-${preview.not_final}`, text: r.notFinal.replace(':count', String(preview.not_final)), tone: 'warning' }]
              : final?.more
                ? [{ key: 'res-final-more', text: f.more.replace(':count', String(FINAL_LIMIT)), tone: 'warning' }]
                : [],
        r.title,
    );

    const panel = [
        ...usePlaceFilters('/exams/results', { academic_year_id: yearId, ...filters, sheet, ...keep }, ['branch', 'department', 'class', 'section', 'subject', 'plan']),
        ...(sheet === 'students'
            ? [statusGroup(f.verdict, f.verdicts, [1, 2, 3, 4], verdicts, (v) => go({ verdict: v }))]
            : sheet === 'subjects'
              ? [statusGroup(g.common.status, g.resultStatus, [1, 2, 3, 4, 5], statuses, (v) => go({ status: v }))]
              : sheet === 'decisions'
                ? [statusGroup(g.common.status, g.decisionStatus, [1, 2, 3, 4], statuses, (v) => go({ status: v }))]
                : []),
    ];

    // The page's sheet tabs (as in Excel), under the table — the same strip as «سجل الدرجات».
    const sheetTabs = (
        <nav className="sis-sheet-tabs" role="tablist" aria-label={f.sheetTabs}>
            {SHEETS.map((s) => (
                <button key={s} type="button" role="tab" aria-selected={s === sheet} className="sis-sheet-tabs__tab" onClick={() => toSheet(s)}>
                    {f.sheets[s]}
                    {s === 'decisions' && pendingDecisions ? ` (${pendingDecisions})` : ''}
                </button>
            ))}
        </nav>
    );

    let table: ReactNode;
    if (sheet === 'transcript') {
        table = (
            <AttendanceTable
                caption={f.sheets.transcript}
                storageKey="grading-transcript-students"
                rows={roster}
                rowKey={(row) => row.enrollment_id}
                columns={rosterColumns}
                emptyText={g.common.noData}
                selection={rosterSelection}
                onOpen={openResultPage}
            />
        );
    } else if (sheet === 'decisions') {
        table = adjustments.table;
    } else if (sheet === 'subjects') {
        table = (
            <AttendanceTable caption={f.sheets.subjects} storageKey="grading-results" rows={results} rowKey={(row) => row.id} columns={columns} emptyText={r.empty} selection={selection} onOpen={(row) => go({ result: row.id })} />
        );
    } else if (student !== null) {
        table = <FinalStudentSheet ref={studentSheetRef} data={student} />;
    } else {
        table = (
            <AttendanceTable
                caption={f.sheets.students}
                storageKey="grading-final"
                rows={finalRows}
                rowKey={(row) => row.enrollment_id}
                columns={finalColumns}
                emptyText={f.empty}
                selection={finalSelection}
                onOpen={(row) => openStudent(row.enrollment_id)}
            />
        );
    }

    return (
        <GradingPage title={yearCalculation?.status === 'done' ? `${r.title} — ${yearText(r.yearDone)}` : r.title} current="results" panel={panel}>
            {table}
            {sheetTabs}
            {viewer.element}
            {finalViewer.element}
            {rosterViewer.element}
            {sheet === 'transcript' ? <RosterSearch q={q} onCommit={(next) => go({ q: next })} /> : null}
            {adjustments.windows}

            {distributing ? (
                <DecisionDistributionWindow
                    yearId={yearId}
                    sections={lookups.sections}
                    subjects={lookups.subjects}
                    settings={decisionSettings}
                    preview={decisionPreview}
                    defaultSection={oneSection}
                    onClose={() => setDistributing(false)}
                />
            ) : null}

            {preview !== null ? (
                <GradingWindow
                    title={r.previewTitle}
                    wide
                    onClose={() => go({ preview: null })}
                    confirmLabel={canCalculate ? r.commit : undefined}
                    onConfirm={
                        canCalculate
                            ? () => gradingPost('/exams/results/commit', { academic_year_id: yearId, section_id: oneSection, subject_id: oneSubject }, { onSuccess: () => router.visit(window.location.pathname + `?academic_year_id=${yearId}&sheet=subjects&section_id=${oneSection}&subject_id=${oneSubject}`) })
                            : undefined
                    }
                    sections={[
                        {
                            id: 'res-preview',
                            title: `${r.previewTitle} — ${g.resultStatus[1]}: ${preview.counts.passed ?? 0} · ${g.resultStatus[2]}: ${preview.counts.failed ?? 0} · ${g.resultStatus[4]}: ${preview.counts.incomplete ?? 0}`,
                            plain: true,
                            content: <AttendanceTable caption={r.previewTitle} storageKey="grading-results-preview" rows={preview.rows} rowKey={(row) => row.enrollment_id} columns={previewColumns} emptyText={g.common.noData} fit={false} pageSize={200} />,
                        },
                    ]}
                />
            ) : null}

            {detail !== null ? (
                <GradingWindow
                    title={`${r.trace} — ${detail.student_name} · ${detail.subject_name}`}
                    wide
                    onClose={() => go({ result: null })}
                    sections={[
                        {
                            id: 'res-trace',
                            title: `${r.final}: ${detail.final_score ?? '—'} / ${detail.max_score} · ${g.resultStatus[detail.status]} · ${r.fingerprint}: ${detail.fingerprint.slice(0, 12)}`,
                            plain: true,
                            content: <AttendanceTable caption={r.trace} storageKey="grading-results-trace" rows={detail.trace.nodes} rowKey={(n) => n.id} columns={traceColumns} emptyText={g.common.noData} fit={false} pageSize={200} />,
                        },
                    ]}
                />
            ) : null}
        </GradingPage>
    );
}
