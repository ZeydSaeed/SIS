import { usePage } from "@inertiajs/react";
import { ClipboardPen, RotateCcw, type LucideIcon } from "lucide-react";
import { useMemo, useState, type ReactNode } from "react";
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
    type AttendanceMessage,
    type IconTone,
} from "@/components/attendance/attendance-chrome";
import {
    RegistryListField,
    RegistryTextField,
} from "@/components/organization/registry-sheet";
import {
    useStoredResultsSettings,
    ResultsCellInput,
    ResultsCellSelect,
    ResultsPage,
    resultsSelectionGroup,
    useResultsEditRibbon,
    type ResultsSection,
} from "@/components/results/results-chrome";
import { usePageError } from "@/components/sis/page-error-context";
import type {
    PageRibbonCommand,
    PageRibbonGroup,
} from "@/components/sis/page-ribbon-context";
import { t } from "@/i18n";

/** A setting's value as kept on the page: text for numbers / dates / lists, true / false for yes-no. */
export type SettingValues = Record<string, string | boolean>;

export type SettingDef = {
    key: string;
    group: string;
    label: string;
    /** The unit column («دقائق», «%», …); defaults by kind. */
    unit?: string;
    /** number / list / bool / date: edited in the window · info: a fact shown in the table, not edited. */
    kind: "number" | "list" | "bool" | "date" | "info";
    options?: Array<{ value: string; label: string }>;
    min?: number;
    max?: number;
    required?: boolean;
    /** For kind=info: the fact shown. */
    info?: string;
    /** The field is editable only when this holds (else it shows its value read-only in the window). */
    enabledWhen?: (values: SettingValues) => boolean;
    /** bool labels (default نعم / لا). */
    yes?: string;
    no?: string;
};

export type SettingGroup = {
    key: string;
    label: string;
    icon: LucideIcon;
    tone: IconTone;
    /** The group cell's tone in the shared 0..5 status palette. */
    statusTone: number;
};

type Row = SettingDef & { id: number };

/**
 * Every «النتائج» settings page (owner's request, 2026-11-30: «إعدادات الحضور» is the one source) — exactly the
 * attendance settings page: each setting a row of the shared table (group · setting · value · unit), «المحدد» to view
 * or edit the selected rows in the shared window (fields by type), «تعديل الكل», the defaults, and the groups as
 * ribbon filters; «الصفحة الرئيسية» filters by year and group. The values are kept on the page (not stored yet).
 */
export function ResultsSettingsPage({
    title,
    current,
    storageKey,
    groups,
    defs,
    defaults,
    validate,
    texts,
    messages = [],
    extraActions = [],
    onValuesChange,
    after,
}: {
    title: string;
    current: ResultsSection;
    storageKey: string;
    groups: SettingGroup[];
    defs: SettingDef[];
    defaults: SettingValues;
    /** Cross-field checks of a saved form: key → message. */
    validate?: (values: SettingValues) => Record<string, string>;
    texts: { saved: string; resetDone: string; editAll: string; reset: string };
    messages?: AttendanceMessage[];
    extraActions?: PageRibbonCommand[];
    onValuesChange?: (values: SettingValues) => void;
    /** Extra content after the table (windows of the page). */
    after?: ReactNode;
}) {
    const r = t().results.settingsTable;
    const c = t().attendanceSystem.chrome;
    const { showError, showSuccess, showInfo } = usePageError();
    const yearId =
        (usePage().props as { academicYearId?: number | null })
            .academicYearId ?? null;
    // Stored per school and year (owner's request, 2026-12-01); a page never saved shows its defaults.
    const storedSettings = useStoredResultsSettings(storageKey);
    const [values, setValuesState] = useState<SettingValues>(() => ({
        ...defaults,
        ...((storedSettings.stored ?? {}) as SettingValues),
    }));
    const setValues = (next: SettingValues) => {
        setValuesState(next);
        onValuesChange?.(next);
        storedSettings.save(next);
    };
    const [groupFilter, setGroupFilter] = useState<string[]>([]);
    // «تعديل» edits in the window; «تحرير» (inline) the same form in the table's value cells.
    const [edit, setEdit] = useState<{
        keys: string[];
        form: SettingValues;
        inline?: boolean;
    } | null>(null);

    // The pages build their definitions on every render: the rows (and so the selection and the ribbon) follow a
    // stable signature, never the array's identity — else the ribbon would re-register in a loop.
    const signature = defs
        .map((def) => `${def.key}:${def.group}:${def.info ?? ""}`)
        .join("|");
    const allRows: Row[] = useMemo(
        () => defs.map((def, i) => ({ ...def, id: i + 1 })),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [signature],
    );
    const actionsSignature = extraActions
        .map(
            (command) =>
                `${command.id}:${command.pressed ? 1 : 0}:${command.count ?? ""}`,
        )
        .join("|");
    const rows = useMemo(
        () =>
            allRows.filter(
                (row) =>
                    groupFilter.length === 0 || groupFilter.includes(row.group),
            ),
        [allRows, groupFilter],
    );
    const selection = useAttendanceSelection(
        rows,
        (row) => row.id,
        `results-${storageKey}`,
    );
    const groupOf = (key: string) =>
        groups.find((group) => group.key === key) ?? groups[0];

    const display = (def: SettingDef, from: SettingValues): string => {
        if (def.kind === "info") {
            return def.info ?? "—";
        }
        const value = from[def.key];
        if (def.kind === "bool") {
            return value ? (def.yes ?? r.yes) : (def.no ?? r.no);
        }
        if (def.kind === "list") {
            return (
                def.options?.find((option) => option.value === value)?.label ??
                "—"
            );
        }

        return value === "" || value === undefined ? "—" : String(value);
    };
    const unitOf = (def: SettingDef): string =>
        def.unit ??
        (def.kind === "bool"
            ? r.yesNo
            : def.kind === "list"
              ? r.choice
              : def.kind === "date"
                ? r.date
                : def.kind === "info"
                  ? r.fact
                  : "—");

    const columns: AttendanceColumn<Row>[] = [
        {
            id: "group",
            header: r.group,
            kind: "status",
            tone: (row) => groupOf(row.group).statusTone,
            cell: (row) => {
                const group = groupOf(row.group);

                return (
                    <span className="inline-flex items-center gap-1">
                        <group.icon className="size-3.5 shrink-0" aria-hidden />
                        {group.label}
                    </span>
                );
            },
            text: (row) => groupOf(row.group).label,
        },
        {
            id: "setting",
            header: r.setting,
            kind: "name",
            cell: (row) => row.label,
        },
        {
            id: "value",
            header: r.value,
            kind: "text",
            cell: (row) =>
                edit?.inline && edit.keys.includes(row.key) ? (
                    inlineField(row, edit.form, (form) =>
                        setEdit({ ...edit, form }),
                    )
                ) : (
                    <span
                        dir={
                            row.kind === "number" || row.kind === "date"
                                ? "ltr"
                                : undefined
                        }
                    >
                        {display(row, values)}
                    </span>
                ),
            text: (row) => display(row, values),
        },
        {
            id: "unit",
            header: r.unit,
            kind: "text",
            cell: (row) => unitOf(row),
        },
    ];
    const viewer = useRowViewer(columns, (row) => row.label);
    const editable = (rowsToEdit: Row[]) =>
        rowsToEdit.filter((row) => row.kind !== "info");
    const openEdit = (targets: Row[], inline = false) => {
        const keys = editable(targets).map((row) => row.key);
        if (keys.length === 0) {
            showInfo(r.factsOnly);

            return;
        }
        setEdit({ keys, form: { ...values }, inline });
    };

    /** «تحرير»: a setting's value as a control in its table cell (read-only while its condition does not hold). */
    function inlineField(
        def: SettingDef,
        form: SettingValues,
        set: (form: SettingValues) => void,
    ): ReactNode {
        if (def.enabledWhen && !def.enabledWhen(form)) {
            return display(def, form);
        }
        if (def.kind === "list" || def.kind === "bool") {
            return (
                <ResultsCellSelect
                    label={def.label}
                    value={
                        def.kind === "bool"
                            ? form[def.key]
                                ? "1"
                                : "0"
                            : String(form[def.key] ?? "")
                    }
                    options={
                        def.kind === "bool"
                            ? [
                                  { value: "1", label: def.yes ?? r.yes },
                                  { value: "0", label: def.no ?? r.no },
                              ]
                            : (def.options ?? [])
                    }
                    onChange={(next) =>
                        set({
                            ...form,
                            [def.key]:
                                def.kind === "bool" ? next === "1" : next,
                        })
                    }
                />
            );
        }

        return (
            <ResultsCellInput
                label={def.label}
                type={def.kind === "date" ? "date" : "number"}
                value={String(form[def.key] ?? "")}
                onChange={(next) => set({ ...form, [def.key]: next })}
            />
        );
    }

    const save = () => {
        if (edit === null) {
            return;
        }
        const problems: string[] = [];
        for (const def of defs) {
            if (!edit.keys.includes(def.key) || def.kind !== "number") {
                continue;
            }
            if (def.enabledWhen && !def.enabledWhen(edit.form)) {
                continue;
            }
            const text = String(edit.form[def.key] ?? "").trim();
            if (text === "") {
                if (def.required) {
                    problems.push(`${def.label}: ${r.required}`);
                }
                continue;
            }
            const n = Number(text);
            if (
                !Number.isInteger(n) ||
                (def.min !== undefined && n < def.min) ||
                (def.max !== undefined && n > def.max)
            ) {
                problems.push(
                    `${def.label}: ${r.outOfRange
                        .replace(":min", String(def.min ?? 0))
                        .replace(":max", String(def.max ?? ""))}`,
                );
            }
        }
        for (const [key, message] of Object.entries(
            validate?.(edit.form) ?? {},
        )) {
            const def = defs.find((row) => row.key === key);
            problems.push(def ? `${def.label}: ${message}` : message);
        }
        if (problems.length > 0) {
            showError({
                title: r.invalid,
                description: problems[0],
                details: problems.slice(1),
            });

            return;
        }
        setValues(edit.form);
        setEdit(null);
    };

    const editGroups = useMemo(
        (): PageRibbonGroup[] => [
            resultsSelectionGroup(
                `results-${storageKey}-selection`,
                selection.targets,
                viewer.open,
                {
                    inline: {
                        active: edit?.inline === true,
                        start: (targets) => openEdit(targets, true),
                        save,
                        cancel: () => setEdit(null),
                    },
                    modify: openEdit,
                },
            ),
            {
                id: `results-${storageKey}-actions`,
                label: c.actions,
                commands: [
                    {
                        id: `results-${storageKey}-edit-all`,
                        label: texts.editAll,
                        icon: ClipboardPen,
                        iconTone: "amber",
                        onSelect: () => openEdit(allRows),
                        disabled: edit?.inline === true,
                    },
                    {
                        id: `results-${storageKey}-defaults`,
                        label: texts.reset,
                        icon: RotateCcw,
                        iconTone: "steel",
                        onSelect: () => {
                            setValues(defaults);
                            showInfo(texts.resetDone);
                        },
                    },
                    ...extraActions,
                ],
            },
            {
                id: `results-${storageKey}-groups`,
                label: r.groups,
                commands: groups.map((group) => ({
                    id: `results-${storageKey}-group-${group.key}`,
                    label: group.label,
                    icon: group.icon,
                    iconTone: group.tone,
                    count: defs.filter((def) => def.group === group.key).length,
                    pressed: groupFilter.includes(group.key),
                    onSelect: () =>
                        setGroupFilter((now) =>
                            now.includes(group.key)
                                ? now.filter((key) => key !== group.key)
                                : [...now, group.key],
                        ),
                })),
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets, groupFilter, values, actionsSignature, edit],
    );
    useResultsEditRibbon(current, editGroups);

    const path =
        typeof window === "undefined" ? "/results" : window.location.pathname;
    const yearSpec = useYearFilterSpec(yearId, (year) =>
        visitWith(path, { academic_year_id: year }),
    );
    useAttendanceHomeFilters(
        [
            yearSpec,
            {
                key: "group",
                type: "multi",
                label: r.group,
                allLabel: r.allGroups,
                values: groupFilter,
                options: groups.map((group) => ({
                    value: group.key,
                    label: group.label,
                })),
                onChange: (next: string[]) => setGroupFilter(next),
            },
        ],
        groupFilter.length > 0 ? () => setGroupFilter([]) : null,
        [yearId, groupFilter, yearSpec.options.length],
    );
    useAttendanceMessages(messages);

    /** One field of the edit window (the control matches the setting's type). */
    const field = (
        def: SettingDef,
        form: SettingValues,
        set: (form: SettingValues) => void,
    ) => {
        const enabled = def.enabledWhen ? def.enabledWhen(form) : true;
        if (def.kind === "list" || def.kind === "bool") {
            const options =
                def.kind === "bool"
                    ? [
                          { value: "1", label: def.yes ?? r.yes },
                          { value: "0", label: def.no ?? r.no },
                      ]
                    : (def.options ?? []);
            const value =
                def.kind === "bool"
                    ? form[def.key]
                        ? "1"
                        : "0"
                    : String(form[def.key] ?? "");

            return (
                <RegistryListField
                    key={def.key}
                    label={def.label}
                    editing={enabled}
                    required={def.required}
                    value={value}
                    display={display(def, form)}
                    options={options}
                    onChange={(next) =>
                        set({
                            ...form,
                            [def.key]:
                                def.kind === "bool" ? next === "1" : next,
                        })
                    }
                />
            );
        }

        return (
            <RegistryTextField
                key={def.key}
                label={def.unit ? `${def.label} (${def.unit})` : def.label}
                editing={enabled}
                required={def.required}
                type={def.kind === "date" ? "date" : "number"}
                dir="ltr"
                value={String(form[def.key] ?? "")}
                onChange={(next) => set({ ...form, [def.key]: next })}
            />
        );
    };

    return (
        <ResultsPage title={title} current={current}>
            <AttendanceTable
                caption={title}
                storageKey={`results-${storageKey}`}
                rows={rows}
                rowKey={(row) => row.id}
                columns={columns}
                emptyText="—"
                selection={selection}
                onOpen={(row) =>
                    edit?.inline
                        ? undefined
                        : row.kind === "info"
                          ? viewer.open([row])
                          : openEdit([row])
                }
            />

            {viewer.element}

            {edit !== null && !edit.inline ? (
                <AttendanceWindow
                    title={
                        edit.keys.length === editable(allRows).length
                            ? texts.editAll
                            : `${title} (${edit.keys.length})`
                    }
                    columns={2}
                    confirmLabel={r.save}
                    onConfirm={save}
                    onClose={() => setEdit(null)}
                    sections={groups
                        .filter((group) =>
                            defs.some(
                                (def) =>
                                    def.group === group.key &&
                                    edit.keys.includes(def.key),
                            ),
                        )
                        .map((group) => ({
                            id: `results-${storageKey}-${group.key}`,
                            title: group.label,
                            content: (
                                <>
                                    {defs
                                        .filter(
                                            (def) =>
                                                def.group === group.key &&
                                                edit.keys.includes(def.key),
                                        )
                                        .map((def) =>
                                            field(def, edit.form, (form) =>
                                                setEdit({ ...edit, form }),
                                            ),
                                        )}
                                </>
                            ),
                        }))}
                />
            ) : null}

            {after}
        </ResultsPage>
    );
}
