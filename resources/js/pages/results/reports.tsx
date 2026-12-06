import { router } from "@inertiajs/react";
import {
    BookOpen,
    ClipboardCheck,
    FileChartColumn,
    Lightbulb,
    LogIn,
    MessageSquareWarning,
    Printer,
    RefreshCw,
    ScrollText,
    UsersRound,
    type LucideIcon,
} from "lucide-react";
import { useMemo, useState, type ReactNode } from "react";
import {
    AttendanceTable,
    useAttendanceHomeFilters,
    useAttendanceMessages,
    useAttendanceSelection,
    useRowViewer,
    useYearFilterSpec,
    visitWith,
    type AttendanceColumn,
    type IconTone,
} from "@/components/attendance/attendance-chrome";
import {
    ResultsPage,
    resultsSelectionGroup,
    useResultsEditRibbon,
} from "@/components/results/results-chrome";
import { usePageError } from "@/components/sis/page-error-context";
import type { PageRibbonGroup } from "@/components/sis/page-ribbon-context";
import AppLayout from "@/layouts/app-layout";
import { t } from "@/i18n";
import type { BreadcrumbItem } from "@/types";

type Stage = {
    id: number;
    name: string;
    grade_level_id: number;
    sections: Array<{ id: number; name: string; students: number }>;
    subjects: Array<{
        id: number;
        name: string;
        teachers: Record<string, string | null>;
    }>;
};

type Teacher = {
    id: number;
    name: string;
    active: boolean;
    subject_sections: number;
};

/** The figures of the calculated results and the gradebook's marks (DEC-077, the source of /exams). */
type SectionFigure = {
    section_id: number;
    students: number;
    passed_all: number;
    failed: number;
    exempt: number;
    incomplete: number;
    failed_two: number;
    mean: number | null;
};
type Figures = {
    sections: SectionFigure[];
    subjects: Array<{
        class_id: number;
        subject_id: number;
        results: number;
        passed: number;
        failed: number;
        absent: number;
        exempt: number;
        mean: number | null;
        highest: number | null;
        lowest: number | null;
    }>;
    marks: Array<{ subject_id: number; subject: string; section_id: number; marks: number }>;
    teachers: Record<string, number>;
};

type Props = {
    stages: Stage[];
    teachers: Teacher[];
    figures: Figures | null;
    can_view_teachers: boolean;
    generated_at: string;
    filters: { academic_year_id: number | null };
};

const TYPES = [
    "overview",
    "results",
    "subjects",
    "teachers",
    "students",
    "appeals",
    "marks",
    "advice",
] as const;
type ReportType = (typeof TYPES)[number];

const TYPE_ICONS: Record<ReportType, { icon: LucideIcon; tone: IconTone }> = {
    overview: { icon: FileChartColumn, tone: "sky" },
    results: { icon: ScrollText, tone: "education" },
    subjects: { icon: BookOpen, tone: "growth" },
    teachers: { icon: UsersRound, tone: "forest" },
    students: { icon: LogIn, tone: "amber" },
    appeals: { icon: MessageSquareWarning, tone: "rose" },
    marks: { icon: ClipboardCheck, tone: "steel" },
    advice: { icon: Lightbulb, tone: "warning" },
};

/** A report line: its cells by column id, plus the status tone of its first column. */
type Row = { id: number; tone: number; cells: Record<string, ReactNode> };

/**
 * «التقارير الأكاديمية» (owner's request, 2026-11-30; the attendance layout — «تقارير الحضور» is the source): one
 * shared table whose lines follow the report type picked in the ribbon (summary, results, subjects, teachers,
 * students' sign-ins, appeals, marks' history, recommendations). The structure, teachers and counts are read; marks
 * are not, so the result figures are «—» / 0 and no student is named.
 */
export default function ResultsReports(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        { title: t().results.reports.title, href: "/results/reports" },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <ReportsContent {...props} />
        </AppLayout>
    );
}

function ReportsContent({
    stages,
    teachers,
    figures,
    can_view_teachers: canView,
    filters,
}: Props) {
    const r = t().results.reports;
    // The calculated results per section and per class · subject (DEC-077); none yet = the counts stay 0 / «—».
    const bySection = new Map(
        (figures?.sections ?? []).map((row) => [row.section_id, row]),
    );
    const bySubject = new Map(
        (figures?.subjects ?? []).map((row) => [
            `${row.class_id}:${row.subject_id}`,
            row,
        ]),
    );
    const pct = (part: number, whole: number) =>
        whole > 0 ? `${Math.round((part * 1000) / whole) / 10}%` : "—";
    const mean = (value: number | null) =>
        value === null ? "—" : `${Math.round(value * 10) / 10}%`;
    /** The figures of several sections together (a class, the school). */
    const sum = (ids: number[], students: number) => {
        const list = ids
            .map((id) => bySection.get(id))
            .filter((row): row is SectionFigure => row !== undefined);
        const counted = list.reduce((n, row) => n + row.students, 0);
        const weighted = list.reduce(
            (n, row) => n + (row.mean ?? 0) * row.students,
            0,
        );

        return {
            students,
            // Without a calculated result a student is incomplete.
            incomplete:
                students -
                counted +
                list.reduce((n, row) => n + row.incomplete, 0),
            passedAll: list.reduce((n, row) => n + row.passed_all, 0),
            failed: list.reduce((n, row) => n + row.failed, 0),
            exempt: list.reduce((n, row) => n + row.exempt, 0),
            failedTwo: list.reduce((n, row) => n + row.failed_two, 0),
            mean:
                counted > 0 && list.some((row) => row.mean !== null)
                    ? weighted / counted
                    : null,
        };
    };
    const c = t().attendanceSystem.chrome;
    const { showSuccess } = usePageError();
    const [type, setType] = useState<ReportType>(() => {
        if (typeof window === "undefined") {
            return "overview";
        }
        const hash = window.location.hash.slice(1) as ReportType;

        return TYPES.includes(hash) ? hash : "overview";
    });
    const choose = (next: ReportType) => {
        setType(next);
        window.history.replaceState(null, "", `#${next}`);
    };

    const sections = stages.flatMap((stage) =>
        stage.sections.map((section) => ({ ...section, stage: stage.name })),
    );
    const studentTotal = sections.reduce((sum, row) => sum + row.students, 0);
    const busy = teachers.filter((row) => row.subject_sections > 0).length;
    const unassigned = stages.flatMap((stage) =>
        stage.subjects.flatMap((subject) =>
            stage.sections
                .filter((section) => !subject.teachers[String(section.id)])
                .map(() => subject.name),
        ),
    ).length;

    // The recommendations the figures call for (cyber_security's levels).
    const advice: Array<{
        level: 4 | 2 | 3;
        label: string;
        text: string;
        action: string;
    }> = [];
    if (canView && unassigned > 0) {
        advice.push({
            level: 4,
            label: r.urgent,
            text: r.adviceUnassigned.replace(":count", String(unassigned)),
            action: r.adviceUnassignedAction,
        });
    }
    const bare = stages.filter((stage) => stage.subjects.length === 0).length;
    if (canView && bare > 0) {
        advice.push({
            level: 2,
            label: r.followUp,
            text: r.adviceNoSubjects.replace(":count", String(bare)),
            action: r.adviceNoSubjectsAction,
        });
    }
    const emptySections = sections.filter((row) => row.students === 0).length;
    if (emptySections > 0) {
        advice.push({
            level: 2,
            label: r.followUp,
            text: r.adviceEmptySections.replace(
                ":count",
                String(emptySections),
            ),
            action: r.adviceEmptySectionsAction,
        });
    }
    if (canView && teachers.length - busy > 0) {
        advice.push({
            level: 3,
            label: r.worthKnowing,
            text: r.adviceIdle.replace(
                ":count",
                String(teachers.length - busy),
            ),
            action: r.adviceIdleAction,
        });
    }
    advice.push({
        level: 3,
        label: r.worthKnowing,
        text: r.adviceMarks,
        action: r.adviceMarksAction,
    });

    const fact = (
        label: string,
        value: ReactNode,
        tone = 3,
    ): Omit<Row, "id"> => ({ tone, cells: { item: label, value } });
    const factColumns = (): AttendanceColumn<Row>[] => [
        {
            id: "item",
            header: r.item,
            kind: "status",
            tone: (row) => row.tone,
            cell: (row) => row.cells.item,
        },
        {
            id: "value",
            header: r.valueHead,
            kind: "num",
            cell: (row) => row.cells.value,
        },
    ];
    const numbered = (list: Array<Omit<Row, "id">>): Row[] =>
        list.map((row, i) => ({ ...row, id: i + 1 }));
    const outcome = (
        label: string,
        sectionIds: number[],
        students: number,
        tone: number,
    ): Omit<Row, "id"> => {
        const f = sum(sectionIds, students);

        return {
            tone,
            cells: {
                place: label,
                students,
                everyMarkIn: students - f.incomplete,
                passed: f.passedAll,
                failed: f.failed,
                exempt: f.exempt,
                incomplete: f.incomplete,
                passRate: pct(f.passedAll, students),
                failRate: pct(f.failed, students),
                exemptRate: pct(f.exempt, students),
                mean: mean(f.mean),
                failedTwo: f.failedTwo,
            },
        };
    };
    const school = sum(
        sections.map((row) => row.id),
        studentTotal,
    );
    const keyed = (
        ids: Array<[string, string]>,
        firstStatus = true,
    ): AttendanceColumn<Row>[] =>
        ids.map(([id, header], i) => ({
            id,
            header,
            kind:
                i === 0
                    ? firstStatus
                        ? "status"
                        : "name"
                    : typeof id === "string" &&
                        ["subject", "teacher", "text", "action"].includes(id)
                      ? "text"
                      : "num",
            tone: i === 0 && firstStatus ? (row: Row) => row.tone : undefined,
            cell: (row: Row) => row.cells[id],
        }));

    const report = useMemo((): {
        rows: Row[];
        columns: AttendanceColumn<Row>[];
        empty: string;
    } => {
        switch (type) {
            case "overview":
                return {
                    columns: factColumns(),
                    empty: "—",
                    rows: numbered([
                        fact(r.students, studentTotal),
                        fact(r.passedAll, school.passedAll, 1),
                        fact(r.incomplete, school.incomplete, 2),
                        fact(r.failed, school.failed, 4),
                        fact(r.exempt, school.exempt, 5),
                        fact(r.passRate, pct(school.passedAll, studentTotal)),
                        fact(r.appealsWaiting, 0, 0),
                        fact(
                            r.published
                                .replace(":count", "0")
                                .replace(":total", String(sections.length)),
                            `0 / ${sections.length}`,
                            0,
                        ),
                    ]),
                };
            case "results":
                return {
                    columns: keyed([
                        ["place", r.stageSection],
                        ["students", r.students],
                        ["everyMarkIn", r.everyMarkIn],
                        ["passed", r.passed],
                        ["failed", r.failed],
                        ["exempt", r.exempt],
                        ["incomplete", r.incompleteShort],
                        ["passRate", r.passRate],
                        ["failRate", r.failRate],
                        ["exemptRate", r.exemptRate],
                        ["mean", r.mean],
                        ["failedTwo", r.failedTwo],
                    ]),
                    empty: r.noComplete,
                    rows: numbered([
                        ...stages.flatMap((stage) => [
                            ...stage.sections.map((section) =>
                                outcome(
                                    `${stage.name} ${section.name}`,
                                    [section.id],
                                    section.students,
                                    3,
                                ),
                            ),
                            outcome(
                                stage.name,
                                stage.sections.map((section) => section.id),
                                stage.sections.reduce(
                                    (total, section) => total + section.students,
                                    0,
                                ),
                                1,
                            ),
                        ]),
                        outcome(
                            r.department,
                            sections.map((row) => row.id),
                            studentTotal,
                            5,
                        ),
                    ]),
                };
            case "subjects":
                return {
                    columns: keyed([
                        ["class", c.class],
                        ["subject", r.subject],
                        ["staffed", r.sectionsWithTeacher],
                        ["entered", r.marksEntered],
                        ["passed", r.passed],
                        ["absent", r.absent],
                        ["exempt", r.exempt],
                        ["passRate", r.passRate],
                        ["mean", r.mean],
                        ["highest", r.highest],
                        ["lowest", r.lowest],
                    ]),
                    empty: canView ? r.noComplete : r.noPermission,
                    rows: numbered(
                        stages.flatMap((stage) => {
                            const students = stage.sections.reduce(
                                (sum, section) => sum + section.students,
                                0,
                            );

                            return stage.subjects.map((subject) => {
                                const staffed = stage.sections.filter(
                                    (section) =>
                                        subject.teachers[String(section.id)],
                                ).length;
                                const f = bySubject.get(
                                    `${stage.id}:${subject.id}`,
                                );

                                return {
                                    tone:
                                        staffed === stage.sections.length
                                            ? 1
                                            : 4,
                                    cells: {
                                        class: stage.name,
                                        subject: subject.name,
                                        staffed: `${staffed} / ${stage.sections.length}`,
                                        entered: `${f?.results ?? 0} / ${students}`,
                                        passed: f?.passed ?? 0,
                                        absent: f?.absent ?? 0,
                                        exempt: f?.exempt ?? 0,
                                        passRate: f
                                            ? pct(f.passed, f.results)
                                            : "—",
                                        mean: mean(f?.mean ?? null),
                                        highest: mean(f?.highest ?? null),
                                        lowest: mean(f?.lowest ?? null),
                                    },
                                };
                            });
                        }),
                    ),
                };
            case "teachers":
                return {
                    columns: keyed(
                        [
                            ["teacher", r.teacher],
                            ["state", r.state],
                            ["sections", r.subjectSections],
                            ["signIns", r.signIns],
                            ["last", r.lastSignIn],
                        ],
                        false,
                    ).map((column) =>
                        column.id === "state"
                            ? {
                                  ...column,
                                  kind: "status" as const,
                                  tone: (row: Row) => row.tone,
                              }
                            : column,
                    ),
                    empty: canView ? r.noComplete : r.noPermission,
                    rows: numbered(
                        teachers.map((row) => ({
                            tone:
                                (figures?.teachers[String(row.id)] ?? 0) > 0
                                    ? 1
                                    : row.subject_sections > 0
                                      ? 2
                                      : 0,
                            cells: {
                                teacher: row.name,
                                state:
                                    (figures?.teachers[String(row.id)] ?? 0) > 0
                                        ? r.marksIn.replace(
                                              ":count",
                                              String(
                                                  figures?.teachers[
                                                      String(row.id)
                                                  ],
                                              ),
                                          )
                                        : row.subject_sections > 0
                                          ? r.noMarks
                                          : r.teachesNothing,
                                sections: row.subject_sections,
                                signIns: 0,
                                last: r.never,
                            },
                        })),
                    ),
                };
            case "students":
                return {
                    columns: factColumns(),
                    empty: r.noActivity,
                    rows: numbered([
                        fact(r.looked, 0, 1),
                        fact(r.signedNotLooked, 0, 2),
                        fact(r.neverSigned, studentTotal, 4),
                        fact(r.studentSignIns, 0),
                        fact(r.teacherSignIns, 0),
                    ]),
                };
            case "appeals":
                return {
                    columns: factColumns(),
                    empty: r.noAppeals,
                    rows: numbered([
                        fact(r.accepted, 0, 1),
                        fact(r.waiting, 0, 2),
                        fact(r.rejected, 0, 4),
                        fact(r.acceptRate, "—"),
                    ]),
                };
            case "marks":
                return {
                    columns: keyed([
                        ["subject", r.subject],
                        ["place", r.stageSection],
                        ["marks", r.marksEntered],
                    ]),
                    empty: r.noMarksYet,
                    rows: numbered(
                        (figures?.marks ?? []).map((row) => {
                            const place = sections.find(
                                (one) => one.id === row.section_id,
                            );

                            return {
                                tone: 1,
                                cells: {
                                    subject: row.subject,
                                    place: place
                                        ? `${place.stage} ${place.name}`
                                        : "—",
                                    marks: row.marks,
                                },
                            };
                        }),
                    ),
                };
            case "advice":
                return {
                    columns: [
                        {
                            id: "level",
                            header: r.level,
                            kind: "status",
                            tone: (row) => row.tone,
                            cell: (row) => row.cells.level,
                        },
                        {
                            id: "text",
                            header: r.toAdministration,
                            kind: "name",
                            cell: (row) => row.cells.text,
                        },
                        {
                            id: "action",
                            header: r.recommendation,
                            kind: "text",
                            cell: (row) => row.cells.action,
                        },
                    ],
                    empty: r.noAdvice,
                    rows: numbered(
                        advice.map((one) => ({
                            tone: one.level,
                            cells: {
                                level: one.label,
                                text: one.text,
                                action: one.action,
                            },
                        })),
                    ),
                };
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [type, stages, teachers, canView, figures]);

    const selection = useAttendanceSelection(
        report.rows,
        (row) => row.id,
        `results-reports-${type}`,
    );
    const viewer = useRowViewer(report.columns, () => r.tabs[type]);
    const critical = advice.filter((one) => one.level === 4).length;

    const editGroups = useMemo(
        (): PageRibbonGroup[] => [
            resultsSelectionGroup(
                "results-reports-selection",
                selection.targets,
                viewer.open,
                {
                    inline: {
                        active: false,
                        start: null,
                        save: () => undefined,
                        cancel: () => undefined,
                    },
                    modify: null,
                    readOnlyTitle: t().results.editing.reportsReadOnly,
                },
            ),
            {
                id: "results-reports-types",
                label: r.ribbonTabs,
                commands: TYPES.map((key) => ({
                    id: `results-reports-type-${key}`,
                    label: r.tabs[key],
                    icon: TYPE_ICONS[key].icon,
                    iconTone:
                        key === "advice" && critical > 0
                            ? ("danger" as const)
                            : TYPE_ICONS[key].tone,
                    count:
                        key === "advice" && critical > 0 ? critical : undefined,
                    pressed: type === key,
                    onSelect: () => choose(key),
                })),
            },
            {
                id: "results-reports-actions",
                label: c.actions,
                commands: [
                    {
                        id: "results-reports-print",
                        label: r.print,
                        icon: Printer,
                        iconTone: "steel",
                        onSelect: () => window.print(),
                    },
                    {
                        id: "results-reports-refresh",
                        label: r.refresh,
                        icon: RefreshCw,
                        iconTone: "ok",
                        onSelect: () =>
                            router.reload({
                                onSuccess: () => showSuccess(r.refreshed),
                            }),
                    },
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets, type, critical],
    );
    useResultsEditRibbon("reports", editGroups);

    const yearSpec = useYearFilterSpec(filters.academic_year_id, (year) =>
        visitWith("/results/reports", { academic_year_id: year }),
    );
    useAttendanceHomeFilters(
        [
            yearSpec,
            {
                key: "type",
                type: "single",
                label: r.ribbonTabs,
                value: type,
                options: TYPES.map((key) => ({
                    value: key,
                    label: r.tabs[key],
                })),
                onChange: (value: string) =>
                    value !== "" && choose(value as ReportType),
            },
        ],
        null,
        [filters.academic_year_id, type, yearSpec.options.length],
    );
    useAttendanceMessages([
        { key: "results-reports-marks", text: r.marksNote, tone: "info" },
        ...(canView
            ? []
            : [
                  {
                      key: "results-reports-right",
                      text: r.noPermission,
                      tone: "warning" as const,
                  },
              ]),
    ]);

    return (
        <ResultsPage title={`${r.title} — ${r.tabs[type]}`} current="reports">
            <AttendanceTable
                caption={r.tabs[type]}
                storageKey={`results-reports-${type}`}
                rows={report.rows}
                rowKey={(row) => row.id}
                columns={report.columns}
                emptyText={report.empty}
                selection={selection}
                onOpen={(row) => viewer.open([row])}
            />
            {viewer.element}
        </ResultsPage>
    );
}
