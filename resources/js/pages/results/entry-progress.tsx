import { useMemo, useState } from "react";
import { UserX } from "lucide-react";
import {
    AttendanceTable,
    useAttendanceHomeFilters,
    useAttendanceMessages,
    useAttendanceSelection,
    useRowViewer,
    useYearFilterSpec,
    visitWith,
    type AttendanceColumn,
} from "@/components/attendance/attendance-chrome";
import {
    ResultsPage,
    resultsSelectionGroup,
    useResultsEditRibbon,
} from "@/components/results/results-chrome";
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

type Props = {
    stages: Stage[];
    /** «subject:section» → students with a mark (the gradebook's source, DEC-077). */
    entered: Record<string, number>;
    can_view_teachers: boolean;
    filters: { academic_year_id: number | null };
};

/** One row: a subject in one section of a class. */
type Row = {
    id: number;
    classId: number;
    className: string;
    section: string;
    subject: string;
    teacher: string | null;
    students: number;
    /** Students with at least one gradebook mark in the subject (DEC-077). */
    entered: number;
};

/**
 * «نسب إنجاز إدخال الدرجات» (owner's request, 2026-11-29; the attendance layout since 2026-11-30): the cyber_security
 * subjects tab as one shared table — a row per subject of each section: class, section, subject, its main teacher
 * («دون مدرّس» in the bad tone) and «أُدخلت 0 من N» (marks are not read). Filters: year, class, missing teacher.
 */
export default function ResultsEntryProgress(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        {
            title: t().results.entryProgress.title,
            href: "/results/entry-progress",
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <EntryProgressContent {...props} />
        </AppLayout>
    );
}

function EntryProgressContent({
    stages,
    entered,
    can_view_teachers: canView,
    filters,
}: Props) {
    const e = t().results.entryProgress;
    const c = t().attendanceSystem.chrome;
    const [classes, setClasses] = useState<string[]>([]);
    const [missingOnly, setMissingOnly] = useState(false);

    const all: Row[] = useMemo(() => {
        let id = 0;

        return stages.flatMap((stage) =>
            stage.sections.flatMap((section) =>
                stage.subjects.map((subject) => ({
                    id: ++id,
                    classId: stage.id,
                    className: stage.name,
                    section: section.name,
                    subject: subject.name,
                    teacher: subject.teachers[String(section.id)] ?? null,
                    students: section.students,
                    entered: entered[`${subject.id}:${section.id}`] ?? 0,
                })),
            ),
        );
    }, [stages, entered]);
    const rows = useMemo(
        () =>
            all.filter(
                (row) =>
                    (classes.length === 0 ||
                        classes.includes(String(row.classId))) &&
                    (!missingOnly || row.teacher === null),
            ),
        [all, classes, missingOnly],
    );
    const selection = useAttendanceSelection(
        rows,
        (row) => row.id,
        "results-entry-progress",
    );
    const missing = all.filter((row) => row.teacher === null).length;

    const columns: AttendanceColumn<Row>[] = [
        {
            id: "class",
            header: c.class,
            kind: "text",
            cell: (row) => row.className,
        },
        {
            id: "section",
            header: c.section,
            kind: "text",
            cell: (row) => <span dir="ltr">{row.section}</span>,
            text: (row) => row.section,
        },
        {
            id: "subject",
            header: e.subject,
            kind: "name",
            cell: (row) => <bdi>{row.subject}</bdi>,
            text: (row) => row.subject,
        },
        {
            id: "teacher",
            header: e.teacher,
            kind: "status",
            tone: (row) => (row.teacher === null ? 4 : 1),
            cell: (row) => row.teacher ?? e.noTeacher,
        },
        {
            id: "students",
            header: e.studentsHead,
            kind: "num",
            cell: (row) => row.students,
        },
        {
            id: "entered",
            header: e.enteredHead,
            kind: "num",
            cell: (row) =>
                e.entered
                    .replace(":entered", String(row.entered))
                    .replace(":students", String(row.students)),
        },
    ];
    const viewer = useRowViewer(
        columns,
        (row) => `${row.subject} — ${row.className} ${row.section}`,
    );

    const editGroups = useMemo(
        (): PageRibbonGroup[] => [
            resultsSelectionGroup(
                "results-entry-progress-selection",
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
                    readOnlyTitle: t().results.editing.progressReadOnly,
                },
            ),
            {
                id: "results-entry-progress-view",
                label: e.ribbonView,
                commands: [
                    {
                        id: "results-entry-progress-missing",
                        label: e.viewMissing,
                        icon: UserX,
                        iconTone: "danger",
                        count: missing,
                        pressed: missingOnly,
                        onSelect: () => setMissingOnly((now) => !now),
                    },
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets, missingOnly, missing],
    );
    useResultsEditRibbon("subjects", editGroups);

    const yearSpec = useYearFilterSpec(filters.academic_year_id, (year) =>
        visitWith("/results/entry-progress", { academic_year_id: year }),
    );
    useAttendanceHomeFilters(
        [
            yearSpec,
            {
                key: "class",
                type: "multi",
                label: c.class,
                allLabel: c.allClasses,
                values: classes,
                options: stages.map((stage) => ({
                    value: String(stage.id),
                    label: stage.name,
                })),
                onChange: (values: string[]) => setClasses(values),
            },
            {
                key: "teacher",
                type: "single",
                label: e.teacher,
                value: missingOnly ? "missing" : "",
                options: [
                    { value: "", label: e.viewAll },
                    { value: "missing", label: e.viewMissing },
                ],
                onChange: (value: string) =>
                    setMissingOnly(value === "missing"),
            },
        ],
        classes.length > 0 || missingOnly
            ? () => {
                  setClasses([]);
                  setMissingOnly(false);
              }
            : null,
        [
            filters.academic_year_id,
            classes,
            missingOnly,
            stages.length,
            yearSpec.options.length,
        ],
    );
    useAttendanceMessages([
        {
            key: "results-entry-progress-marks",
            text: e.marksNote,
            tone: "info",
        },
        ...(canView
            ? []
            : [
                  {
                      key: "results-entry-progress-right",
                      text: e.noPermission,
                      tone: "warning" as const,
                  },
              ]),
    ]);

    return (
        <ResultsPage title={e.title} current="subjects">
            <AttendanceTable
                caption={e.heading}
                storageKey="results-entry-progress"
                rows={rows}
                rowKey={(row) => row.id}
                columns={columns}
                emptyText={
                    stages.length === 0
                        ? e.noClasses
                        : canView
                          ? e.noneInView
                          : e.noPermission
                }
                selection={selection}
                onOpen={(row) => viewer.open([row])}
            />
            {viewer.element}
        </ResultsPage>
    );
}
