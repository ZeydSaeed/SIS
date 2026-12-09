import { forwardRef, type ReactNode } from 'react';
import AppLogo from '@/components/app-logo';
import { FormattedMark, markText } from '@/components/grading/grading-chrome';
import { t } from '@/i18n';

type Summary = {
    subjects: number;
    total: string | null;
    average: string | null;
    passed: number;
    failed: Array<{ subject_id: number; subject_name: string; final_score: string | null }>;
    section_rank: number | null;
    section_ranked: number;
    class_rank: number | null;
    class_ranked: number;
};
type View = { key: string; label: string | null; path: string | null; summary: Summary };
type ExemptionRow = { id: number; subject_name: string; level: string; method: number; score: string | null; reason: string | null; reference: string | null; applied: boolean };

export type FinalStudentResult = {
    result: {
        student: {
            enrollment_id: number;
            student_id: number;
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
        /** The scheme's periods (key = title path), as on «نتيجة الطالب». */
        periods: Array<{ key: string; label: string; path: string; level: number }>;
        views: View[];
        subjects: Array<{
            subject_id: number;
            subject_name: string;
            plan_name: string | null;
            teachers: string[];
            marks: Array<{ score: string | null; max: string; status: number }>;
            raw_score: string | null;
            adjustment_total: string | null;
            final_score: string | null;
            max_score: string;
            pass_score: string;
            status: number;
        }>;
        exemptions: { individual: ExemptionRow[]; general: ExemptionRow[] };
    };
    details: {
        verdict: number;
        /** DEC-080: «إعفاء عام». */
        general_exemption?: boolean;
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
    profile: {
        student_id: number;
        attendance: {
            present: number;
            absent: number;
            late: number;
            excused: number;
            left_early: number;
            last_absence: string | null;
            decided: number;
            attendance_rate: number | null;
            absence_rate: number | null;
        };
        subjects: Array<{ subject_name: string; absent: number; excused: number; late: number; decided: number }>;
        recent: Array<{ date: string; subject_name: string | null; status: number; minutes_late: number | null; notes: string | null }>;
        alerts: Array<{ rule_code: string; severity: number; status: number; period_start: string; period_end: string; metric: string; threshold: string }>;
        open_alerts: number;
        excuses: Array<{ date_from: string; date_to: string; excuse_type: number; status: number; reason: string }>;
        guardians: Array<{ full_name: string; phone: string | null; email: string | null; occupation: string | null; is_primary: boolean; is_emergency_contact: boolean }>;
    };
};

/** The parts of an opened result (side panel «إظهار المعلومات» and «أعمدة الجدول»); a hidden part is not printed. */
/** The header in detail (owner's request, 2026-12-08): each item of it shown or hidden on its own. */
export const RESULT_HEAD = ['logo', 'school', 'title', 'period-title', 'year', 'serial', 'name', 'code', 'branch', 'department', 'class', 'section', 'verdict-line'] as const;
export const RESULT_PARTS = ['table', 'notes', 'stats', 'decisions', 'decision-details', 'exemptions', 'attendance', 'subject-absences', 'recent', 'alerts', 'excuses', 'guardians'] as const;
export const RESULT_COLUMNS = ['col-before', 'col-decision', 'col-mark', 'col-status', 'col-teacher', 'col-approver'] as const;
export type ResultPart = (typeof RESULT_HEAD)[number] | (typeof RESULT_PARTS)[number] | (typeof RESULT_COLUMNS)[number];
export const FINAL_VIEW = 'final';

const INCOMPLETE = 4;
/** The verdict's colour = a subject state's colour (ناجح green, مكمل steel bold, راسب red, غير مكتمل pale). */
const VERDICT_STATUS: Record<number, number> = { 1: 1, 2: 3, 3: 2, 4: 4 };
const LTR = ({ children }: { children: ReactNode }) => <span dir="ltr">{children}</span>;
const dash = (v: string | number | null | undefined) => (v === null || v === undefined || v === '' ? '—' : v);
const isZero = (v: string | null) => v === null || Number(v) === 0;
const signed = (v: string) => (Number(v) > 0 ? `+${markText(v)}` : markText(v));
const years = (v: string | null) => (v ? v.replace(/^السنة الدراسية\s*/, '') : null);
const percent = (v: number | null) => (v === null ? '—' : `${v}%`);

/** A result table whose columns fit their text (owner's request, 2026-12-08): no stored widths, nothing cut. */
function SheetTable({ narrow = false, children }: { narrow?: boolean; children: ReactNode }) {
    return <table className={`sis-student-result__table sis-student-result__table--fit${narrow ? ' sis-student-result__table--narrow' : ''}`}>{children}</table>;
}

function Part({ title, link, children }: { title: string; link?: { href: string; label: string }; children: ReactNode }) {
    return (
        <section className="sis-student-result__part">
            <h2>
                {title}
                {link ? (
                    <>
                        {' — '}
                        <a href={link.href} className="sis-student-result__link">
                            {link.label}
                        </a>
                    </>
                ) : null}
            </h2>
            {children}
        </section>
    );
}

/** Prints the result sheet alone (not the page around it), with the page's own styles, from a hidden frame. */
export function printStudentSheet(sheet: HTMLElement | null, title: string, landscape = false): void {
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
    const page = landscape ? '<style>@page { size: A4 landscape; margin: 10mm; }</style>' : '';
    doc.open();
    doc.write(`<!doctype html><html dir="rtl" lang="ar"><head><meta charset="utf-8">${styles}${page}</head><body class="sis-student-result-print">${sheet.outerHTML}</body></html>`);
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
 * «النتائج النهائية للطلاب» › a student opened by a double-click (owner's requests, 2026-12-08): the student's result in
 * this page, in the order and look of «نتيجة الطالب» — the chosen views (the final result and / or the scheme's
 * periods, one mark column each), what the final table shows (before the decision, the decision, the approver, the
 * verdict, the subjects to resit), every decision's details, and from «الحضور والغياب» the attendance, the absences
 * per subject, the latest absences and notes, the alerts, the excuses and the guardians. Every part can be hidden;
 * the columns fit their text. Read only; the server builds every value.
 */
export const FinalStudentSheet = forwardRef<HTMLElement, { data: FinalStudentResult; hidden: ResultPart[]; hiddenSubjects: number[] }>(function FinalStudentSheet(
    { data, hidden, hiddenSubjects },
    ref,
) {
    const g = t().grading;
    const sr = t().studentResult;
    const f = g.final.student;
    const at = t().attendanceSystem;
    const { student, views, exemptions } = data.result;
    const { details, profile } = data;
    // «إظهار المواد» in the side panel: every subject unless the user hides it.
    const subjects = data.result.subjects.filter((s) => !hiddenSubjects.includes(s.subject_id));
    const shown = (part: ResultPart) => !hidden.includes(part);
    const yearText = years(student.year_name);
    const ofText = (n: number | null, of: number, none: string) => (n === null ? none : `${n} ${sr.student.of} ${of}`);
    const status = (s: number) => <span className={`sis-student-result__status--${s}`}>{g.resultStatus[s] ?? '—'}</span>;
    const viewTitle = (v: View) => (v.path === null ? sr.final : v.path.split(' › ').slice(-2).join(' › '));
    const many = views.length > 1;
    const missing = subjects.some((s) => s.marks.some((m) => m.status === INCOMPLETE || m.score === null));
    const passes = [...new Set(subjects.map((s) => `${Number(s.pass_score)}/${Number(s.max_score)}`))];
    const passNote = passes.length === 1 ? sr.notes.passOne.replace(':pass', passes[0].split('/')[0]).replace(':max', passes[0].split('/')[1]) : sr.notes.passMany;
    const decided = subjects.filter((s) => !isZero(s.adjustment_total));
    const bySubject = new Map(subjects.map((s) => [s.subject_name, s]));
    const exempted = [
        ...exemptions.individual.map((x) => ({ ...x, kind: sr.exemptions.kind.individual })),
        ...exemptions.general.map((x) => ({ ...x, kind: `${sr.exemptions.kind.general} (${sr.exemptions.levels[x.level] ?? x.level})` })),
    ];
    // The marks table as «سجل الدرجات» lays it out (owner's request, 2026-12-08): the periods in the scheme's order under
    // their headings (a heading over its periods), then «النتيجة النهائية» last — the only mark the decision applies to,
    // so before the decision, the decision, the mark and the state are its columns; a period shows its own mark only.
    const finalView = views.find((v) => v.key === FINAL_VIEW) ?? null;
    const periodViews = views.filter((v) => v.key !== FINAL_VIEW);
    const ordered = finalView === null ? periodViews : [...periodViews, finalView];
    const markOf = (s: (typeof subjects)[number], v: View) => s.marks[views.indexOf(v)];
    const parentOf = (v: View): string | null => {
        const parts = (v.path ?? '').split(' › ');

        return parts.length > 1 ? parts.slice(0, -1).join(' › ') : null;
    };
    const groups: Array<{ key: string; label: string | null; views: View[] }> = [];
    periodViews.forEach((v) => {
        const parent = parentOf(v);
        const last = groups[groups.length - 1];
        if (parent !== null && last !== undefined && last.label === parent) {
            last.views.push(v);
        } else {
            groups.push({ key: parent ?? `own:${v.key}`, label: parent, views: [v] });
        }
    });
    const finalCols = finalView === null ? [] : (['col-before', 'col-decision', 'col-mark', 'col-status'] as const).filter((c) => shown(c));
    const finalLabel: Record<(typeof finalCols)[number], string> = { 'col-before': f.before, 'col-decision': f.decision, 'col-mark': sr.subjects.mark, 'col-status': sr.subjects.status };
    const twoRows = groups.some((g) => g.label !== null) || finalCols.length > 0;
    const span = twoRows ? 2 : 1;
    const columns = 2 + periodViews.length + finalCols.length + (shown('col-teacher') ? 1 : 0) + (shown('col-approver') ? 1 : 0);

    // One statistics value per view (the verdict and the approver are the final result's).
    const stats: Array<[string, (v: View) => ReactNode]> = [
        [f.verdict, (v) => (v.key === FINAL_VIEW ? <span className={`sis-student-result__status--${VERDICT_STATUS[details.verdict] ?? 4}`}>{details.general_exemption ? g.final.verdicts[5] : g.final.verdicts[details.verdict]}</span> : '—')],
        [sr.summary.total, (v) => <LTR>{markText(v.summary.total)}</LTR>],
        [sr.summary.average, (v) => <LTR>{v.summary.average === null ? '—' : `${v.summary.average}%`}</LTR>],
        [sr.summary.sectionRank, (v) => ofText(v.summary.section_rank, v.summary.section_ranked, sr.summary.notRanked)],
        [sr.summary.classRank, (v) => ofText(v.summary.class_rank, v.summary.class_ranked, sr.summary.notRanked)],
        [sr.summary.subjects, (v) => <LTR>{v.summary.subjects}</LTR>],
        [sr.summary.passed, (v) => <LTR>{v.summary.passed}</LTR>],
        [f.failedCount, (v) => <LTR>{v.summary.failed.length}</LTR>],
        [f.failed, (v) => (v.summary.failed.length === 0 ? sr.summary.noFailed : v.summary.failed.map((x) => `${x.subject_name} (${markText(x.final_score)})`).join('، '))],
        [f.approver, () => (details.approver_names.length === 0 ? '—' : details.approver_names.join('، '))],
    ];
    const a = profile.attendance;
    const attendanceRows: Array<[string, ReactNode]> = [
        [f.decided, <LTR>{a.decided}</LTR>],
        [at.recordStatus[1], <LTR>{a.present}</LTR>],
        [at.recordStatus[2], <LTR>{a.absent}</LTR>],
        [at.recordStatus[4], <LTR>{a.excused}</LTR>],
        [at.recordStatus[3], <LTR>{a.late}</LTR>],
        [at.recordStatus[5], <LTR>{a.left_early}</LTR>],
        [f.attendanceRate, <LTR>{percent(a.attendance_rate)}</LTR>],
        [f.absenceRate, <LTR>{percent(a.absence_rate)}</LTR>],
        [f.lastAbsence, <LTR>{dash(a.last_absence)}</LTR>],
        [f.openAlertsCount, <LTR>{profile.open_alerts}</LTR>],
        [f.excusesCount, <LTR>{profile.excuses.length}</LTR>],
    ];
    // The student's lines of the header: who, then where, then the verdict (each item shown or hidden on its own).
    const headRows: Array<Array<[string, ReactNode]>> = [
        [
            ...(shown('serial') ? [[sr.student.serial, ofText(student.serial, student.section_size, '—')] as [string, ReactNode]] : []),
            ...(shown('name') ? [[sr.student.name, student.full_name] as [string, ReactNode]] : []),
            ...(shown('code') ? [[sr.student.code, <LTR>{dash(student.student_code)}</LTR>] as [string, ReactNode]] : []),
        ],
        [
            ...(shown('branch') ? [[sr.student.branch, dash(student.branch_name)] as [string, ReactNode]] : []),
            ...(shown('department') ? [[sr.student.specialization, dash(student.department_name)] as [string, ReactNode]] : []),
            ...(shown('class') ? [[sr.student.className, student.class_name] as [string, ReactNode]] : []),
            ...(shown('section') ? [[sr.student.section, <LTR>{student.section_name}</LTR>] as [string, ReactNode]] : []),
        ],
        shown('verdict-line')
            ? [[f.verdict, <span className={`sis-student-result__status--${VERDICT_STATUS[details.verdict] ?? 4}`}>{details.general_exemption ? g.final.verdicts[5] : g.final.verdicts[details.verdict]}</span>] as [string, ReactNode]]
            : [],
    ];
    const studentLink = `/attendance/reports?type=student_detail&student_id=${profile.student_id}`;

    return (
        <div className="sis-student-result sis-grading-smooth" dir="rtl" lang="ar">
            <article ref={ref} className="sis-student-result__sheet">
                {/* The header, item by item (each hidden on its own from «الترويسة وبيانات الطالب»). */}
                {shown('logo') || shown('school') || shown('title') || shown('period-title') || shown('year') ? (
                    <header className="sis-student-result__head">
                        {shown('logo') || shown('school') ? (
                            <div className="sis-student-result__brand">
                                {shown('logo') ? <AppLogo tone="on-light" /> : null}
                                {shown('school') ? <span>{dash(student.school_name)}</span> : null}
                            </div>
                        ) : null}
                        {shown('title') || shown('period-title') || shown('year') ? (
                            <h1 className="sis-student-result__title">
                                {shown('title') ? sr.title : null}
                                {shown('period-title') || shown('year') ? (
                                    <span className="sis-student-result__subtitle">
                                        {/* Up to three views by name; more = the final result and how many periods (a short title). */}
                                        {shown('period-title') ? (ordered.length <= 3 ? ordered.map(viewTitle).join('، ') : f.manyPeriods.replace(':n', String(periodViews.length))) : null}
                                        {shown('year') && yearText ? (
                                            <>
                                                {shown('period-title') ? ' — ' : null}
                                                <LTR>{yearText}</LTR>
                                            </>
                                        ) : null}
                                    </span>
                                ) : null}
                            </h1>
                        ) : null}
                    </header>
                ) : null}
                {headRows.map((row, i) =>
                    row.length === 0 ? null : (
                        <dl key={i} className="sis-student-result__info">
                            {row.map(([label, value]) => (
                                <div key={label}>
                                    <dt>{label}</dt>
                                    <dd>{value}</dd>
                                </div>
                            ))}
                        </dl>
                    ),
                )}

                {shown('table') ? (
                    <div className="sis-student-result__scroll">
                        <SheetTable>
                            <thead>
                                <tr>
                                    <th rowSpan={span}>{sr.subjects.index}</th>
                                    <th rowSpan={span} className="is-text">
                                        {sr.subjects.subject}
                                    </th>
                                    {groups.map((group) =>
                                        group.label === null ? (
                                            <th key={group.key} rowSpan={span}>
                                                {group.views[0].label}
                                            </th>
                                        ) : (
                                            <th key={group.key} colSpan={group.views.length} className="sis-student-result__view">
                                                {group.label}
                                            </th>
                                        ),
                                    )}
                                    {finalCols.length > 0 ? (
                                        <th colSpan={finalCols.length} className="sis-student-result__view">
                                            {sr.final}
                                        </th>
                                    ) : null}
                                    {shown('col-teacher') ? (
                                        <th rowSpan={span} className="is-text">
                                            {sr.subjects.teacher}
                                        </th>
                                    ) : null}
                                    {shown('col-approver') ? (
                                        <th rowSpan={span} className="is-text">
                                            {f.approver}
                                        </th>
                                    ) : null}
                                </tr>
                                {twoRows ? (
                                    <tr>
                                        {groups.flatMap((group) => (group.label === null ? [] : group.views.map((v) => <th key={v.key}>{v.label}</th>)))}
                                        {finalCols.map((c) => (
                                            <th key={c}>{finalLabel[c]}</th>
                                        ))}
                                    </tr>
                                ) : null}
                            </thead>
                            <tbody>
                                {subjects.length === 0 ? (
                                    <tr>
                                        <td colSpan={columns}>{sr.empty}</td>
                                    </tr>
                                ) : (
                                    subjects.map((s, i) => (
                                        <tr key={s.subject_id}>
                                            <td>
                                                <LTR>{i + 1}</LTR>
                                            </td>
                                            <td className="is-text">{s.subject_name}</td>
                                            {periodViews.map((v) => {
                                                const m = markOf(s, v);

                                                return <td key={v.key}>{m === undefined || m.score === null ? '—' : <FormattedMark value={m.score} max={m.max} />}</td>;
                                            })}
                                            {finalCols.map((c) => {
                                                const m = finalView === null ? undefined : markOf(s, finalView);
                                                switch (c) {
                                                    case 'col-before':
                                                        return <td key={c}>{s.raw_score === null ? '' : <FormattedMark value={s.raw_score} max={s.max_score} />}</td>;
                                                    case 'col-decision':
                                                        return <td key={c}>{isZero(s.adjustment_total) ? '—' : <LTR>{signed(s.adjustment_total as string)}</LTR>}</td>;
                                                    case 'col-mark':
                                                        return <td key={c}>{m === undefined || m.score === null ? '' : <FormattedMark value={m.score} max={m.max} />}</td>;
                                                    default:
                                                        return <td key={c}>{m === undefined ? '—' : m.status === INCOMPLETE ? sr.notes.notEntered : status(m.status)}</td>;
                                                }
                                            })}
                                            {shown('col-teacher') ? <td className="is-text">{s.teachers.length === 0 ? sr.subjects.noTeacher : s.teachers.join('، ')}</td> : null}
                                            {shown('col-approver') ? <td className="is-text">{(details.approvers[s.subject_id] ?? []).join('، ') || '—'}</td> : null}
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </SheetTable>
                    </div>
                ) : null}

                {shown('notes') ? (
                    <div className="sis-student-result__notes">
                        {missing ? <strong>{sr.notes.missing}</strong> : null}
                        <p>{passNote}</p>
                    </div>
                ) : null}

                {shown('stats') ? (
                    <Part title={sr.summary.caption}>
                        <div className="sis-student-result__scroll">
                            <SheetTable narrow>
                                <thead>
                                    <tr>
                                        <th className="is-text">{sr.parts.item}</th>
                                        {ordered.map((v) => (
                                            <th key={v.key} className={many ? 'sis-student-result__view' : undefined}>
                                                {many ? viewTitle(v) : sr.parts.value}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {stats.map(([label, value]) => (
                                        <tr key={label}>
                                            <td className="is-text is-label">{label}</td>
                                            {ordered.map((v) => (
                                                <td key={v.key} className="is-text">
                                                    {value(v)}
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </SheetTable>
                        </div>
                    </Part>
                ) : null}

                {shown('decisions') ? (
                    <Part title={sr.decisions.caption}>
                        {decided.length === 0 ? (
                            <p className="sis-student-result__empty">{sr.decisions.none}</p>
                        ) : (
                            <div className="sis-student-result__scroll">
                                <SheetTable>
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
                    </Part>
                ) : null}

                {shown('decision-details') ? (
                    <Part title={f.details}>
                        {details.decisions.length === 0 ? (
                            <p className="sis-student-result__empty">{f.detailsNone}</p>
                        ) : (
                            <div className="sis-student-result__scroll">
                                <SheetTable>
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
                    </Part>
                ) : null}

                {shown('exemptions') ? (
                    <Part title={sr.exemptions.caption}>
                        {exempted.length === 0 ? (
                            <p className="sis-student-result__empty">{sr.exemptions.none}</p>
                        ) : (
                            <div className="sis-student-result__scroll">
                                <SheetTable>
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
                    </Part>
                ) : null}

                {shown('attendance') ? (
                    <Part title={f.parts.attendance} link={{ href: studentLink, label: f.openAttendance }}>
                        {a.decided === 0 ? (
                            <p className="sis-student-result__empty">{f.noAttendance}</p>
                        ) : (
                            <>
                                <div className="sis-student-result__scroll">
                                    <SheetTable narrow>
                                        <thead>
                                            <tr>
                                                <th className="is-text">{sr.parts.item}</th>
                                                <th>{sr.parts.value}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {attendanceRows.map(([label, value]) => (
                                                <tr key={label}>
                                                    <td className="is-text is-label">{label}</td>
                                                    <td className="is-text">{value}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </SheetTable>
                                </div>
                                <p className="sis-student-result__empty">{f.formula}</p>
                            </>
                        )}
                    </Part>
                ) : null}

                {shown('subject-absences') ? (
                    <Part title={f.parts['subject-absences']}>
                        {profile.subjects.length === 0 ? (
                            <p className="sis-student-result__empty">{f.none}</p>
                        ) : (
                            <div className="sis-student-result__scroll">
                                <SheetTable>
                                    <thead>
                                        <tr>
                                            <th className="is-text">{sr.subjects.subject}</th>
                                            <th>{f.absent}</th>
                                            <th>{f.excused}</th>
                                            <th>{f.late}</th>
                                            <th>{f.lessons}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {profile.subjects.map((x) => (
                                            <tr key={x.subject_name}>
                                                <td className="is-text">{x.subject_name}</td>
                                                <td>
                                                    <LTR>{x.absent}</LTR>
                                                </td>
                                                <td>
                                                    <LTR>{x.excused}</LTR>
                                                </td>
                                                <td>
                                                    <LTR>{x.late}</LTR>
                                                </td>
                                                <td>
                                                    <LTR>{x.decided}</LTR>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </SheetTable>
                            </div>
                        )}
                    </Part>
                ) : null}

                {shown('recent') ? (
                    <Part title={f.parts.recent} link={{ href: studentLink, label: f.openAttendance }}>
                        {profile.recent.length === 0 ? (
                            <p className="sis-student-result__empty">{f.none}</p>
                        ) : (
                            <div className="sis-student-result__scroll">
                                <SheetTable>
                                    <thead>
                                        <tr>
                                            <th>{f.date}</th>
                                            <th className="is-text">{sr.subjects.subject}</th>
                                            <th>{sr.subjects.status}</th>
                                            <th>{f.minutesLate}</th>
                                            <th className="is-text">{f.attendanceNote}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {profile.recent.map((x, i) => (
                                            <tr key={`${x.date}-${i}`}>
                                                <td>
                                                    <LTR>{x.date}</LTR>
                                                </td>
                                                <td className="is-text">{dash(x.subject_name)}</td>
                                                <td>{at.recordStatus[x.status] ?? '—'}</td>
                                                <td>
                                                    <LTR>{dash(x.minutes_late)}</LTR>
                                                </td>
                                                <td className="is-text">{dash(x.notes)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </SheetTable>
                            </div>
                        )}
                    </Part>
                ) : null}

                {shown('alerts') ? (
                    <Part title={f.parts.alerts} link={{ href: '/attendance/alerts', label: f.openAlerts }}>
                        {profile.alerts.length === 0 ? (
                            <p className="sis-student-result__empty">{f.none}</p>
                        ) : (
                            <div className="sis-student-result__scroll">
                                <SheetTable>
                                    <thead>
                                        <tr>
                                            <th className="is-text">{at.alerts.rule}</th>
                                            <th>{at.alerts.severity}</th>
                                            <th>{f.period}</th>
                                            <th>{f.metric}</th>
                                            <th>{at.alerts.status}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {profile.alerts.map((x, i) => (
                                            <tr key={`${x.rule_code}-${x.period_end}-${i}`}>
                                                <td className="is-text">{at.alerts.rules[x.rule_code] ?? x.rule_code}</td>
                                                <td>{at.alerts.severities[x.severity] ?? '—'}</td>
                                                <td>
                                                    <LTR>{`${x.period_start} – ${x.period_end}`}</LTR>
                                                </td>
                                                <td>
                                                    <LTR>{`${Number(x.metric)} / ${Number(x.threshold)}`}</LTR>
                                                </td>
                                                <td>{at.alerts.statuses[x.status] ?? '—'}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </SheetTable>
                            </div>
                        )}
                    </Part>
                ) : null}

                {shown('excuses') ? (
                    <Part title={f.parts.excuses} link={{ href: `/attendance/excuses?q=${encodeURIComponent(student.student_code ?? student.full_name)}`, label: f.openExcuses }}>
                        {profile.excuses.length === 0 ? (
                            <p className="sis-student-result__empty">{f.none}</p>
                        ) : (
                            <div className="sis-student-result__scroll">
                                <SheetTable>
                                    <thead>
                                        <tr>
                                            <th>{f.period}</th>
                                            <th>{f.excuseType}</th>
                                            <th>{sr.subjects.status}</th>
                                            <th className="is-text">{f.reason}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {profile.excuses.map((x, i) => (
                                            <tr key={`${x.date_from}-${i}`}>
                                                <td>
                                                    <LTR>{x.date_from === x.date_to ? x.date_from : `${x.date_from} – ${x.date_to}`}</LTR>
                                                </td>
                                                <td>{at.excuses.types[x.excuse_type] ?? '—'}</td>
                                                <td>{at.excuses.statuses[x.status] ?? '—'}</td>
                                                <td className="is-text">{x.reason}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </SheetTable>
                            </div>
                        )}
                    </Part>
                ) : null}

                {shown('guardians') ? (
                    <Part title={f.parts.guardians}>
                        {profile.guardians.length === 0 ? (
                            <p className="sis-student-result__empty">{f.none}</p>
                        ) : (
                            <div className="sis-student-result__scroll">
                                <SheetTable>
                                    <thead>
                                        <tr>
                                            <th className="is-text">{f.guardianName}</th>
                                            <th>{f.role}</th>
                                            <th>{f.phone}</th>
                                            <th className="is-text">{f.email}</th>
                                            <th className="is-text">{f.occupation}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {profile.guardians.map((x, i) => (
                                            <tr key={`${x.full_name}-${i}`}>
                                                <td className="is-text">{x.full_name}</td>
                                                <td>{[x.is_primary ? f.primary : null, x.is_emergency_contact ? f.emergency : null].filter(Boolean).join('، ') || '—'}</td>
                                                <td>
                                                    <LTR>{dash(x.phone)}</LTR>
                                                </td>
                                                <td className="is-text">
                                                    <LTR>{dash(x.email)}</LTR>
                                                </td>
                                                <td className="is-text">{dash(x.occupation)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </SheetTable>
                            </div>
                        )}
                    </Part>
                ) : null}
            </article>
        </div>
    );
});
