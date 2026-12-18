import { usePage } from "@inertiajs/react";
import { RotateCcw } from "lucide-react";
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
import {
    RegistryListField,
    RegistryTextField,
} from "@/components/organization/registry-sheet";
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

type TeacherMode = "edit" | "timed" | "view_only" | "blocked";

type TeacherRow = {
    id: number;
    name: string;
    active: boolean;
    sections: Array<{
        id: number;
        subject_id?: number;
        subject: string;
        branch: string;
        department: string | null;
        class: string | null;
        section: string | null;
    }>;
};

type Props = {
    teachers: TeacherRow[];
    /** DEC-087: the subjects taught this year (for «الاطلاع على مواد أخرى»). */
    subjects?: Array<{ id: number; name: string }>;
    can_view_teachers: boolean;
    filters: { academic_year_id: number | null };
};

/** A teacher's own setting ("" mode = as the department; empty limits = the department's). */
type Setting = {
    mode: TeacherMode | "";
    reason: string;
    days: string;
    hours: string;
    minutes: string;
    until: string;
    /** section id → its own mode ("" = as the teacher) and hours allowed. */
    sections: Record<number, { mode: TeacherMode | ""; grantHours: string }>;
    /** DEC-087 «الاطلاع على مواد أخرى»: subjects the teacher may read (approved marks) in the sections they teach. */
    view_subjects?: number[];
};

type View = "custom" | "department" | "stopped";

/** The department's mode («صلاحيات المدرسين»'s default, not stored yet). */
const DEPARTMENT_MODE: TeacherMode = "edit";
const MODES: TeacherMode[] = ["edit", "timed", "view_only", "blocked"];
const EMPTY: Setting = {
    mode: "",
    reason: "",
    days: "",
    hours: "",
    minutes: "",
    until: "",
    sections: {},
    view_subjects: [],
};

const setApart = (setting: Setting) =>
    Object.values(setting.sections).filter(
        (one) =>
            one.mode !== "" ||
            (one.grantHours.trim() !== "" && Number(one.grantHours) > 0),
    ).length;
const isCustom = (setting: Setting) =>
    setting.mode !== "" ||
    [setting.days, setting.hours, setting.minutes, setting.until].some(
        (value) => value.trim() !== "",
    ) ||
    (setting.view_subjects ?? []).length > 0 ||
    setApart(setting) > 0;

/**
 * «الصلاحيات الفردية لمدرس» (owner's request, 2026-11-29; the attendance layout since 2026-11-30): the school's
 * teachers (read only) in the shared table; «المحدد» views them or edits their own access in the shared window (mode,
 * reason, editing time, and — for one teacher — each section they teach). Kept on the page (not stored yet).
 */
export default function ResultsTeacherPermissions(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        {
            title: t().results.teacherPermissions.title,
            href: "/results/teacher-permissions",
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <TeacherPermissionsContent {...props} />
        </AppLayout>
    );
}

function TeacherPermissionsContent({
    teachers,
    subjects = [],
    can_view_teachers: canView,
    filters,
}: Props) {
    const p = t().results.teacherPermissions;
    const c = t().attendanceSystem.chrome;
    const { showError, showSuccess, showInfo } = usePageError();
    // Stored per school and year (owner's request, 2026-12-01): each teacher's own access, by teacher id.
    const storedSettings = useStoredResultsSettings("teacher-permissions");
    const [settings, setSettings] = useState<Record<number, Setting>>(
        () => ((storedSettings.stored ?? {}) as { teachers?: Record<number, Setting> }).teachers ?? {},
    );
    const firstRun = useRef(true);
    useEffect(() => {
        if (firstRun.current) {
            firstRun.current = false;

            return;
        }
        storedSettings.save({ teachers: settings });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [settings]);
    const [views, setViews] = useState<View[]>([]);
    const [edit, setEdit] = useState<{ ids: number[]; form: Setting } | null>(
        null,
    );
    // «تحرير»: each selected teacher's own mode, chosen in the «الصلاحية» cell.
    const [inline, setInline] = useState<Record<number, TeacherMode | "">>({});
    const inlineOn = Object.keys(inline).length > 0;
    const settingOf = (id: number) => settings[id] ?? EMPTY;
    const modeLabel = (mode: TeacherMode) =>
        ({
            edit: p.modeEdit,
            timed: p.modeTimed,
            view_only: p.modeViewOnly,
            blocked: p.modeBlocked,
        })[mode];

    const rows = useMemo(
        () =>
            teachers.filter((row) => {
                if (views.length === 0) {
                    return true;
                }
                const custom = isCustom(settings[row.id] ?? EMPTY);

                return (
                    (views.includes("custom") && custom) ||
                    (views.includes("department") && !custom) ||
                    (views.includes("stopped") && !row.active)
                );
            }),
        [settings, teachers, views],
    );
    const selection = useAttendanceSelection(
        rows,
        (row) => row.id,
        "results-teacher-permissions",
    );

    const columns: AttendanceColumn<TeacherRow>[] = [
        {
            id: "name",
            header: p.name,
            kind: "name",
            cell: (row) => <bdi>{row.name}</bdi>,
            text: (row) => row.name,
        },
        {
            id: "state",
            header: p.state,
            kind: "status",
            tone: (row) => (row.active ? 1 : 0),
            cell: (row) => (row.active ? p.active : p.stopped),
        },
        {
            id: "access",
            header: p.access,
            kind: "status",
            tone: (row) => {
                const mode = settingOf(row.id).mode || DEPARTMENT_MODE;

                return mode === "blocked"
                    ? 4
                    : mode === "view_only"
                      ? 3
                      : mode === "timed"
                        ? 2
                        : 1;
            },
            text: (row) => {
                const setting = settingOf(row.id);
                const mode = setting.mode || DEPARTMENT_MODE;

                return setting.mode === ""
                    ? `${modeLabel(mode)} · ${p.asDepartment}`
                    : modeLabel(mode);
            },
            cell: (row) => {
                const setting = settingOf(row.id);
                const mode = setting.mode || DEPARTMENT_MODE;
                if (row.id in inline) {
                    return (
                        <ResultsCellSelect
                            label={`${p.access}: ${row.name}`}
                            value={inline[row.id]}
                            options={[
                                { value: "", label: p.asDepartment },
                                ...MODES.map((one) => ({
                                    value: one,
                                    label: modeLabel(one),
                                })),
                            ]}
                            onChange={(value) =>
                                setInline((now) => ({
                                    ...now,
                                    [row.id]: value as TeacherMode | "",
                                }))
                            }
                        />
                    );
                }

                return setting.mode === ""
                    ? `${modeLabel(mode)} · ${p.asDepartment}`
                    : modeLabel(mode);
            },
        },
        {
            id: "subjects",
            header: p.subjectSections,
            kind: "num",
            cell: (row) => row.sections.length,
        },
        {
            id: "apart",
            header: p.apart,
            kind: "num",
            cell: (row) => setApart(settingOf(row.id)),
        },
        { id: "signins", header: p.signIns, kind: "num", cell: () => 0 },
        { id: "last", header: p.lastSignIn, kind: "text", cell: () => p.never },
    ];
    const viewer = useRowViewer(columns, (row) =>
        p.accessOf.replace(":name", row.name),
    );

    const openEdit = (targets: TeacherRow[]) =>
        setEdit({
            ids: targets.map((row) => row.id),
            form:
                targets.length === 1
                    ? { ...settingOf(targets[0].id) }
                    : { ...EMPTY },
        });

    const save = () => {
        if (edit === null) {
            return;
        }
        const problems: string[] = [];
        const range = (label: string, text: string, max: number) => {
            if (text.trim() === "") {
                return;
            }
            const n = Number(text);
            if (!Number.isInteger(n) || n < 0 || n > max) {
                problems.push(
                    `${label}: ${p.outOfRange.replace(":min", "0").replace(":max", String(max))}`,
                );
            }
        };
        range(p.days, edit.form.days, 365);
        range(p.hours, edit.form.hours, 8760);
        range(p.minutes, edit.form.minutes, 525600);
        Object.values(edit.form.sections).forEach((one) =>
            range(p.grantHours, one.grantHours, 8760),
        );
        if (problems.length > 0) {
            showError({
                title: p.invalid,
                description: problems[0],
                details: problems.slice(1),
            });

            return;
        }
        setSettings((now) => {
            const next = { ...now };
            for (const id of edit.ids) {
                next[id] =
                    edit.ids.length === 1
                        ? edit.form
                        : {
                              ...edit.form,
                              sections: (now[id] ?? EMPTY).sections,
                          };
            }

            return next;
        });
        setEdit(null);
        showSuccess(p.saved);
    };

    const startInline = (targets: TeacherRow[]) =>
        setInline(
            Object.fromEntries(
                targets.map((row) => [row.id, settingOf(row.id).mode]),
            ),
        );
    const saveInline = () => {
        const changed = Object.entries(inline).filter(
            ([id, mode]) => settingOf(Number(id)).mode !== mode,
        );
        setInline({});
        if (changed.length === 0) {
            showInfo(t().results.editing.nothingChanged);

            return;
        }
        setSettings((now) => {
            const next = { ...now };
            for (const [id, mode] of changed) {
                next[Number(id)] = { ...(now[Number(id)] ?? EMPTY), mode };
            }

            return next;
        });
        showSuccess(p.saved);
    };

    const editGroups = useMemo(
        (): PageRibbonGroup[] => [
            resultsSelectionGroup(
                "results-teacher-permissions-selection",
                selection.targets,
                viewer.open,
                {
                    inline: {
                        active: inlineOn,
                        start: canView ? startInline : null,
                        save: saveInline,
                        cancel: () => setInline({}),
                    },
                    modify: canView ? openEdit : null,
                    readOnlyTitle: p.noPermission,
                },
            ),
            {
                id: "results-teacher-permissions-actions",
                label: c.actions,
                commands: [
                    {
                        id: "results-teacher-permissions-reset",
                        label: p.resetAll,
                        icon: RotateCcw,
                        iconTone: "steel",
                        onSelect: () => {
                            if (
                                !teachers.some((row) =>
                                    isCustom(settingOf(row.id)),
                                )
                            ) {
                                showInfo(p.nothingCustom);

                                return;
                            }
                            setSettings({});
                            showSuccess(p.resetAllDone);
                        },
                    },
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets, settings, canView, inline],
    );
    useResultsEditRibbon("permissions", editGroups);

    const yearSpec = useYearFilterSpec(filters.academic_year_id, (year) =>
        visitWith("/results/teacher-permissions", { academic_year_id: year }),
    );
    useAttendanceHomeFilters(
        [
            yearSpec,
            {
                key: "view",
                type: "multi",
                label: p.ribbonView,
                allLabel: p.viewAll,
                values: views,
                options: [
                    { value: "custom", label: p.viewCustom },
                    { value: "department", label: p.viewDepartment },
                    { value: "stopped", label: p.viewStopped },
                ],
                onChange: (values: string[]) => setViews(values as View[]),
            },
        ],
        views.length > 0 ? () => setViews([]) : null,
        [filters.academic_year_id, views, yearSpec.options.length],
    );
    useAttendanceMessages(
        canView
            ? [
              ]
            : [
                  {
                      key: "results-teacher-permissions-right",
                      text: p.noPermission,
                      tone: "warning",
                  },
              ],
    );

    const single =
        edit !== null && edit.ids.length === 1
            ? (teachers.find((row) => row.id === edit.ids[0]) ?? null)
            : null;
    const limitOn =
        edit !== null &&
        ["edit", "timed"].includes(edit.form.mode || DEPARTMENT_MODE);
    const place = (one: TeacherRow["sections"][number]) =>
        [one.branch, one.department, one.class, one.section]
            .filter(Boolean)
            .join(" · ");

    return (
        <ResultsPage title={p.title} current="permissions">
            <AttendanceTable
                caption={p.teachersAccess}
                storageKey="results-teacher-permissions"
                rows={rows}
                rowKey={(row) => row.id}
                columns={columns}
                emptyText={teachers.length === 0 ? p.noTeachers : p.noneInView}
                selection={selection}
                onOpen={(row) =>
                    inlineOn
                        ? undefined
                        : canView
                          ? openEdit([row])
                          : viewer.open([row])
                }
            />

            {viewer.element}

            {edit !== null ? (
                <AttendanceWindow
                    title={
                        single
                            ? p.accessOf.replace(":name", single.name)
                            : `${p.access} (${edit.ids.length})`
                    }
                    columns={2}
                    confirmLabel={p.save}
                    onConfirm={save}
                    onClose={() => setEdit(null)}
                    sections={[
                        {
                            id: "results-tp-own",
                            title: p.teacherMay,
                            content: (
                                <>
                                    <RegistryListField
                                        label={p.teacherMay}
                                        editing
                                        value={edit.form.mode}
                                        display={
                                            edit.form.mode === ""
                                                ? p.asDepartment
                                                : modeLabel(edit.form.mode)
                                        }
                                        options={[
                                            {
                                                value: "",
                                                label: p.asDepartment,
                                            },
                                            ...MODES.map((mode) => ({
                                                value: mode,
                                                label: modeLabel(mode),
                                            })),
                                        ]}
                                        onChange={(mode) =>
                                            setEdit({
                                                ...edit,
                                                form: {
                                                    ...edit.form,
                                                    mode: mode as
                                                        TeacherMode | "",
                                                },
                                            })
                                        }
                                    />
                                    <RegistryTextField
                                        label={p.reason}
                                        editing
                                        value={edit.form.reason}
                                        onChange={(reason) =>
                                            setEdit({
                                                ...edit,
                                                form: { ...edit.form, reason },
                                            })
                                        }
                                    />
                                </>
                            ),
                        },
                        {
                            id: "results-tp-limit",
                            title: p.editTime,
                            content: (
                                <>
                                    {(
                                        ["days", "hours", "minutes"] as const
                                    ).map((key) => (
                                        <RegistryTextField
                                            key={key}
                                            label={p[key]}
                                            editing={limitOn}
                                            type="number"
                                            dir="ltr"
                                            value={edit.form[key]}
                                            onChange={(value) =>
                                                setEdit({
                                                    ...edit,
                                                    form: {
                                                        ...edit.form,
                                                        [key]: value,
                                                    },
                                                })
                                            }
                                        />
                                    ))}
                                    <RegistryTextField
                                        label={p.until}
                                        editing={limitOn}
                                        type="date"
                                        dir="ltr"
                                        value={edit.form.until}
                                        onChange={(until) =>
                                            setEdit({
                                                ...edit,
                                                form: { ...edit.form, until },
                                            })
                                        }
                                    />
                                </>
                            ),
                        },
                        ...(subjects.length > 0
                            ? [
                                  {
                                      id: "results-tp-view",
                                      title: t().portalTeacher.viewOthers.title,
                                      content: (
                                          <div className="flex flex-col gap-1 p-1" dir="rtl">
                                              <p className="text-xs text-(--sis-steel)">{t().portalTeacher.viewOthers.hint}</p>
                                              {subjects
                                                  .filter((subject) => single === null || !single.sections.some((one) => one.subject_id === subject.id))
                                                  .map((subject) => {
                                                      const chosen = (edit.form.view_subjects ?? []).includes(subject.id);

                                                      return (
                                                          <label key={subject.id} className="flex items-center gap-2 text-sm">
                                                              <input
                                                                  type="checkbox"
                                                                  checked={chosen}
                                                                  onChange={() =>
                                                                      setEdit({
                                                                          ...edit,
                                                                          form: {
                                                                              ...edit.form,
                                                                              view_subjects: chosen
                                                                                  ? (edit.form.view_subjects ?? []).filter((id) => id !== subject.id)
                                                                                  : [...(edit.form.view_subjects ?? []), subject.id],
                                                                          },
                                                                      })
                                                                  }
                                                              />
                                                              {subject.name}
                                                          </label>
                                                      );
                                                  })}
                                          </div>
                                      ),
                                  },
                              ]
                            : []),
                        ...(single !== null && single.sections.length > 0
                            ? [
                                  {
                                      id: "results-tp-sections",
                                      title: `${p.sections} (${single.sections.length})`,
                                      content: (
                                          <>
                                              {single.sections.flatMap(
                                                  (one) => {
                                                      const own = edit.form
                                                          .sections[one.id] ?? {
                                                          mode: "" as const,
                                                          grantHours: "",
                                                      };
                                                      const setOwn = (
                                                          patch: Partial<
                                                              typeof own
                                                          >,
                                                      ) =>
                                                          setEdit({
                                                              ...edit,
                                                              form: {
                                                                  ...edit.form,
                                                                  sections: {
                                                                      ...edit
                                                                          .form
                                                                          .sections,
                                                                      [one.id]:
                                                                          {
                                                                              ...own,
                                                                              ...patch,
                                                                          },
                                                                  },
                                                              },
                                                          });
                                                      const label = `${one.subject} — ${place(one)}`;

                                                      return [
                                                          <RegistryListField
                                                              key={`m-${one.id}`}
                                                              label={label}
                                                              editing
                                                              value={own.mode}
                                                              display={
                                                                  own.mode ===
                                                                  ""
                                                                      ? p.asTeacher
                                                                      : modeLabel(
                                                                            own.mode,
                                                                        )
                                                              }
                                                              options={[
                                                                  {
                                                                      value: "",
                                                                      label: p.asTeacher,
                                                                  },
                                                                  ...MODES.map(
                                                                      (
                                                                          mode,
                                                                      ) => ({
                                                                          value: mode,
                                                                          label: modeLabel(
                                                                              mode,
                                                                          ),
                                                                      }),
                                                                  ),
                                                              ]}
                                                              onChange={(
                                                                  mode,
                                                              ) =>
                                                                  setOwn({
                                                                      mode: mode as
                                                                          | TeacherMode
                                                                          | "",
                                                                  })
                                                              }
                                                          />,
                                                          <RegistryTextField
                                                              key={`h-${one.id}`}
                                                              label={`${p.grantHours} — ${one.subject}`}
                                                              editing
                                                              type="number"
                                                              dir="ltr"
                                                              value={
                                                                  own.grantHours
                                                              }
                                                              onChange={(
                                                                  grantHours,
                                                              ) =>
                                                                  setOwn({
                                                                      grantHours,
                                                                  })
                                                              }
                                                          />,
                                                      ];
                                                  },
                                              )}
                                          </>
                                      ),
                                  },
                              ]
                            : []),
                    ]}
                />
            ) : null}
        </ResultsPage>
    );
}
