import { Ban, Check, LayoutGrid, Plus, X } from 'lucide-react';
import { router } from '@inertiajs/react';
import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { AttendanceTable, selectionGroup, useAttendanceSelection, useRowViewer, type AttendanceColumn } from '@/components/attendance/attendance-chrome';
import { DECISION_TONE, GradingWindow, markText, gradingPost, toggleId, useGradingAbility } from '@/components/grading/grading-chrome';
import { RegistryListField, RegistryTextField } from '@/components/organization/registry-sheet';
import type { PageRibbonCommand, PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import { useClassSectionText } from '@/lib/sis-class-section-options';
import { t } from '@/i18n';

/** One decision / addition with the subject mark before and after it (read from the current result). */
export type Adjustment = {
    id: number;
    status: number;
    reason: string;
    reference: string | null;
    subject_name: string;
    student_name: string | null;
    requested_name: string | null;
    decided_name: string | null;
    adjustment_type?: number;
    amount?: string;
    authority?: string | null;
    mark_before: string | null;
    mark_after: string | null;
    mark_expected: boolean;
    mark_excluded: boolean;
};
export type DecisionStudent = { enrollment_id: number; name: string; code: string | null; class_name: string; section_name: string };

const blank = { enrollment_id: '', subject_id: '', adjustment_type: '1', amount: '', reason: '', reference: '', authority: '' };

/**
 * «القرارات والإضافات» as a sheet of «النتائج النهائية ومعالجتها» (DEC-078): proposed with a reason and reference,
 * decided by someone else (four eyes, on the server); the grade itself never changes. The same rules as the old page;
 * «الإعفاءات» keeps its own page.
 */
export function useAdjustmentsSheet({
    rows,
    statuses,
    subjects,
    students,
    onStatus,
    refreshKey,
}: {
    rows: Adjustment[];
    statuses: number[];
    refreshKey: string;
    subjects: Array<{ id: number; name: string }>;
    students: DecisionStudent[] | undefined;
    onStatus: (codes: number[] | null) => void;
}): { table: ReactNode; windows: ReactNode; edit: PageRibbonGroup[]; openForm: () => void; add: PageRibbonCommand | null } {
    const g = t().grading;
    const d = g.decisions;
    const classSectionText = useClassSectionText();
    const canPropose = useGradingAbility('propose');
    const canDecide = useGradingAbility('decide');
    const [form, setForm] = useState<typeof blank | null>(() =>
        typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('new') === '1' ? { ...blank } : null,
    );
    // Opened by a link («?new=1»): read the form's students once.
    useEffect(() => {
        if (form !== null && students === undefined) {
            router.reload({ only: ['students'] });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);
    const [deciding, setDeciding] = useState<{ rows: Adjustment[]; decision: number; note: string } | null>(null);
    const selection = useAttendanceSelection(rows, (row) => row.id, 'grading-adjustments');

    const columns: AttendanceColumn<Adjustment>[] = [
        { id: 'student', header: g.common.student, kind: 'name', cell: (row) => row.student_name ?? d.general },
        { id: 'subject', header: g.common.subject, kind: 'text', cell: (row) => row.subject_name },
        { id: 'type', header: d.type, kind: 'text', cell: (row) => g.adjustmentType[row.adjustment_type ?? 9] },
        { id: 'amount', header: d.amount, kind: 'num', cell: (row) => <span dir="ltr">{markText(row.amount)}</span>, sort: (row) => Number(row.amount) },
        { id: 'before', header: d.markBefore, kind: 'num', className: 'sis-decision-mark-col', cell: (row) => <span dir="ltr" className="sis-decision-mark">{markText(row.mark_before)}</span>, text: (row) => row.mark_before ?? '', sort: (row) => Number(row.mark_before ?? -1) },
        {
            id: 'after',
            header: d.markAfter,
            kind: 'plain',
            className: 'sis-decision-mark-col',
            cell: (row) => {
                if (row.mark_after === null) {
                    return <span className="sis-decision-mark">—</span>;
                }
                const delta = row.mark_before === null ? 0 : Number(row.mark_after) - Number(row.mark_before);

                return (
                    <span className={`sis-decision-after${row.mark_expected ? ' is-expected' : ''}`} title={row.mark_expected ? d.expectedHelp : undefined}>
                        <span dir="ltr" className="sis-decision-mark">{markText(row.mark_after)}</span>
                        {delta !== 0 ? (
                            <span dir="ltr" className={`sis-decision-delta ${delta > 0 ? 'is-up' : 'is-down'}`}>
                                {delta > 0 ? '+' : '−'}
                                {markText(Math.abs(delta))}
                            </span>
                        ) : null}
                        {row.mark_expected ? <span className="sis-decision-expected">{d.expected}</span> : null}
                    </span>
                );
            },
            text: (row) => row.mark_after ?? '',
            sort: (row) => Number(row.mark_after ?? -1),
        },
        { id: 'reason', header: g.common.reason, kind: 'text', cell: (row) => row.reason },
        { id: 'reference', header: g.common.reference, kind: 'text', cell: (row) => row.reference ?? '—' },
        { id: 'status', header: g.common.status, kind: 'status', tone: (row) => DECISION_TONE[row.status] ?? 0, cell: (row) => g.decisionStatus[row.status] },
        { id: 'requested', header: d.requestedBy, kind: 'text', cell: (row) => row.requested_name ?? '—' },
        { id: 'decided', header: d.decidedBy, kind: 'text', cell: (row) => row.decided_name ?? '—' },
    ];
    const viewer = useRowViewer(columns, (row) => `${row.student_name ?? d.general} — ${row.subject_name}`);
    const decide = (decision: number) => {
        const targets = selection.targets.filter((row) => row.status === 1 || (decision === 4 && row.status === 2));
        if (targets.length > 0) {
            setDeciding({ rows: targets, decision, note: '' });
        }
    };
    // The students of the form are read when it opens (a partial reload), not with every page.
    const openForm = () => {
        setForm({ ...blank });
        if (students === undefined) {
            router.reload({ only: ['students'] });
        }
    };

    const edit = useMemo(
        (): PageRibbonGroup[] => [
            selectionGroup('grading-adjustments-selection', selection.targets, viewer.open, null, {
                extra: [
                    { id: 'grading-adjustments-approve', label: d.approve, icon: Check, iconTone: 'ok', disabled: !canDecide || selection.targets.length === 0, onSelect: () => decide(2) },
                    { id: 'grading-adjustments-reject', label: d.reject, icon: X, iconTone: 'danger', disabled: !canDecide || selection.targets.length === 0, onSelect: () => decide(3) },
                    { id: 'grading-adjustments-cancel', label: d.cancel, icon: Ban, iconTone: 'steel', disabled: selection.targets.length === 0, onSelect: () => decide(4) },
                ],
            }),
            {
                id: 'grading-adjustments-statuses',
                label: g.common.status,
                commands: [
                    { id: 'grading-adjustments-all', label: g.common.allStatuses, icon: LayoutGrid, iconTone: 'sky', pressed: statuses.length === 0, onSelect: () => onStatus(null) },
                    ...[1, 2, 3, 4].map((s) => ({
                        id: `grading-adjustments-status-${s}`,
                        label: g.decisionStatus[s],
                        icon: LayoutGrid,
                        iconTone: (s === 2 ? 'ok' : s === 3 ? 'danger' : s === 1 ? 'amber' : 'steel') as 'ok' | 'danger' | 'amber' | 'steel',
                        pressed: statuses.includes(s),
                        onSelect: () => onStatus(toggleId(statuses, s)),
                    })),
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        // Stable keys only: a fresh array each render would re-register the ribbon forever («Maximum update depth»);
        // `refreshKey` (the page's filters) renews `onStatus` when another filter changes.
        [selection.targets, statuses.join(','), refreshKey, canDecide],
    );

    const set = (patch: Partial<typeof blank>) => setForm((now) => (now === null ? now : { ...now, ...patch }));
    const studentOptions = (students ?? []).map((s) => ({ value: String(s.enrollment_id), label: `${s.name} — ${classSectionText(s.class_name, s.section_name)}` }));
    const subjectOptions = subjects.map((s) => ({ value: String(s.id), label: s.name }));
    const display = (options: Array<{ value: string; label: string }>, value: string) => options.find((o) => o.value === value)?.label ?? '—';
    const submit = () => {
        if (form === null) {
            return;
        }
        gradingPost(
            '/exams/adjustments',
            {
                enrollment_id: Number(form.enrollment_id),
                subject_id: Number(form.subject_id),
                adjustment_type: Number(form.adjustment_type),
                amount: form.amount,
                reason: form.reason,
                reference: form.reference || null,
                authority: form.authority || null,
            },
            { onSuccess: () => setForm(null) },
        );
    };

    const table = (
        <AttendanceTable
            caption={g.final.sheets.decisions}
            storageKey="grading-adjustments"
            rows={rows}
            rowKey={(row) => row.id}
            columns={columns}
            emptyText={d.empty}
            selection={selection}
            onOpen={(row) => viewer.open([row])}
            // A soft tint per state: مقترح amber, معتمد green, مرفوض rose, ملغى grey.
            rowClassName={(row) => `sis-decision-row sis-decision-row--${row.status}`}
        />
    );

    const windows = (
        <>
            {viewer.element}
            {form !== null ? (
                <GradingWindow
                    title={d.newAdjustment}
                    columns={2}
                    confirmLabel={d.propose}
                    confirmDisabled={form.subject_id === '' || form.reason.trim() === '' || form.enrollment_id === '' || form.amount.trim() === ''}
                    onConfirm={submit}
                    onClose={() => setForm(null)}
                    sections={[
                        {
                            id: 'adjustments-form',
                            title: d.newAdjustment,
                            content: (
                                <>
                                    <RegistryListField label={g.common.student} editing required value={form.enrollment_id} display={display(studentOptions, form.enrollment_id)} options={studentOptions} onChange={(v) => set({ enrollment_id: v })} />
                                    <RegistryListField label={g.common.subject} editing required value={form.subject_id} display={display(subjectOptions, form.subject_id)} options={subjectOptions} onChange={(v) => set({ subject_id: v })} />
                                    <RegistryListField label={d.type} editing required value={form.adjustment_type} display={g.adjustmentType[Number(form.adjustment_type)]} options={[1, 2, 3, 9].map((x) => ({ value: String(x), label: g.adjustmentType[x] }))} onChange={(v) => set({ adjustment_type: v })} />
                                    <RegistryTextField label={d.amount} editing dir="ltr" required value={form.amount} onChange={(v) => set({ amount: v })} />
                                    <RegistryTextField label={d.authority} editing value={form.authority} onChange={(v) => set({ authority: v })} />
                                    <RegistryTextField label={g.common.reason} editing required value={form.reason} onChange={(v) => set({ reason: v })} />
                                    <RegistryTextField label={g.common.reference} editing value={form.reference} onChange={(v) => set({ reference: v })} />
                                </>
                            ),
                        },
                    ]}
                />
            ) : null}
            {deciding !== null ? (
                <GradingWindow
                    title={`${deciding.decision === 2 ? d.approve : deciding.decision === 3 ? d.reject : d.cancel} (${deciding.rows.length})`}
                    confirmLabel={deciding.decision === 2 ? d.approve : deciding.decision === 3 ? d.reject : d.cancel}
                    danger={deciding.decision !== 2}
                    onConfirm={() => {
                        deciding.rows.forEach((row, i) =>
                            gradingPost(`/exams/adjustments/${row.id}/decide`, { decision: deciding.decision, note: deciding.note || null }, i === deciding.rows.length - 1 ? { onSuccess: () => setDeciding(null) } : {}),
                        );
                    }}
                    onClose={() => setDeciding(null)}
                    sections={[{ id: 'adjustments-decide', title: g.common.note, content: <RegistryTextField label={g.common.note} editing value={deciding.note} onChange={(v) => setDeciding({ ...deciding, note: v })} /> }]}
                />
            ) : null}
        </>
    );

    return {
        table,
        windows,
        edit,
        openForm,
        add: canPropose ? { id: 'grading-results-new-adjustment', label: d.newAdjustment, icon: Plus, iconTone: 'ok', onSelect: openForm } : null,
    };
}
