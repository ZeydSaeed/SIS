import { Ban, Check, Gavel, LayoutGrid, Plus, X } from 'lucide-react';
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
import { DECISION_TONE, markText, GradingPage, GradingWindow, gradingPost, useGradingAbility, useGradingRibbon, statusGroup, usePlaceFilters, useGradingMessages, chosenIds, toggleId, visitFilters } from '@/components/grading/grading-chrome';
import { RegistryListField, RegistryTextField } from '@/components/organization/registry-sheet';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import { useRememberedSettings } from '@/components/grading/remembered-settings';
import AppLayout from '@/layouts/app-layout';
import { useClassSectionText } from '@/lib/sis-class-section-options';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

type Decision = {
    id: number;
    status: number;
    reason: string;
    reference: string | null;
    requested_at: string;
    decided_at: string | null;
    decision_note: string | null;
    subject_name: string;
    student_name: string | null;
    requested_name: string | null;
    decided_name: string | null;
    adjustment_type?: number;
    amount?: string;
    authority?: string | null;
    method?: number;
    score?: string | null;
    section_name?: string | null;
    class_name?: string | null;
    department_name?: string | null;
    /** The subject mark before and after the decision (from the current result; «expected» while not counted yet). */
    mark_before: string | null;
    mark_after: string | null;
    mark_expected: boolean;
    mark_excluded: boolean;
    mark_max: string | null;
};
type Lookups = {
    sections: Array<{ id: number; name: string; class_id: number; class_name: string }>;
    subjects: Array<{ id: number; name: string }>;
    classes: Array<{ id: number; name: string }>;
    departments: Array<{ id: number; name: string }>;
};
type Student = { enrollment_id: number; name: string; code: string | null; class_name: string; section_name: string };
type Props = { yearId: number; kind: 'adjustments' | 'exemptions'; filters: { status: number[] | null; branch_id?: number[] | null; department_id?: number[] | null; class_id?: number[] | null; section_id?: number[] | null; subject_id?: number[] | null; plan_id?: number[] | null; period_id?: number[] | null }; rows: Decision[]; lookups: Lookups; students: Student[] };

const blank = { enrollment_id: '', subject_id: '', adjustment_type: '1', amount: '', reason: '', reference: '', authority: '', method: '1', score: '', department_id: '', class_id: '', section_id: '' };

/** «القرارات والإضافات» / «الإعفاءات» — proposed with a reason and reference, decided by someone else; the grade itself never changes. */
export default function GradingDecisions(props: Props) {
    const g = t().grading;
    const title = props.kind === 'exemptions' ? g.decisions.exemptionsTitle : g.decisions.adjustmentsTitle;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: g.title, href: '/exams' },
        { title, href: `/exams/${props.kind}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <DecisionsContent {...props} />
        </AppLayout>
    );
}

function DecisionsContent({ yearId, kind, filters, rows, lookups, students }: Props) {
    const classSectionText = useClassSectionText();
    // «الإعفاءات» opens on its last settings (owner's request, 2026-12-08); a new-proposal window is not kept.
    useRememberedSettings(kind, `/exams/${kind}`, ['new']);
    const statuses = chosenIds(filters.status);
    const g = t().grading;
    const d = g.decisions;
    const exemptions = kind === 'exemptions';
    const title = exemptions ? d.exemptionsTitle : d.adjustmentsTitle;
    const canPropose = useGradingAbility('propose');
    const canDecide = useGradingAbility('decide');
    const [form, setForm] = useState<typeof blank | null>(() =>
        typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('new') === '1' ? { ...blank } : null,
    );
    const [deciding, setDeciding] = useState<{ rows: Decision[]; decision: number; note: string } | null>(null);
    const [applying, setApplying] = useState<string | null>(null);
    const selection = useAttendanceSelection(rows, (row) => row.id, `grading-${kind}`);

    const columns: AttendanceColumn<Decision>[] = [
        { id: 'student', header: exemptions ? d.scope : g.common.student, kind: 'name', cell: (row) => row.student_name ?? ([row.department_name, classSectionText(row.class_name, row.section_name)].filter(Boolean).join(' · ') || d.general) },
        { id: 'subject', header: g.common.subject, kind: 'text', cell: (row) => row.subject_name },
        exemptions
            ? { id: 'method', header: d.method, kind: 'text', cell: (row) => `${g.exemptionMethod[row.method ?? 1]}${row.score ? ` (${row.score})` : ''}` }
            : { id: 'type', header: d.type, kind: 'text', cell: (row) => g.adjustmentType[row.adjustment_type ?? 9] },
        ...(exemptions ? [] : [{ id: 'amount', header: d.amount, kind: 'num' as const, cell: (row: Decision) => <span dir="ltr">{markText(row.amount)}</span>, sort: (row: Decision) => Number(row.amount) }]),
        // «الدرجة قبل القرار» / «بعد القرار» (owner's request, 2026-12-05): the change shown beside the mark after.
        { id: 'before', header: d.markBefore, kind: 'num', className: 'sis-decision-mark-col', cell: (row) => <span dir="ltr" className="sis-decision-mark">{markText(row.mark_before)}</span>, text: (row) => row.mark_before ?? '', sort: (row) => Number(row.mark_before ?? -1) },
        {
            id: 'after',
            header: d.markAfter,
            kind: 'plain',
            className: 'sis-decision-mark-col',
            cell: (row) => {
                if (row.mark_excluded) {
                    return <span className="sis-decision-mark sis-decision-mark--excluded">{d.excluded}</span>;
                }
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
            text: (row) => (row.mark_excluded ? d.excluded : (row.mark_after ?? '')),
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

    const edit = useMemo(
        (): PageRibbonGroup[] => [
            selectionGroup(`grading-${kind}-selection`, selection.targets, viewer.open, null, {
                extra: [
                    { id: `grading-${kind}-approve`, label: d.approve, icon: Check, iconTone: 'ok', disabled: !canDecide || selection.targets.length === 0, onSelect: () => decide(2) },
                    { id: `grading-${kind}-reject`, label: d.reject, icon: X, iconTone: 'danger', disabled: !canDecide || selection.targets.length === 0, onSelect: () => decide(3) },
                    { id: `grading-${kind}-cancel`, label: d.cancel, icon: Ban, iconTone: 'steel', disabled: selection.targets.length === 0, onSelect: () => decide(4) },
                ],
            }),
            {
                id: `grading-${kind}-actions`,
                label: g.common.actions,
                commands: [
                    { id: `grading-${kind}-new`, label: exemptions ? d.newExemption : d.newAdjustment, icon: Plus, iconTone: 'ok', disabled: !canPropose, onSelect: () => setForm({ ...blank }) },
                    ...(exemptions ? [] : [{ id: 'grading-adjustments-apply', label: d.apply, icon: Gavel, iconTone: 'rose' as const, disabled: !canDecide, title: d.applyHelp, onSelect: () => setApplying('') }]),
                ],
            },
            {
                id: `grading-${kind}-statuses`,
                label: g.common.status,
                commands: [
                    { id: `grading-${kind}-all`, label: g.common.allStatuses, icon: LayoutGrid, iconTone: 'sky', pressed: statuses.length === 0, onSelect: () => visitFilters(`/exams/${kind}`, yearId, filters, { status: null }) },
                    ...[1, 2, 3, 4].map((s) => ({
                        id: `grading-${kind}-status-${s}`,
                        label: g.decisionStatus[s],
                        icon: LayoutGrid,
                        iconTone: (s === 2 ? 'ok' : s === 3 ? 'danger' : s === 1 ? 'amber' : 'steel') as 'ok' | 'danger' | 'amber' | 'steel',
                        pressed: statuses.includes(s),
                        onSelect: () => visitFilters(`/exams/${kind}`, yearId, filters, { status: toggleId(statuses, s) }),
                    })),
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets, filters, canDecide, canPropose],
    );
    useGradingRibbon(kind, {
        edit,
        add: canPropose ? [{ id: `grading-${kind}-add`, label: exemptions ? d.newExemption : d.newAdjustment, icon: Plus, iconTone: 'ok', onSelect: () => setForm({ ...blank }) }] : [],
    });
    const yearSpec = useYearFilterSpec(yearId, (year) => visitWith(`/exams/${kind}`, { academic_year_id: year }));
    useAttendanceHomeFilters([yearSpec], null, [yearId, yearSpec.options.length]);
    useGradingMessages([{ key: `grading-${kind}-hold`, text: d.holdNote, tone: 'info' }], title);

    const set = (patch: Partial<typeof blank>) => setForm((now) => (now === null ? now : { ...now, ...patch }));
    const studentOptions = students.map((s) => ({ value: String(s.enrollment_id), label: `${s.name} — ${classSectionText(s.class_name, s.section_name)}` }));
    const subjectOptions = lookups.subjects.map((s) => ({ value: String(s.id), label: s.name }));
    const opt = (list: Array<{ id: number; name: string }>) => [{ value: '', label: g.common.all }, ...list.map((x) => ({ value: String(x.id), label: x.name }))];
    const submit = () => {
        if (form === null) {
            return;
        }
        const body: Record<string, unknown> = exemptions
            ? {
                  academic_year_id: yearId,
                  enrollment_id: form.enrollment_id === '' ? null : Number(form.enrollment_id),
                  department_id: form.department_id === '' ? null : Number(form.department_id),
                  class_id: form.class_id === '' ? null : Number(form.class_id),
                  section_id: form.section_id === '' ? null : Number(form.section_id),
                  subject_id: Number(form.subject_id),
                  method: Number(form.method),
                  score: form.method === '2' ? form.score : null,
                  reason: form.reason,
                  reference: form.reference || null,
              }
            : {
                  enrollment_id: Number(form.enrollment_id),
                  subject_id: Number(form.subject_id),
                  adjustment_type: Number(form.adjustment_type),
                  amount: form.amount,
                  reason: form.reason,
                  reference: form.reference || null,
                  authority: form.authority || null,
              };
        gradingPost(`/exams/${kind}`, body, { onSuccess: () => setForm(null) });
    };
    const display = (options: Array<{ value: string; label: string }>, value: string) => options.find((o) => o.value === value)?.label ?? '—';

    const panel = [
        // «المخطط» then its periods (owner's request, 2026-12-08): several, all or none.
        ...usePlaceFilters(`/exams/${kind}`, { academic_year_id: yearId, ...filters }, ['branch', 'department', 'class', 'section', 'subject', 'plan', 'period']),
        statusGroup(g.common.status, g.decisionStatus, [1, 2, 3, 4], statuses, (v) => visitFilters(`/exams/${kind}`, yearId, filters, { status: v })),
    ];
    return (
        <GradingPage title={title} current={kind} panel={panel}>
            <AttendanceTable
                caption={title}
                storageKey={`grading-${kind}`}
                rows={rows}
                rowKey={(row) => row.id}
                columns={columns}
                emptyText={d.empty}
                selection={selection}
                onOpen={(row) => viewer.open([row])}
                // A soft tint per state: مقترح amber, معتمد green, مرفوض rose, ملغى grey.
                rowClassName={(row) => `sis-decision-row sis-decision-row--${row.status}`}
            />
            {viewer.element}

            {form !== null ? (
                <GradingWindow
                    title={exemptions ? d.newExemption : d.newAdjustment}
                    columns={2}
                    confirmLabel={d.propose}
                    confirmDisabled={form.subject_id === '' || form.reason.trim() === '' || (!exemptions && (form.enrollment_id === '' || form.amount.trim() === ''))}
                    onConfirm={submit}
                    onClose={() => setForm(null)}
                    sections={[
                        {
                            id: `${kind}-form`,
                            title: exemptions ? d.newExemption : d.newAdjustment,
                            content: (
                                <>
                                    <RegistryListField label={g.common.student} editing required={!exemptions} value={form.enrollment_id} display={display(studentOptions, form.enrollment_id)} options={exemptions ? [{ value: '', label: d.general }, ...studentOptions] : studentOptions} onChange={(v) => set({ enrollment_id: v })} />
                                    <RegistryListField label={g.common.subject} editing required value={form.subject_id} display={display(subjectOptions, form.subject_id)} options={subjectOptions} onChange={(v) => set({ subject_id: v })} />
                                    {exemptions ? (
                                        <>
                                            {form.enrollment_id === '' ? (
                                                <>
                                                    <RegistryListField label={g.common.specialization} editing value={form.department_id} display={display(opt(lookups.departments), form.department_id)} options={opt(lookups.departments)} onChange={(v) => set({ department_id: v })} />
                                                    <RegistryListField label={g.common.className} editing value={form.class_id} display={display(opt(lookups.classes), form.class_id)} options={opt(lookups.classes)} onChange={(v) => set({ class_id: v, section_id: '' })} />
                                                    <RegistryListField label={g.common.sectionName} editing value={form.section_id} display={display(opt(lookups.sections.filter((s) => String(s.class_id) === form.class_id)), form.section_id)} options={opt(lookups.sections.filter((s) => String(s.class_id) === form.class_id))} onChange={(v) => set({ section_id: v })} />
                                                </>
                                            ) : null}
                                            <RegistryListField label={d.method} editing required value={form.method} display={g.exemptionMethod[Number(form.method)]} options={[1, 2].map((m) => ({ value: String(m), label: g.exemptionMethod[m] }))} onChange={(v) => set({ method: v })} />
                                            {form.method === '2' ? <RegistryTextField label={d.score} editing dir="ltr" required value={form.score} onChange={(v) => set({ score: v })} /> : null}
                                        </>
                                    ) : (
                                        <>
                                            <RegistryListField label={d.type} editing required value={form.adjustment_type} display={g.adjustmentType[Number(form.adjustment_type)]} options={[1, 2, 3, 9].map((x) => ({ value: String(x), label: g.adjustmentType[x] }))} onChange={(v) => set({ adjustment_type: v })} />
                                            <RegistryTextField label={d.amount} editing dir="ltr" required value={form.amount} onChange={(v) => set({ amount: v })} />
                                            <RegistryTextField label={d.authority} editing value={form.authority} onChange={(v) => set({ authority: v })} />
                                        </>
                                    )}
                                    <RegistryTextField label={g.common.reason} editing required value={form.reason} onChange={(v) => set({ reason: v })} />
                                    <RegistryTextField label={g.common.reference} editing value={form.reference} onChange={(v) => set({ reference: v })} />
                                </>
                            ),
                        },
                    ]}
                />
            ) : null}

            {applying !== null ? (
                <GradingWindow
                    title={d.applyTitle}
                    confirmLabel={d.apply}
                    confirmDisabled={applying === ''}
                    onConfirm={() => gradingPost('/exams/adjustments/apply', { academic_year_id: yearId, section_id: Number(applying) }, { onSuccess: () => setApplying(null) })}
                    onClose={() => setApplying(null)}
                    sections={[
                        {
                            id: 'adjustments-apply',
                            title: d.applyHelp,
                            content: (
                                <RegistryListField
                                    label={g.common.section}
                                    editing
                                    required
                                    value={applying}
                                    display={lookups.sections.find((x) => String(x.id) === applying) ? `${lookups.sections.find((x) => String(x.id) === applying)?.class_name} — ${lookups.sections.find((x) => String(x.id) === applying)?.name}` : '—'}
                                    options={lookups.sections.map((x) => ({ value: String(x.id), label: `${x.class_name} — ${x.name}` }))}
                                    onChange={setApplying}
                                />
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
                            gradingPost(`/exams/${kind}/${row.id}/decide`, { decision: deciding.decision, note: deciding.note || null }, i === deciding.rows.length - 1 ? { onSuccess: () => setDeciding(null) } : {}),
                        );
                    }}
                    onClose={() => setDeciding(null)}
                    sections={[{ id: `${kind}-decide`, title: g.common.note, content: <RegistryTextField label={g.common.note} editing value={deciding.note} onChange={(v) => setDeciding({ ...deciding, note: v })} /> }]}
                />
            ) : null}
        </GradingPage>
    );
}
