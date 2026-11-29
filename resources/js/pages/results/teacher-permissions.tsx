import { Head } from "@inertiajs/react";
import {
    Ban,
    KeyRound,
    LayoutGrid,
    RotateCcw,
    ShieldCheck,
    SlidersHorizontal,
    UserCheck,
    type LucideIcon,
} from "lucide-react";
import { useCallback, useMemo, useState } from "react";
import AppLogo from "@/components/app-logo";
import { SheetField, SheetSection } from "@/components/sis/admission-sheet";
import { usePageError } from "@/components/sis/page-error-context";
import { sisListPageClass } from "@/components/sis/page-theme";
import {
    useRegisterPageRibbon,
    type PageRibbonCommand,
    type PageRibbonGroup,
} from "@/components/sis/page-ribbon-context";
import { useRegisterPageTitlebarHome } from "@/components/sis/page-titlebar-home-context";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogTitle } from "@/components/ui/dialog";
import { WindowControls } from "@/components/window-controls";
import { useDragScroll } from "@/hooks/use-drag-scroll";
import { useSheetMaximize } from "@/hooks/use-sheet-maximize";
import { useSmoothDialogDrag } from "@/hooks/use-smooth-dialog-drag";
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
        subject: string;
        branch: string;
        department: string | null;
        class: string | null;
        section: string | null;
    }>;
};

type Props = {
    teachers: TeacherRow[];
    can_view_teachers: boolean;
    filters: { academic_year_id: number | null };
};

/** A section's own setting for its teacher ("" = as the teacher). */
type SectionSetting = {
    mode: TeacherMode | "";
    grantHours: string;
    reason: string;
};

/** A teacher's own setting ("" mode = as the department; empty limits = the department's). */
type TeacherSetting = {
    mode: TeacherMode | "";
    reason: string;
    days: string;
    hours: string;
    minutes: string;
    until: string;
    sections: Record<number, SectionSetting>;
};

type View = "all" | "custom" | "department" | "stopped";

/** The department's mode («صلاحيات المدرسين»'s default, not stored yet). */
const DEPARTMENT_MODE: TeacherMode = "edit";

const EMPTY: TeacherSetting = {
    mode: "",
    reason: "",
    days: "",
    hours: "",
    minutes: "",
    until: "",
    sections: {},
};

const MODES: TeacherMode[] = ["edit", "timed", "view_only", "blocked"];

const usesLimit = (mode: TeacherMode) => mode === "edit" || mode === "timed";

/** Sections with a setting of their own (a mode, or changes allowed for some hours). */
function setApart(setting: TeacherSetting): number {
    return Object.values(setting.sections).filter(
        (section) =>
            section.mode !== "" ||
            (section.grantHours.trim() !== "" &&
                Number(section.grantHours) > 0),
    ).length;
}

/** A teacher set apart from the department: their own mode or limits, or a section of their own. */
function isCustom(setting: TeacherSetting): boolean {
    return (
        setting.mode !== "" ||
        [setting.days, setting.hours, setting.minutes, setting.until].some(
            (value) => value.trim() !== "",
        ) ||
        setApart(setting) > 0
    );
}

/**
 * «الصلاحيات الفردية لمدرس» (owner's request, 2026-11-29): the cyber_security «?tab=permissions» page in SIS — the
 * requests to change marks, then every teacher of the school (read only, from the teachers' roster) with their
 * access; «الصلاحية» opens the teacher's window (their own mode and editing time, the sections they teach, their
 * sign-ins and devices) in the system's sheet window, not modal. The ribbon works: «الصفحة الرئيسية» shows all,
 * those set apart, those as the department or those stopped; «تحرير» opens the chosen teacher or sets every teacher
 * back to the department. Like the other results pages the settings are kept on the page only, not stored yet.
 */
export default function ResultsTeacherPermissions(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        {
            title: t().results.teacherPermissions.title,
            href: "/results/teacher-permissions",
        },
    ];

    // Inner component: the ribbon and the title bar live inside AppLayout.
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <TeacherPermissionsContent {...props} />
        </AppLayout>
    );
}

function TeacherPermissionsContent({
    teachers,
    can_view_teachers: canView,
}: Props) {
    const p = t().results.teacherPermissions;
    const { showInfo, showSuccess } = usePageError();
    const [settings, setSettings] = useState<Record<number, TeacherSetting>>(
        {},
    );
    const [view, setView] = useState<View>("all");
    const [selected, setSelected] = useState<number | null>(null);
    const [open, setOpen] = useState<number | null>(null);
    // The teachers' table is the page's scrolling area: a very thin bar on the left (RTL), and smooth, quick moves by
    // dragging the content or the wheel (it glides and slows down), as on «المناهج» (owner's request, 2026-11-29).
    const tableScrollRef = useDragScroll<HTMLDivElement>(true);
    useRegisterPageTitlebarHome(
        useMemo(() => ({ href: "/results", ariaLabel: t().overview.back }), []),
    );

    const modeLabel = useCallback(
        (mode: TeacherMode) =>
            ({
                edit: p.modeEdit,
                timed: p.modeTimed,
                view_only: p.modeViewOnly,
                blocked: p.modeBlocked,
            })[mode],
        [p],
    );
    const settingOf = useCallback(
        (id: number) => settings[id] ?? EMPTY,
        [settings],
    );

    const counts = useMemo(() => {
        const custom = teachers.filter((row) =>
            isCustom(settingOf(row.id)),
        ).length;

        return {
            all: teachers.length,
            custom,
            department: teachers.length - custom,
            stopped: teachers.filter((row) => !row.active).length,
        };
    }, [settingOf, teachers]);

    const shown = useMemo(
        () =>
            teachers.filter((row) => {
                const custom = isCustom(settingOf(row.id));

                return view === "all"
                    ? true
                    : view === "custom"
                      ? custom
                      : view === "department"
                        ? !custom
                        : !row.active;
            }),
        [settingOf, teachers, view],
    );

    const openChosen = useCallback(() => {
        if (selected === null) {
            showInfo(p.chooseTeacher);

            return;
        }
        setOpen(selected);
    }, [p, selected, showInfo]);

    const resetAll = useCallback(() => {
        if (counts.custom === 0) {
            showInfo(p.nothingCustom);

            return;
        }
        setSettings({});
        showSuccess(p.resetAllDone);
    }, [counts.custom, p, showInfo, showSuccess]);

    // «الصفحة الرئيسية»: which teachers to show, with their counts (one pressed).
    const homeGroups = useMemo((): PageRibbonGroup[] => {
        const views: Array<{
            id: View;
            label: string;
            icon: LucideIcon;
            tone: NonNullable<PageRibbonCommand["iconTone"]>;
        }> = [
            { id: "all", label: p.viewAll, icon: LayoutGrid, tone: "sky" },
            {
                id: "custom",
                label: p.viewCustom,
                icon: SlidersHorizontal,
                tone: "education",
            },
            {
                id: "department",
                label: p.viewDepartment,
                icon: UserCheck,
                tone: "ok",
            },
            { id: "stopped", label: p.viewStopped, icon: Ban, tone: "danger" },
        ];

        return [
            {
                id: "view",
                label: p.ribbonView,
                commands: views.map((item) => ({
                    id: `view-${item.id}`,
                    label: item.label,
                    title: `${item.label} (${counts[item.id]})`,
                    icon: item.icon,
                    iconTone: item.tone,
                    count: counts[item.id],
                    pressed: view === item.id,
                    onSelect: () => setView(item.id),
                })),
            },
        ];
    }, [counts, p, view]);
    useRegisterPageRibbon("home", homeGroups);

    // «تحرير»: the chosen teacher's window, and every teacher back to the department.
    const editGroups = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: "actions",
                label: p.ribbonActions,
                commands: [
                    {
                        id: "open-access",
                        label: p.access,
                        title:
                            selected === null
                                ? p.chooseTeacher
                                : p.accessOf.replace(
                                      ":name",
                                      teachers.find(
                                          (row) => row.id === selected,
                                      )?.name ?? "",
                                  ),
                        icon: KeyRound,
                        iconTone: "authority",
                        onSelect: openChosen,
                    },
                    {
                        id: "reset-all",
                        label: p.resetAll,
                        icon: RotateCcw,
                        iconTone: "steel",
                        onSelect: resetAll,
                    },
                ],
            },
        ],
        [openChosen, p, resetAll, selected, teachers],
    );
    useRegisterPageRibbon("edit", editGroups);

    const current =
        open === null
            ? null
            : (teachers.find((row) => row.id === open) ?? null);

    return (
        <>
            <Head title={p.title} />
            <div
                className={`${sisListPageClass({ enrollments: false, extra: "sis-scroll-y-thin" })} gap-2 px-3 pt-2 pb-1`}
                dir="rtl"
                lang="ar"
            >
                <h1 className="sr-only">{p.title}</h1>

                <section className="flex flex-wrap items-center gap-3 rounded-md border border-[color:var(--sis-powder-blue)] bg-white p-3">
                    <ShieldCheck
                        className="size-5 text-[color:var(--sis-steel)]"
                        aria-hidden
                    />
                    <div className="flex-1">
                        <h2 className="text-lg font-semibold">{p.heading}</h2>
                        <p className="text-sm">{p.lead}</p>
                    </div>
                </section>

                <div className="sis-admission-draft-form sis-admission-sheet sis-student-record-form sis-results-access-form sis-results-permissions">
                    <SheetSection
                        id="teacher-permissions-requests"
                        title={`${p.requests} (0)`}
                    >
                        <p className="sis-results-access-form__hint">
                            {p.noRequests}
                        </p>
                    </SheetSection>

                    <SheetSection
                        id="teacher-permissions-table"
                        title={`${p.teachersAccess} (${shown.length})`}
                    >
                        {!canView ? (
                            <p className="sis-results-access-form__warning">
                                {p.noPermission}
                            </p>
                        ) : shown.length === 0 ? (
                            <p className="sis-results-access-form__hint">
                                {teachers.length === 0
                                    ? p.noTeachers
                                    : p.noneInView}
                            </p>
                        ) : (
                            <div className="sis-admission-periods-table sis-admission-drafts-table sis-results-permissions__table">
                                <div
                                    ref={tableScrollRef}
                                    className="sis-admission-drafts-table__scroller sis-scroll-x-thin sis-scroll-y-thin sis-results-permissions__scroller"
                                >
                                    <table>
                                        <caption className="sr-only">
                                            {p.teachersAccess}
                                        </caption>
                                        <thead>
                                            <tr>
                                                <th
                                                    scope="col"
                                                    className="sis-admission-drafts-table__name-head"
                                                >
                                                    {p.name}
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="sis-admission-drafts-table__name-head"
                                                >
                                                    {p.access}
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="sis-admission-drafts-table__name-head"
                                                >
                                                    {p.signIns}
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="sis-admission-drafts-table__name-head"
                                                >
                                                    {p.lastSignIn}
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="sis-admission-drafts-table__name-head"
                                                >
                                                    {p.refused}
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="sis-admission-drafts-table__name-head sis-results-permissions__actions-head"
                                                >
                                                    {p.actions}
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {shown.map((row) => {
                                                const setting = settingOf(
                                                    row.id,
                                                );
                                                const effective =
                                                    setting.mode ||
                                                    DEPARTMENT_MODE;
                                                const special =
                                                    setApart(setting);

                                                return (
                                                    <tr
                                                        key={row.id}
                                                        className={
                                                            selected === row.id
                                                                ? "sis-admission-periods-table__row--selected"
                                                                : undefined
                                                        }
                                                        aria-selected={
                                                            selected === row.id
                                                        }
                                                        onClick={() =>
                                                            setSelected(row.id)
                                                        }
                                                        onDoubleClick={() => {
                                                            setSelected(row.id);
                                                            setOpen(row.id);
                                                        }}
                                                    >
                                                        <td className="sis-admission-drafts-table__name">
                                                            <bdi>
                                                                {row.name}
                                                            </bdi>
                                                            {!row.active ? (
                                                                <span className="sis-results-permissions__badge">
                                                                    {p.stopped}
                                                                </span>
                                                            ) : null}
                                                        </td>
                                                        <td className="sis-admission-drafts-table__text">
                                                            <span
                                                                className={
                                                                    effective ===
                                                                    "blocked"
                                                                        ? "sis-results-permissions__blocked"
                                                                        : undefined
                                                                }
                                                            >
                                                                {modeLabel(
                                                                    effective,
                                                                )}
                                                            </span>
                                                            {setting.mode ===
                                                            "" ? (
                                                                <span className="sis-results-permissions__note">
                                                                    {
                                                                        p.asDepartment
                                                                    }
                                                                </span>
                                                            ) : null}
                                                            {special > 0 ? (
                                                                <span className="sis-results-permissions__note">
                                                                    {p.setApart.replace(
                                                                        ":count",
                                                                        String(
                                                                            special,
                                                                        ),
                                                                    )}
                                                                </span>
                                                            ) : null}
                                                        </td>
                                                        <td className="sis-admission-drafts-table__num">
                                                            0
                                                        </td>
                                                        <td className="sis-admission-drafts-table__text">
                                                            {p.never}
                                                        </td>
                                                        <td className="sis-admission-drafts-table__num">
                                                            0
                                                        </td>
                                                        <td className="sis-admission-drafts-table__text">
                                                            <button
                                                                type="button"
                                                                className="sis-results-permissions__open"
                                                                onClick={(
                                                                    event,
                                                                ) => {
                                                                    event.stopPropagation();
                                                                    setSelected(
                                                                        row.id,
                                                                    );
                                                                    setOpen(
                                                                        row.id,
                                                                    );
                                                                }}
                                                            >
                                                                <KeyRound
                                                                    className="size-3.5"
                                                                    aria-hidden
                                                                />
                                                                {p.access}
                                                                <span className="sr-only">
                                                                    {" "}
                                                                    <bdi>
                                                                        {
                                                                            row.name
                                                                        }
                                                                    </bdi>
                                                                </span>
                                                            </button>
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        )}
                    </SheetSection>
                </div>
            </div>

            {current ? (
                <TeacherSheet
                    key={current.id}
                    teacher={current}
                    setting={settingOf(current.id)}
                    modeLabel={modeLabel}
                    onClose={() => setOpen(null)}
                    onSave={(next) => {
                        setSettings((now) => ({ ...now, [current.id]: next }));
                        setOpen(null);
                        showSuccess(p.saved);
                    }}
                />
            ) : null}
        </>
    );
}

/** Each number's range (the cyber_security forms'). */
const RANGES = {
    days: { min: 0, max: 365 },
    hours: { min: 0, max: 8760 },
    minutes: { min: 0, max: 525600 },
    grantHours: { min: 0, max: 8760 },
} as const;

/**
 * «صلاحية <name>» in the system's sheet window (as «نشر النتائج؟» / «معلومات التسجيل»): not modal, draggable,
 * maximisable. The teacher's own mode and reason, the editing time, the sections they teach, sign-ins and devices.
 */
function TeacherSheet({
    teacher,
    setting,
    modeLabel,
    onClose,
    onSave,
}: {
    teacher: TeacherRow;
    setting: TeacherSetting;
    modeLabel: (mode: TeacherMode) => string;
    onClose: () => void;
    onSave: (next: TeacherSetting) => void;
}) {
    const i18n = t();
    const p = i18n.results.teacherPermissions;
    const { showInfo, showError } = usePageError();
    const [draft, setDraft] = useState<TeacherSetting>(setting);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const { contentRef, heroDragProps, bringToFront, resizeHandles } =
        useSmoothDialogDrag(true, {
            resizable: true,
            minSize: { width: 560, height: 320 },
        });
    const { maximized, toggleMaximize, maximizeClassName } =
        useSheetMaximize(contentRef);
    const bodyRef = useDragScroll<HTMLDivElement>(true);
    const title = p.accessOf.replace(":name", teacher.name);
    const limitOn = usesLimit(draft.mode || DEPARTMENT_MODE);

    const sectionOf = (id: number): SectionSetting =>
        draft.sections[id] ?? { mode: "", grantHours: "", reason: "" };
    const setSection = (id: number, patch: Partial<SectionSetting>) =>
        setDraft((now) => ({
            ...now,
            sections: {
                ...now.sections,
                [id]: {
                    ...(now.sections[id] ?? {
                        mode: "",
                        grantHours: "",
                        reason: "",
                    }),
                    ...patch,
                },
            },
        }));

    const outOfRange = (range: { min: number; max: number }) =>
        p.outOfRange
            .replace(":min", String(range.min))
            .replace(":max", String(range.max));
    const check = (text: string, range: { min: number; max: number }) => {
        if (text.trim() === "") {
            return null;
        }
        const n = Number(text);

        return Number.isInteger(n) && n >= range.min && n <= range.max
            ? null
            : outOfRange(range);
    };

    const save = () => {
        const found: Record<string, string> = {};
        if (limitOn) {
            for (const key of ["days", "hours", "minutes"] as const) {
                const error = check(draft[key], RANGES[key]);
                if (error) {
                    found[key] = error;
                }
            }
        }
        for (const section of teacher.sections) {
            const error = check(
                sectionOf(section.id).grantHours,
                RANGES.grantHours,
            );
            if (error) {
                found[`grant-${section.id}`] = error;
            }
        }
        setErrors(found);
        if (Object.keys(found).length > 0) {
            showError(p.invalid);

            return;
        }
        onSave(draft);
    };

    const number = (key: "days" | "hours" | "minutes", label: string) => (
        <SheetField label={label} name={`tp-${key}`} error={errors[key]}>
            <input
                id={`tp-${key}`}
                type="number"
                inputMode="numeric"
                min={RANGES[key].min}
                max={RANGES[key].max}
                value={draft[key]}
                disabled={!limitOn}
                dir="ltr"
                className="sis-admission-sheet__control"
                aria-invalid={errors[key] ? true : undefined}
                onChange={(event) =>
                    setDraft((now) => ({ ...now, [key]: event.target.value }))
                }
            />
        </SheetField>
    );

    const place = (section: TeacherRow["sections"][number]) =>
        [section.branch, section.department, section.class, section.section]
            .filter(Boolean)
            .join(" · ");

    return (
        <Dialog
            open
            modal={false}
            onOpenChange={(next) => {
                if (!next) {
                    onClose();
                }
            }}
        >
            <DialogContent
                ref={contentRef}
                className={`sis-admission-draft-dialog sis-admission-sheet-dialog sis-student-sheet-dialog sis-enrollment-record-sheet sis-results-publish-dialog${maximizeClassName}`}
                overlayClassName="sis-admission-sheet-dialog__overlay"
                dir="rtl"
                lang="ar"
                onOpenAutoFocus={(event) => event.preventDefault()}
                onCloseAutoFocus={(event) => event.preventDefault()}
                onPointerDownOutside={(event) => event.preventDefault()}
                onInteractOutside={(event) => event.preventDefault()}
                onPointerDownCapture={bringToFront}
            >
                <DialogTitle className="sr-only">{title}</DialogTitle>
                {maximized ? null : resizeHandles}
                <div className="sis-admission-draft-form sis-admission-sheet sis-student-record-form sis-results-publish-sheet">
                    <header
                        className="sis-admission-sheet__hero"
                        {...(maximized ? {} : heroDragProps)}
                    >
                        <WindowControls
                            className="sis-admission-sheet__window-controls"
                            label={i18n.window.controls}
                            minimizeLabel={i18n.window.minimize}
                            maximizeLabel={i18n.window.maximize}
                            restoreLabel={i18n.window.restore}
                            closeLabel={i18n.window.close}
                            minimizable={false}
                            maximizable
                            maximized={maximized}
                            onMaximize={toggleMaximize}
                            onClose={onClose}
                        />
                        <div className="sis-admission-sheet__hero-copy">
                            <p className="sis-admission-sheet__hero-title">
                                {title}
                            </p>
                        </div>
                        <div className="sis-admission-sheet__hero-logo">
                            <AppLogo
                                tone="on-dark"
                                className="sis-admission-sheet__logo"
                            />
                        </div>
                    </header>

                    <div
                        ref={bodyRef}
                        className="sis-results-publish-sheet__body"
                    >
                        <SheetSection id="tp-own" title={p.teacherMay}>
                            <div className="sis-admission-sheet__row sis-admission-sheet__row--2">
                                <SheetField label={p.teacherMay} name="tp-mode">
                                    <select
                                        id="tp-mode"
                                        value={draft.mode}
                                        onChange={(event) =>
                                            setDraft((now) => ({
                                                ...now,
                                                mode: event.target.value as
                                                    TeacherMode | "",
                                            }))
                                        }
                                        className="sis-admission-sheet__control"
                                    >
                                        <option value="">
                                            {p.asDepartment}
                                        </option>
                                        {MODES.map((mode) => (
                                            <option key={mode} value={mode}>
                                                {modeLabel(mode)}
                                            </option>
                                        ))}
                                    </select>
                                </SheetField>
                                <SheetField label={p.reason} name="tp-reason">
                                    <input
                                        id="tp-reason"
                                        maxLength={255}
                                        value={draft.reason}
                                        dir="auto"
                                        className="sis-admission-sheet__control"
                                        onChange={(event) =>
                                            setDraft((now) => ({
                                                ...now,
                                                reason: event.target.value,
                                            }))
                                        }
                                    />
                                </SheetField>
                            </div>
                        </SheetSection>

                        <SheetSection id="tp-limit" title={p.editTime}>
                            <div className="sis-admission-sheet__row">
                                {number("days", p.days)}
                                {number("hours", p.hours)}
                                {number("minutes", p.minutes)}
                                <SheetField label={p.until} name="tp-until">
                                    <input
                                        id="tp-until"
                                        type="datetime-local"
                                        value={draft.until}
                                        disabled={!limitOn}
                                        dir="ltr"
                                        className="sis-admission-sheet__control"
                                        onChange={(event) =>
                                            setDraft((now) => ({
                                                ...now,
                                                until: event.target.value,
                                            }))
                                        }
                                    />
                                </SheetField>
                            </div>
                            <p className="sis-results-access-form__hint">
                                {limitOn ? p.limitInherited : p.limitOff}
                            </p>
                        </SheetSection>

                        <SheetSection
                            id="tp-sections"
                            title={`${p.sections} (${teacher.sections.length})`}
                        >
                            {teacher.sections.length === 0 ? (
                                <p className="sis-results-access-form__hint">
                                    {p.noSections}
                                </p>
                            ) : (
                                <div className="sis-admission-periods-table sis-admission-drafts-table">
                                    <div className="sis-admission-drafts-table__scroller">
                                        <table>
                                            <caption className="sr-only">
                                                {p.sections}
                                            </caption>
                                            <thead>
                                                <tr>
                                                    <th className="sis-admission-drafts-table__name-head">
                                                        {p.subject}
                                                    </th>
                                                    <th className="sis-admission-drafts-table__name-head">
                                                        {p.place}
                                                    </th>
                                                    <th className="sis-admission-drafts-table__name-head">
                                                        {p.sectionAccess}
                                                    </th>
                                                    <th className="sis-admission-drafts-table__name-head">
                                                        {p.grantHours}
                                                    </th>
                                                    <th className="sis-admission-drafts-table__name-head">
                                                        {p.reason}
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {teacher.sections.map(
                                                    (section) => {
                                                        const own = sectionOf(
                                                            section.id,
                                                        );
                                                        const error =
                                                            errors[
                                                                `grant-${section.id}`
                                                            ];

                                                        return (
                                                            <tr
                                                                key={section.id}
                                                            >
                                                                <td className="sis-admission-drafts-table__text">
                                                                    <bdi>
                                                                        {
                                                                            section.subject
                                                                        }
                                                                    </bdi>
                                                                </td>
                                                                <td className="sis-admission-drafts-table__text">
                                                                    {place(
                                                                        section,
                                                                    )}
                                                                </td>
                                                                <td className="sis-admission-drafts-table__text">
                                                                    <select
                                                                        aria-label={`${p.sectionAccess}: ${section.subject}`}
                                                                        value={
                                                                            own.mode
                                                                        }
                                                                        onChange={(
                                                                            event,
                                                                        ) =>
                                                                            setSection(
                                                                                section.id,
                                                                                {
                                                                                    mode: event
                                                                                        .target
                                                                                        .value as
                                                                                        | TeacherMode
                                                                                        | "",
                                                                                },
                                                                            )
                                                                        }
                                                                        className="sis-admission-sheet__control"
                                                                    >
                                                                        <option value="">
                                                                            {
                                                                                p.asTeacher
                                                                            }
                                                                        </option>
                                                                        {MODES.map(
                                                                            (
                                                                                mode,
                                                                            ) => (
                                                                                <option
                                                                                    key={
                                                                                        mode
                                                                                    }
                                                                                    value={
                                                                                        mode
                                                                                    }
                                                                                >
                                                                                    {modeLabel(
                                                                                        mode,
                                                                                    )}
                                                                                </option>
                                                                            ),
                                                                        )}
                                                                    </select>
                                                                </td>
                                                                <td className="sis-admission-drafts-table__text">
                                                                    <input
                                                                        aria-label={`${p.grantHours}: ${section.subject}`}
                                                                        type="number"
                                                                        inputMode="numeric"
                                                                        min={0}
                                                                        max={
                                                                            8760
                                                                        }
                                                                        placeholder={
                                                                            p.unchanged
                                                                        }
                                                                        value={
                                                                            own.grantHours
                                                                        }
                                                                        dir="ltr"
                                                                        className="sis-admission-sheet__control"
                                                                        aria-invalid={
                                                                            error
                                                                                ? true
                                                                                : undefined
                                                                        }
                                                                        title={
                                                                            error
                                                                        }
                                                                        onChange={(
                                                                            event,
                                                                        ) =>
                                                                            setSection(
                                                                                section.id,
                                                                                {
                                                                                    grantHours:
                                                                                        event
                                                                                            .target
                                                                                            .value,
                                                                                },
                                                                            )
                                                                        }
                                                                    />
                                                                    {error ? (
                                                                        <span
                                                                            className="sis-admission-sheet__error"
                                                                            role="alert"
                                                                        >
                                                                            {
                                                                                error
                                                                            }
                                                                        </span>
                                                                    ) : null}
                                                                </td>
                                                                <td className="sis-admission-drafts-table__text">
                                                                    <input
                                                                        aria-label={`${p.reason}: ${section.subject}`}
                                                                        maxLength={
                                                                            255
                                                                        }
                                                                        value={
                                                                            own.reason
                                                                        }
                                                                        dir="auto"
                                                                        className="sis-admission-sheet__control"
                                                                        onChange={(
                                                                            event,
                                                                        ) =>
                                                                            setSection(
                                                                                section.id,
                                                                                {
                                                                                    reason: event
                                                                                        .target
                                                                                        .value,
                                                                                },
                                                                            )
                                                                        }
                                                                    />
                                                                </td>
                                                            </tr>
                                                        );
                                                    },
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            )}
                            <p className="sis-results-access-form__hint">
                                {p.grantHint}
                            </p>
                        </SheetSection>

                        <SheetSection id="tp-signins" title={p.signIns}>
                            <p className="sis-results-access-form__line">
                                <span>
                                    {p.signInsCounted.replace(":count", "0")}
                                </span>
                                <button
                                    type="button"
                                    onClick={() => showInfo(p.nothingToReset)}
                                >
                                    {p.countFromZero}
                                </button>
                                <span>{p.devices.replace(":count", "0")}</span>
                                <button
                                    type="button"
                                    onClick={() => showInfo(p.noDevices)}
                                >
                                    {p.forgetDevices}
                                </button>
                            </p>
                        </SheetSection>
                    </div>

                    {/* As «معلومات التسجيل»: «إلغاء» first, then the window's own action. */}
                    <div className="sis-admission-sheet__actions">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                        >
                            {p.cancel}
                        </Button>
                        <Button type="button" onClick={save}>
                            {p.save}
                        </Button>
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    );
}
