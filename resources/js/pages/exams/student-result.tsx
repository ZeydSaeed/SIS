import { router } from '@inertiajs/react';
import { BarChart3, CalendarClock, Columns3, Download, Eye, IdCard, LayoutList, Printer } from 'lucide-react';
import { useCallback, useMemo, useRef, useState, type ReactNode } from 'react';
import AppLogo from '@/components/app-logo';
import { FormattedMark, markText, GradingPage, useGradingRibbon, type PanelGroup } from '@/components/grading/grading-chrome';
import { useRegisterPageRibbon, type PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import { useResizableTableColumns } from '@/hooks/use-resizable-table-columns';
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
    marks: Array<{ score: string | null; max: string; status: number }>;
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
    average: string | null;
    passed: number;
    failed: Array<{ subject_id: number; subject_name: string }>;
    section_rank: number | null;
    section_ranked: number;
    class_rank: number | null;
    class_ranked: number;
};
type Period = { key: string; label: string; path: string; level: number };
type View = { key: string; label: string | null; path: string | null; summary: Summary };
type ExemptionRow = { id: number; subject_name: string; level: string; method: number; score: string | null; reason: string | null; reference: string | null; applied: boolean };
type Result = {
    student: Student;
    periods: Period[];
    views: View[];
    subjects: Subject[];
    summary: Summary;
    exemptions: { individual: ExemptionRow[]; general: ExemptionRow[] };
};
type Props = { yearId: number; result: Result; backUrl: string };

/** The parts of the result that can be hidden (side panel and «تحرير»); a hidden part is not printed either. */
const PARTS = {
    info: ['logo', 'row-id', 'row-place'],
    columns: ['col-mark', 'col-status', 'col-teacher'],
    stats: ['total', 'average', 'section-rank', 'class-rank', 'subjects', 'passed', 'failed-count', 'failed'],
    sections: ['notes', 'decisions', 'exemptions'],
} as const;
type PartGroup = keyof typeof PARTS;
type Part = (typeof PARTS)[PartGroup][number];

const INCOMPLETE = 4;
const FINAL = 'final';
const LTR = ({ children }: { children: ReactNode }) => <span dir="ltr">{children}</span>;
const dash = (v: string | number | null | undefined) => (v === null || v === undefined || v === '' ? '—' : v);
const isZero = (v: string | null) => v === null || Number(v) === 0;
const signed = (v: string) => (Number(v) > 0 ? `+${markText(v)}` : markText(v));
const years = (v: string | null) => (v ? v.replace(/^السنة الدراسية\s*/, '') : null);

/** The hidden parts from the address (`hide=total,col-teacher`): the choice survives a reload and a shared link. */
function hiddenFromUrl(): Part[] {
    if (typeof window === 'undefined') {
        return [];
    }
    const all = Object.values(PARTS).flat() as readonly string[];

    return (new URLSearchParams(window.location.search).get('hide') ?? '').split(',').filter((x): x is Part => all.includes(x));
}

/** Prints the result sheet alone (not the page around it), with the page's own styles, from a hidden frame. */
function printSheet(sheet: HTMLElement | null, title: string, landscape = false): void {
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
    // Several periods make a wide table: the page turns to landscape. The table always fits the paper (app.css).
    const page = landscape ? '<style>@page { size: A4 landscape; margin: 10mm; }</style>' : '';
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
 * A result table whose columns are resized as in the system's tables (drag a header's edge, double-click to fit);
 * the widths are kept per table and per set of columns. Printing always fits the paper (app.css).
 */
function SheetTable({ id, signature, narrow = false, children }: { id: string; signature: string; narrow?: boolean; children: ReactNode }) {
    const ref = useRef<HTMLTableElement | null>(null);
    useResizableTableColumns(ref, { storageKey: `student-result.${id}`, columnSignature: signature });

    return (
        <table ref={ref} className={`sis-student-result__table${narrow ? ' sis-student-result__table--narrow' : ''}`}>
            {children}
        </table>
    );
}

/**
 * «نتيجة الطالب» — in the «نظام الدرجات» shell (side panel and rail as on every grading page), one plain result sheet
 * (owner's requests, 2026-12-05): the title names the period and the year; the student in two lines; the marks table
 * (white, every border); notes; statistics one under the other; the decision and exemption marks. The side panel and
 * «تحرير» choose the period and show or hide each part; «الملف» prints the sheet alone and downloads it.
 */
export default function StudentResult(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().grading.title, href: '/exams' },
        { title: t().studentResult.list, href: props.backUrl },
        { title: t().studentResult.title, href: `/exams/transcript/${props.result.student.enrollment_id}?academic_year_id=${props.yearId}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <StudentResultContent {...props} />
        </AppLayout>
    );
}

function StudentResultContent({ yearId, result }: Props) {
    const g = t().grading;
    const sr = t().studentResult;
    const { student, subjects, exemptions, periods, views } = result;
    const sheetRef = useRef<HTMLElement | null>(null);

    // Shown / hidden parts — kept in the address (no server round trip).
    const [hidden, setHidden] = useState<Part[]>(hiddenFromUrl);
    const apply = useCallback((next: Part[]) => {
        setHidden(next);
        const url = new URL(window.location.href);
        if (next.length === 0) {
            url.searchParams.delete('hide');
        } else {
            url.searchParams.set('hide', next.join(','));
        }
        window.history.replaceState(window.history.state, '', url.toString());
    }, []);
    const shown = (part: Part) => !hidden.includes(part);
    const toggle = useCallback((part: Part) => apply(hidden.includes(part) ? hidden.filter((x) => x !== part) : [...hidden, part]), [apply, hidden]);
    const showGroup = useCallback((group: PartGroup) => apply(hidden.filter((x) => !(PARTS[group] as readonly string[]).includes(x))), [apply, hidden]);

    // The views (owner's request, 2026-12-05): «النتيجة النهائية» and / or several periods at once — one column of
    // marks and one of statistics each (a server read: marks, totals and ranks change).
    const chosen = views.map((v) => v.key);
    const choosePeriods = (keys: string[]) => {
        const url = new URL(window.location.href);
        url.searchParams.delete('period');
        url.searchParams.delete('period[]');
        keys.forEach((k) => url.searchParams.append('period[]', k));
        router.visit(url.pathname + url.search, { preserveScroll: true, preserveState: true });
    };
    const togglePeriod = (key: string) => {
        const next = chosen.includes(key) ? chosen.filter((k) => k !== key) : [...chosen, key];
        choosePeriods(next.length === 0 ? [FINAL] : next);
    };
    const viewTitle = (v: View) => (v.path === null ? sr.final : v.path.split(' › ').slice(-2).join(' › '));
    const periodTitle = views.map(viewTitle).join('، ');
    const yearText = years(student.year_name);
    const title = [sr.title, periodTitle, yearText].filter(Boolean).join(' — ');

    const labels: Record<Part, string> = {
        logo: sr.parts.logo,
        'row-id': sr.parts.rowId,
        'row-place': sr.parts.rowPlace,
        'col-mark': sr.subjects.mark,
        'col-status': sr.subjects.status,
        'col-teacher': sr.subjects.teacher,
        total: sr.summary.total,
        average: sr.summary.average,
        'section-rank': sr.summary.sectionRank,
        'class-rank': sr.summary.classRank,
        subjects: sr.summary.subjects,
        passed: sr.summary.passed,
        'failed-count': sr.summary.failedCount,
        failed: sr.summary.failed,
        notes: sr.parts.notes,
        decisions: sr.decisions.caption,
        exemptions: sr.exemptions.caption,
    };
    const groupMeta: Record<PartGroup, { title: string; icon: typeof Eye; tone: string }> = {
        info: { title: sr.parts.info, icon: IdCard, tone: 'education' },
        columns: { title: sr.parts.columns, icon: Columns3, tone: 'sky' },
        stats: { title: sr.summary.caption, icon: BarChart3, tone: 'growth' },
        sections: { title: sr.parts.sections, icon: LayoutList, tone: 'violet' },
    };

    // Side panel: the period (one), then each group of parts (ticked = shown).
    const panel: PanelGroup[] = [
        {
            id: 'result-period',
            title: sr.period,
            icon: CalendarClock,
            tone: 'teal',
            count: chosen.length,
            onClear: chosen.length === 1 && chosen[0] === FINAL ? undefined : () => choosePeriods([FINAL]),
            items: [
                { key: 'period-final', label: sr.final, active: chosen.includes(FINAL), onSelect: () => togglePeriod(FINAL) },
                ...periods.map((p) => ({
                    key: `period-${p.key}`,
                    label: p.label,
                    level: p.level,
                    hint: p.path,
                    active: chosen.includes(p.key),
                    onSelect: () => togglePeriod(p.key),
                })),
            ],
        },
        ...(Object.keys(PARTS) as PartGroup[]).map(
            (group): PanelGroup => ({
                id: `result-${group}`,
                title: groupMeta[group].title,
                icon: groupMeta[group].icon,
                tone: groupMeta[group].tone,
                onClear: PARTS[group].some((x) => hidden.includes(x)) ? () => showGroup(group) : undefined,
                items: PARTS[group].map((part) => ({ key: part, label: labels[part], active: shown(part), onSelect: () => toggle(part) })),
            }),
        ),
    ];

    // «تحرير»: the same choices as pressed buttons, plus «إظهار الكل».
    const hiddenKey = hidden.join(',');
    const edit = useMemo(
        (): PageRibbonGroup[] => [
            ...(Object.keys(PARTS) as PartGroup[]).map((group) => ({
                id: `student-result-${group}`,
                label: groupMeta[group].title,
                commands: PARTS[group].map((part) => ({
                    id: `student-result-${part}`,
                    label: labels[part],
                    icon: groupMeta[group].icon,
                    iconTone: shown(part) ? ('ok' as const) : ('steel' as const),
                    pressed: shown(part),
                    onSelect: () => toggle(part),
                })),
            })),
            {
                id: 'student-result-all',
                label: sr.parts.all,
                commands: [{ id: 'student-result-show-all', label: sr.parts.showAll, icon: Eye, iconTone: 'authority' as const, disabled: hidden.length === 0, onSelect: () => apply([]) }],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [hiddenKey],
    );
    useGradingRibbon('transcript', { edit, ownFile: true });

    // «الملف»: print the result alone, download it.
    const file = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: 'student-result-file',
                label: sr.title,
                commands: [
                    { id: 'student-result-print', label: sr.print, icon: Printer, iconTone: 'steel', onSelect: () => printSheet(sheetRef.current, title, views.length > 1) },
                    {
                        id: 'student-result-download',
                        label: sr.download,
                        icon: Download,
                        iconTone: 'ok',
                        onSelect: () => window.open(`/exams/transcript/${student.enrollment_id}/export?academic_year_id=${yearId}`, '_blank'),
                    },
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [title, student.enrollment_id, yearId, views.length],
    );
    useRegisterPageRibbon('file', file);

    const ofText = (n: number | null, of: number, none: string) => (n === null ? none : `${n} ${sr.student.of} ${of}`);
    const status = (s: number) => <span className={`sis-student-result__status--${s}`}>{g.resultStatus[s] ?? '—'}</span>;
    const missing = subjects.some((s) => s.marks.some((m) => m.status === INCOMPLETE || m.score === null));
    const passes = [...new Set(subjects.map((s) => `${Number(s.pass_score)}/${Number(s.max_score)}`))];
    const passNote = passes.length === 1 ? sr.notes.passOne.replace(':pass', passes[0].split('/')[0]).replace(':max', passes[0].split('/')[1]) : sr.notes.passMany;
    const decided = subjects.filter((s) => !isZero(s.adjustment_total));
    const bySubject = new Map(subjects.map((s) => [s.subject_name, s]));
    const exempted = [
        ...exemptions.individual.map((x) => ({ ...x, kind: sr.exemptions.kind.individual })),
        ...exemptions.general.map((x) => ({ ...x, kind: `${sr.exemptions.kind.general} (${sr.exemptions.levels[x.level] ?? x.level})` })),
    ];
    // One statistics value per view, each row an item (البيان) — one column per chosen view.
    const statValue = (part: Part, m: Summary): ReactNode => {
        switch (part) {
            case 'total':
                return <LTR>{markText(m.total)}</LTR>;
            case 'average':
                return <LTR>{m.average === null ? '—' : `${m.average}%`}</LTR>;
            case 'section-rank':
                return ofText(m.section_rank, m.section_ranked, sr.summary.notRanked);
            case 'class-rank':
                return ofText(m.class_rank, m.class_ranked, sr.summary.notRanked);
            case 'subjects':
                return <LTR>{m.subjects}</LTR>;
            case 'passed':
                return <LTR>{m.passed}</LTR>;
            case 'failed-count':
                return <LTR>{m.failed.length}</LTR>;
            default:
                return m.failed.length === 0 ? sr.summary.noFailed : m.failed.map((f) => f.subject_name).join('، ');
        }
    };
    const stats = PARTS.stats.filter((part) => shown(part));
    const many = views.length > 1;
    const perView = (shown('col-mark') ? 1 : 0) + (shown('col-status') ? 1 : 0);
    const columns = 2 + perView * views.length + (shown('col-teacher') ? 1 : 0);

    return (
        <GradingPage title={title} current="transcript" panel={panel}>
            <div className="sis-student-result sis-grading-smooth" dir="rtl" lang="ar">
                <article ref={sheetRef} className="sis-student-result__sheet">
                    <header className={`sis-student-result__head${shown('logo') ? '' : ' is-plain'}`}>
                        {shown('logo') ? (
                            <div className="sis-student-result__brand">
                                <AppLogo tone="on-light" />
                                <span>{dash(student.school_name)}</span>
                            </div>
                        ) : null}
                        <h1 className="sis-student-result__title">
                            {sr.title}
                            <span className="sis-student-result__subtitle">
                                {periodTitle}
                                {yearText ? (
                                    <>
                                        {' — '}
                                        <LTR>{yearText}</LTR>
                                    </>
                                ) : null}
                            </span>
                        </h1>
                    </header>

                    {shown('row-id') ? (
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
                    ) : null}
                    {shown('row-place') ? (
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
                    ) : null}

                    <div className="sis-student-result__scroll">
                        <SheetTable id="marks" signature={`${views.length}:${perView}:${shown('col-teacher') ? 't' : ''}`}>
                            <thead>
                                {many && perView > 0 ? (
                                    // Several views: each view's title over its mark and status (a merged header).
                                    <>
                                        <tr>
                                            <th rowSpan={2}>{sr.subjects.index}</th>
                                            <th rowSpan={2} className="is-text">
                                                {sr.subjects.subject}
                                            </th>
                                            {views.map((v) => (
                                                <th key={v.key} colSpan={perView} className="sis-student-result__view">
                                                    {viewTitle(v)}
                                                </th>
                                            ))}
                                            {shown('col-teacher') ? (
                                                <th rowSpan={2} className="is-text">
                                                    {sr.subjects.teacher}
                                                </th>
                                            ) : null}
                                        </tr>
                                        <tr>
                                            {views.map((v) => [
                                                shown('col-mark') ? <th key={`${v.key}-m`}>{sr.subjects.mark}</th> : null,
                                                shown('col-status') ? <th key={`${v.key}-s`}>{sr.subjects.status}</th> : null,
                                            ])}
                                        </tr>
                                    </>
                                ) : (
                                    <tr>
                                        <th>{sr.subjects.index}</th>
                                        <th className="is-text">{sr.subjects.subject}</th>
                                        {shown('col-mark') ? <th>{sr.subjects.mark}</th> : null}
                                        {shown('col-status') ? <th>{sr.subjects.status}</th> : null}
                                        {shown('col-teacher') ? <th className="is-text">{sr.subjects.teacher}</th> : null}
                                    </tr>
                                )}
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
                                            {s.marks.map((m, k) => [
                                                shown('col-mark') ? <td key={`m${k}`}>{m.score === null ? '' : <FormattedMark value={m.score} max={m.max} />}</td> : null,
                                                shown('col-status') ? <td key={`s${k}`}>{m.status === INCOMPLETE ? sr.notes.notEntered : status(m.status)}</td> : null,
                                            ])}
                                            {shown('col-teacher') ? <td className="is-text">{s.teachers.length === 0 ? sr.subjects.noTeacher : s.teachers.join('، ')}</td> : null}
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </SheetTable>
                    </div>

                    {shown('notes') ? (
                        <div className="sis-student-result__notes">
                            {missing ? <strong>{sr.notes.missing}</strong> : null}
                            <p>{passNote}</p>
                        </div>
                    ) : null}

                    {stats.length > 0 ? (
                        <section className="sis-student-result__part">
                            <h2>{sr.summary.caption}</h2>
                            <div className="sis-student-result__scroll">
                                <SheetTable id="stats" signature={`${views.length}`} narrow>
                                    <thead>
                                        <tr>
                                            <th className="is-text">{sr.parts.item}</th>
                                            {views.map((v) => (
                                                <th key={v.key} className={many ? 'sis-student-result__view' : undefined}>
                                                    {many ? viewTitle(v) : sr.parts.value}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {stats.map((part) => (
                                            <tr key={part}>
                                                <td className="is-text is-label">{labels[part]}</td>
                                                {views.map((v) => (
                                                    <td key={v.key} className="is-text">
                                                        {statValue(part, v.summary)}
                                                    </td>
                                                ))}
                                            </tr>
                                        ))}
                                    </tbody>
                                </SheetTable>
                            </div>
                        </section>
                    ) : null}

                    {shown('decisions') ? (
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
                    ) : null}

                    {shown('exemptions') ? (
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
                                                        <td>
                                                            {!x.applied || s === null ? '—' : s.final_score === null ? sr.exemptions.excluded : <FormattedMark value={s.final_score} max={s.max_score} />}
                                                        </td>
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
                    ) : null}
                </article>
            </div>
        </GradingPage>
    );
}
