import { forwardRef, useRef, type ReactNode } from 'react';
import AppLogo from '@/components/app-logo';
import { FormattedMark } from '@/components/grading/grading-chrome';
import { useResizableTableColumns } from '@/hooks/use-resizable-table-columns';
import { t } from '@/i18n';

export type FinalStudentResult = {
    result: {
        student: {
            enrollment_id: number;
            full_name: string;
            student_code: string | null;
            branch_name: string | null;
            department_name: string | null;
            class_name: string;
            section_name: string;
            year_name: string | null;
            school_name: string | null;
            serial: number | null;
            section_size: number;
        };
        subjects: Array<{
            subject_id: number;
            subject_name: string;
            teachers: string[];
            raw_score: string | null;
            adjustment_total: string | null;
            final_score: string | null;
            max_score: string;
            pass_score: string;
            status: number;
        }>;
        summary: {
            subjects: number;
            total: string | null;
            average: string | null;
            passed: number;
            section_rank: number | null;
            section_ranked: number;
            class_rank: number | null;
            class_ranked: number;
        };
        exemptions: {
            individual: ExemptionRow[];
            general: ExemptionRow[];
        };
    };
    details: {
        verdict: number;
        failed: Array<{ subject_id: number; subject_name: string; final_score: string | null; max_score: string }>;
        approvers: Record<number, string[]>;
        approver_names: string[];
        decisions: Array<{
            id: number;
            subject_name: string;
            adjustment_type: number;
            amount: string;
            status: number;
            reason: string;
            reference: string | null;
            authority: string | null;
            requested_name: string | null;
            decided_name: string | null;
            decided_at: string | null;
            applied: boolean;
        }>;
    };
};
type ExemptionRow = { id: number; subject_name: string; level: string; method: number; score: string | null; reason: string | null; reference: string | null; applied: boolean };

const INCOMPLETE = 4;
/** The verdict's colour = a subject state's colour (ناجح green, مكمل steel bold, راسب red, غير مكتمل pale). */
const VERDICT_STATUS: Record<number, number> = { 1: 1, 2: 3, 3: 2, 4: 4 };
const LTR = ({ children }: { children: ReactNode }) => <span dir="ltr">{children}</span>;
const dash = (v: string | number | null | undefined) => (v === null || v === undefined || v === '' ? '—' : v);
const isZero = (v: string | null) => v === null || Number(v) === 0;
const signed = (v: string) => (Number(v) > 0 ? `+${v}` : v);
const years = (v: string | null) => (v ? v.replace(/^السنة الدراسية\s*/, '') : null);

/** A result table whose columns are resized as in the system's tables (the same as «نتيجة الطالب»). */
function SheetTable({ id, signature, narrow = false, children }: { id: string; signature: string; narrow?: boolean; children: ReactNode }) {
    const ref = useRef<HTMLTableElement | null>(null);
    useResizableTableColumns(ref, { storageKey: `final-student.${id}`, columnSignature: signature });

    return (
        <table ref={ref} className={`sis-student-result__table${narrow ? ' sis-student-result__table--narrow' : ''}`}>
            {children}
        </table>
    );
}

/** Prints the result sheet alone (not the page around it), with the page's own styles, from a hidden frame. */
export function printStudentSheet(sheet: HTMLElement | null, title: string): void {
    if (sheet === null) {
        return;
    }
    const frame = document.createElement('iframe');
    frame.setAttribute('aria-hidden', 'true');
    frame.style.cssText = 'position:fixed;inset-inline-end:0;bottom:0;width:0;height:0;border:0;visibility:hidden';
    document.body.appendChild(frame);
    const doc = frame.contentDocument;
    const win = frame.contentWindow;
    if (doc === null || win === null) {
        frame.remove();

        return;
    }
    const styles = Array.from(document.querySelectorAll('link[rel="stylesheet"], style'))
        .map((node) => node.outerHTML)
        .join('');
    doc.open();
    doc.write(`<!doctype html><html dir="rtl" lang="ar"><head><meta charset="utf-8">${styles}</head><body class="sis-student-result-print">${sheet.outerHTML}</body></html>`);
    doc.close();
    doc.title = title;
    let done = false;
    const go = () => {
        if (done) {
            return;
        }
        done = true;
        win.focus();
        win.print();
        window.setTimeout(() => frame.remove(), 1500);
    };
    frame.addEventListener('load', go);
    window.setTimeout(go, 900);
}

/**
 * «النتائج النهائية ومعالجتها» › a student opened by a double-click (owner's request, 2026-12-08 — DEC-078): the
 * student's final result in this page, in the order and look of «نتيجة الطالب» (the same sheet classes), with what the
 * table shows — before the decision, the decision, the approver («المدقق»), the verdict, the subjects to resit or
 * failed with their marks — and every decision's details. Read only; the server builds every value.
 */
export const FinalStudentSheet = forwardRef<HTMLElement, { data: FinalStudentResult }>(function FinalStudentSheet({ data }, ref) {
    const g = t().grading;
    const sr = t().studentResult;
    const f = g.final.student;
    const { student, subjects, summary, exemptions } = data.result;
    const { details } = data;
    const yearText = years(student.year_name);
    const ofText = (n: number | null, of: number, none: string) => (n === null ? none : `${n} ${sr.student.of} ${of}`);
    const status = (s: number) => <span className={`sis-student-result__status--${s}`}>{g.resultStatus[s] ?? '—'}</span>;
    const missing = subjects.some((s) => s.status === INCOMPLETE || s.final_score === null);
    const passes = [...new Set(subjects.map((s) => `${Number(s.pass_score)}/${Number(s.max_score)}`))];
    const passNote = passes.length === 1 ? sr.notes.passOne.replace(':pass', passes[0].split('/')[0]).replace(':max', passes[0].split('/')[1]) : sr.notes.passMany;
    const decided = subjects.filter((s) => !isZero(s.adjustment_total));
    const bySubject = new Map(subjects.map((s) => [s.subject_name, s]));
    const exempted = [
        ...exemptions.individual.map((x) => ({ ...x, kind: sr.exemptions.kind.individual })),
        ...exemptions.general.map((x) => ({ ...x, kind: `${sr.exemptions.kind.general} (${sr.exemptions.levels[x.level] ?? x.level})` })),
    ];
    const stats: Array<[string, ReactNode]> = [
        [f.verdict, <span className={`sis-student-result__status--${VERDICT_STATUS[details.verdict] ?? 4}`}>{g.final.verdicts[details.verdict]}</span>],
        [sr.summary.total, <LTR>{dash(summary.total)}</LTR>],
        [sr.summary.average, <LTR>{summary.average === null ? '—' : `${summary.average}%`}</LTR>],
        [sr.summary.sectionRank, ofText(summary.section_rank, summary.section_ranked, sr.summary.notRanked)],
        [sr.summary.classRank, ofText(summary.class_rank, summary.class_ranked, sr.summary.notRanked)],
        [sr.summary.subjects, <LTR>{summary.subjects}</LTR>],
        [sr.summary.passed, <LTR>{summary.passed}</LTR>],
        [f.failedCount, <LTR>{details.failed.length}</LTR>],
        [f.failed, details.failed.length === 0 ? sr.summary.noFailed : details.failed.map((x) => `${x.subject_name} (${x.final_score ?? '—'})`).join('، ')],
        [f.approver, details.approver_names.length === 0 ? '—' : details.approver_names.join('، ')],
    ];

    return (
        <div className="sis-student-result sis-grading-smooth" dir="rtl" lang="ar">
            <article ref={ref} className="sis-student-result__sheet">
                <header className="sis-student-result__head">
                    <div className="sis-student-result__brand">
                        <AppLogo tone="on-light" />
                        <span>{dash(student.school_name)}</span>
                    </div>
                    <h1 className="sis-student-result__title">
                        {sr.title}
                        <span className="sis-student-result__subtitle">
                            {sr.final}
                            {yearText ? (
                                <>
                                    {' — '}
                                    <LTR>{yearText}</LTR>
                                </>
                            ) : null}
                        </span>
                    </h1>
                </header>

                <dl className="sis-student-result__info">
                    <div>
                        <dt>{sr.student.serial}</dt>
                        <dd>{ofText(student.serial, student.section_size, '—')}</dd>
                    </div>
                    <div>
                        <dt>{sr.student.name}</dt>
                        <dd>{student.full_name}</dd>
                    </div>
                    <div>
                        <dt>{sr.student.code}</dt>
                        <dd>
                            <LTR>{dash(student.student_code)}</LTR>
                        </dd>
                    </div>
                </dl>
                <dl className="sis-student-result__info">
                    <div>
                        <dt>{sr.student.branch}</dt>
                        <dd>{dash(student.branch_name)}</dd>
                    </div>
                    <div>
                        <dt>{sr.student.specialization}</dt>
                        <dd>{dash(student.department_name)}</dd>
                    </div>
                    <div>
                        <dt>{sr.student.className}</dt>
                        <dd>{student.class_name}</dd>
                    </div>
                    <div>
                        <dt>{sr.student.section}</dt>
                        <dd>
                            <LTR>{student.section_name}</LTR>
                        </dd>
                    </div>
                </dl>

                <div className="sis-student-result__scroll">
                    <SheetTable id="marks" signature="8">
                        <thead>
                            <tr>
                                <th>{sr.subjects.index}</th>
                                <th className="is-text">{sr.subjects.subject}</th>
                                <th>{f.before}</th>
                                <th>{f.decision}</th>
                                <th>{sr.subjects.mark}</th>
                                <th>{sr.subjects.status}</th>
                                <th className="is-text">{sr.subjects.teacher}</th>
                                <th className="is-text">{f.approver}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {subjects.length === 0 ? (
                                <tr>
                                    <td colSpan={8}>{sr.empty}</td>
                                </tr>
                            ) : (
                                subjects.map((s, i) => (
                                    <tr key={s.subject_id}>
                                        <td>
                                            <LTR>{i + 1}</LTR>
                                        </td>
                                        <td className="is-text">{s.subject_name}</td>
                                        <td>{s.raw_score === null ? '' : <FormattedMark value={s.raw_score} max={s.max_score} />}</td>
                                        <td>{isZero(s.adjustment_total) ? '—' : <LTR>{signed(s.adjustment_total as string)}</LTR>}</td>
                                        <td>{s.final_score === null ? '' : <FormattedMark value={s.final_score} max={s.max_score} />}</td>
                                        <td>{s.status === INCOMPLETE ? sr.notes.notEntered : status(s.status)}</td>
                                        <td className="is-text">{s.teachers.length === 0 ? sr.subjects.noTeacher : s.teachers.join('، ')}</td>
                                        <td className="is-text">{(details.approvers[s.subject_id] ?? []).join('، ') || '—'}</td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </SheetTable>
                </div>

                <div className="sis-student-result__notes">
                    {missing ? <strong>{sr.notes.missing}</strong> : null}
                    <p>{passNote}</p>
                </div>

                <section className="sis-student-result__part">
                    <h2>{sr.summary.caption}</h2>
                    <div className="sis-student-result__scroll">
                        <SheetTable id="stats" signature="2" narrow>
                            <thead>
                                <tr>
                                    <th className="is-text">{sr.parts.item}</th>
                                    <th>{sr.parts.value}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {stats.map(([label, value]) => (
                                    <tr key={label}>
                                        <td className="is-text is-label">{label}</td>
                                        <td className="is-text">{value}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </SheetTable>
                    </div>
                </section>

                <section className="sis-student-result__part">
                    <h2>{sr.decisions.caption}</h2>
                    {decided.length === 0 ? (
                        <p className="sis-student-result__empty">{sr.decisions.none}</p>
                    ) : (
                        <div className="sis-student-result__scroll">
                            <SheetTable id="decisions" signature="5">
                                <thead>
                                    <tr>
                                        <th className="is-text">{sr.subjects.subject}</th>
                                        <th>{sr.decisions.before}</th>
                                        <th>{sr.decisions.amount}</th>
                                        <th>{sr.decisions.after}</th>
                                        <th>{sr.subjects.status}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {decided.map((s) => (
                                        <tr key={s.subject_id}>
                                            <td className="is-text">{s.subject_name}</td>
                                            <td>
                                                <FormattedMark value={s.raw_score} max={s.max_score} />
                                            </td>
                                            <td>
                                                <LTR>{signed(s.adjustment_total as string)}</LTR>
                                            </td>
                                            <td>
                                                <FormattedMark value={s.final_score} max={s.max_score} />
                                            </td>
                                            <td>{status(s.status)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </SheetTable>
                        </div>
                    )}
                </section>

                <section className="sis-student-result__part">
                    <h2>{f.details}</h2>
                    {details.decisions.length === 0 ? (
                        <p className="sis-student-result__empty">{f.detailsNone}</p>
                    ) : (
                        <div className="sis-student-result__scroll">
                            <SheetTable id="decision-details" signature="11">
                                <thead>
                                    <tr>
                                        <th className="is-text">{sr.subjects.subject}</th>
                                        <th>{f.type}</th>
                                        <th>{sr.decisions.amount}</th>
                                        <th>{f.state}</th>
                                        <th>{f.inResult}</th>
                                        <th className="is-text">{f.reason}</th>
                                        <th className="is-text">{f.reference}</th>
                                        <th className="is-text">{f.authority}</th>
                                        <th className="is-text">{f.requestedBy}</th>
                                        <th className="is-text">{f.decidedBy}</th>
                                        <th>{f.decidedAt}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {details.decisions.map((x) => (
                                        <tr key={x.id}>
                                            <td className="is-text">{x.subject_name}</td>
                                            <td>{g.adjustmentType[x.adjustment_type] ?? '—'}</td>
                                            <td>
                                                <LTR>{signed(x.amount)}</LTR>
                                            </td>
                                            <td>{g.decisionStatus[x.status] ?? '—'}</td>
                                            <td>{x.applied ? f.yes : f.no}</td>
                                            <td className="is-text">{x.reason}</td>
                                            <td className="is-text">{dash(x.reference)}</td>
                                            <td className="is-text">{dash(x.authority)}</td>
                                            <td className="is-text">{x.requested_name ?? f.automatic}</td>
                                            <td className="is-text">{dash(x.decided_name)}</td>
                                            <td>
                                                <LTR>{x.decided_at ? x.decided_at.slice(0, 16) : '—'}</LTR>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </SheetTable>
                        </div>
                    )}
                </section>

                <section className="sis-student-result__part">
                    <h2>{sr.exemptions.caption}</h2>
                    {exempted.length === 0 ? (
                        <p className="sis-student-result__empty">{sr.exemptions.none}</p>
                    ) : (
                        <div className="sis-student-result__scroll">
                            <SheetTable id="exemptions" signature="7">
                                <thead>
                                    <tr>
                                        <th className="is-text">{sr.subjects.subject}</th>
                                        <th>{sr.exemptions.type}</th>
                                        <th>{sr.exemptions.method}</th>
                                        <th>{sr.decisions.before}</th>
                                        <th>{sr.decisions.after}</th>
                                        <th>{sr.exemptions.applied}</th>
                                        <th className="is-text">{sr.exemptions.reason}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {exempted.map((x) => {
                                        const s = bySubject.get(x.subject_name) ?? null;

                                        return (
                                            <tr key={x.id}>
                                                <td className="is-text">{x.subject_name}</td>
                                                <td>{x.kind}</td>
                                                <td>{sr.exemptions.methods[x.method] ?? '—'}</td>
                                                <td>{s ? <FormattedMark value={s.raw_score} max={s.max_score} /> : '—'}</td>
                                                <td>{!x.applied || s === null ? '—' : s.final_score === null ? sr.exemptions.excluded : <FormattedMark value={s.final_score} max={s.max_score} />}</td>
                                                <td>{x.applied ? sr.exemptions.appliedYes : sr.exemptions.appliedNo}</td>
                                                <td className="is-text">{[x.reason, x.reference].filter(Boolean).join(' — ') || '—'}</td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </SheetTable>
                        </div>
                    )}
                </section>
            </article>
        </div>
    );
});
