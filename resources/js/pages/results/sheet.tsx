import { FileSpreadsheet, Printer } from "lucide-react";
import { useMemo } from "react";
import {
    AttendanceTable,
    selectionGroup,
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
    useResultsEditRibbon,
} from "@/components/results/results-chrome";
import { usePageError } from "@/components/sis/page-error-context";
import type { PageRibbonGroup } from "@/components/sis/page-ribbon-context";
import AppLayout from "@/layouts/app-layout";
import { t } from "@/i18n";
import type { BreadcrumbItem } from "@/types";

type Place = {
    section_id: number;
    class_id: number;
    class: string;
    section: string;
};

type Props = {
    places: Place[];
    section_id: number | null;
    subjects: Array<{ id: number; name: string }>;
    students: Array<{ id: number; name: string }>;
    can_view_students: boolean;
    filters: { academic_year_id: number | null };
};

type Row = { id: number; name: string };

/**
 * «النتائج» (owner's request, 2026-11-29; the attendance layout since 2026-11-30): one section's results in the shared
 * table — a row per student, a column per subject, then total, %, failed subjects, absences, rank and grade (marks
 * are not read, so «—»). «الصفحة الرئيسية» picks the year and the section; «تحرير» prints or downloads Excel.
 */
export default function ResultsSheet(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        { title: t().results.resultsSheet.title, href: "/results/sheet" },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <SheetContent {...props} />
        </AppLayout>
    );
}

function SheetContent({
    places,
    section_id: sectionId,
    subjects,
    students,
    can_view_students: canView,
    filters,
}: Props) {
    const s = t().results.resultsSheet;
    const c = t().attendanceSystem.chrome;
    const { showSuccess } = usePageError();
    const place = places.find((row) => row.section_id === sectionId) ?? null;
    const rows: Row[] = students;
    const selection = useAttendanceSelection(
        rows,
        (row) => row.id,
        `results-sheet-${sectionId ?? 0}`,
    );

    const dash = () => "—";
    const columns: AttendanceColumn<Row>[] = [
        {
            id: "name",
            header: s.name,
            kind: "name",
            cell: (row) => <bdi>{row.name}</bdi>,
            text: (row) => row.name,
        },
        ...subjects.map((subject): AttendanceColumn<Row> => ({
            id: `subject-${subject.id}`,
            header: subject.name,
            kind: "num",
            cell: dash,
        })),
        { id: "total", header: s.total, kind: "num", cell: dash },
        { id: "percent", header: s.percent, kind: "num", cell: dash },
        { id: "failed", header: s.failed, kind: "num", cell: dash },
        { id: "absences", header: s.absences, kind: "num", cell: dash },
        { id: "rank", header: s.rank, kind: "num", cell: dash },
        { id: "grade", header: s.grade, kind: "num", cell: dash },
    ];
    const viewer = useRowViewer(columns, (row) => row.name);

    const exportExcel = () => {
        const head = [
            s.name,
            ...subjects.map((subject) => subject.name),
            s.total,
            s.percent,
            s.failed,
            s.absences,
            s.rank,
            s.grade,
        ];
        const body = students.map((student) => [
            student.name,
            ...subjects.map(() => "—"),
            "—",
            "—",
            "—",
            "—",
            "—",
            "—",
        ]);
        const csv = [head, ...body]
            .map((line) =>
                line.map((cell) => `"${cell.replace(/"/g, '""')}"`).join(","),
            )
            .join("\r\n");
        // A UTF-8 mark so Excel reads the Arabic text.
        const blob = new Blob(["﻿" + csv], { type: "text/csv;charset=utf-8" });
        const link = document.createElement("a");
        link.href = URL.createObjectURL(blob);
        link.download = `${s.title} - ${place ? `${place.class} ${place.section}` : ""}.csv`;
        link.click();
        URL.revokeObjectURL(link.href);
        showSuccess(s.exported);
    };

    const editGroups = useMemo(
        (): PageRibbonGroup[] => [
            selectionGroup(
                "results-sheet-selection",
                selection.targets,
                viewer.open,
                null,
                { editTitle: c.readOnly },
            ),
            {
                id: "results-sheet-actions",
                label: c.actions,
                commands: [
                    {
                        id: "results-sheet-print",
                        label: s.print,
                        icon: Printer,
                        iconTone: "steel",
                        onSelect: () => window.print(),
                    },
                    {
                        id: "results-sheet-excel",
                        label: s.excel,
                        icon: FileSpreadsheet,
                        iconTone: "ok",
                        onSelect: exportExcel,
                    },
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets, sectionId, students.length, subjects.length],
    );
    useResultsEditRibbon("results", editGroups);

    const yearSpec = useYearFilterSpec(filters.academic_year_id, (year) =>
        visitWith("/results/sheet", { academic_year_id: year }),
    );
    useAttendanceHomeFilters(
        [
            yearSpec,
            {
                key: "section",
                type: "single",
                label: c.section,
                value: sectionId === null ? "" : String(sectionId),
                options: places.map((row) => ({
                    value: String(row.section_id),
                    label: `${row.class} ${row.section}`,
                })),
                onChange: (value: string) =>
                    value !== "" &&
                    visitWith("/results/sheet", {
                        academic_year_id: filters.academic_year_id,
                        section_id: value,
                    }),
            },
        ],
        null,
        [
            filters.academic_year_id,
            sectionId,
            places.length,
            yearSpec.options.length,
        ],
    );
    useAttendanceMessages([
        { key: "results-sheet-marks", text: s.marksNote, tone: "info" },
        ...(canView
            ? []
            : [
                  {
                      key: "results-sheet-right",
                      text: s.noPermission,
                      tone: "warning" as const,
                  },
              ]),
        ...(places.length === 0
            ? [
                  {
                      key: "results-sheet-none",
                      text: s.noSections,
                      tone: "info" as const,
                  },
              ]
            : []),
    ]);

    return (
        <ResultsPage
            title={
                place ? `${s.title} — ${place.class} ${place.section}` : s.title
            }
            current="results"
        >
            <AttendanceTable
                caption={place ? `${place.class} ${place.section}` : s.title}
                storageKey={`results-sheet-${subjects.length}`}
                rows={rows}
                rowKey={(row) => row.id}
                columns={columns}
                emptyText={
                    !canView
                        ? s.noPermission
                        : subjects.length === 0
                          ? s.nothingHint
                          : s.nothing
                }
                selection={selection}
                onOpen={(row) => viewer.open([row])}
            />
            {viewer.element}
        </ResultsPage>
    );
}
