import { router } from "@inertiajs/react";
import {
    ClipboardList,
    FileSpreadsheet,
    History,
    PencilLine,
    Printer,
} from "lucide-react";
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

type View = "exam" | "subject" | "all" | "teacher" | "place";

type Place = {
    section_id: number;
    class_id: number;
    class: string;
    section: string;
};

type Mark = {
    session_id: number;
    exam_type_id: number;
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

type SummaryRow = {
    exam_type_id: number;
    branch_id: number | null;
    department_id: number | null;
    class_id: number;
    section_id: number;
    subject_id: number;
    subject_name: string;
    entered: number;
    absent: number;
    passed: number;
    percent_sum: number;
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
    view: View;
    subject_id: number | null;
    type_counts: Array<{ id: number; count: number }>;
    summary: SummaryRow[];
    place_students: Array<{
        branch_id: number | null;
        department_id: number | null;
        class_id: number;
        section_id: number;
        students: number;
    }>;
    teaching: Array<{
        teacher_id: number;
        teacher_name: string;
        subject_id: number;
        subject_name: string;
        class_id: number;
        section_id: number;
    }>;
    branches: Array<{ id: number; name: string }>;
    departments: Array<{ id: number; branch_id: number | null; name: string }>;
    can_view_teachers: boolean;
    marks: Mark[];
    can_view_grades: boolean;
    can_enter_grades: boolean;
    history: HistoryData | null;
    filters: { academic_year_id: number | null };
};

type Row = { id: number; name: string };

/** One mark column of the student views: a subject in one mark type. */
type Slot = {
    key: string;
    subjectId: number;
    typeId: number;
    header: string;
    label: string;
};

const VIEWS: View[] = ["exam", "subject", "all", "teacher", "place"];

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

/** pass / fail / absent / empty of one seat's current mark (pass = at or above the session's pass mark). */
const cellStatus = (mark: Mark | undefined) =>
    mark === undefined || mark.grade_id === null
        ? "empty"
        : mark.is_absent
          ? "absent"
          : Number(mark.score) >= mark.pass_grade
            ? "pass"
            : "fail";

/** A share as «73.5%» (— without a base). */
const pct = (part: number, whole: number) =>
    whole > 0 ? `${Math.round((part * 1000) / whole) / 10}%` : "—";

/** The rows of a table as a CSV that Excel opens (UTF-8 mark for the Arabic text). */
function downloadCsv(name: string, head: string[], body: string[][]) {
    const csv = [head, ...body]
        .map((line) =>
            line.map((cell) => `"${cell.replace(/"/g, '""')}"`).join(","),
        )
        .join("\r\n");
    const blob = new Blob(["﻿" + csv], { type: "text/csv;charset=utf-8" });
    const link = document.createElement("a");
    link.href = URL.createObjectURL(blob);
    link.download = `${name}.csv`;
    link.click();
    URL.revokeObjectURL(link.href);
}

/** The page with the current choices, some of them changed. */
function navigate(p: Props, over: Record<string, unknown>) {
    visitWith("/results/sheet", {
        academic_year_id: p.filters.academic_year_id,
        section_id: p.section_id,
        term_id: p.term_id,
        exam_type_id: p.exam_type_id ?? 0,
        view: p.view,
        subject_id: p.subject_id,
        ...over,
    });
}

/**
 * «النتائج» (owner's request, 2026-11-29; attendance layout 2026-11-30; views 2026-12-01). The side card «الامتحانات»
 * (in place of the calendar) lists the term's mark types from «الامتحانات» with their marks; the page shows the
 * official marks five ways: one mark type, one subject across the types, every type (a row per student each time,
 * editable — EnterStudentGrade / CorrectStudentGrade with a reason, nothing erased — with «تاريخ الدرجة»), and the
 * sums per teacher · subject · section and per branch · specialization · class · section, whose «تحرير» opens the
 * chosen group's students for editing.
 */
export default function ResultsSheet(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        { title: t().results.resultsSheet.title, href: "/results/sheet" },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            {props.view === "teacher" || props.view === "place" ? (
                <SummaryContent {...props} />
            ) : (
                <SheetContent {...props} />
            )}
        </AppLayout>
    );
}

/** «الامتحانات»: «كل الامتحانات» then each mark type with its marks; the chosen one as the calendar's chosen day. */
function useExamCard(p: Props) {
    const s = t().results.resultsSheet;
    const counts = new Map(p.type_counts.map((row) => [row.id, row.count]));
    const total = p.type_counts.reduce((sum, row) => sum + row.count, 0);
    const items = [
        { id: 0, name: s.allExams, count: total },
        ...p.exam_types.map((type) => ({
            id: type.id,
            name: type.name,
            count: counts.get(type.id) ?? 0,
        })),
    ];

    return {
        title: s.exams,
        content: (
            <div className="sis-att-board__totals" role="list">
                {items.map((item) => {
                    const chosen = (p.exam_type_id ?? 0) === item.id;

                    return (
                        <button
                            key={item.id}
                            type="button"
                            role="listitem"
                            className="sis-att-board__total sis-att-board__total--pick"
                            data-selected={chosen ? "yes" : "no"}
                            aria-current={chosen ? "true" : undefined}
                            onClick={() =>
                                navigate(p, { exam_type_id: item.id })
                            }
                        >
                            <span className="sis-att-board__pick-name">
                                <ClipboardList
                                    className="size-3.5"
                                    aria-hidden
                                />
                                {item.name}
                            </span>
                            <span
                                className="sis-att-board__pick-count"
                                dir="ltr"
                            >
                                {item.count > 0 ? item.count : "—"}
                            </span>
                        </button>
                    );
                })}
            </div>
        ),
    };
}

/** Year · view · term · mark type — the filters every view starts with. */
function useCommonFilterSpecs(p: Props) {
    const s = t().results.resultsSheet;
    const yearSpec = useYearFilterSpec(p.filters.academic_year_id, (year) =>
        visitWith("/results/sheet", { academic_year_id: year, view: p.view }),
    );

    return {
        yearSpec,
        specs: [
            yearSpec,
            {
                key: "view",
                type: "single" as const,
                label: s.view,
                value: p.view,
                options: VIEWS.map((view) => ({
                    value: view,
                    label: s.views[view],
                })),
                onChange: (value: string) =>
                    value !== "" && navigate(p, { view: value }),
            },
            {
                key: "term",
                type: "single" as const,
                label: s.term,
                value: p.term_id === null ? "" : String(p.term_id),
                options: p.terms.map((row) => ({
                    value: String(row.id),
                    label: row.name,
                })),
                onChange: (value: string) =>
                    value !== "" && navigate(p, { term_id: value }),
            },
            {
                key: "type",
                type: "single" as const,
                label: s.markType,
                value: String(p.exam_type_id ?? 0),
                options: [
                    { value: "0", label: s.allExams },
                    ...p.exam_types.map((row) => ({
                        value: String(row.id),
                        label: row.name,
                    })),
                ],
                onChange: (value: string) =>
                    value !== "" && navigate(p, { exam_type_id: value }),
            },
        ],
    };
}

// ── The student views: «حسب الامتحان» · «حسب المادة» · «كل الامتحانات» ──────────────────────────────────────────────

function SheetContent(p: Props) {
    const {
        places,
        section_id: sectionId,
        subjects,
        students,
        can_view_students: canView,
        terms,
        exam_types: examTypes,
        term_id: termId,
        exam_type_id: examTypeId,
        marks,
        can_view_grades: canViewGrades,
        can_enter_grades: canEnter,
        history,
        filters,
        view,
        subject_id: subjectId,
    } = p;
    const s = t().results.resultsSheet;
    const c = t().attendanceSystem.chrome;
    const { showSuccess, showError, showInfo, showInertiaErrors } =
        usePageError();
    const place = places.find((row) => row.section_id === sectionId) ?? null;
    // Direct entry (DEC-061): a term and a mark type; the exam behind them is the system's business.
    const term = terms.find((row) => row.id === termId) ?? null;
    const examType = examTypes.find((row) => row.id === examTypeId) ?? null;
    const subject = subjects.find((row) => row.id === subjectId) ?? null;

    // The mark columns: the subjects in one type, one subject in the types, or every subject in every type.
    const slots: Slot[] = useMemo(() => {
        if (term === null) {
            return [];
        }
        const types = examType ? [examType] : examTypes;
        if (view === "exam") {
            return examType
                ? subjects.map((one) => ({
                      key: `${one.id}:${examType.id}`,
                      subjectId: one.id,
                      typeId: examType.id,
                      header: one.name,
                      label: one.name,
                  }))
                : [];
        }
        if (view === "subject") {
            return subject
                ? types.map((type) => ({
                      key: `${subject.id}:${type.id}`,
                      subjectId: subject.id,
                      typeId: type.id,
                      header: type.name,
                      label: `${subject.name} — ${type.name}`,
                  }))
                : [];
        }

        return subjects.flatMap((one) =>
            types.map((type) => ({
                key: `${one.id}:${type.id}`,
                subjectId: one.id,
                typeId: type.id,
                header: `${one.name} — ${type.name}`,
                label: `${one.name} — ${type.name}`,
            })),
        );
    }, [term, examType, examTypes, subjects, subject, view]);
    const ready = slots.length > 0;

    // enrollment · subject · mark type → its seat and current mark.
    const byKey = useMemo(() => {
        const map = new Map<string, Mark>();
        for (const mark of marks) {
            map.set(
                `${mark.enrollment_id}:${mark.subject_id}:${mark.exam_type_id}`,
                mark,
            );
        }

        return map;
    }, [marks]);
    const markOf = (row: Row, slot: Slot) => byKey.get(`${row.id}:${slot.key}`);

    // «الحالة»: the students with at least one shown mark in the chosen states.
    const [statusPick, setStatusPick] = useState<string[]>([]);
    const rows: Row[] = useMemo(
        () =>
            statusPick.length === 0
                ? students
                : students.filter((row) =>
                      slots.some((slot) =>
                          statusPick.includes(
                              cellStatus(byKey.get(`${row.id}:${slot.key}`)),
                          ),
                      ),
                  ),
        [students, slots, byKey, statusPick],
    );
    const selection = useAttendanceSelection(
        rows,
        (row) => row.id,
        `results-sheet-${view}-${sectionId ?? 0}-${termId ?? 0}-${examTypeId ?? 0}-${subjectId ?? 0}`,
    );

    // «تعديل» edits the marks in the window; «تحرير» (inline) the same values in the table's cells.
    const [edit, setEdit] = useState<{
        rows: Row[];
        values: Record<string, string>;
        reason: string;
        inline?: boolean;
    } | null>(null);
    const cellKey = (rowId: number, slot: Slot) => `${rowId}:${slot.key}`;

    const columns: AttendanceColumn<Row>[] = [
        {
            id: "name",
            header: s.name,
            kind: "name",
            cell: (row) => <bdi>{row.name}</bdi>,
            text: (row) => row.name,
        },
        ...slots.map((slot): AttendanceColumn<Row> => ({
            id: `slot-${slot.key}`,
            header: slot.header,
            kind: "num",
            cell: (row) => {
                const key = cellKey(row.id, slot);

                return edit?.inline && key in edit.values ? (
                    <ResultsCellInput
                        label={`${row.name} — ${slot.label}`}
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
                    markText(markOf(row, slot), s.absent)
                );
            },
            text: (row) => markText(markOf(row, slot), s.absent),
        })),
        ...(view === "exam"
            ? ([
                  {
                      id: "total",
                      header: s.total,
                      kind: "num",
                      cell: () => "—",
                  },
                  {
                      id: "percent",
                      header: s.percent,
                      kind: "num",
                      cell: () => "—",
                  },
                  {
                      id: "failed",
                      header: s.failed,
                      kind: "num",
                      cell: () => "—",
                  },
                  {
                      id: "absences",
                      header: s.absences,
                      kind: "num",
                      cell: () => "—",
                  },
                  { id: "rank", header: s.rank, kind: "num", cell: () => "—" },
                  {
                      id: "grade",
                      header: s.grade,
                      kind: "num",
                      cell: () => "—",
                  },
              ] as AttendanceColumn<Row>[])
            : []),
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
            for (const slot of slots) {
                const mark = markOf(row, slot);
                values[cellKey(row.id, slot)] =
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
            slot: Slot;
            mark: Mark | undefined;
            score: string | null;
            absent: boolean;
        };
        const changes: Change[] = [];
        const problems: string[] = [];
        for (const row of edit.rows) {
            for (const slot of slots) {
                const mark = markOf(row, slot);
                const max = mark?.max_grade ?? 100;
                const text = (edit.values[cellKey(row.id, slot)] ?? "").trim();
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
                            .replace(":subject", `${row.name} — ${slot.label}`)
                            .replace(":max", String(max)),
                    );
                    continue;
                }
                changes.push({
                    row,
                    slot,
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
                              exam_type_id: one.slot.typeId,
                              enrollment_id: one.row.id,
                              subject_id: one.slot.subjectId,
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
        slotKey: string | null;
    } | null>(null);
    const loadHistory = (seatId: number) =>
        router.reload({ only: ["history"], data: { history: seatId } });
    const openHistory = (targets: Row[]) => {
        if (targets.length !== 1) {
            showInfo(s.needOne);

            return;
        }
        const first = slots.find((slot) => markOf(targets[0], slot)?.grade_id);
        setHistoryFor({
            row: targets[0],
            slotKey: first?.key ?? slots[0]?.key ?? null,
        });
        const seat = first ? markOf(targets[0], first) : undefined;
        if (seat) {
            loadHistory(seat.exam_enrollment_id);
        }
    };
    const historySlot = slots.find((slot) => slot.key === historyFor?.slotKey);
    const historySeat =
        historyFor && historySlot
            ? markOf(historyFor.row, historySlot)
            : undefined;
    const shownHistory =
        history &&
        historySeat &&
        history.seat?.exam_enrollment_id === historySeat.exam_enrollment_id
            ? history
            : null;

    const titleText = [
        s.title,
        place ? `${place.class} ${place.section}` : null,
        view === "subject" && subject ? subject.name : null,
        examType ? examType.name : s.allExams,
        term?.name ?? null,
    ]
        .filter(Boolean)
        .join(" — ");

    const exportExcel = () => {
        downloadCsv(
            titleText,
            columns.map((column) => String(column.header)),
            rows.map((row) =>
                columns.map((column) =>
                    column.text ? String(column.text(row)) : "—",
                ),
            ),
        );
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
                            disabled: selection.targets.length !== 1 || !ready,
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
            subjectId,
            view,
            slots,
            marks,
            rows,
            canEnter,
            edit,
            busy,
        ],
    );
    useResultsEditRibbon("results", editGroups);

    const common = useCommonFilterSpecs(p);
    useAttendanceHomeFilters(
        [
            ...common.specs,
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
                    navigate(p, { section_id: value, subject_id: null }),
            },
            ...(view === "subject"
                ? [
                      {
                          key: "subject",
                          type: "single" as const,
                          label: s.subject,
                          value: subjectId === null ? "" : String(subjectId),
                          options: subjects.map((row) => ({
                              value: String(row.id),
                              label: row.name,
                          })),
                          onChange: (value: string) =>
                              value !== "" &&
                              navigate(p, { subject_id: value }),
                      },
                  ]
                : []),
            {
                key: "status",
                type: "multi",
                label: s.statusFilter,
                allLabel: s.all,
                values: statusPick,
                options: ["pass", "fail", "absent", "empty"].map((value) => ({
                    value,
                    label: s.statuses[value],
                })),
                onChange: (values: string[]) => setStatusPick(values),
            },
        ],
        statusPick.length > 0 ? () => setStatusPick([]) : null,
        [
            filters.academic_year_id,
            sectionId,
            termId,
            examTypeId,
            subjectId,
            view,
            statusPick,
            places.length,
            terms.length,
            examTypes.length,
            subjects.length,
            common.yearSpec.options.length,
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
        ...(canViewGrades && term === null && places.length > 0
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

    const status = (code: number) => s.gradeStatuses[code] ?? String(code);

    return (
        <ResultsPage
            title={titleText}
            current="results"
            calendar={useExamCard(p)}
        >
            <AttendanceTable
                caption={titleText}
                storageKey={`results-sheet-${view}-${slots.length}`}
                rows={rows}
                rowKey={(row) => row.id}
                columns={columns}
                emptyText={
                    !canView
                        ? s.noPermission
                        : slots.length === 0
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
                                    ? `${[examType?.name ?? s.allExams, term?.name ?? ""].join(" — ")} — ${s.markHint}`
                                    : row.name,
                            content: (
                                <>
                                    {slots.map((slot) => {
                                        const mark = markOf(row, slot);
                                        const key = cellKey(row.id, slot);

                                        return (
                                            <RegistryTextField
                                                key={key}
                                                label={`${slot.label} (0–${mark?.max_grade ?? 100})`}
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
                        .replace(":subject", historySlot?.label ?? "")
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
                                    value={historyFor.slotKey ?? ""}
                                    display={historySlot?.label ?? "—"}
                                    options={slots.map((slot) => ({
                                        value: slot.key,
                                        label: slot.label,
                                    }))}
                                    onChange={(value) => {
                                        setHistoryFor({
                                            ...historyFor,
                                            slotKey: value,
                                        });
                                        const chosen = slots.find(
                                            (slot) => slot.key === value,
                                        );
                                        const seat = chosen
                                            ? markOf(historyFor.row, chosen)
                                            : undefined;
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

// ── The summary views: «حسب المدرس» · «حسب الفرع والصف والشعبة» ───────────────────────────────────────────────────

type Agg = { entered: number; absent: number; passed: number; percent: number };

type GroupRow = {
    id: number;
    teacherId: number | null;
    teacher: string;
    subjectId: number | null;
    subject: string;
    branchId: number | null;
    departmentId: number | null;
    classId: number;
    sectionId: number;
    students: number | null;
};

function SummaryContent(p: Props) {
    const s = t().results.resultsSheet;
    const c = t().attendanceSystem.chrome;
    const { showInfo, showSuccess } = usePageError();
    const isTeacher = p.view === "teacher";
    const examType = p.exam_types.find((row) => row.id === p.exam_type_id);
    // Every type: only those that hold marks this term (an empty type would add empty columns only).
    const marked = new Set(p.summary.map((row) => row.exam_type_id));
    const types = examType
        ? [examType]
        : p.exam_types.filter((row) => marked.has(row.id));
    const term = p.terms.find((row) => row.id === p.term_id) ?? null;

    const classNames = new Map(
        p.places.map((row) => [row.class_id, row.class]),
    );
    const sectionNames = new Map(
        p.places.map((row) => [row.section_id, row.section]),
    );
    const branchNames = new Map(p.branches.map((row) => [row.id, row.name]));
    const departmentNames = new Map(
        p.departments.map((row) => [row.id, row.name]),
    );

    const [pick, setPick] = useState({
        branch: [] as string[],
        department: [] as string[],
        klass: [] as string[],
        section: [] as string[],
        subject: [] as string[],
        teacher: [] as string[],
    });
    const pass = (chosen: string[], value: number | null) =>
        chosen.length === 0 || chosen.includes(String(value ?? ""));

    // The rows: every main teacher's subject per section (and the marked subject · section pairs without a teacher
    // known), or every place that holds students.
    const rows: GroupRow[] = useMemo(() => {
        const list: GroupRow[] = [];
        if (isTeacher) {
            const seen = new Set<string>();
            for (const row of p.teaching) {
                const key = `${row.teacher_id}:${row.subject_id}:${row.section_id}`;
                if (seen.has(key)) {
                    continue;
                }
                seen.add(key);
                seen.add(`pair:${row.subject_id}:${row.section_id}`);
                list.push({
                    id: list.length + 1,
                    teacherId: row.teacher_id,
                    teacher: row.teacher_name,
                    subjectId: row.subject_id,
                    subject: row.subject_name,
                    branchId: null,
                    departmentId: null,
                    classId: row.class_id,
                    sectionId: row.section_id,
                    students: null,
                });
            }
            for (const row of p.summary) {
                const key = `pair:${row.subject_id}:${row.section_id}`;
                if (seen.has(key)) {
                    continue;
                }
                seen.add(key);
                list.push({
                    id: list.length + 1,
                    teacherId: null,
                    teacher: "—",
                    subjectId: row.subject_id,
                    subject: row.subject_name,
                    branchId: null,
                    departmentId: null,
                    classId: row.class_id,
                    sectionId: row.section_id,
                    students: null,
                });
            }
        } else {
            for (const row of p.place_students) {
                list.push({
                    id: list.length + 1,
                    teacherId: null,
                    teacher: "",
                    subjectId: null,
                    subject: "",
                    branchId: row.branch_id,
                    departmentId: row.department_id,
                    classId: row.class_id,
                    sectionId: row.section_id,
                    students: row.students,
                });
            }
        }

        return list.filter(
            (row) =>
                pass(pick.klass, row.classId) &&
                pass(pick.section, row.sectionId) &&
                (!isTeacher || pass(pick.subject, row.subjectId)) &&
                (!isTeacher || pass(pick.teacher, row.teacherId)) &&
                (isTeacher || pass(pick.branch, row.branchId)) &&
                (isTeacher || pass(pick.department, row.departmentId)),
        );
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [p.teaching, p.summary, p.place_students, isTeacher, pick]);

    // One group's sums in one mark type (the branch / specialization / subject filters narrow the marks counted).
    const aggOf = (row: GroupRow, typeId: number): Agg => {
        const sum: Agg = { entered: 0, absent: 0, passed: 0, percent: 0 };
        for (const one of p.summary) {
            if (
                one.exam_type_id !== typeId ||
                one.section_id !== row.sectionId ||
                (row.subjectId !== null && one.subject_id !== row.subjectId) ||
                (!isTeacher &&
                    (one.branch_id !== row.branchId ||
                        one.department_id !== row.departmentId)) ||
                !pass(pick.branch, one.branch_id) ||
                !pass(pick.department, one.department_id) ||
                !pass(pick.subject, one.subject_id)
            ) {
                continue;
            }
            sum.entered += one.entered;
            sum.absent += one.absent;
            sum.passed += one.passed;
            sum.percent += one.percent_sum;
        }

        return sum;
    };
    const prefix = (type: { name: string }) =>
        types.length > 1 ? `${type.name} — ` : "";
    const average = (agg: Agg) =>
        agg.entered > 0
            ? `${Math.round((agg.percent * 10) / agg.entered) / 10}%`
            : "—";

    const columns: AttendanceColumn<GroupRow>[] = [
        ...(isTeacher
            ? ([
                  {
                      id: "teacher",
                      header: s.teacher,
                      kind: "name",
                      cell: (row: GroupRow) => <bdi>{row.teacher}</bdi>,
                      text: (row: GroupRow) => row.teacher,
                  },
                  {
                      id: "subject",
                      header: s.subject,
                      kind: "text",
                      cell: (row: GroupRow) => row.subject,
                      text: (row: GroupRow) => row.subject,
                  },
              ] as AttendanceColumn<GroupRow>[])
            : ([
                  {
                      id: "branch",
                      header: s.branch,
                      kind: "name",
                      cell: (row: GroupRow) =>
                          branchNames.get(row.branchId ?? 0) ?? "—",
                      text: (row: GroupRow) =>
                          branchNames.get(row.branchId ?? 0) ?? "—",
                  },
                  {
                      id: "department",
                      header: s.department,
                      kind: "text",
                      cell: (row: GroupRow) =>
                          departmentNames.get(row.departmentId ?? 0) ?? "—",
                      text: (row: GroupRow) =>
                          departmentNames.get(row.departmentId ?? 0) ?? "—",
                  },
              ] as AttendanceColumn<GroupRow>[])),
        {
            id: "class",
            header: s.classLabel,
            kind: "text",
            cell: (row) => classNames.get(row.classId) ?? "—",
            text: (row) => classNames.get(row.classId) ?? "—",
        },
        {
            id: "section",
            header: s.sectionLabel,
            kind: "text",
            cell: (row) => sectionNames.get(row.sectionId) ?? "—",
            text: (row) => sectionNames.get(row.sectionId) ?? "—",
        },
        ...(isTeacher
            ? []
            : ([
                  {
                      id: "students",
                      header: s.studentsHeader,
                      kind: "num",
                      cell: (row: GroupRow) => row.students ?? "—",
                      text: (row: GroupRow) => String(row.students ?? "—"),
                  },
              ] as AttendanceColumn<GroupRow>[])),
        ...types.flatMap((type): AttendanceColumn<GroupRow>[] => [
            {
                id: `avg-${type.id}`,
                header: `${prefix(type)}${s.average}`,
                kind: "num",
                cell: (row) => average(aggOf(row, type.id)),
                text: (row) => average(aggOf(row, type.id)),
            },
            {
                id: `pass-${type.id}`,
                header: `${prefix(type)}${s.passRate}`,
                kind: "num",
                cell: (row) => {
                    const agg = aggOf(row, type.id);

                    return pct(agg.passed, agg.entered);
                },
                text: (row) => {
                    const agg = aggOf(row, type.id);

                    return pct(agg.passed, agg.entered);
                },
            },
            {
                id: `entered-${type.id}`,
                header: `${prefix(type)}${s.enteredOf}`,
                kind: "num",
                cell: (row) => {
                    const agg = aggOf(row, type.id);

                    return agg.entered + agg.absent || "—";
                },
                text: (row) => {
                    const agg = aggOf(row, type.id);

                    return String(agg.entered + agg.absent || "—");
                },
            },
            {
                id: `absent-${type.id}`,
                header: `${prefix(type)}${s.absentCount}`,
                kind: "num",
                cell: (row) => aggOf(row, type.id).absent || "—",
                text: (row) => String(aggOf(row, type.id).absent || "—"),
            },
        ]),
    ];

    const groupName = (row: GroupRow) =>
        [
            isTeacher ? `${row.teacher} — ${row.subject}` : null,
            `${classNames.get(row.classId) ?? ""} ${sectionNames.get(row.sectionId) ?? ""}`,
        ]
            .filter(Boolean)
            .join(" — ");
    const viewer = useRowViewer(columns, groupName);
    const selection = useAttendanceSelection(
        rows,
        (row) => row.id,
        `results-sheet-${p.view}-${p.term_id ?? 0}-${p.exam_type_id ?? 0}`,
    );

    // «تحرير» / «تعديل»: the chosen group's students, editable (the teacher's subject, or the section's marks).
    const openGroup = (targets: GroupRow[]) => {
        if (targets.length !== 1) {
            showInfo(s.openGroupOne);

            return;
        }
        const row = targets[0];
        navigate(p, {
            view: isTeacher ? "subject" : p.exam_type_id ? "exam" : "all",
            section_id: row.sectionId,
            subject_id: isTeacher ? row.subjectId : null,
        });
    };

    const titleText = [
        s.title,
        s.views[p.view],
        examType?.name ?? s.allExams,
        term?.name ?? null,
    ]
        .filter(Boolean)
        .join(" — ");

    const editGroups = useMemo(
        (): PageRibbonGroup[] => [
            resultsSelectionGroup(
                "results-sheet-selection",
                selection.targets,
                viewer.open,
                {
                    inline: {
                        active: false,
                        start: openGroup,
                        save: () => undefined,
                        cancel: () => undefined,
                    },
                    modify: openGroup,
                    editLabel: s.openGroup,
                },
            ),
            {
                id: "results-sheet-actions",
                label: c.actions,
                commands: [
                    {
                        id: "results-sheet-group-print",
                        label: s.print,
                        icon: Printer,
                        iconTone: "steel",
                        onSelect: () => window.print(),
                    },
                    {
                        id: "results-sheet-group-excel",
                        label: s.excel,
                        icon: FileSpreadsheet,
                        iconTone: "ok",
                        onSelect: () => {
                            downloadCsv(
                                titleText,
                                columns.map((column) => String(column.header)),
                                rows.map((row) =>
                                    columns.map((column) =>
                                        column.text
                                            ? String(column.text(row))
                                            : "—",
                                    ),
                                ),
                            );
                            showSuccess(s.exported);
                        },
                    },
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets, rows, p.view, p.exam_type_id, p.term_id],
    );
    useResultsEditRibbon("results", editGroups);

    const usedBranches = new Set(p.place_students.map((row) => row.branch_id));
    const usedDepartments = new Set(
        p.place_students.map((row) => row.department_id),
    );
    const classes = [
        ...new Map(p.places.map((row) => [row.class_id, row.class])),
    ];
    const subjectOptions = [
        ...new Map(
            [...p.teaching, ...p.summary].map((row) => [
                row.subject_id,
                row.subject_name,
            ]),
        ),
    ];
    const teacherOptions = [
        ...new Map(p.teaching.map((row) => [row.teacher_id, row.teacher_name])),
    ];
    const multi = (
        key: keyof typeof pick,
        label: string,
        options: Array<{ value: string; label: string }>,
    ) => ({
        key,
        type: "multi" as const,
        label,
        allLabel: s.all,
        values: pick[key],
        options,
        onChange: (values: string[]) => setPick({ ...pick, [key]: values }),
    });
    const common = useCommonFilterSpecs(p);
    const filtered = Object.values(pick).some((values) => values.length > 0);
    useAttendanceHomeFilters(
        [
            ...common.specs,
            multi(
                "branch",
                s.branch,
                p.branches
                    .filter((row) => usedBranches.has(row.id))
                    .map((row) => ({ value: String(row.id), label: row.name })),
            ),
            multi(
                "department",
                s.department,
                p.departments
                    .filter((row) => usedDepartments.has(row.id))
                    .map((row) => ({ value: String(row.id), label: row.name })),
            ),
            multi(
                "klass",
                s.classLabel,
                classes.map(([id, name]) => ({
                    value: String(id),
                    label: name,
                })),
            ),
            multi(
                "section",
                s.sectionLabel,
                p.places.map((row) => ({
                    value: String(row.section_id),
                    label: `${row.class} ${row.section}`,
                })),
            ),
            multi(
                "subject",
                s.subject,
                subjectOptions.map(([id, name]) => ({
                    value: String(id),
                    label: name,
                })),
            ),
            ...(isTeacher
                ? [
                      multi(
                          "teacher",
                          s.teacher,
                          teacherOptions.map(([id, name]) => ({
                              value: String(id),
                              label: name,
                          })),
                      ),
                  ]
                : []),
        ],
        filtered
            ? () =>
                  setPick({
                      branch: [],
                      department: [],
                      klass: [],
                      section: [],
                      subject: [],
                      teacher: [],
                  })
            : null,
        [
            p.filters.academic_year_id,
            p.view,
            p.term_id,
            p.exam_type_id,
            pick,
            p.places.length,
            p.teaching.length,
            p.summary.length,
            common.yearSpec.options.length,
        ],
    );
    useAttendanceMessages([
        ...(!p.can_view_grades
            ? [
                  {
                      key: "results-sheet-grades-right",
                      text: s.noGradesRight,
                      tone: "warning" as const,
                  },
              ]
            : []),
        ...(isTeacher && !p.can_view_teachers
            ? [
                  {
                      key: "results-sheet-teachers-right",
                      text: s.noTeachersRight,
                      tone: "info" as const,
                  },
              ]
            : []),
    ]);

    return (
        <ResultsPage
            title={titleText}
            current="results"
            calendar={useExamCard(p)}
        >
            <AttendanceTable
                caption={titleText}
                storageKey={`results-sheet-${p.view}-${types.length}`}
                rows={rows}
                rowKey={(row) => row.id}
                columns={columns}
                emptyText={s.noSummary}
                selection={selection}
                onOpen={(row) => viewer.open([row])}
            />
            {viewer.element}
        </ResultsPage>
    );
}
