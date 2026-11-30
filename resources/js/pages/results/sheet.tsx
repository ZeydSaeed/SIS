import { router } from "@inertiajs/react";
import { FileSpreadsheet, History, PencilLine, Printer } from "lucide-react";
import { useMemo, useState } from "react";
import {
    AttendanceTable,
    AttendanceWindow,
    postEach,
    useAttendanceHomeFilters,
    useAttendanceMessages,
    useAttendanceSelection,
    useRowViewer,
    useYearFilterSpec,
    visitWith,
    type AttendanceColumn,
} from "@/components/attendance/attendance-chrome";
import { newKey } from "@/components/attendance/attendance-ui";
import {
    RegistryListField,
    RegistryTextField,
} from "@/components/organization/registry-sheet";
import {
    ResultsCellInput,
    ResultsPage,
    resultsSelectionGroup,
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

type Mark = {
    session_id: number;
    subject_id: number;
    subject_name: string;
    max_grade: number;
    pass_grade: number;
    session_status: number;
    exam_enrollment_id: number;
    enrollment_id: number;
    grade_id: number | null;
    score: string | null;
    is_absent: boolean;
    grade_status: number | null;
    entered_at: string | null;
    entered_by: string | null;
};

type HistoryData = {
    seat: {
        exam_enrollment_id: number;
        student_name: string;
        subject_name: string;
        exam_name: string;
        max_grade: number;
    } | null;
    versions: Array<{
        id: number;
        score: string | null;
        is_absent: boolean;
        max_score: string;
        status: number;
        is_current: boolean;
        correction_of_grade_id: number | null;
        entered_by: string | null;
        entered_at: string;
        finalized_at: string | null;
        updated_at: string;
    }>;
    reasons: Record<
        string,
        {
            kind: "corrected" | "voided";
            reason: string;
            by: string | null;
            at: string;
        }
    >;
    reviews: Array<{
        review_number: string;
        grade_id: number;
        status: string;
        reason: string;
        requested_by: string | null;
        requested_at: string | null;
        decided_by: string | null;
        decided_at: string | null;
        decision_note: string | null;
    }>;
};

type Props = {
    places: Place[];
    section_id: number | null;
    subjects: Array<{ id: number; name: string }>;
    students: Array<{ id: number; name: string }>;
    can_view_students: boolean;
    terms: Array<{ id: number; name: string }>;
    exam_types: Array<{ id: number; name: string }>;
    term_id: number | null;
    exam_type_id: number | null;
    exam_id: number | null;
    marks: Mark[];
    can_view_grades: boolean;
    can_enter_grades: boolean;
    history: HistoryData | null;
    filters: { academic_year_id: number | null };
};

type Row = { id: number; name: string };

/** A moment as «2026-11-30 14:05» (the server's ISO / SQL timestamps). */
const when = (value: string | null | undefined) =>
    value ? value.replace("T", " ").slice(0, 16) : "—";

/** A mark as text: the score, «غائب», or «—». */
const markText = (
    mark: { score: string | null; is_absent: boolean } | undefined,
    absent: string,
) =>
    mark === undefined
        ? "—"
        : mark.is_absent
          ? absent
          : mark.score === null
            ? "—"
            : String(Number(mark.score));

/**
 * «النتائج» (owner's request, 2026-11-29; attendance layout 2026-11-30): one section's results in the shared table —
 * a row per student, a column per subject of the chosen exam, with the official marks (owner's choice, 2026-11-30:
 * the official path). «تحرير الدرجات» enters a missing mark (EnterStudentGrade) or changes one (CorrectStudentGrade:
 * void + new mark, with a reason) for the selected students, through the «الدرجات» requests (permission + seat
 * scope) — nothing is ever erased. «تاريخ الدرجة» shows every version of one mark: who entered it and when, its
 * status, how it ended (corrected / voided, by whom, when, why) and the review requests filed on it.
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
    terms,
    exam_types: examTypes,
    term_id: termId,
    exam_type_id: examTypeId,
    exam_id: examId,
    marks,
    can_view_grades: canViewGrades,
    can_enter_grades: canEnter,
    history,
    filters,
}: Props) {
    const s = t().results.resultsSheet;
    const c = t().attendanceSystem.chrome;
    const { showSuccess, showError, showInfo, showInertiaErrors } =
        usePageError();
    const place = places.find((row) => row.section_id === sectionId) ?? null;
    // Direct entry (DEC-061): a term and a mark type; the exam behind them is the system's business.
    const term = terms.find((row) => row.id === termId) ?? null;
    const examType = examTypes.find((row) => row.id === examTypeId) ?? null;
    const ready = term !== null && examType !== null;
    const rows: Row[] = students;
    const selection = useAttendanceSelection(
        rows,
        (row) => row.id,
        `results-sheet-${sectionId ?? 0}-${termId ?? 0}-${examTypeId ?? 0}`,
    );

    // enrollment id → subject id → its seat and current mark.
    const byStudent = useMemo(() => {
        const map = new Map<number, Map<number, Mark>>();
        for (const mark of marks) {
            const own = map.get(mark.enrollment_id) ?? new Map<number, Mark>();
            own.set(mark.subject_id, mark);
            map.set(mark.enrollment_id, own);
        }

        return map;
    }, [marks]);
    const markOf = (row: Row, subjectId: number) =>
        byStudent.get(row.id)?.get(subjectId);
    // «تعديل» edits the marks in the window; «تحرير» (inline) the same values in the table's cells.
    const [edit, setEdit] = useState<{
        rows: Row[];
        values: Record<string, string>;
        reason: string;
        inline?: boolean;
    } | null>(null);
    const cellKey = (rowId: number, subjectId: number) =>
        `${rowId}:${subjectId}`;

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
            cell: (row) => {
                const key = cellKey(row.id, subject.id);

                return edit?.inline && key in edit.values ? (
                    <ResultsCellInput
                        label={`${row.name} — ${subject.name}`}
                        width="4.5rem"
                        value={edit.values[key] ?? ""}
                        onChange={(value) =>
                            setEdit((now) =>
                                now === null
                                    ? now
                                    : {
                                          ...now,
                                          values: {
                                              ...now.values,
                                              [key]: value,
                                          },
                                      },
                            )
                        }
                    />
                ) : (
                    markText(markOf(row, subject.id), s.absent)
                );
            },
            text: (row) => markText(markOf(row, subject.id), s.absent),
        })),
        { id: "total", header: s.total, kind: "num", cell: () => "—" },
        { id: "percent", header: s.percent, kind: "num", cell: () => "—" },
        { id: "failed", header: s.failed, kind: "num", cell: () => "—" },
        { id: "absences", header: s.absences, kind: "num", cell: () => "—" },
        { id: "rank", header: s.rank, kind: "num", cell: () => "—" },
        { id: "grade", header: s.grade, kind: "num", cell: () => "—" },
    ];
    const viewer = useRowViewer(columns, (row) => row.name);

    // ── «تحرير الدرجات»: the selected students' marks in one window ────────────────────────────────────────────
    const [busy, setBusy] = useState(false);
    const openEdit = (targets: Row[], inline = false) => {
        if (!canEnter) {
            showInfo(s.noEnterRight);

            return;
        }
        const values: Record<string, string> = {};
        for (const row of targets) {
            for (const subject of subjects) {
                const mark = markOf(row, subject.id);
                values[cellKey(row.id, subject.id)] =
                    mark === undefined
                        ? ""
                        : markText(mark, "غ").replace("—", "");
            }
        }
        setEdit({ rows: targets, values, reason: "", inline });
    };

    const save = () => {
        if (edit === null) {
            return;
        }
        type Change = {
            row: Row;
            subjectId: number;
            mark: Mark | undefined;
            score: string | null;
            absent: boolean;
        };
        const changes: Change[] = [];
        const problems: string[] = [];
        for (const row of edit.rows) {
            for (const subject of subjects) {
                const mark = markOf(row, subject.id);
                const max = mark?.max_grade ?? 100;
                const text = (
                    edit.values[cellKey(row.id, subject.id)] ?? ""
                ).trim();
                const before =
                    mark === undefined
                        ? ""
                        : markText(mark, "غ").replace("—", "");
                if (
                    text === before ||
                    (text === "" &&
                        (mark === undefined || mark.grade_id === null))
                ) {
                    continue;
                }
                const absent = text === "غ" || text === s.absent;
                const n = Number(text);
                if (
                    !absent &&
                    (text === "" || Number.isNaN(n) || n < 0 || n > max)
                ) {
                    problems.push(
                        s.outOfRange
                            .replace(
                                ":subject",
                                `${row.name} — ${subject.name}`,
                            )
                            .replace(":max", String(max)),
                    );
                    continue;
                }
                changes.push({
                    row,
                    subjectId: subject.id,
                    mark,
                    score: absent ? null : String(n),
                    absent,
                });
            }
        }
        if (
            changes.some((one) => (one.mark?.grade_id ?? null) !== null) &&
            edit.reason.trim().length < 3
        ) {
            if (edit.inline && problems.length === 0) {
                // A changed official mark needs its reason: the same draft continues in the window.
                setEdit({ ...edit, inline: false });
                showInfo(s.reasonRequired);

                return;
            }
            problems.unshift(s.reasonRequired);
        }
        if (problems.length > 0) {
            showError({
                title: t().results.settingsTable.invalid,
                description: problems[0],
                details: problems.slice(1),
            });

            return;
        }
        if (changes.length === 0) {
            showInfo(s.nothingChanged);

            return;
        }
        setBusy(true);
        postEach(
            changes,
            (one) =>
                one.mark === undefined || one.mark.grade_id === null
                    ? {
                          url: "/results/sheet/marks",
                          data: {
                              academic_year_id: filters.academic_year_id,
                              term_id: termId,
                              exam_type_id: examTypeId,
                              enrollment_id: one.row.id,
                              subject_id: one.subjectId,
                              score: one.score,
                              is_absent: one.absent,
                          },
                          key: newKey("results-mark"),
                      }
                    : {
                          url: `/results/sheet/marks/${one.mark.grade_id}/correct`,
                          data: {
                              academic_year_id: filters.academic_year_id,
                              score: one.score,
                              is_absent: one.absent,
                              reason: edit.reason.trim(),
                          },
                          key: newKey("results-mark-correct"),
                      },
            {
                onError: (errors) => showInertiaErrors(errors),
                onDone: () => {
                    setEdit(null);
                    showSuccess(s.saved);
                },
                onFinish: () => setBusy(false),
            },
        );
    };

    // ── «تاريخ الدرجة»: one mark's whole life, loaded on demand (a partial reload of `history`) ─────────────────
    const [historyFor, setHistoryFor] = useState<{
        row: Row;
        subjectId: number | null;
    } | null>(null);
    const loadHistory = (seatId: number) =>
        router.reload({ only: ["history"], data: { history: seatId } });
    const openHistory = (targets: Row[]) => {
        if (targets.length !== 1) {
            showInfo(s.needOne);

            return;
        }
        const first = subjects.find(
            (subject) => markOf(targets[0], subject.id)?.grade_id,
        );
        setHistoryFor({
            row: targets[0],
            subjectId: first?.id ?? subjects[0]?.id ?? null,
        });
        const seat = first ? markOf(targets[0], first.id) : undefined;
        if (seat) {
            loadHistory(seat.exam_enrollment_id);
        }
    };
    const historySeat =
        historyFor && historyFor.subjectId !== null
            ? markOf(historyFor.row, historyFor.subjectId)
            : undefined;
    const shownHistory =
        history &&
        historySeat &&
        history.seat?.exam_enrollment_id === historySeat.exam_enrollment_id
            ? history
            : null;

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
            ...subjects.map((subject) =>
                markText(markOf(student, subject.id), s.absent),
            ),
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
        link.download = `${s.title} - ${place ? `${place.class} ${place.section}` : ""}${ready ? ` - ${examType.name} ${term.name}` : ""}.csv`;
        link.click();
        URL.revokeObjectURL(link.href);
        showSuccess(s.exported);
    };

    const editGroups = useMemo(
        (): PageRibbonGroup[] => [
            resultsSelectionGroup(
                "results-sheet-selection",
                selection.targets,
                viewer.open,
                {
                    inline: {
                        active: edit?.inline === true,
                        start:
                            canEnter && ready
                                ? (targets) => openEdit(targets, true)
                                : null,
                        save,
                        cancel: () => setEdit(null),
                    },
                    modify: canEnter && ready ? openEdit : null,
                    readOnlyTitle: !canEnter ? s.noEnterRight : s.noTermType,
                    extra: [
                        {
                            id: "results-sheet-history",
                            label: s.history,
                            icon: History,
                            iconTone: "education",
                            disabled:
                                selection.targets.length !== 1 ||
                                examId === null,
                            title:
                                selection.targets.length !== 1
                                    ? s.needOne
                                    : s.history,
                            onSelect: () => openHistory(selection.targets),
                        },
                    ],
                },
            ),
            {
                id: "results-sheet-actions",
                label: c.actions,
                commands: [
                    {
                        id: "results-sheet-edit-all",
                        label: `${s.editMarks} (${rows.length})`,
                        icon: PencilLine,
                        iconTone: "amber",
                        disabled:
                            !canEnter ||
                            !ready ||
                            rows.length === 0 ||
                            edit?.inline === true,
                        title: !canEnter ? s.noEnterRight : s.editMarks,
                        onSelect: () => openEdit(rows),
                    },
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
        [
            selection.targets,
            sectionId,
            termId,
            examTypeId,
            examId,
            marks,
            students.length,
            subjects.length,
            canEnter,
            edit,
            busy,
        ],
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
            {
                key: "term",
                type: "single",
                label: s.term,
                value: termId === null ? "" : String(termId),
                options: terms.map((row) => ({
                    value: String(row.id),
                    label: row.name,
                })),
                onChange: (value: string) =>
                    value !== "" &&
                    visitWith("/results/sheet", {
                        academic_year_id: filters.academic_year_id,
                        section_id: sectionId,
                        term_id: value,
                        exam_type_id: examTypeId,
                    }),
            },
            {
                key: "type",
                type: "single",
                label: s.markType,
                value: examTypeId === null ? "" : String(examTypeId),
                options: examTypes.map((row) => ({
                    value: String(row.id),
                    label: row.name,
                })),
                onChange: (value: string) =>
                    value !== "" &&
                    visitWith("/results/sheet", {
                        academic_year_id: filters.academic_year_id,
                        section_id: sectionId,
                        term_id: termId,
                        exam_type_id: value,
                    }),
            },
        ],
        null,
        [
            filters.academic_year_id,
            sectionId,
            termId,
            examTypeId,
            places.length,
            terms.length,
            examTypes.length,
            yearSpec.options.length,
        ],
    );
    useAttendanceMessages([
        ...(canView
            ? []
            : [
                  {
                      key: "results-sheet-right",
                      text: s.noPermission,
                      tone: "warning" as const,
                  },
              ]),
        ...(!canViewGrades
            ? [
                  {
                      key: "results-sheet-grades-right",
                      text: s.noGradesRight,
                      tone: "warning" as const,
                  },
              ]
            : []),
        ...(canViewGrades && !ready && places.length > 0
            ? [
                  {
                      key: "results-sheet-no-term-type",
                      text: s.noTermType,
                      tone: "info" as const,
                  },
              ]
            : []),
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

    const titleText = [
        s.title,
        place ? `${place.class} ${place.section}` : null,
        ready ? `${examType.name} — ${term.name}` : null,
    ]
        .filter(Boolean)
        .join(" — ");
    const status = (code: number) => s.gradeStatuses[code] ?? String(code);

    return (
        <ResultsPage title={titleText} current="results">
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
                onOpen={(row) =>
                    edit?.inline
                        ? undefined
                        : canEnter && ready
                          ? openEdit([row])
                          : viewer.open([row])
                }
            />

            {viewer.element}

            {edit !== null && !edit.inline ? (
                <AttendanceWindow
                    title={
                        edit.rows.length === 1
                            ? s.editMarksOf.replace(
                                  ":student",
                                  edit.rows[0].name,
                              )
                            : `${s.editMarks} (${edit.rows.length})`
                    }
                    columns={2}
                    pending={busy}
                    confirmLabel={t().results.settingsTable.save}
                    onConfirm={save}
                    onClose={() => setEdit(null)}
                    sections={[
                        ...edit.rows.map((row) => ({
                            id: `results-sheet-edit-${row.id}`,
                            title:
                                edit.rows.length === 1
                                    ? `${ready ? `${examType.name} — ${term.name}` : ""} — ${s.markHint}`
                                    : row.name,
                            content: (
                                <>
                                    {subjects.map((subject) => {
                                        const mark = markOf(row, subject.id);
                                        const key = cellKey(row.id, subject.id);

                                        return (
                                            <RegistryTextField
                                                key={key}
                                                label={`${subject.name} (0–${mark?.max_grade ?? 100})`}
                                                editing
                                                dir="ltr"
                                                value={edit.values[key] ?? ""}
                                                onChange={(value) =>
                                                    setEdit({
                                                        ...edit,
                                                        values: {
                                                            ...edit.values,
                                                            [key]: value,
                                                        },
                                                    })
                                                }
                                            />
                                        );
                                    })}
                                </>
                            ),
                        })),
                        {
                            id: "results-sheet-edit-reason",
                            title: s.reason,
                            content: (
                                <RegistryTextField
                                    label={s.reasonRequired}
                                    editing
                                    value={edit.reason}
                                    onChange={(reason) =>
                                        setEdit({ ...edit, reason })
                                    }
                                />
                            ),
                        },
                    ]}
                />
            ) : null}

            {historyFor !== null ? (
                <AttendanceWindow
                    title={s.historyOf
                        .replace(
                            ":subject",
                            subjects.find(
                                (subject) =>
                                    subject.id === historyFor.subjectId,
                            )?.name ?? "",
                        )
                        .replace(":student", historyFor.row.name)}
                    wide
                    onClose={() => setHistoryFor(null)}
                    sections={[
                        {
                            id: "results-sheet-history-subject",
                            title: s.historyChoose,
                            content: (
                                <RegistryListField
                                    label={s.historyChoose}
                                    editing
                                    value={
                                        historyFor.subjectId === null
                                            ? ""
                                            : String(historyFor.subjectId)
                                    }
                                    display={
                                        subjects.find(
                                            (subject) =>
                                                subject.id ===
                                                historyFor.subjectId,
                                        )?.name ?? "—"
                                    }
                                    options={subjects.map((subject) => ({
                                        value: String(subject.id),
                                        label: subject.name,
                                    }))}
                                    onChange={(value) => {
                                        const subjectId = Number(value);
                                        setHistoryFor({
                                            ...historyFor,
                                            subjectId,
                                        });
                                        const seat = markOf(
                                            historyFor.row,
                                            subjectId,
                                        );
                                        if (seat) {
                                            loadHistory(
                                                seat.exam_enrollment_id,
                                            );
                                        }
                                    }}
                                />
                            ),
                        },
                        {
                            id: "results-sheet-history-versions",
                            title: s.versions,
                            plain: true,
                            content: (
                                <AttendanceTable
                                    caption={s.versions}
                                    storageKey="results-sheet-history"
                                    rows={(shownHistory?.versions ?? []).map(
                                        (version, i) => ({
                                            ...version,
                                            n: i + 1,
                                        }),
                                    )}
                                    rowKey={(version) => version.id}
                                    fit={false}
                                    emptyText={
                                        historySeat
                                            ? shownHistory
                                                ? s.noHistory
                                                : t().dialog.working
                                            : s.noSeat
                                    }
                                    columns={[
                                        {
                                            id: "n",
                                            header: s.version,
                                            kind: "num",
                                            cell: (version) => version.n,
                                        },
                                        {
                                            id: "value",
                                            header: s.value,
                                            kind: "num",
                                            cell: (version) =>
                                                `${markText(version, s.absent)} / ${Number(version.max_score)}`,
                                        },
                                        {
                                            id: "status",
                                            header: s.status,
                                            kind: "status",
                                            tone: (version) =>
                                                version.is_current
                                                    ? version.status === 4
                                                        ? 1
                                                        : 3
                                                    : 0,
                                            cell: (version) =>
                                                version.is_current
                                                    ? `${status(version.status)} · ${s.current}`
                                                    : status(version.status),
                                        },
                                        {
                                            id: "by",
                                            header: s.enteredBy,
                                            kind: "text",
                                            cell: (version) =>
                                                version.entered_by ?? "—",
                                        },
                                        {
                                            id: "at",
                                            header: s.enteredAt,
                                            kind: "text",
                                            cell: (version) => (
                                                <span dir="ltr">
                                                    {when(version.entered_at)}
                                                </span>
                                            ),
                                        },
                                        {
                                            id: "final",
                                            header: s.finalizedAt,
                                            kind: "text",
                                            cell: (version) => (
                                                <span dir="ltr">
                                                    {when(version.finalized_at)}
                                                </span>
                                            ),
                                        },
                                        {
                                            id: "ended",
                                            header: s.ended,
                                            kind: "text",
                                            cell: (version) => {
                                                const end =
                                                    shownHistory?.reasons[
                                                        String(version.id)
                                                    ];
                                                if (
                                                    version.is_current ||
                                                    !end
                                                ) {
                                                    return "—";
                                                }

                                                return `${end.kind === "corrected" ? s.correctedEnd : s.voidedEnd} · ${end.by ?? "—"} · ${when(end.at)}`;
                                            },
                                        },
                                        {
                                            id: "reason",
                                            header: s.endReason,
                                            kind: "text",
                                            cell: (version) =>
                                                shownHistory?.reasons[
                                                    String(version.id)
                                                ]?.reason ?? "—",
                                        },
                                    ]}
                                />
                            ),
                        },
                        {
                            id: "results-sheet-history-reviews",
                            title: s.reviews,
                            plain: true,
                            content: (
                                <AttendanceTable
                                    caption={s.reviews}
                                    storageKey="results-sheet-history-reviews"
                                    rows={(shownHistory?.reviews ?? []).map(
                                        (review, i) => ({
                                            ...review,
                                            id: i + 1,
                                        }),
                                    )}
                                    rowKey={(review) => review.id}
                                    fit={false}
                                    emptyText={s.noReviews}
                                    columns={[
                                        {
                                            id: "number",
                                            header: s.reviewNumber,
                                            kind: "text",
                                            cell: (review) => (
                                                <span dir="ltr">
                                                    {review.review_number}
                                                </span>
                                            ),
                                        },
                                        {
                                            id: "status",
                                            header: s.status,
                                            kind: "text",
                                            cell: (review) => review.status,
                                        },
                                        {
                                            id: "reason",
                                            header: s.reviewReason,
                                            kind: "name",
                                            cell: (review) => review.reason,
                                        },
                                        {
                                            id: "by",
                                            header: s.requestedBy,
                                            kind: "text",
                                            cell: (review) =>
                                                review.requested_by ?? "—",
                                        },
                                        {
                                            id: "at",
                                            header: s.requestedAt,
                                            kind: "text",
                                            cell: (review) => (
                                                <span dir="ltr">
                                                    {when(review.requested_at)}
                                                </span>
                                            ),
                                        },
                                        {
                                            id: "decided",
                                            header: s.decidedBy,
                                            kind: "text",
                                            cell: (review) =>
                                                review.decided_by ?? "—",
                                        },
                                        {
                                            id: "decidedAt",
                                            header: s.decidedAt,
                                            kind: "text",
                                            cell: (review) => (
                                                <span dir="ltr">
                                                    {when(review.decided_at)}
                                                </span>
                                            ),
                                        },
                                        {
                                            id: "note",
                                            header: s.decisionNote,
                                            kind: "text",
                                            cell: (review) =>
                                                review.decision_note ?? "—",
                                        },
                                    ]}
                                />
                            ),
                        },
                    ]}
                />
            ) : null}
        </ResultsPage>
    );
}
