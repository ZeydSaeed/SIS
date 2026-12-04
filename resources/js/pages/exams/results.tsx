import { router } from '@inertiajs/react';
import { Calculator, CheckCheck, LayoutGrid, Route, Sigma } from 'lucide-react';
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
import { GradingPage, GradingWindow, gradingPost, RESULT_TONE, useGradingAbility, useGradingRibbon, statusGroup, usePlaceFilters, FormattedMark } from '@/components/grading/grading-chrome';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import { resolveUiMessage } from '@/lib/resolve-ui-message';
import type { BreadcrumbItem } from '@/types';

type Result = {
    id: number;
    enrollment_id: number;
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
type Props = {
    yearId: number;
    filters: { section_id: number | null; subject_id: number | null; status: number | null };
    results: Result[];
    preview: { rows: PreviewRow[]; counts: Record<string, number>; not_final: number } | null;
    previewError: string | null;
    detail: Detail | null;
    lookups: Lookups;
    yearCalculation: { status: 'queued' | 'running' | 'done'; sections?: number; done?: number; skipped?: number; written?: number } | null;
};

const num = (v: string | null) => <span dir="ltr">{v ?? '—'}</span>;

/** «النتائج والاحتساب» — preview (writes nothing), commit (approved marks only), and the recorded subject results. */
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

function ResultsContent({ yearId, filters, results, preview, previewError, detail, lookups, yearCalculation }: Props) {
    const g = t().grading;
    const r = g.results;
    const canCalculate = useGradingAbility('calculate');
    const scoped = filters.section_id !== null && filters.subject_id !== null;
    const go = (next: Record<string, unknown>) => visitWith('/exams/results', { academic_year_id: yearId, ...filters, ...next });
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
    const edit = useMemo(
        (): PageRibbonGroup[] => [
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
                    {
                        id: 'grading-results-calculate-all',
                        label: r.calculateAll,
                        icon: Sigma,
                        iconTone: 'education',
                        disabled: !canCalculate || yearCalculation?.status === 'queued' || yearCalculation?.status === 'running',
                        title: r.calculateAllTitle,
                        onSelect: () => gradingPost('/exams/results/calculate-all', { academic_year_id: yearId }),
                    },
                    {
                        id: 'grading-results-commit',
                        label: r.commit,
                        icon: CheckCheck,
                        iconTone: 'ok',
                        disabled: !scoped || !canCalculate,
                        title: r.commitTitle,
                        onSelect: () => gradingPost('/exams/results/commit', { academic_year_id: yearId, section_id: filters.section_id, subject_id: filters.subject_id }),
                    },
                ],
            },
            {
                id: 'grading-results-statuses',
                label: g.common.status,
                commands: [
                    { id: 'grading-results-all', label: g.common.allStatuses, icon: LayoutGrid, iconTone: 'sky', pressed: filters.status === null, count: results.length, onSelect: () => go({ status: null }) },
                    ...[1, 2, 3, 4, 5].map((s) => ({
                        id: `grading-results-status-${s}`,
                        label: g.resultStatus[s],
                        icon: LayoutGrid,
                        iconTone: (s === 1 ? 'ok' : s === 2 || s === 5 ? 'danger' : 'amber') as 'ok' | 'danger' | 'amber',
                        pressed: filters.status === s,
                        count: counts[s],
                        onSelect: () => go({ status: s }),
                    })),
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets, filters, results, canCalculate],
    );
    const exportUrl = `/exams/results/export?academic_year_id=${yearId}${filters.section_id ? `&section_id=${filters.section_id}` : ''}${filters.subject_id ? `&subject_id=${filters.subject_id}` : ''}${filters.status ? `&status=${filters.status}` : ''}`;
    useGradingRibbon('results', { edit, exportUrl });
    const yearSpec = useYearFilterSpec(yearId, (year) => visitWith('/exams/results', { academic_year_id: year }));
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
    const yearText = (template: string) =>
        template
            .replace(':sections', String(yearCalculation?.sections ?? 0))
            .replace(':done', String(yearCalculation?.done ?? 0))
            .replace(':skipped', String(yearCalculation?.skipped ?? 0))
            .replace(':written', String(yearCalculation?.written ?? 0));
    useAttendanceMessages(
        yearCalculation !== null && yearCalculation.status !== 'done'
            ? [{ key: `res-year-${yearCalculation.status}-${yearCalculation.done ?? 0}`, text: yearText(yearCalculation.status === 'queued' ? r.yearQueued : r.yearRunning), tone: 'info' }]
            : [],
        r.title,
    );
    useAttendanceMessages(
        previewError !== null
            ? [{ key: `res-err-${previewError}`, text: resolveUiMessage(previewError), tone: 'error' }]
            : preview !== null && preview.not_final > 0
              ? [{ key: `res-not-final-${preview.not_final}`, text: r.notFinal.replace(':count', String(preview.not_final)), tone: 'warning' }]
              : [],
        r.title,
    );

    const panel = [statusGroup(g.common.status, g.resultStatus, [1, 2, 3, 4, 5], filters.status, (v) => go({ status: v })), ...usePlaceFilters('/exams/results', { academic_year_id: yearId, ...filters }, ['branch', 'department', 'class', 'section', 'subject'])];
    return (
        <GradingPage title={yearCalculation?.status === 'done' ? `${r.title} — ${yearText(r.yearDone)}` : r.title} current="results" panel={panel}>
            <AttendanceTable
                caption={r.title}
                storageKey="grading-results"
                rows={results}
                rowKey={(row) => row.id}
                columns={columns}
                emptyText={r.empty}
                selection={selection}
                onOpen={(row) => go({ result: row.id })}
            />
            {viewer.element}

            {preview !== null ? (
                <GradingWindow
                    title={r.previewTitle}
                    wide
                    onClose={() => go({ preview: null })}
                    confirmLabel={canCalculate ? r.commit : undefined}
                    onConfirm={
                        canCalculate
                            ? () => gradingPost('/exams/results/commit', { academic_year_id: yearId, section_id: filters.section_id, subject_id: filters.subject_id }, { onSuccess: () => router.visit(window.location.pathname + `?academic_year_id=${yearId}&section_id=${filters.section_id}&subject_id=${filters.subject_id}`) })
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
