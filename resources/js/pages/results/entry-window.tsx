import {
    AlertTriangle,
    EyeOff,
    LayoutGrid,
    Lock,
    LockOpen,
    Megaphone,
} from "lucide-react";
import { useEffect, useMemo, useRef, useState } from "react";
import {
    AttendanceTable,
    AttendanceWindow,
    useAttendanceHomeFilters,
    useAttendanceMessages,
    useAttendanceSelection,
    useRowViewer,
    useYearFilterSpec,
    visitWith,
    type AttendanceColumn,
} from "@/components/attendance/attendance-chrome";
import { RegistryListField } from "@/components/organization/registry-sheet";
import {
    ResultsCellSelect,
    ResultsPage,
    resultsSelectionGroup,
    useResultsEditRibbon,
    useStoredResultsSettings,
} from "@/components/results/results-chrome";
import { usePageError } from "@/components/sis/page-error-context";
import type { PageRibbonGroup } from "@/components/sis/page-ribbon-context";
import AppLayout from "@/layouts/app-layout";
import { t } from "@/i18n";
import type { BreadcrumbItem } from "@/types";

type Structure = {
    branches: Array<{ id: number; code: string; name: string }>;
    /** The places that hold students: only these are listed (owner's request, 2026-11-30). */
    places: Array<{
        branch_id: number;
        department_id: number | null;
        section_id: number;
    }>;
    departments: Array<{
        id: number;
        branch_id: number | null;
        code: string;
        name: string;
    }>;
    classes: Array<{
        id: number;
        code: string;
        name: string;
        grade_level_id: number;
    }>;
    sections: Array<{
        id: number;
        class_id: number;
        code: string;
        name: string;
    }>;
};

type Props = {
    structure: Structure;
    filters: { academic_year_id: number | null };
};

/** One place: a section of a specialization's class in a branch. */
type Row = {
    id: number;
    branchId: number;
    branch: string;
    departmentId: number | null;
    department: string;
    classId: number;
    className: string;
    section: string;
};

type Status = "published" | "unpublished";

/** A place's stored key: branch · specialization · class · section (the row number is only for the table). */
const placeKey = (row: Row): string => `${row.branchId}:${row.departmentId ?? 0}:${row.classId}:${row.section}`;

/** A place's state while it is edited («تحرير» in the table / «تعديل» in the window). */
type Draft = Record<number, { published: boolean; open: boolean }>;

/**
 * «إدخال الدرجات / إعلان النتائج للطلبة» (owner's request, 2026-11-28; the attendance layout since 2026-11-30): the
 * school's places (الفرع · الاختصاص · الصف · الشعبة, from the year's structure) as the shared table with each one's
 * state; «المحدد» publishes or hides the selected places (the confirmation in the shared window), «الإجراءات» opens
 * or closes mark entry and hides every result. cyber_security's rules: publish only with entry closed; open entry
 * only with nothing published. Stored per school and year (2026-12-01).
 */
export default function ResultsEntryWindow(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        { title: t().results.entryWindow.title, href: "/results/entry-window" },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <EntryWindowContent {...props} />
        </AppLayout>
    );
}

function EntryWindowContent({ structure, filters }: Props) {
    const w = t().results.entryWindow;
    const c = t().attendanceSystem.chrome;
    const e = t().results.editing;
    const { showInfo, showSuccess, showError } = usePageError();
    // Mark entry is open or closed per place (owner's request, 2026-11-30): only the selected rows change.
    // Stored per school and year (owner's request, 2026-12-01): which places have mark entry open / results published.
    const storedSettings = useStoredResultsSettings("entry-window");
    const initial = (storedSettings.stored ?? {}) as { open?: string[]; published?: string[] };
    const [openRows, setOpenRows] = useState<Set<string>>(() => new Set(initial.open ?? []));
    const [published, setPublished] = useState<Set<string>>(() => new Set(initial.published ?? []));
    const firstRun = useRef(true);
    useEffect(() => {
        if (firstRun.current) {
            firstRun.current = false;

            return;
        }
        storedSettings.save({ open: [...openRows].sort(), published: [...published].sort() });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [openRows, published]);
    const [confirming, setConfirming] = useState<Row[] | null>(null);
    const [edit, setEdit] = useState<{
        rows: Row[];
        draft: Draft;
        inline: boolean;
    } | null>(null);
    const [statuses, setStatuses] = useState<Status[]>([]);
    const [place, setPlace] = useState({
        branch: [] as string[],
        department: [] as string[],
        class: [] as string[],
        section: [] as string[],
    });

    // الفرع · الاختصاص · الصف (grade order) · الشعبة (A, B, …) — only the places that hold students.
    const all: Row[] = useMemo(() => {
        const list: Row[] = [];
        let id = 0;
        const classes = [...structure.classes].sort(
            (a, b) => a.grade_level_id - b.grade_level_id || a.id - b.id,
        );
        for (const branch of structure.branches) {
            const own = structure.departments.filter(
                (row) => row.branch_id === branch.id,
            );
            for (const department of own.length > 0 ? own : [null]) {
                for (const klass of classes) {
                    for (const section of structure.sections
                        .filter(
                            (row) =>
                                row.class_id === klass.id &&
                                structure.places.some(
                                    (place) =>
                                        place.branch_id === branch.id &&
                                        place.department_id ===
                                            (department?.id ?? null) &&
                                        place.section_id === row.id,
                                ),
                        )
                        .sort((a, b) => a.name.localeCompare(b.name, "en"))) {
                        list.push({
                            id: ++id,
                            branchId: branch.id,
                            branch: branch.name,
                            departmentId: department?.id ?? null,
                            department: department?.name ?? w.noDepartment,
                            classId: klass.id,
                            className: klass.name,
                            section: section.name,
                        });
                    }
                }
            }
        }

        return list;
    }, [structure, w.noDepartment]);

    const pass = (chosen: string[], value: string) =>
        chosen.length === 0 || chosen.includes(value);
    const rows = useMemo(
        () =>
            all.filter(
                (row) =>
                    pass(place.branch, String(row.branchId)) &&
                    pass(place.department, String(row.departmentId ?? "")) &&
                    pass(place.class, String(row.classId)) &&
                    pass(place.section, row.section) &&
                    (statuses.length === 0 ||
                        statuses.includes(
                            published.has(placeKey(row)) ? "published" : "unpublished",
                        )),
            ),
        [all, place, published, statuses],
    );
    const selection = useAttendanceSelection(
        rows,
        (row) => row.id,
        "results-entry-window",
    );

    const columns: AttendanceColumn<Row>[] = [
        {
            id: "branch",
            header: w.branch,
            kind: "text",
            cell: (row) => row.branch,
        },
        {
            id: "department",
            header: w.department,
            kind: "text",
            cell: (row) => row.department,
        },
        {
            id: "class",
            header: w.classLabel,
            kind: "name",
            cell: (row) => row.className,
        },
        {
            id: "section",
            header: w.sectionLabel,
            kind: "num",
            cell: (row) => <span dir="ltr">{row.section}</span>,
            text: (row) => row.section,
        },
        {
            id: "state",
            header: c.statuses,
            kind: "status",
            tone: (row) => (published.has(placeKey(row)) ? 1 : 2),
            cell: (row) => {
                const draft = inlineDraft(row);

                return draft ? (
                    <ResultsCellSelect
                        label={`${c.statuses}: ${placeName(row)}`}
                        value={draft.published ? "1" : "0"}
                        options={publishedOptions}
                        onChange={(value) =>
                            setDraft([row], { published: value === "1" })
                        }
                    />
                ) : published.has(placeKey(row)) ? (
                    w.statusPublished
                ) : (
                    w.statusUnpublished
                );
            },
            text: (row) =>
                published.has(placeKey(row)) ? w.statusPublished : w.statusUnpublished,
        },
        {
            id: "entry",
            header: w.entryTitle,
            kind: "status",
            tone: (row) => (openRows.has(placeKey(row)) ? 3 : 0),
            cell: (row) => {
                const draft = inlineDraft(row);

                return draft ? (
                    <ResultsCellSelect
                        label={`${w.entryTitle}: ${placeName(row)}`}
                        value={draft.open ? "1" : "0"}
                        options={entryOptions}
                        onChange={(value) =>
                            setDraft([row], { open: value === "1" })
                        }
                    />
                ) : openRows.has(placeKey(row)) ? (
                    w.stateOpen
                ) : (
                    w.stateClosed
                );
            },
            text: (row) => (openRows.has(placeKey(row)) ? w.stateOpen : w.stateClosed),
        },
    ];
    const viewer = useRowViewer(columns, placeName);

    // ── «تحرير» / «تعديل»: the selected places' state, saved under the page's rules ─────────────────────────────
    function placeName(row: Row): string {
        return `${row.className} ${row.section} — ${row.branch}`;
    }
    function inlineDraft(row: Row) {
        return edit?.inline ? edit.draft[row.id] : undefined;
    }
    const publishedOptions = [
        { value: "1", label: w.statusPublished },
        { value: "0", label: w.statusUnpublished },
    ];
    const entryOptions = [
        { value: "1", label: w.stateOpen },
        { value: "0", label: w.stateClosed },
    ];
    const startEdit = (targets: Row[], inline: boolean) => {
        const draft: Draft = {};
        targets.forEach((row) => {
            draft[row.id] = {
                published: published.has(placeKey(row)),
                open: openRows.has(placeKey(row)),
            };
        });
        setEdit({ rows: targets, draft, inline });
    };
    const setDraft = (
        targets: Row[],
        change: Partial<{ published: boolean; open: boolean }>,
    ) =>
        setEdit((now) => {
            if (now === null) {
                return now;
            }
            const draft = { ...now.draft };
            targets.forEach((row) => {
                draft[row.id] = { ...draft[row.id], ...change };
            });

            return { ...now, draft };
        });
    const saveEdit = () => {
        if (edit === null) {
            return;
        }
        const { rows: edited, draft } = edit;
        // cyber_security's rules: a place is never published while its mark entry is open.
        const clash = edited.filter(
            (row) => draft[row.id].published && draft[row.id].open,
        );
        if (clash.length > 0) {
            showError({
                title: t().results.settingsTable.invalid,
                description: e.clash,
                details: clash.map(placeName),
            });

            return;
        }
        const changed = edited.filter(
            (row) =>
                draft[row.id].published !== published.has(placeKey(row)) ||
                draft[row.id].open !== openRows.has(placeKey(row)),
        );
        setEdit(null);
        if (changed.length === 0) {
            showInfo(e.nothingChanged);

            return;
        }
        const apply = (now: Set<string>, key: "published" | "open") => {
            const next = new Set(now);
            changed.forEach((row) =>
                draft[row.id][key] ? next.add(placeKey(row)) : next.delete(placeKey(row)),
            );

            return next;
        };
        setPublished((now) => apply(now, "published"));
        setOpenRows((now) => apply(now, "open"));
        showSuccess(e.saved);
    };
    /** The window's value for several places: theirs when they agree, else «بلا تغيير». */
    const common = (key: "published" | "open"): string => {
        if (edit === null) {
            return "";
        }
        const seen = new Set(edit.rows.map((row) => edit.draft[row.id][key]));

        return seen.size === 1 ? ([...seen][0] ? "1" : "0") : "";
    };

    // cyber_security's rules, per place: publish only where entry is closed; open entry only where nothing is published.
    const publish = (targets: Row[]) => {
        const free = targets.filter((row) => !published.has(placeKey(row)));
        if (free.length === 0) {
            showInfo(w.nothingToChoose);

            return;
        }
        const closed = free.filter((row) => !openRows.has(placeKey(row)));
        if (closed.length === 0) {
            showInfo(w.closeFirst);

            return;
        }
        setConfirming(closed);
    };
    const openEntry = (targets: Row[]) => {
        const free = targets.filter((row) => !published.has(placeKey(row)));
        if (free.length === 0) {
            showInfo(w.hideBeforeOpen);

            return;
        }
        setOpenRows((now) => new Set([...now, ...free.map((row) => placeKey(row))]));
    };
    const closeEntry = (targets: Row[]) =>
        setOpenRows((now) => {
            const next = new Set(now);
            targets.forEach((row) => next.delete(placeKey(row)));

            return next;
        });
    const hide = (targets: Row[]) => {
        const shown = targets.filter((row) => published.has(placeKey(row)));
        if (shown.length === 0) {
            showInfo(w.nothingPublished);

            return;
        }
        setPublished((now) => {
            const next = new Set(now);
            shown.forEach((row) => next.delete(placeKey(row)));

            return next;
        });
    };

    const counts = {
        published: all.filter((row) => published.has(placeKey(row))).length,
        unpublished: all.filter((row) => !published.has(placeKey(row))).length,
    };

    const editGroups = useMemo(
        (): PageRibbonGroup[] => [
            resultsSelectionGroup(
                "results-entry-window-selection",
                selection.targets,
                viewer.open,
                {
                    inline: {
                        active: edit?.inline === true,
                        start: (targets) => startEdit(targets, true),
                        save: saveEdit,
                        cancel: () => setEdit(null),
                    },
                    modify: (targets) => startEdit(targets, false),
                    extra: [
                        {
                            id: "results-entry-window-open",
                            label: w.open,
                            icon: LockOpen,
                            iconTone: "ok",
                            disabled: selection.targets.length === 0,
                            pressed:
                                selection.targets.length > 0 &&
                                selection.targets.every((row) =>
                                    openRows.has(placeKey(row)),
                                ),
                            title:
                                selection.targets.length === 0
                                    ? w.chooseFirst
                                    : w.open,
                            onSelect: () => openEntry(selection.targets),
                        },
                        {
                            id: "results-entry-window-close",
                            label: w.close,
                            icon: Lock,
                            iconTone: "warning",
                            disabled: selection.targets.length === 0,
                            pressed:
                                selection.targets.length > 0 &&
                                selection.targets.every(
                                    (row) => !openRows.has(placeKey(row)),
                                ),
                            title:
                                selection.targets.length === 0
                                    ? w.chooseFirst
                                    : w.close,
                            onSelect: () => closeEntry(selection.targets),
                        },
                        {
                            id: "results-entry-window-publish",
                            label: w.publish,
                            icon: Megaphone,
                            iconTone: "education",
                            disabled: selection.targets.length === 0,
                            title:
                                selection.targets.length === 0
                                    ? w.chooseFirst
                                    : w.publishChosen,
                            onSelect: () => publish(selection.targets),
                        },
                        {
                            id: "results-entry-window-hide",
                            label: w.hide,
                            icon: EyeOff,
                            iconTone: "steel",
                            disabled: selection.targets.length === 0,
                            title:
                                selection.targets.length === 0
                                    ? w.chooseFirst
                                    : w.hide,
                            onSelect: () => hide(selection.targets),
                        },
                    ],
                },
            ),
            {
                id: "results-entry-window-actions",
                label: c.actions,
                commands: [
                    {
                        id: "results-entry-window-missing",
                        label: w.showMissing,
                        icon: AlertTriangle,
                        iconTone: "amber",
                        onSelect: () => showInfo(w.noData),
                    },
                ],
            },
            {
                id: "results-entry-window-statuses",
                label: c.statuses,
                commands: [
                    {
                        id: "results-entry-window-status-all",
                        label: w.statusAll,
                        icon: LayoutGrid,
                        iconTone: "sky",
                        count: all.length,
                        pressed: statuses.length === 0,
                        onSelect: () => setStatuses([]),
                    },
                    ...(["published", "unpublished"] as const).map(
                        (status) => ({
                            id: `results-entry-window-status-${status}`,
                            label:
                                status === "published"
                                    ? w.statusPublished
                                    : w.statusUnpublished,
                            icon: status === "published" ? Megaphone : EyeOff,
                            iconTone:
                                status === "published"
                                    ? ("ok" as const)
                                    : ("warning" as const),
                            count: counts[status],
                            pressed: statuses.includes(status),
                            onSelect: () =>
                                setStatuses((now) =>
                                    now.includes(status)
                                        ? now.filter((s) => s !== status)
                                        : [...now, status],
                                ),
                        }),
                    ),
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets, openRows, published, statuses, rows, edit],
    );
    useResultsEditRibbon("entry", editGroups);

    const yearSpec = useYearFilterSpec(filters.academic_year_id, (year) =>
        visitWith("/results/entry-window", { academic_year_id: year }),
    );
    const departments = structure.departments.filter(
        (row) =>
            row.branch_id !== null &&
            pass(place.branch, String(row.branch_id)) &&
            structure.places.some((at) => at.department_id === row.id),
    );
    const sectionNames = [
        ...new Set(structure.sections.map((row) => row.name)),
    ].sort();
    const filtered = Object.values(place).some((values) => values.length > 0);
    useAttendanceHomeFilters(
        [
            yearSpec,
            {
                key: "branch",
                type: "multi",
                label: w.branch,
                allLabel: w.allBranches,
                values: place.branch,
                options: structure.branches
                    .filter((row) =>
                        structure.places.some((at) => at.branch_id === row.id),
                    )
                    .map((row) => ({
                        value: String(row.id),
                        label: row.name,
                    })),
                onChange: (values: string[]) =>
                    setPlace({ ...place, branch: values, department: [] }),
            },
            {
                key: "department",
                type: "multi",
                label: w.department,
                allLabel: w.allDepartments,
                values: place.department,
                options: departments.map((row) => ({
                    value: String(row.id),
                    label: row.name,
                })),
                onChange: (values: string[]) =>
                    setPlace({ ...place, department: values }),
            },
            {
                key: "class",
                type: "multi",
                label: w.classLabel,
                allLabel: w.allClasses,
                values: place.class,
                options: structure.classes.map((row) => ({
                    value: String(row.id),
                    label: row.name,
                })),
                onChange: (values: string[]) =>
                    setPlace({ ...place, class: values }),
            },
            {
                key: "section",
                type: "multi",
                label: w.sectionLabel,
                allLabel: w.allSections,
                values: place.section,
                options: sectionNames.map((name) => ({
                    value: name,
                    label: name,
                })),
                onChange: (values: string[]) =>
                    setPlace({ ...place, section: values }),
            },
        ],
        filtered
            ? () =>
                  setPlace({
                      branch: [],
                      department: [],
                      class: [],
                      section: [],
                  })
            : null,
        [filters.academic_year_id, place, structure, yearSpec.options.length],
    );
    useAttendanceMessages([
    ]);

    const confirmColumns: AttendanceColumn<Row>[] = columns.slice(0, 4);

    return (
        <ResultsPage
            title={`${w.title} — ${w.openCount.replace(":count", String(openRows.size)).replace(":total", String(all.length))}`}
            current="entry"
        >
            <AttendanceTable
                caption={w.places}
                storageKey="results-entry-window"
                rows={rows}
                rowKey={(row) => row.id}
                columns={columns}
                emptyText={w.noPlaces}
                selection={selection}
                onOpen={(row) =>
                    edit?.inline ? undefined : viewer.open([row])
                }
            />

            {viewer.element}

            {edit !== null && !edit.inline ? (
                <AttendanceWindow
                    title={
                        edit.rows.length === 1
                            ? placeName(edit.rows[0])
                            : `${e.modify} (${edit.rows.length})`
                    }
                    columns={2}
                    confirmLabel={e.save}
                    onConfirm={saveEdit}
                    onClose={() => setEdit(null)}
                    sections={[
                        {
                            id: "results-entry-window-modify",
                            title: w.places,
                            content: (
                                <>
                                    {(
                                        [
                                            [
                                                "published",
                                                c.statuses,
                                                publishedOptions,
                                            ],
                                            [
                                                "open",
                                                w.entryTitle,
                                                entryOptions,
                                            ],
                                        ] as const
                                    ).map(([key, label, options]) => {
                                        const value = common(key);
                                        const choices = [
                                            ...(value === ""
                                                ? [
                                                      {
                                                          value: "",
                                                          label: e.unchanged,
                                                      },
                                                  ]
                                                : []),
                                            ...options,
                                        ];

                                        return (
                                            <RegistryListField
                                                key={key}
                                                label={label}
                                                editing
                                                value={value}
                                                display={
                                                    choices.find(
                                                        (one) =>
                                                            one.value === value,
                                                    )?.label ?? "—"
                                                }
                                                options={choices}
                                                onChange={(next) =>
                                                    next !== "" &&
                                                    setDraft(edit.rows, {
                                                        [key]: next === "1",
                                                    })
                                                }
                                            />
                                        );
                                    })}
                                </>
                            ),
                        },
                    ]}
                />
            ) : null}

            {confirming !== null ? (
                <AttendanceWindow
                    title={w.confirmTitle}
                    wide
                    confirmLabel={w.publish}
                    onConfirm={() => {
                        setPublished((now) => {
                            const next = new Set(now);
                            confirming.forEach((row) => next.add(placeKey(row)));

                            return next;
                        });
                        showSuccess(w.published);
                        setConfirming(null);
                    }}
                    onClose={() => setConfirming(null)}
                    sections={[
                        {
                            id: "results-entry-window-chosen",
                            title: `${w.chosenTitle} (${confirming.length})`,
                            plain: true,
                            content: (
                                <AttendanceTable
                                    caption={w.chosenTitle}
                                    storageKey="results-entry-window-confirm"
                                    rows={confirming}
                                    rowKey={(row) => row.id}
                                    columns={confirmColumns}
                                    emptyText="—"
                                    fit={false}
                                />
                            ),
                        },
                    ]}
                />
            ) : null}
        </ResultsPage>
    );
}
