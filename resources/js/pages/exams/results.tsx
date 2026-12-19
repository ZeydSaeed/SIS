import { router } from '@inertiajs/react';
import { ArrowRight, BookOpen, CalendarClock, IdCard, Calculator, CheckCheck, ChevronLeft, ChevronRight, Columns3, Gavel, LayoutGrid, LayoutList, Printer, Route, ScrollText, Sigma, Table2 } from 'lucide-react';
import { useMemo, useRef, useState, type ReactNode } from 'react';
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
import { useAdjustmentsSheet, type Adjustment, type DecisionStudent } from '@/components/grading/adjustments-sheet';
import { DecisionDistributionWindow, type DecisionPreview, type DecisionSettings } from '@/components/grading/decision-distribution-window';
import { FINAL_VIEW, FinalStudentSheet, printStudentSheet, RESULT_COLUMNS, RESULT_HEAD, RESULT_PARTS, type FinalStudentResult, type ResultPart } from '@/components/grading/final-student-sheet';
import { GradingPage, GradingWindow, gradingPost, markText, periodTree, RESULT_TONE, useGradingAbility, useGradingRibbon, useGradingShell, statusGroup, usePlaceFilters, FormattedMark, useGradingMessages, chosenIds, filtersQuery, oneId, toggleId, visitFilters, type PanelGroup } from '@/components/grading/grading-chrome';
import type { PageRibbonCommand, PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import { useRememberedSettings } from '@/components/grading/remembered-settings';
import AppLayout from '@/layouts/app-layout';
import { useClassSectionText } from '@/lib/sis-class-section-options';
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
    /** «النتائج النهائية» only: the chosen periods' marks (by title path), the coursework, an individual exemption. */
    periods?: Record<string, string | null>;
    coursework?: string | null;
    individual?: boolean;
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
    total: string | null;
    max_total: string | null;
    average: string | null;
    /** DEC-080: every subject's final mark above 75 and the average above 90. */
    general_exemption: boolean;
    /** DEC-080: the subjects whose «السعي السنوي» is above 89. */
    individual_exemptions: Array<{ subject_id: number; name: string; coursework: string | null }>;
};
type ListPeriod = { key: string; label: string; group: string | null };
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
type Sheet = 'students' | 'subjects' | 'decisions';
type Filters = {
    section_id: number[] | null;
    subject_id: number[] | null;
    status: number[] | null;
    verdict?: number[] | null;
    branch_id?: number[] | null;
    department_id?: number[] | null;
    class_id?: number[] | null;
    plan_id?: number[] | null;
    period_id?: number[] | null;
};
type Props = {
    yearId: number;
    sheet: Sheet;
    /** Each side-panel filter: the chosen ids (one or several), or null for all. */
    filters: Filters;
    final: { students: FinalStudent[]; more: boolean; periods: ListPeriod[] } | null;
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
    /** «النتائج النهائية»: the places still to choose before its table shows (branch, department, class, section). */
    placeMissing: string[];
};

const SHEETS: Sheet[] = ['students', 'subjects', 'decisions'];
/** ناجح green, مكمل amber, راسب rose, غير مكتمل neutral (the shared status palette). */
const VERDICT_TONE: Record<number, number> = { 1: 1, 2: 3, 3: 2, 4: 0 };
/** «إعفاء عام» has its own colour in the verdict column only (DEC-080). */
const GENERAL_EXEMPTION_TONE = 5;

/**
 * A mark on «النتائج النهائية» (owner's request, 2026-12-08): coloured only when it fails (below the subject's pass
 * share, 50%) — red — or when it earns an individual exemption — its own colour; every other mark stays white.
 */
function ListMark({ value, max, exempt = false }: { value: string | null | undefined; max: string; exempt?: boolean }) {
    const v = Number(value);
    const m = Number(max);
    const failing = value !== null && value !== undefined && value !== '' && Number.isFinite(v) && m > 0 && (v / m) * 100 < 50;
    const cls = failing ? 'sis-grade-fmt sis-grade-fmt--red' : exempt ? 'sis-grade-fmt sis-grade-fmt--teal' : '';

    return (
        <span dir="ltr" className={cls}>
            {markText(value)}
        </span>
    );
}
const FINAL_LIMIT = 600;

const num = (v: string | null) => <span dir="ltr">{markText(v)}</span>;

/** The parts of an opened result hidden by the user — kept in the browser, so another student or period keeps them. */
const HIDDEN_KEY = 'grading-final-student.hidden';
const ALL_PARTS: readonly string[] = [...RESULT_HEAD, ...RESULT_PARTS, ...RESULT_COLUMNS];
function readHiddenParts(): ResultPart[] {
    try {
        const value = JSON.parse(window.localStorage.getItem(HIDDEN_KEY) ?? '[]') as unknown;

        return Array.isArray(value) ? (value.filter((x) => typeof x === 'string' && ALL_PARTS.includes(x)) as ResultPart[]) : [];
    } catch {
        return [];
    }
}

/** «النتائج النهائية للطلاب» (DEC-078; renamed 2026-12-08) — «النتائج والاحتساب» and «القرارات والإضافات» in one page. */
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
    // Red when it fails, the exemption's colour when its coursework earns one, else white (owner's request, 2026-12-08).
    const after = <ListMark value={row.final_score} max={row.max_score} exempt={row.individual === true} />;

    return delta === 0 ? (
        after
    ) : (
        <span className="sis-decision-after" title={g.final.cellHelp}>
            <span dir="ltr" className="sis-decision-mark">{markText(row.raw_score)}</span>
            <span aria-hidden>←</span>
            {after}
            <span dir="ltr" className={`sis-decision-delta ${delta > 0 ? 'is-up' : 'is-down'}`}>
                {delta > 0 ? '+' : '−'}
                {markText(Math.abs(delta))}
            </span>
        </span>
    );
}

const subjectMarkText = (row: Result | undefined): string => {
    if (row === undefined) {
        return '';
    }
    if (row.status === 3 || row.status === 4) {
        return t().grading.resultStatus[row.status];
    }
    const delta = row.adjustment_total === null ? 0 : Number(row.adjustment_total);

    return delta === 0 ? markText(row.final_score) : `${markText(row.raw_score)} ← ${markText(row.final_score)}`;
};

function ResultsContent({ yearId, sheet, filters, final, results, preview, previewError, detail, decisions, lookups, students, decisionSettings, decisionPreview, yearCalculation, student, placeMissing }: Props) {
    const classSectionText = useClassSectionText();
    // Opens on its last settings (owner's request, 2026-12-08): the sheet, the places, the verdicts, the periods; not
    // an opened student, a preview, a trace or a window.
    useRememberedSettings('results', '/exams/results', ['student', 'preview', 'result', 'new', 'dp_section', 'dp_budget', 'dp_priorities']);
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
    const go = (next: Record<string, unknown>) => visitFilters('/exams/results', yearId, { ...filters, sheet }, next);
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
    const listPeriods = useMemo(() => final?.periods ?? [], [final]);
    // With periods chosen, each subject's columns sit under its name (as on «سجل الدرجات»).
    const subjectGroups = useMemo((): Record<string, string | null> | undefined => {
        if (listPeriods.length === 0) {
            return undefined;
        }
        const out: Record<string, string | null> = {};
        subjectColumns.forEach(([id, name]) => {
            listPeriods.forEach((_, k) => {
                out[`subject-${id}-p${k}`] = name;
            });
        });

        return out;
    }, [listPeriods, subjectColumns]);
    const finalColumns: AttendanceColumn<FinalStudent>[] = [
        { id: 'student', header: g.common.student, kind: 'name', cell: (row) => row.student_name },
        { id: 'code', header: f.code, kind: 'text', cell: (row) => <span dir="ltr">{row.student_code ?? '—'}</span>, text: (row) => row.student_code ?? '' },
        { id: 'place', header: f.place, kind: 'text', cell: (row) => classSectionText(row.class_name, row.section_name, { sectionId: row.section_id, separator: ' — ' }) },
        // Each subject: with periods chosen, only its periods' marks under the subject's name (as «سجل الدرجات» groups
        // its columns; no «النهائية» column — owner's request, 2026-12-19); none chosen, one column — the final mark.
        ...subjectColumns.flatMap(([id, name]): AttendanceColumn<FinalStudent>[] => [
            ...listPeriods.map(
                (p, k): AttendanceColumn<FinalStudent> => ({
                    id: `subject-${id}-p${k}`,
                    header: p.group ? `${p.group.split(' › ').pop()} › ${p.label}` : p.label,
                    kind: 'num',
                    cell: (row) => {
                        const s = row.subjects.find((x) => x.subject_id === id);

                        return <ListMark value={s?.periods?.[p.key] ?? null} max={s?.max_score ?? '100'} />;
                    },
                    text: (row) => markText(row.subjects.find((x) => x.subject_id === id)?.periods?.[p.key] ?? null),
                    sort: (row) => Number(row.subjects.find((x) => x.subject_id === id)?.periods?.[p.key] ?? -1),
                }),
            ),
            ...(listPeriods.length > 0
                ? []
                : [
                      {
                          id: `subject-${id}`,
                          header: name,
                          kind: 'plain',
                          className: 'sis-decision-mark-col',
                          cell: (row) => <SubjectMark row={row.subjects.find((x) => x.subject_id === id)} />,
                          text: (row) => subjectMarkText(row.subjects.find((x) => x.subject_id === id)),
                          sort: (row) => Number(row.subjects.find((x) => x.subject_id === id)?.final_score ?? -1),
                      } satisfies AttendanceColumn<FinalStudent>,
                  ]),
        ]),
        // «المجموع» and «المعدل» (owner's request, 2026-12-08).
        { id: 'total', header: f.total, kind: 'num', cell: (row) => <span dir="ltr">{row.total === null ? '—' : `${markText(row.total)} / ${markText(row.max_total)}`}</span>, text: (row) => markText(row.total), sort: (row) => Number(row.total ?? -1) },
        { id: 'average', header: f.average, kind: 'num', cell: (row) => <span dir="ltr">{row.average === null ? '—' : `${row.average}%`}</span>, text: (row) => row.average ?? '', sort: (row) => Number(row.average ?? -1) },
        // «إعفاء عام» in its own colour in this column only (DEC-080).
        {
            id: 'verdict',
            header: f.verdict,
            kind: 'status',
            tone: (row) => (row.general_exemption ? GENERAL_EXEMPTION_TONE : (VERDICT_TONE[row.verdict] ?? 0)),
            cell: (row) => (row.general_exemption ? f.verdicts[5] : f.verdicts[row.verdict]),
            sort: (row) => (row.general_exemption ? 0 : row.verdict),
        },
        {
            id: 'individual',
            header: f.individualColumn,
            kind: 'text',
            cell: (row) => (row.individual_exemptions.length === 0 ? '—' : row.individual_exemptions.map((x) => x.name).join('، ')),
            sort: (row) => row.individual_exemptions.length,
        },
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
                                {x.name} <span dir="ltr">{markText(x.final)}</span>
                            </span>
                        ))}
                    </span>
                ),
            text: (row) => row.failed.map((x) => `${x.name} ${markText(x.final)}`).join('، '),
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
            if (row.general_exemption) {
                out[5] = (out[5] ?? 0) + 1;
            }
            if (row.individual_exemptions.length > 0) {
                out[6] = (out[6] ?? 0) + 1;
            }
        });

        return out;
    }, [finalRows]);

    // ── «نتائج المواد والاحتساب»: the subject results (preview, commit, trace) ───────────────────────────────────
    const selection = useAttendanceSelection(results, (row) => row.id, 'grading-results');
    const columns: AttendanceColumn<Result>[] = [
        { id: 'student', header: g.common.student, kind: 'name', cell: (row) => row.student_name },
        { id: 'subject', header: g.common.subject, kind: 'text', cell: (row) => row.subject_name },
        { id: 'class', header: g.common.className, kind: 'text', cell: (row) => classSectionText(row.class_name, row.section_name, { separator: ' — ' }) },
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
                        { id: 'grading-final-student-print', label: sg.print, icon: Printer, iconTone: 'steel', onSelect: () => printStudentSheet(studentSheetRef.current, `${t().studentResult.title} — ${student.result.student.full_name}`, student.result.views.length > 1) },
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
            {
                id: 'grading-final-actions',
                label: g.common.actions,
                commands: [
                    distribute,
                    calculateAll,
                    // «كشف الشعبة» (entry included): its only way in was «نتائج الطلاب», removed 2026-12-08.
                    { id: 'grading-final-section-sheet', label: t().results.resultsSheet.sheetTitle, icon: Table2, iconTone: 'education', onSelect: () => router.visit(`/exams/transcript/sheet?academic_year_id=${yearId}`) },
                ],
            },
            {
                id: 'grading-final-verdicts',
                label: f.verdict,
                commands: [
                    { id: 'grading-final-all', label: g.common.allStatuses, icon: LayoutGrid, iconTone: 'sky', pressed: verdicts.length === 0, count: verdicts.length === 0 ? finalRows.length : undefined, onSelect: () => go({ verdict: null }) },
                    ...[1, 2, 3, 4, 5, 6].map((v) => ({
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
    }, [sheet, selection.targets, finalSelection.targets, adjustments.edit, filters, results, finalRows, canCalculate, canDecide, yearCalculation, openedId]);
    const add: PageRibbonCommand[] = [...(canDecide ? [distribute] : []), ...(adjustments.add ? [adjustments.add] : [])];
    const exportUrl = sheet === 'subjects' ? `/exams/results/export?academic_year_id=${yearId}${filtersQuery(filters)}` : null;
    // An opened result prints as shown (its parts, periods, subjects and columns); otherwise the tables' data.
    const printView = student === null ? undefined : () => printStudentSheet(studentSheetRef.current, `${t().studentResult.title} — ${student.result.student.full_name}`, student.result.views.length > 1);
    useGradingRibbon('results', { edit, add, exportUrl, printView });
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

    // «المخطط» then its periods («الفترة»: several, all or none — owner's request, 2026-12-08); the chosen periods open
    // with a student's result.
    const placeGroups = usePlaceFilters('/exams/results', { academic_year_id: yearId, ...filters, sheet }, ['branch', 'department', 'class', 'section', 'subject', 'plan', 'period']);

    // ── An opened result's side panel (owner's request, 2026-12-08): the year and the subject stay; «المخطط الدراسي»
    // lists the student's scheme periods (several at once, as on «نتيجة الطالب»); «إظهار المعلومات» and «أعمدة الجدول»
    // show or hide each part; no places, no verdict, no year summary, no sheet tabs.
    const [hiddenParts, setHiddenParts] = useState<ResultPart[]>(() => (typeof window === 'undefined' ? [] : readHiddenParts()));
    const saveHidden = (next: ResultPart[]) => {
        setHiddenParts(next);
        window.localStorage.setItem(HIDDEN_KEY, JSON.stringify(next));
    };
    const partsGroup = (id: string, title: string, icon: PanelGroup['icon'], tone: string, parts: readonly ResultPart[]): PanelGroup => ({
        id,
        title,
        icon,
        tone,
        onSelectAll: () => saveHidden(hiddenParts.filter((x) => !parts.includes(x))),
        onClear: () => saveHidden([...hiddenParts.filter((x) => !parts.includes(x)), ...parts]),
        items: parts.map((part) => ({
            key: part,
            label: f.student.parts[part],
            active: !hiddenParts.includes(part),
            onSelect: () => saveHidden(hiddenParts.includes(part) ? hiddenParts.filter((x) => x !== part) : [...hiddenParts, part]),
        })),
    });
    const chosenViews = student?.result.views.map((v) => v.key) ?? [];
    const choosePeriods = (keys: string[]) => {
        const url = new URL(window.location.href);
        url.searchParams.delete('period');
        url.searchParams.delete('period[]');
        keys.forEach((k) => url.searchParams.append('period[]', k));
        router.visit(url.pathname + url.search, { preserveScroll: true, preserveState: true });
    };
    const togglePeriod = (key: string) => {
        const next = chosenViews.includes(key) ? chosenViews.filter((k) => k !== key) : [...chosenViews, key];
        choosePeriods(next.length === 0 ? [FINAL_VIEW] : next);
    };
    // «إظهار المواد» (owner's request, 2026-12-08): every subject shown unless hidden here.
    const [hiddenSubjects, setHiddenSubjects] = useState<number[]>([]);
    const planNames = student === null ? [] : [...new Set(student.result.subjects.map((s) => s.plan_name).filter((x): x is string => x !== null && x !== ''))];
    const allPeriods = student === null ? [] : [FINAL_VIEW, ...student.result.periods.map((p) => p.key)];
    const studentPanel: PanelGroup[] =
        student === null
            ? []
            : [
                  {
                      id: 'plan',
                      title: f.student.periods,
                      icon: CalendarClock,
                      tone: 'teal',
                      count: chosenViews.length,
                      onSelectAll: () => choosePeriods([FINAL_VIEW, ...student.result.periods.map((p) => p.key)]),
                      onClear: () => choosePeriods([FINAL_VIEW]),
                      items: periodTree([
                          // The scheme itself: choosing it shows all its periods (as «المخطط» › «الفترة» on «سجل الدرجات»).
                          ...planNames.map((name) => ({ key: `plan-${name}`, label: name, heading: true, active: allPeriods.every((k) => chosenViews.includes(k)), onSelect: () => choosePeriods(allPeriods) })),
                          // Under the scheme's bar (a tree, as «الدور» on «المستخدمون» — owner's request, 2026-12-10).
                          { key: 'period-final', label: t().studentResult.final, level: planNames.length > 0 ? 1 : 0, active: chosenViews.includes(FINAL_VIEW), onSelect: () => togglePeriod(FINAL_VIEW) },
                          ...student.result.periods.map((p) => ({ key: `period-${p.key}`, label: p.label, level: (p.level ?? 0) + (planNames.length > 0 ? 1 : 0), hint: p.path, active: chosenViews.includes(p.key), onSelect: () => togglePeriod(p.key) })),
                      ]),
                  },
                  {
                      id: 'result-subjects',
                      title: f.student.subjects,
                      icon: BookOpen,
                      tone: 'forest',
                      count: student.result.subjects.length - hiddenSubjects.length,
                      onSelectAll: () => setHiddenSubjects([]),
                      onClear: () => setHiddenSubjects(student.result.subjects.map((s) => s.subject_id)),
                      items: student.result.subjects.map((s) => ({
                          key: `subject-${s.subject_id}`,
                          label: s.subject_name,
                          active: !hiddenSubjects.includes(s.subject_id),
                          onSelect: () => setHiddenSubjects(hiddenSubjects.includes(s.subject_id) ? hiddenSubjects.filter((x) => x !== s.subject_id) : [...hiddenSubjects, s.subject_id]),
                      })),
                  },
                  partsGroup('result-head', f.student.head, IdCard, 'education', RESULT_HEAD),
                  partsGroup('result-info', f.student.info, LayoutList, 'violet', RESULT_PARTS),
                  partsGroup('result-columns', f.student.columns, Columns3, 'sky', RESULT_COLUMNS),
              ];
    // An opened result keeps only the year; «النتائج النهائية» has no «المادة» (owner's request, 2026-12-08).
    const hiddenPlaces = ['branch', 'department', 'class', 'section', 'subject', 'plan', 'period'];

    const panel = student !== null ? [...placeGroups.filter((group) => !hiddenPlaces.includes(group.id)), ...studentPanel] : [
        ...(sheet === 'students' ? placeGroups.filter((group) => group.id !== 'subject') : placeGroups.filter((group) => group.id !== 'period')),
        ...(sheet === 'students'
            ? [statusGroup(f.verdict, f.verdicts, [1, 2, 3, 4, 5, 6], verdicts, (v) => go({ verdict: v }))]
            : sheet === 'subjects'
              ? [statusGroup(g.common.status, g.resultStatus, [1, 2, 3, 4, 5], statuses, (v) => go({ status: v }))]
              : [statusGroup(g.common.status, g.decisionStatus, [1, 2, 3, 4], statuses, (v) => go({ status: v }))]),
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
    if (sheet === 'decisions') {
        table = adjustments.table;
    } else if (sheet === 'subjects') {
        table = (
            <AttendanceTable caption={f.sheets.subjects} storageKey="grading-results" rows={results} rowKey={(row) => row.id} columns={columns} emptyText={r.empty} selection={selection} onOpen={(row) => go({ result: row.id })} />
        );
    } else if (student !== null) {
        table = <FinalStudentSheet ref={studentSheetRef} data={student} hidden={hiddenParts} hiddenSubjects={hiddenSubjects} />;
    } else {
        table = (
            <AttendanceTable
                caption={f.sheets.students}
                storageKey="grading-final"
                rows={finalRows}
                rowKey={(row) => row.enrollment_id}
                columns={finalColumns}
                columnGroups={subjectGroups}
                emptyText={placeMissing.length > 0 ? f.placeFirst : f.empty}
                selection={finalSelection}
                onOpen={(row) => openStudent(row.enrollment_id)}
            />
        );
    }

    return (
        <GradingPage title={yearCalculation?.status === 'done' ? `${r.title} — ${yearText(r.yearDone)}` : r.title} current="results" panel={panel} summary={false}>
            {/* Marks this page for its own side-panel look (app.css: the card titles shown whole). */}
            <span className="sis-final-results" hidden />
            {table}
            {student === null ? sheetTabs : null}
            {viewer.element}
            {finalViewer.element}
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
                            title: `${r.final}: ${markText(detail.final_score)} / ${markText(detail.max_score)} · ${g.resultStatus[detail.status]} · ${r.fingerprint}: ${detail.fingerprint.slice(0, 12)}`,
                            plain: true,
                            content: <AttendanceTable caption={r.trace} storageKey="grading-results-trace" rows={detail.trace.nodes} rowKey={(n) => n.id} columns={traceColumns} emptyText={g.common.noData} fit={false} pageSize={200} />,
                        },
                    ]}
                />
            ) : null}
        </GradingPage>
    );
}
