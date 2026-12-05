import { router } from '@inertiajs/react';
import { Download, Printer, X } from 'lucide-react';
import type { ReactNode } from 'react';
import AppLogo from '@/components/app-logo';
import { FormattedMark, useSmoothWindowScroll } from '@/components/grading/grading-chrome';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

type Student = {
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
};
type Summary = {
    subjects: number;
    total: string | null;
    max_total: string | null;
    average: string | null;
    passed: number;
    failed: Array<{ subject_id: number; subject_name: string }>;
    section_rank: number | null;
    section_ranked: number;
    class_rank: number | null;
    class_ranked: number;
};
type ExemptionRow = { id: number; subject_name: string; level: string; method: number; score: string | null; reason: string | null; reference: string | null; applied: boolean };
type Result = { student: Student; subjects: Subject[]; summary: Summary; exemptions: { individual: ExemptionRow[]; general: ExemptionRow[] } };
type Props = { yearId: number; result: Result; backUrl: string };

const INCOMPLETE = 4;
const LTR = ({ children }: { children: ReactNode }) => <span dir="ltr">{children}</span>;
const dash = (v: string | number | null | undefined) => (v === null || v === undefined || v === '' ? '—' : v);
const isZero = (v: string | null) => v === null || Number(v) === 0;
const signed = (v: string) => (Number(v) > 0 ? `+${v}` : v);
const years = (v: string | null) => (v ? v.replace(/^السنة الدراسية\s*/, '') : null);

/**
 * «نتيجة الطالب» — one plain document page (owner's request, 2026-12-05, from a sample sheet): the school's logo and
 * name, the title, print / download / close; the student line; the marks table (المادة، الدرجة، الحالة، اسم المدرس) and
 * its notes; the statistics one under the other; the decision marks and the exemption marks. No cards, no windows.
 */
export default function StudentResult(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().grading.title, href: '/exams' },
        { title: t().studentResult.list, href: props.backUrl },
        { title: t().studentResult.title, href: `/exams/transcript/${props.result.student.enrollment_id}?academic_year_id=${props.yearId}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <StudentResultSheet {...props} />
        </AppLayout>
    );
}

function StudentResultSheet({ yearId, result, backUrl }: Props) {
    useSmoothWindowScroll();
    const g = t().grading;
    const sr = t().studentResult;
    const { student, subjects, summary, exemptions } = result;
    const ofText = (n: number | null, of: number, none: string) => (n === null ? none : `${n} ${sr.student.of} ${of}`);
    const status = (s: number) => <span className={`sis-student-result__status--${s}`}>{g.resultStatus[s] ?? '—'}</span>;

    // Notes under the marks, as on the sample: what is missing, and the pass rule as the scheme sets it.
    const missing = subjects.some((s) => s.status === INCOMPLETE || s.final_score === null);
    const passes = [...new Set(subjects.map((s) => `${Number(s.pass_score)}/${Number(s.max_score)}`))];
    const passNote =
        passes.length === 1 ? sr.notes.passOne.replace(':pass', passes[0].split('/')[0]).replace(':max', passes[0].split('/')[1]) : sr.notes.passMany;

    const decided = subjects.filter((s) => !isZero(s.adjustment_total));
    const bySubject = new Map(subjects.map((s) => [s.subject_name, s]));
    const exempted = [
        ...exemptions.individual.map((x) => ({ ...x, kind: sr.exemptions.kind.individual })),
        ...exemptions.general.map((x) => ({ ...x, kind: `${sr.exemptions.kind.general} (${sr.exemptions.levels[x.level] ?? x.level})` })),
    ];

    const stats: Array<[string, ReactNode]> = [
        [sr.summary.total, <LTR key="t">{summary.total === null ? '—' : `${summary.total} / ${summary.max_total}`}</LTR>],
        [sr.summary.average, <LTR key="a">{summary.average === null ? '—' : `${summary.average}%`}</LTR>],
        [sr.summary.sectionRank, ofText(summary.section_rank, summary.section_ranked, sr.summary.notRanked)],
        [sr.summary.classRank, ofText(summary.class_rank, summary.class_ranked, sr.summary.notRanked)],
        [sr.summary.subjects, <LTR key="s">{summary.subjects}</LTR>],
        [sr.summary.passed, <LTR key="p">{summary.passed}</LTR>],
        [sr.summary.failedCount, <LTR key="f">{summary.failed.length}</LTR>],
        [sr.summary.failed, summary.failed.length === 0 ? sr.summary.noFailed : summary.failed.map((f) => f.subject_name).join('، ')],
    ];

    return (
        <div className="sis-student-result sis-grading-smooth" dir="rtl" lang="ar">
            <article className="sis-student-result__sheet">
                <header className="sis-student-result__head">
                    <div className="sis-student-result__brand">
                        <AppLogo tone="on-light" />
                        <span>{dash(student.school_name)}</span>
                    </div>
                    <h1 className="sis-student-result__title">
                        {sr.title}
                        <span className="sis-student-result__subtitle">
                            <LTR>{dash(years(student.year_name))}</LTR>
                        </span>
                    </h1>
                    <div className="sis-student-result__actions">
                        <Button type="button" onClick={() => window.print()}>
                            <Printer aria-hidden />
                            {g.common.print}
                        </Button>
                        <Button type="button" variant="outline" onClick={() => window.open(`/exams/transcript/${student.enrollment_id}/export?academic_year_id=${yearId}`, '_blank')}>
                            <Download aria-hidden />
                            {sr.download}
                        </Button>
                        <Button type="button" variant="outline" onClick={() => router.visit(backUrl)}>
                            <X aria-hidden />
                            {sr.close}
                        </Button>
                    </div>
                </header>

                <dl className="sis-student-result__info">
                    <div>
                        <dt>{sr.student.name}</dt>
                        <dd>{student.full_name}</dd>
                    </div>
                    <div>
                        <dt>{sr.student.className}</dt>
                        <dd>
                            {student.class_name} — {sr.student.section} <LTR>{student.section_name}</LTR>
                        </dd>
                    </div>
                    <div>
                        <dt>{sr.student.specialization}</dt>
                        <dd>{[student.department_name, student.branch_name].filter(Boolean).join(' · ') || '—'}</dd>
                    </div>
                    <div>
                        <dt>{sr.student.serial}</dt>
                        <dd>{ofText(student.serial, student.section_size, '—')}</dd>
                    </div>
                    <div>
                        <dt>{sr.student.code}</dt>
                        <dd>
                            <LTR>{dash(student.student_code)}</LTR>
                        </dd>
                    </div>
                </dl>

                <div className="sis-student-result__scroll">
                    <table className="sis-student-result__table">
                        <thead>
                            <tr>
                                <th>{sr.subjects.index}</th>
                                <th className="is-text">{sr.subjects.subject}</th>
                                <th>{sr.subjects.mark}</th>
                                <th>{sr.subjects.status}</th>
                                <th className="is-text">{sr.subjects.teacher}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {subjects.length === 0 ? (
                                <tr>
                                    <td colSpan={5}>{sr.empty}</td>
                                </tr>
                            ) : (
                                subjects.map((s, i) => (
                                    <tr key={s.subject_id}>
                                        <td>
                                            <LTR>{i + 1}</LTR>
                                        </td>
                                        <td className="is-text">{s.subject_name}</td>
                                        <td>{s.final_score === null ? '' : <FormattedMark value={s.final_score} max={s.max_score} />}</td>
                                        <td>{s.status === INCOMPLETE ? sr.notes.notEntered : status(s.status)}</td>
                                        <td className="is-text">{s.teachers.length === 0 ? sr.subjects.noTeacher : s.teachers.join('، ')}</td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>

                <div className="sis-student-result__notes">
                    {missing ? <strong>{sr.notes.missing}</strong> : null}
                    <p>{passNote}</p>
                </div>

                <section className="sis-student-result__part">
                    <h2>{sr.summary.caption}</h2>
                    <div className="sis-student-result__scroll">
                        <table className="sis-student-result__table sis-student-result__table--narrow">
                            <tbody>
                                {stats.map(([label, value]) => (
                                    <tr key={label}>
                                        <td className="is-text is-label">{label}</td>
                                        <td className="is-text">{value}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                <section className="sis-student-result__part">
                    <h2>{sr.decisions.caption}</h2>
                    {decided.length === 0 ? (
                        <p className="sis-student-result__empty">{sr.decisions.none}</p>
                    ) : (
                        <div className="sis-student-result__scroll">
                            <table className="sis-student-result__table">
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
                            </table>
                        </div>
                    )}
                </section>

                <section className="sis-student-result__part">
                    <h2>{sr.exemptions.caption}</h2>
                    {exempted.length === 0 ? (
                        <p className="sis-student-result__empty">{sr.exemptions.none}</p>
                    ) : (
                        <div className="sis-student-result__scroll">
                            <table className="sis-student-result__table">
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
                                                <td>
                                                    {!x.applied || s === null ? '—' : s.final_score === null ? sr.exemptions.excluded : <FormattedMark value={s.final_score} max={s.max_score} />}
                                                </td>
                                                <td>{x.applied ? sr.exemptions.appliedYes : sr.exemptions.appliedNo}</td>
                                                <td className="is-text">{[x.reason, x.reference].filter(Boolean).join(' — ') || '—'}</td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </article>
        </div>
    );
}
