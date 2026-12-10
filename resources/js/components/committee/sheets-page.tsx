import { router } from '@inertiajs/react';
import { BadgeCheck, BellRing, ClipboardCheck, ClipboardX, FolderOpen, Inbox, Lock, Undo2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import { AttendanceTable, AttendanceWindow, selectionGroup, useAttendanceSearch, useAttendanceSelection, useRowViewer, type AttendanceColumn } from '@/components/attendance/attendance-chrome';
import { choiceGroup, statusGroup, type PanelGroup } from '@/components/grading/grading-chrome';
import { RegistryListField, RegistryTextField } from '@/components/organization/registry-sheet';
import { SHEET_TONE, committeePost, idsParam, useCommitteeAbility, useCommitteeSections, visitWith, type CommitteeRow, type Lookups, type SheetRow } from '@/components/committee/committee-chrome';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import { SystemModulePage, useSystemModuleRibbon } from '@/components/sis/system-module-page';
import { t } from '@/i18n';

export type SheetFilters = { status?: number[] | null; subject_id?: number[] | null; class_id?: number[] | null; teacher_id?: number[] | null; flag?: number[] | null; search?: string | null };
export type SheetsProps = {
    filters: SheetFilters;
    sheets: SheetRow[];
    paging: { page: number; perPage: number; total: number; lastPage: number };
    committees: CommitteeRow[];
    lookups: Lookups;
};

/** A new idempotency key for «نظام الدرجات»'s bulk step (its own header). */
const gradingKey = () => (typeof crypto !== 'undefined' && 'randomUUID' in crypto ? `committee-${crypto.randomUUID()}` : `committee-${Date.now()}`);

/**
 * «متابعة الإدخال» (mode monitor) and «التدقيق والاعتماد» (mode review): every gradebook sheet of the year with its
 * teachers, entered marks and their share, covering deadline and lateness, and the committee's latest audit. Review
 * records the audit and decides through «نظام الدرجات»'s own bulk step (approve / return / lock, its rules and history).
 */
export function SheetsPage({ mode, filters, sheets, paging, committees, lookups }: SheetsProps & { mode: 'monitor' | 'review' }) {
    const c = t().committee;
    const col = c.cols;
    const k = c.commands;
    const f = c.form;
    const path = mode === 'monitor' ? '/committee/monitor' : '/committee/review';
    const sections = useCommitteeSections();
    const canAudit = useCommitteeAbility('audit');
    const canDecide = useCommitteeAbility('finalize') && (useCommitteeAbility('approve') || useCommitteeAbility('return'));
    const canNotify = useCommitteeAbility('notify');
    const go = (next: Record<string, unknown>) => visitWith(path, filters as Record<string, unknown>, { page: null, ...next });

    const columns: AttendanceColumn<SheetRow>[] = [
        { id: 'teachers', className: 'sis-col-tint--identity', header: col.teachers, kind: 'name', cell: (r) => r.teachers ?? c.none },
        { id: 'subject', className: 'sis-col-tint--access', header: col.subject, kind: 'text', cell: (r) => r.subject },
        { id: 'class', className: 'sis-col-tint--link', header: col.className, kind: 'text', cell: (r) => r.class_name },
        { id: 'section', className: 'sis-col-tint--link', header: col.section, kind: 'text', cell: (r) => r.section },
        { id: 'period', className: 'sis-col-tint--access', header: col.period, kind: 'text', cell: (r) => r.item },
        { id: 'students', className: 'sis-col-tint--count', header: col.students, kind: 'num', cell: (r) => <span dir="ltr">{r.students}</span>, sort: (r) => r.students },
        { id: 'entered', className: 'sis-col-tint--count', header: col.entered, kind: 'num', cell: (r) => <span dir="ltr">{`${r.entered} / ${r.expected}`}</span>, sort: (r) => r.entered },
        { id: 'percent', header: col.percent, kind: 'status', tone: (r) => (r.percent >= 100 ? 1 : r.percent >= 50 ? 3 : 2), cell: (r) => <span dir="ltr">{r.percent}%</span>, sort: (r) => r.percent },
        { id: 'status', header: col.sheetStatus, kind: 'status', tone: (r) => SHEET_TONE[r.status], cell: (r) => c.sheetStatus[r.status] },
        { id: 'closes', className: 'sis-col-tint--time', header: col.closes, kind: 'text', cell: (r) => <span dir="ltr">{r.closes_at ?? c.none}</span> },
        { id: 'late', header: col.late, kind: 'status', tone: (r) => (r.late ? 2 : 0), cell: (r) => (r.late ? c.lateYes : c.none) },
        { id: 'audit', header: col.audit, kind: 'status', tone: (r) => (r.audit === null ? 0 : r.audit.verdict === 1 ? 1 : 2), cell: (r) => (r.audit === null ? c.none : c.verdict[r.audit.verdict]) },
        { id: 'auditNote', className: 'sis-col-tint--contact', header: col.auditNote, kind: 'text', cell: (r) => r.audit?.note ?? r.last_note ?? c.none },
        { id: 'updated', className: 'sis-col-tint--time', header: col.updated, kind: 'text', cell: (r) => <span dir="ltr">{r.updated_at}</span> },
    ];
    const selection = useAttendanceSelection(sheets, (r) => r.id, `committee-${mode}`);
    const viewer = useRowViewer(columns, (r) => `${r.subject} — ${r.class_name} ${r.section}`);
    const targets = selection.targets;
    const ids = targets.map((r) => r.id);
    const one = targets.length === 1 ? targets[0] : null;

    const [audit, setAudit] = useState<{ verdict: string; note: string; committee: string } | null>(null);
    const [decision, setDecision] = useState<{ target: number; note: string } | null>(null);
    const openGradebook = (r: SheetRow) => router.visit(`/exams/gradebook?section_id=${r.section_id}&subject_id=${r.subject_id}&period_id=${r.item_id}`);

    const edit = useMemo(
        (): PageRibbonGroup[] => [
            selectionGroup(`committee-${mode}-sel`, targets, viewer.open, null, {
                extra: [{ id: `committee-${mode}-open`, label: k.openGradebook, icon: FolderOpen, iconTone: 'ok', disabled: one === null, onSelect: () => one && openGradebook(one) }],
            }),
            ...(mode === 'review'
                ? [
                      {
                          id: 'committee-review-audit',
                          label: k.auditGroup,
                          commands: [
                              { id: 'committee-audit-ok', label: k.auditOk, icon: ClipboardCheck, iconTone: 'ok' as const, disabled: !canAudit || ids.length === 0, onSelect: () => setAudit({ verdict: '1', note: '', committee: '' }) },
                              { id: 'committee-audit-fix', label: k.auditFix, icon: ClipboardX, iconTone: 'danger' as const, disabled: !canAudit || ids.length === 0, onSelect: () => setAudit({ verdict: '2', note: '', committee: '' }) },
                          ],
                      },
                      {
                          id: 'committee-review-decision',
                          label: k.decisionGroup,
                          commands: [
                              { id: 'committee-take', label: k.take, icon: Inbox, iconTone: 'amber' as const, disabled: !canDecide || ids.length === 0, onSelect: () => setDecision({ target: 3, note: '' }) },
                              { id: 'committee-approve', label: k.approve, icon: BadgeCheck, iconTone: 'ok' as const, disabled: !canDecide || ids.length === 0, onSelect: () => setDecision({ target: 4, note: '' }) },
                              { id: 'committee-return', label: k.returnSheet, icon: Undo2, iconTone: 'rose' as const, disabled: !canDecide || ids.length === 0, onSelect: () => setDecision({ target: 1, note: '' }) },
                              { id: 'committee-lock', label: k.lock, icon: Lock, iconTone: 'steel' as const, disabled: !canDecide || ids.length === 0, onSelect: () => setDecision({ target: 5, note: '' }) },
                          ],
                      },
                  ]
                : []),
            {
                id: `committee-${mode}-notify`,
                label: k.noticeGroup,
                commands: [{ id: `committee-${mode}-notify-late`, label: k.notifyLate, icon: BellRing, iconTone: 'rose', disabled: !canNotify, onSelect: () => router.visit('/committee/notices?late=1') }],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [targets, canAudit, canDecide, canNotify, mode],
    );
    useSystemModuleRibbon(`committee-${mode}`, c.title, sections, mode, { edit });
    useAttendanceSearch(filters.search ?? '', c.search, (q) => go({ search: q }));

    const panel: PanelGroup[] = [
        { ...statusGroup(c.filters.flag, c.flag, [1, 2, 3, 4], filters.flag ?? [], (v) => go({ flag: idsParam(v) })), id: 'flag', icon: BellRing, tone: 'rose' },
        statusGroup(c.filters.status, c.sheetStatus, [1, 2, 3, 4, 5], filters.status ?? [], (v) => go({ status: idsParam(v) })),
        choiceGroup('class', c.filters.className, FolderOpen, 'sky', lookups.classes.map((x) => ({ value: String(x.id), label: x.name })), (filters.class_id ?? []).map(String), (v) => go({ class_id: idsParam(v.map(Number)) })),
        choiceGroup('subject', c.filters.subject, ClipboardCheck, 'education', lookups.subjects.map((x) => ({ value: String(x.id), label: x.name })), (filters.subject_id ?? []).map(String), (v) => go({ subject_id: idsParam(v.map(Number)) })),
        choiceGroup('teacher', c.filters.teacher, Inbox, 'forest', lookups.teachers.map((x) => ({ value: String(x.id), label: x.name })), (filters.teacher_id ?? []).map(String), (v) => go({ teacher_id: idsParam(v.map(Number)) })),
    ];
    const committeeOptions = [{ value: '', label: f.noCommittee }, ...committees.filter((x) => x.status === 1).map((x) => ({ value: String(x.id), label: x.name }))];
    const decisionTitle = decision === null ? '' : { 1: k.returnSheet, 3: k.take, 4: k.approve, 5: k.lock }[decision.target] ?? '';

    return (
        <SystemModulePage title={c.sections[mode]} homeHref="/committee" label={c.title} sections={sections} current={mode} panel={panel}>
            <AttendanceTable
                caption={c.sections[mode]}
                storageKey={`committee-${mode}`}
                rows={sheets}
                rowKey={(r) => r.id}
                columns={columns}
                emptyText={c.noSheets}
                selection={selection}
                onOpen={openGradebook}
                rowClassName={(r) => (r.late ? 'sis-committee-row--late' : undefined)}
                fit={false}
                server={{ ...paging, onPage: (page, perPage) => go({ page, per_page: perPage }) }}
            />
            {viewer.element}

            {audit !== null ? (
                <AttendanceWindow
                    title={`${f.auditTitle} (${ids.length})`}
                    confirmLabel={f.save}
                    danger={audit.verdict === '2'}
                    confirmDisabled={audit.verdict === '2' && audit.note.trim().length < 3}
                    onConfirm={() =>
                        committeePost('/committee/audits', { sheet_ids: ids, verdict: Number(audit.verdict), note: audit.note || null, committee_id: audit.committee === '' ? null : Number(audit.committee) }, () => setAudit(null))
                    }
                    onClose={() => setAudit(null)}
                    sections={[
                        {
                            id: 'committee-audit-form',
                            title: f.auditTitle,
                            content: (
                                <>
                                    <RegistryListField label={f.verdict} editing required value={audit.verdict} display={c.verdict[Number(audit.verdict)]} options={[1, 2].map((v) => ({ value: String(v), label: c.verdict[v] }))} onChange={(v) => setAudit({ ...audit, verdict: v })} />
                                    <RegistryListField label={f.committee} editing value={audit.committee} display={committeeOptions.find((o) => o.value === audit.committee)?.label ?? f.noCommittee} options={committeeOptions} onChange={(v) => setAudit({ ...audit, committee: v })} />
                                    <RegistryTextField label={f.auditNote} editing required={audit.verdict === '2'} fieldClassName="sis-branches-field--wide" value={audit.note} onChange={(v) => setAudit({ ...audit, note: v })} />
                                </>
                            ),
                        },
                    ]}
                />
            ) : null}

            {decision !== null ? (
                <AttendanceWindow
                    title={`${decisionTitle} (${ids.length})`}
                    confirmLabel={decisionTitle}
                    danger={decision.target === 1}
                    confirmDisabled={decision.target === 1 && decision.note.trim().length < 3}
                    onConfirm={() =>
                        router.post('/exams/review/apply', { sheet_ids: ids, target: decision.target, note: decision.note || null } as never, {
                            preserveScroll: true,
                            preserveState: true,
                            headers: { 'X-Idempotency-Key': gradingKey() },
                            onSuccess: () => setDecision(null),
                        })
                    }
                    onClose={() => setDecision(null)}
                    sections={[
                        {
                            id: 'committee-decision-form',
                            title: decision.target === 1 ? f.returnHint : f.decisionTitle,
                            content: <RegistryTextField label={f.decisionNote} editing required={decision.target === 1} fieldClassName="sis-branches-field--wide" value={decision.note} onChange={(v) => setDecision({ ...decision, note: v })} />,
                        },
                    ]}
                />
            ) : null}
        </SystemModulePage>
    );
}
