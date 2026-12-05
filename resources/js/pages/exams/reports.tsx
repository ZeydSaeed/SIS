import { router } from '@inertiajs/react';
import { BarChart3, ClipboardList, Columns3, Download, Eye, FileChartColumn, GitBranch, PenLine, Printer, Rows3, School, UserRound, UserX, Users } from 'lucide-react';
import { useMemo, useState } from 'react';
import {
    AttendanceTable,
    useAttendanceHomeFilters,
    useYearFilterSpec,
    visitWith,
    type AttendanceColumn,
} from '@/components/attendance/attendance-chrome';
import {
    chosenIds,
    filtersQuery,
    GradingPage,
    statusGroup,
    useGradingRibbon,
    useGradingShell,
    usePlaceFilters,
    visitFilters,
    type PanelGroup,
} from '@/components/grading/grading-chrome';
import { useRegisterPageRibbon, type PageRibbonCommand, type PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

type Stats = { students: number; results: number; passed: number; failed: number; absent: number; exempt: number; incomplete: number; average: number | null; highest: number | null; lowest: number | null };
type SubjectRow = Stats & { id: number; name: string; b0: number; b50: number; b60: number; b70: number; b80: number; b90: number };
type SectionRow = Stats & { id: number; name: string; class_name: string; branch_name: string | null };
type ClassRow = Stats & { id: number; name: string };
type BranchRow = Stats & { id: number; name: string; department_name: string | null };
type TeacherResultRow = Stats & { id: number; teacher_id: number; name: string; subject_name: string; sections: number };
type RankRow = {
    id: number;
    name: string;
    code: string | null;
    class_name: string;
    section_name: string;
    branch_name: string | null;
    department_name: string | null;
    subjects: number;
    passed: number;
    failed: number;
    total: number;
    average: number | null;
    section_rank: number;
    class_rank: number;
    school_rank: number;
};
type FailingRow = { id: number; name: string; code: string | null; class_name: string; section_name: string; branch_name: string | null; subjects: number; failed: number; absent: number; failed_subjects: string };
type ProgressRow = { id: number; name: string; sheets: number; draft: number; in_review: number; approved: number };
type ActivityRow = { id: number; name: string; entries: number; current: number; corrections: number; last_entry: string | null };
type Reports = {
    subjects: SubjectRow[];
    sections: SectionRow[];
    classes: ClassRow[];
    branches: BranchRow[];
    teacher_results: TeacherResultRow[];
    ranking: RankRow[];
    failing: FailingRow[];
    progress: ProgressRow[];
    teachers: ActivityRow[];
    by_period: boolean;
};
type Ids = number[] | null;
type Filters = { branch_id?: Ids; department_id?: Ids; class_id?: Ids; section_id?: Ids; subject_id?: Ids; plan_id?: Ids; period_id?: Ids; teacher_id?: Ids; status?: Ids };
type Props = { yearId: number; filters: Filters; reports: Reports };

const VIEWS = ['subjects', 'distribution', 'sections', 'classes', 'branches', 'teacherResults', 'ranking', 'failing', 'progress', 'teachers'] as const;
type View = (typeof VIEWS)[number];

/** One report column: its value is what the table shows, sorts, prints and downloads. */
type Col<T> = { id: string; header: string; kind: 'name' | 'text' | 'num' | 'status'; value: (row: T) => string | number | null; tone?: (row: T) => number };
type Report<T> = { key: View; label: string; icon: typeof BarChart3; tone: string; rows: T[]; columns: Col<T>[]; open?: (row: T) => void; empty: string };

const VIEW_KEY = 'grading-reports.view';
const HIDDEN_KEY = 'grading-reports.hidden';
const show = (v: string | number | null | undefined) => (v === null || v === undefined || v === '' ? '—' : String(v));
const pct = (part: number, whole: number) => (whole === 0 ? null : Number(((part / whole) * 100).toFixed(1)));
const esc = (v: string) => v.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

function stored<T>(key: string, fallback: T): T {
    if (typeof window === 'undefined') {
        return fallback;
    }
    try {
        const raw = window.localStorage.getItem(key);

        return raw === null ? fallback : (JSON.parse(raw) as T);
    } catch {
        return fallback;
    }
}

function toColumn<T>(c: Col<T>): AttendanceColumn<T> {
    return {
        id: c.id,
        header: c.header,
        kind: c.kind,
        tone: c.tone,
        cell: (row) => (c.kind === 'num' || c.kind === 'status' ? <span dir="ltr">{show(c.value(row))}</span> : show(c.value(row))),
        text: (row) => show(c.value(row)),
        sort: (row) => {
            const v = c.value(row);

            return v === null ? (c.kind === 'num' ? -1 : '') : v;
        },
    };
}

/**
 * Prints the report's data alone (owner's request, 2026-12-05): a plain table of the shown columns and every row, under
 * the report's title and the chosen filters — not the page around it.
 */
function printReport<T>(title: string, lines: string[], columns: Col<T>[], rows: T[]): void {
    const rp = t().grading.reports;
    const head = columns.map((c) => `<th>${esc(c.header)}</th>`).join('');
    const body = rows
        .map((r, i) => `<tr><td class="n">${i + 1}</td>${columns.map((c) => `<td class="${c.kind === 'num' || c.kind === 'status' ? 'n' : ''}">${esc(show(c.value(r)))}</td>`).join('')}</tr>`)
        .join('');
    const css = `
        @page { size: A4 ${columns.length > 8 ? 'landscape' : 'portrait'}; margin: 10mm; }
        * { -webkit-print-color-adjust: exact; print-color-adjust: exact; box-sizing: border-box; }
        body { margin: 0; padding: 12px; font-family: 'Segoe UI', Tahoma, Calibri, Aptos, sans-serif; color: #1b263b; background: #fff; direction: rtl; }
        h1 { margin: 0 0 4px; font-size: 18px; color: #0d1b2a; }
        .meta { margin: 0 0 10px; font-size: 11.5px; color: #415a77; line-height: 1.6; }
        table { width: 100%; border-collapse: collapse; font-size: 11px; }
        th, td { border: 1px solid #778da9; padding: 4px 6px; text-align: start; vertical-align: top; }
        th { background: #e0e1dd; color: #0d1b2a; font-weight: 700; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; }
        td.n { text-align: center; direction: ltr; unicode-bidi: plaintext; white-space: nowrap; }
        tbody tr:nth-child(even) td { background: #f4f5f2; }`;
    const meta = [...lines, `${rp.rowCount}: ${rows.length}`, `${rp.printedAt}: ${new Date().toLocaleString('ar-IQ')}`].map(esc).join('<br>');
    const html = `<!doctype html><html dir="rtl" lang="ar"><head><meta charset="utf-8"><title>${esc(title)}</title><style>${css}</style></head><body><h1>${esc(title)}</h1><p class="meta">${meta}</p><table><thead><tr><th>#</th>${head}</tr></thead><tbody>${body}</tbody></table></body></html>`;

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
    doc.open();
    doc.write(html);
    doc.close();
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
    window.setTimeout(go, 400);
}

/** Downloads the report's shown columns and rows as CSV (UTF-8 with BOM, for Excel). */
function downloadReport<T>(title: string, columns: Col<T>[], rows: T[]): void {
    const cell = (v: string) => (/[",\n]/.test(v) ? `"${v.replace(/"/g, '""')}"` : v);
    const lines = [columns.map((c) => cell(c.header)).join(','), ...rows.map((r) => columns.map((c) => cell(show(c.value(r)))).join(','))];
    const blob = new Blob(['﻿' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `${title.replace(/[\\/:*?"<>|]/g, '-')}.csv`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    window.setTimeout(() => URL.revokeObjectURL(a.href), 1000);
}

/** «التقارير» — every report at the side panel's filters (as on «سجل الدرجات»); each column shown or hidden; printed alone. */
export default function GradingReports(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().grading.title, href: '/exams' },
        { title: t().grading.reports.title, href: '/exams/reports' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <ReportsContent {...props} />
        </AppLayout>
    );
}

function ReportsContent({ yearId, filters, reports }: Props) {
    const g = t().grading;
    const rp = g.reports;
    const p = g.panel;
    const lookups = useGradingShell()?.lookups;
    const [view, setViewState] = useState<View>(() => {
        const v = stored<string>(VIEW_KEY, 'subjects');

        return (VIEWS as readonly string[]).includes(v) ? (v as View) : 'subjects';
    });
    const setView = (v: View) => {
        setViewState(v);
        window.localStorage.setItem(VIEW_KEY, JSON.stringify(v));
    };
    // The hidden columns of each report — kept in the browser, so a filter or a reload keeps them.
    const [hidden, setHiddenState] = useState<Record<string, string[]>>(() => stored(HIDDEN_KEY, {}));
    const setHidden = (next: Record<string, string[]>) => {
        setHiddenState(next);
        window.localStorage.setItem(HIDDEN_KEY, JSON.stringify(next));
    };

    const rate = (r: { passed: number; results?: number; students?: number }, whole: number) => pct(r.passed, whole);
    const rateTone = (value: number | null) => (value === null ? 0 : value >= 50 ? 1 : 2);
    const statCols = <T extends Stats>(withStudents = true): Col<T>[] => [
        ...(withStudents ? [{ id: 'students', header: rp.students, kind: 'num' as const, value: (r: T) => r.students }] : []),
        { id: 'results', header: rp.results, kind: 'num', value: (r) => r.results },
        { id: 'passed', header: g.resultStatus[1], kind: 'num', value: (r) => r.passed },
        { id: 'failed', header: g.resultStatus[2], kind: 'num', value: (r) => r.failed },
        { id: 'absent', header: g.resultStatus[5], kind: 'num', value: (r) => r.absent },
        { id: 'exempt', header: g.resultStatus[3], kind: 'num', value: (r) => r.exempt },
        { id: 'incomplete', header: g.resultStatus[4], kind: 'num', value: (r) => r.incomplete },
        { id: 'rate', header: rp.passRate, kind: 'status', value: (r) => rate(r, r.results), tone: (r) => rateTone(rate(r, r.results)) },
        { id: 'avg', header: rp.average, kind: 'num', value: (r) => r.average },
        { id: 'highest', header: rp.highest, kind: 'num', value: (r) => r.highest },
        { id: 'lowest', header: rp.lowest, kind: 'num', value: (r) => r.lowest },
    ];
    const withYear = (url: string) => `${url}${url.includes('?') ? '&' : '?'}academic_year_id=${yearId}`;

    const all: Array<Report<never>> = [
        {
            key: 'subjects',
            label: rp.bySubject,
            icon: BarChart3,
            tone: 'education',
            rows: reports.subjects,
            columns: [{ id: 'name', header: g.common.subject, kind: 'name', value: (r: SubjectRow) => r.name }, ...statCols<SubjectRow>(false)],
            open: (r: SubjectRow) => router.visit(withYear(`/exams/results?subject_id=${r.id}`)),
            empty: g.results.empty,
        },
        {
            key: 'distribution',
            label: rp.distribution,
            icon: BarChart3,
            tone: 'sky',
            rows: reports.subjects,
            columns: [
                { id: 'name', header: g.common.subject, kind: 'name', value: (r: SubjectRow) => r.name },
                { id: 'results', header: rp.results, kind: 'num', value: (r: SubjectRow) => r.results },
                ...(['b0', 'b50', 'b60', 'b70', 'b80', 'b90'] as const).map((k, i): Col<SubjectRow> => ({ id: k, header: ['< 50', '50–59', '60–69', '70–79', '80–89', '≥ 90'][i], kind: 'num', value: (r) => r[k] })),
                { id: 'avg', header: rp.average, kind: 'num', value: (r: SubjectRow) => r.average },
            ],
            empty: g.results.empty,
        },
        {
            key: 'sections',
            label: rp.bySection,
            icon: Rows3,
            tone: 'forest',
            rows: reports.sections,
            columns: [
                { id: 'class', header: g.common.className, kind: 'name', value: (r: SectionRow) => r.class_name },
                { id: 'section', header: g.common.sectionName, kind: 'num', value: (r: SectionRow) => r.name },
                { id: 'branch', header: p.branch, kind: 'text', value: (r: SectionRow) => r.branch_name },
                ...statCols<SectionRow>(),
            ],
            open: (r: SectionRow) => router.visit(withYear(`/exams/results?section_id=${r.id}`)),
            empty: g.results.empty,
        },
        {
            key: 'classes',
            label: rp.byClass,
            icon: School,
            tone: 'sky',
            rows: reports.classes,
            columns: [{ id: 'class', header: g.common.className, kind: 'name', value: (r: ClassRow) => r.name }, ...statCols<ClassRow>()],
            empty: g.results.empty,
        },
        {
            key: 'branches',
            label: rp.byBranch,
            icon: GitBranch,
            tone: 'growth',
            rows: reports.branches,
            columns: [
                { id: 'branch', header: p.branch, kind: 'name', value: (r: BranchRow) => r.name },
                { id: 'department', header: p.department, kind: 'text', value: (r: BranchRow) => r.department_name },
                ...statCols<BranchRow>(),
            ],
            empty: g.results.empty,
        },
        {
            key: 'teacherResults',
            label: rp.byTeacher,
            icon: UserRound,
            tone: 'steel',
            rows: reports.teacher_results,
            columns: [
                { id: 'teacher', header: p.teacher, kind: 'name', value: (r: TeacherResultRow) => r.name },
                { id: 'subject', header: g.common.subject, kind: 'text', value: (r: TeacherResultRow) => r.subject_name },
                { id: 'sections', header: rp.sections, kind: 'num', value: (r: TeacherResultRow) => r.sections },
                ...statCols<TeacherResultRow>(),
            ],
            empty: g.results.empty,
        },
        {
            key: 'ranking',
            label: rp.ranking,
            icon: Users,
            tone: 'education',
            rows: reports.ranking,
            columns: [
                { id: 'student', header: g.common.student, kind: 'name', value: (r: RankRow) => r.name },
                { id: 'code', header: rp.code, kind: 'num', value: (r: RankRow) => r.code },
                { id: 'class', header: g.common.className, kind: 'text', value: (r: RankRow) => r.class_name },
                { id: 'section', header: g.common.sectionName, kind: 'num', value: (r: RankRow) => r.section_name },
                { id: 'branch', header: p.branch, kind: 'text', value: (r: RankRow) => r.branch_name },
                { id: 'department', header: p.department, kind: 'text', value: (r: RankRow) => r.department_name },
                { id: 'subjects', header: g.common.subject, kind: 'num', value: (r: RankRow) => r.subjects },
                { id: 'passed', header: g.resultStatus[1], kind: 'num', value: (r: RankRow) => r.passed },
                { id: 'failed', header: g.resultStatus[2], kind: 'status', value: (r: RankRow) => r.failed, tone: (r: RankRow) => (r.failed > 0 ? 2 : 1) },
                { id: 'total', header: rp.total, kind: 'num', value: (r: RankRow) => r.total },
                { id: 'avg', header: rp.average, kind: 'num', value: (r: RankRow) => r.average },
                { id: 'section_rank', header: rp.sectionRank, kind: 'num', value: (r: RankRow) => r.section_rank },
                { id: 'class_rank', header: rp.classRank, kind: 'num', value: (r: RankRow) => r.class_rank },
                { id: 'school_rank', header: rp.schoolRank, kind: 'num', value: (r: RankRow) => r.school_rank },
            ],
            open: (r: RankRow) => router.visit(withYear(`/exams/transcript/${r.id}`)),
            empty: g.results.empty,
        },
        {
            key: 'failing',
            label: rp.failing,
            icon: UserX,
            tone: 'rose',
            rows: reports.failing,
            columns: [
                { id: 'student', header: g.common.student, kind: 'name', value: (r: FailingRow) => r.name },
                { id: 'code', header: rp.code, kind: 'num', value: (r: FailingRow) => r.code },
                { id: 'class', header: g.common.className, kind: 'text', value: (r: FailingRow) => r.class_name },
                { id: 'section', header: g.common.sectionName, kind: 'num', value: (r: FailingRow) => r.section_name },
                { id: 'branch', header: p.branch, kind: 'text', value: (r: FailingRow) => r.branch_name },
                { id: 'subjects', header: g.common.subject, kind: 'num', value: (r: FailingRow) => r.subjects },
                { id: 'failed', header: rp.failedCount, kind: 'status', value: (r: FailingRow) => r.failed, tone: () => 2 },
                { id: 'absent', header: g.resultStatus[5], kind: 'num', value: (r: FailingRow) => r.absent },
                { id: 'failed_subjects', header: rp.failedSubjects, kind: 'text', value: (r: FailingRow) => r.failed_subjects },
            ],
            open: (r: FailingRow) => router.visit(withYear(`/exams/transcript/${r.id}`)),
            empty: g.results.empty,
        },
        {
            key: 'progress',
            label: rp.progress,
            icon: ClipboardList,
            tone: 'amber',
            rows: reports.progress,
            columns: [
                { id: 'name', header: g.common.subject, kind: 'name', value: (r: ProgressRow) => r.name },
                { id: 'sheets', header: g.dashboard.sheetsCol, kind: 'num', value: (r: ProgressRow) => r.sheets },
                { id: 'draft', header: g.dashboard.draftCol, kind: 'num', value: (r: ProgressRow) => r.draft },
                { id: 'review', header: g.dashboard.reviewCol, kind: 'num', value: (r: ProgressRow) => r.in_review },
                { id: 'approved', header: g.dashboard.approvedCol, kind: 'status', value: (r: ProgressRow) => r.approved, tone: (r: ProgressRow) => (r.approved === r.sheets && r.sheets > 0 ? 1 : 0) },
                { id: 'done', header: rp.doneRate, kind: 'num', value: (r: ProgressRow) => pct(r.approved, r.sheets) },
            ],
            open: (r: ProgressRow) => router.visit(withYear(`/exams/review?subject_id=${r.id}`)),
            empty: g.dashboard.noSheets,
        },
        {
            key: 'teachers',
            label: rp.teachers,
            icon: PenLine,
            tone: 'steel',
            rows: reports.teachers,
            columns: [
                { id: 'name', header: g.assignments.teacher, kind: 'name', value: (r: ActivityRow) => r.name },
                { id: 'entries', header: rp.entries, kind: 'num', value: (r: ActivityRow) => r.entries },
                { id: 'current', header: rp.current, kind: 'num', value: (r: ActivityRow) => r.current },
                { id: 'corrections', header: rp.corrections, kind: 'num', value: (r: ActivityRow) => r.corrections },
                { id: 'last', header: rp.lastEntry, kind: 'num', value: (r: ActivityRow) => r.last_entry?.slice(0, 16) ?? null },
            ],
            empty: g.common.noData,
        },
    ] as unknown as Array<Report<never>>;

    const report = (all.find((r) => r.key === view) ?? all[0]) as unknown as Report<Record<string, unknown>>;
    const hiddenHere = hidden[report.key] ?? [];
    const shownColumns = report.columns.filter((c) => !hiddenHere.includes(c.id));
    const toggleColumn = (id: string) =>
        setHidden({ ...hidden, [report.key]: hiddenHere.includes(id) ? hiddenHere.filter((x) => x !== id) : [...hiddenHere, id] });
    const showAll = () => setHidden({ ...hidden, [report.key]: [] });

    // The chosen filters in words (printed under the title).
    const filterLines = useMemo(() => {
        const names = (ids: Ids | undefined, list: Array<{ id: number; name?: string; title?: string }> | undefined) =>
            chosenIds(ids)
                .map((id) => list?.find((x) => x.id === id))
                .map((x) => x?.name ?? x?.title)
                .filter((x): x is string => !!x);
        const parts: Array<[string, string[]]> = [
            [p.branch, names(filters.branch_id, lookups?.branches)],
            [p.department, names(filters.department_id, lookups?.departments)],
            [p.class, names(filters.class_id, lookups?.classes)],
            [p.section, chosenIds(filters.section_id).map((id) => lookups?.sections.find((x) => x.id === id)).filter(Boolean).map((x) => `${x!.class_name} ${x!.name}`)],
            [p.subject, names(filters.subject_id, lookups?.subjects)],
            [p.plan, names(filters.plan_id, lookups?.plans)],
            [p.period, [...new Set(names(filters.period_id, lookups?.periods))]],
            [p.teacher, names(filters.teacher_id, lookups?.teachers)],
            [p.status, chosenIds(filters.status).map((s) => g.resultStatus[s])],
        ];
        const chosen = parts.filter(([, v]) => v.length > 0).map(([k, v]) => `${k}: ${v.join('، ')}`);

        return chosen.length === 0 ? [`${rp.filters}: ${rp.allData}`] : chosen;
    }, [filters, lookups]); // eslint-disable-line react-hooks/exhaustive-deps

    const title = `${rp.title} — ${report.label}${reports.by_period ? ` · ${rp.byPeriod}` : ''}`;
    const printNow = () => printReport(title, filterLines, shownColumns, report.rows);
    const downloadNow = () => downloadReport(title, shownColumns, report.rows);

    // ── Ribbon: «تحرير» = the report and its columns; «تقارير» / «القوائم» = the reports; «أدوات» / «الملف» = print, download.
    const viewCommands: PageRibbonCommand[] = all.map((r) => ({
        id: `grading-report-view-${r.key}`,
        label: r.label,
        icon: r.icon,
        iconTone: r.tone as PageRibbonCommand['iconTone'],
        pressed: view === r.key,
        count: r.rows.length || undefined,
        onSelect: () => setView(r.key),
    }));
    const outputCommands: PageRibbonCommand[] = [
        { id: 'grading-report-print', label: rp.print, icon: Printer, iconTone: 'steel', disabled: shownColumns.length === 0, onSelect: printNow },
        { id: 'grading-report-download', label: rp.download, icon: Download, iconTone: 'ok', disabled: shownColumns.length === 0, onSelect: downloadNow },
    ];
    const hiddenKey = `${report.key}:${hiddenHere.join(',')}`;
    const countsKey = all.map((r) => r.rows.length).join(',');
    const edit = useMemo(
        (): PageRibbonGroup[] => [
            { id: 'grading-reports-views', label: rp.report, commands: viewCommands },
            {
                id: 'grading-reports-columns',
                label: `${rp.columns} — ${report.label}`,
                commands: report.columns.map((c) => ({
                    id: `grading-report-col-${c.id}`,
                    label: c.header,
                    icon: Columns3,
                    iconTone: hiddenHere.includes(c.id) ? ('steel' as const) : ('ok' as const),
                    pressed: !hiddenHere.includes(c.id),
                    onSelect: () => toggleColumn(c.id),
                })),
            },
            {
                id: 'grading-reports-output',
                label: rp.title,
                commands: [{ id: 'grading-report-show-all', label: rp.showAll, icon: Eye, iconTone: 'authority', disabled: hiddenHere.length === 0, onSelect: showAll }, ...outputCommands],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [view, hiddenKey, countsKey, filterLines],
    );
    const lists = useMemo((): PageRibbonGroup[] => [{ id: 'grading-reports-lists', label: rp.title, commands: viewCommands }], [view, countsKey]); // eslint-disable-line react-hooks/exhaustive-deps
    useGradingRibbon('reports', {
        edit,
        lists,
        reports: [...viewCommands, ...outputCommands],
        tools: outputCommands,
        exportUrl: `/exams/results/export?academic_year_id=${yearId}${filtersQuery({ section_id: filters.section_id, subject_id: filters.subject_id, status: filters.status, plan_id: filters.plan_id, branch_id: filters.branch_id, department_id: filters.department_id, class_id: filters.class_id })}`,
        print: printNow,
    });
    const file = useMemo(
        (): PageRibbonGroup[] => [{ id: 'grading-reports-file', label: report.label, commands: outputCommands }],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [view, hiddenKey, countsKey, filterLines],
    );
    useRegisterPageRibbon('file', file);

    const yearSpec = useYearFilterSpec(yearId, (year) => visitWith('/exams/reports', { academic_year_id: year }));
    useAttendanceHomeFilters([yearSpec], null, [yearId, yearSpec.options.length]);

    // ── Side panel: the same filters as «سجل الدرجات» (and the teacher, the result's state), the report, its columns.
    const statuses = chosenIds(filters.status);
    const panel: PanelGroup[] = [
        ...usePlaceFilters('/exams/reports', { academic_year_id: yearId, ...filters }, ['branch', 'department', 'class', 'section', 'subject', 'plan', 'period', 'teacher']),
        statusGroup(p.status, g.resultStatus, [1, 2, 3, 4, 5], statuses, (v) => visitFilters('/exams/reports', yearId, filters as Record<string, unknown>, { status: v })),
        {
            id: 'report-view',
            title: rp.report,
            icon: FileChartColumn,
            tone: 'authority',
            single: true,
            items: all.map((r) => ({ key: `report-${r.key}`, label: r.label, count: r.rows.length, active: r.key === view, onSelect: () => setView(r.key) })),
        },
        {
            id: 'report-columns',
            title: rp.columns,
            icon: Columns3,
            tone: 'sky',
            count: shownColumns.length,
            onClear: hiddenHere.length === 0 ? undefined : showAll,
            items: report.columns.map((c) => ({ key: `col-${c.id}`, label: c.header, active: !hiddenHere.includes(c.id), onSelect: () => toggleColumn(c.id) })),
        },
    ];

    return (
        <GradingPage title={title} current="reports" panel={panel}>
            <AttendanceTable
                key={report.key}
                caption={report.label}
                storageKey={`grading-report-${report.key}`}
                rows={report.rows}
                rowKey={(r) => Number(r.id)}
                columns={shownColumns.map(toColumn)}
                emptyText={shownColumns.length === 0 ? rp.noColumns : report.empty}
                onOpen={report.open}
                columnsPanel={false}
            />
        </GradingPage>
    );
}
