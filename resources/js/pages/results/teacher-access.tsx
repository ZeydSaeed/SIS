import { Head } from "@inertiajs/react";
import {
    Ban,
    Eye,
    PencilLine,
    RotateCcw,
    Save,
    ShieldCheck,
    Timer,
    type LucideIcon,
} from "lucide-react";
import { useCallback, useMemo, useState } from "react";
import { usePageError } from "@/components/sis/page-error-context";
import { sisListPageClass } from "@/components/sis/page-theme";
import {
    useRegisterPageRibbon,
    type PageRibbonCommand,
    type PageRibbonGroup,
} from "@/components/sis/page-ribbon-context";
import { useRegisterPageTitlebarHome } from "@/components/sis/page-titlebar-home-context";
import { SheetField, SheetSection } from "@/components/sis/admission-sheet";
import AppLayout from "@/layouts/app-layout";
import { t } from "@/i18n";
import type { BreadcrumbItem } from "@/types";

/** What teachers may do with marks (the cyber_security modes). */
type TeacherMode = "edit" | "timed" | "view_only" | "blocked";

/** The form's values as typed (numbers as text; empty = no limit / none). */
type Values = {
    perMinute: string;
    perHour: string;
    maxLogins: string;
    mode: TeacherMode;
    days: string;
    hours: string;
    minutes: string;
    until: string;
    rememberDays: string;
};

const DEFAULTS: Values = {
    perMinute: "5",
    perHour: "20",
    maxLogins: "",
    mode: "edit",
    days: "",
    hours: "",
    minutes: "",
    until: "",
    rememberDays: "30",
};

/** Each number field's range (the cyber_security form's), and whether it must be filled. */
const RANGES: Partial<
    Record<keyof Values, { min: number; max: number; required: boolean }>
> = {
    perMinute: { min: 1, max: 100, required: true },
    perHour: { min: 1, max: 1000, required: true },
    maxLogins: { min: 1, max: 100000, required: false },
    days: { min: 0, max: 365, required: false },
    hours: { min: 0, max: 8760, required: false },
    minutes: { min: 0, max: 525600, required: false },
    rememberDays: { min: 0, max: 365, required: true },
};

const MODES: Array<{
    mode: TeacherMode;
    icon: LucideIcon;
    tone: NonNullable<PageRibbonCommand["iconTone"]>;
}> = [
    { mode: "edit", icon: PencilLine, tone: "ok" },
    { mode: "timed", icon: Timer, tone: "amber" },
    { mode: "view_only", icon: Eye, tone: "sky" },
    { mode: "blocked", icon: Ban, tone: "danger" },
];

/** The time limit applies only while marks may change. */
const usesLimit = (mode: TeacherMode) => mode === "edit" || mode === "timed";

/**
 * «صلاحيات المدرسين» (owner's request, 2026-11-29): the cyber_security «?tab=teachers» page («دخول المدرسين وتعديل
 * الدرجات») in the system's style — sign-in limits, what teachers may do, how long a mark stays changeable, how
 * long a device is remembered. The ribbon works: «الصفحة الرئيسية» picks the teachers' permission, «تحرير» saves or
 * restores the defaults. Like «إدخال الدرجات» nothing is stored on the server yet: «حفظ» checks the values and keeps
 * them on this page.
 */
export default function ResultsTeacherAccess() {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        {
            title: t().results.teacherAccess.title,
            href: "/results/teacher-access",
        },
    ];

    // Inner component: the ribbon and the title bar live inside AppLayout.
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <TeacherAccessContent />
        </AppLayout>
    );
}

function TeacherAccessContent() {
    const a = t().results.teacherAccess;
    const { showSuccess, showError, showInfo } = usePageError();
    const [values, setValues] = useState<Values>(DEFAULTS);
    const [errors, setErrors] = useState<Partial<Record<keyof Values, string>>>(
        {},
    );
    useRegisterPageTitlebarHome(
        useMemo(() => ({ href: "/results", ariaLabel: t().overview.back }), []),
    );

    const set = useCallback((patch: Partial<Values>) => {
        setValues((now) => ({ ...now, ...patch }));
        setErrors((now) => {
            const next = { ...now };
            for (const key of Object.keys(patch) as Array<keyof Values>) {
                delete next[key];
            }

            return next;
        });
    }, []);

    const modeLabel = useCallback(
        (mode: TeacherMode) =>
            ({
                edit: a.modeEdit,
                timed: a.modeTimed,
                view_only: a.modeViewOnly,
                blocked: a.modeBlocked,
            })[mode],
        [a],
    );

    const save = useCallback(() => {
        const found: Partial<Record<keyof Values, string>> = {};
        const limitOn = usesLimit(values.mode);
        for (const [key, range] of Object.entries(RANGES) as Array<
            [keyof Values, { min: number; max: number; required: boolean }]
        >) {
            const isLimit =
                key === "days" || key === "hours" || key === "minutes";
            if (isLimit && !limitOn) {
                continue;
            }
            const text = String(values[key]).trim();
            if (text === "") {
                if (range.required) {
                    found[key] = a.outOfRange
                        .replace(":min", String(range.min))
                        .replace(":max", String(range.max));
                }
                continue;
            }
            const n = Number(text);
            if (!Number.isInteger(n) || n < range.min || n > range.max) {
                found[key] = a.outOfRange
                    .replace(":min", String(range.min))
                    .replace(":max", String(range.max));
            }
        }
        setErrors(found);
        if (Object.keys(found).length > 0) {
            showError(a.invalid);

            return;
        }
        showSuccess(a.saved);
    }, [a, showError, showSuccess, values]);

    const reset = useCallback(() => {
        setValues(DEFAULTS);
        setErrors({});
        showInfo(a.resetDone);
    }, [a, showInfo]);

    // «الصفحة الرئيسية»: the teachers' permission, one pressed.
    const homeGroups = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: "mode",
                label: a.ribbonMode,
                commands: MODES.map(({ mode, icon, tone }) => ({
                    id: `mode-${mode}`,
                    label: modeLabel(mode),
                    icon,
                    iconTone: tone,
                    pressed: values.mode === mode,
                    onSelect: () => set({ mode }),
                })),
            },
        ],
        [a, modeLabel, set, values.mode],
    );
    useRegisterPageRibbon("home", homeGroups);

    // «تحرير»: save, or go back to the defaults.
    const editGroups = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: "actions",
                label: a.ribbonActions,
                commands: [
                    {
                        id: "save",
                        label: a.save,
                        icon: Save,
                        iconTone: "ok",
                        onSelect: save,
                    },
                    {
                        id: "reset",
                        label: a.reset,
                        icon: RotateCcw,
                        iconTone: "steel",
                        onSelect: reset,
                    },
                ],
            },
        ],
        [a, reset, save],
    );
    useRegisterPageRibbon("edit", editGroups);

    const limitOn = usesLimit(values.mode);
    // A field in the system's sheet style (the «معلومات التسجيل» sheet): label, control, error.
    const number = (key: keyof Values, label: string, disabled = false) => {
        const id = `teacher-access-${key}`;
        const range = RANGES[key];

        return (
            <SheetField label={label} name={id} error={errors[key]}>
                <input
                    id={id}
                    type="number"
                    inputMode="numeric"
                    min={range?.min}
                    max={range?.max}
                    value={values[key]}
                    disabled={disabled}
                    dir="ltr"
                    className="sis-admission-sheet__control"
                    aria-invalid={errors[key] ? true : undefined}
                    aria-describedby={errors[key] ? `${id}-error` : undefined}
                    onChange={(event) => set({ [key]: event.target.value })}
                    data-test={id}
                />
            </SheetField>
        );
    };

    return (
        <>
            <Head title={a.title} />
            <div
                className={`${sisListPageClass({ enrollments: false, extra: "sis-scroll-y-thin" })} gap-3 p-3`}
                dir="rtl"
                lang="ar"
            >
                <h1 className="sr-only">{a.title}</h1>

                <section className="flex flex-wrap items-center gap-3 rounded-md border border-[color:var(--sis-powder-blue)] bg-white p-3">
                    <ShieldCheck
                        className="size-5 text-[color:var(--sis-steel)]"
                        aria-hidden
                    />
                    <div className="flex-1">
                        <h2 className="text-lg font-semibold">{a.heading}</h2>
                        <p className="text-sm">{a.last24}</p>
                    </div>
                </section>

                {/* The system's sheet (as «معلومات التسجيل»): navy section banners, sheet fields, sheet buttons. */}
                <form
                    className="sis-admission-draft-form sis-admission-sheet sis-student-record-form sis-results-access-form"
                    noValidate
                    onSubmit={(event) => {
                        event.preventDefault();
                        save();
                    }}
                >
                    <SheetSection id="teacher-access-signin" title={a.teachers}>
                        <div className="sis-admission-sheet__row">
                            {number("perMinute", a.perMinute)}
                            {number("perHour", a.perHour)}
                            {number("maxLogins", a.maxLogins)}
                            <SheetField
                                label={a.mode}
                                name="teacher-access-mode"
                            >
                                <select
                                    id="teacher-access-mode"
                                    value={values.mode}
                                    onChange={(event) =>
                                        set({
                                            mode: event.target
                                                .value as TeacherMode,
                                        })
                                    }
                                    className="sis-admission-sheet__control"
                                    data-test="teacher-access-mode"
                                >
                                    {MODES.map(({ mode }) => (
                                        <option key={mode} value={mode}>
                                            {modeLabel(mode)}
                                        </option>
                                    ))}
                                </select>
                            </SheetField>
                        </div>
                        <p className="sis-results-access-form__hint">
                            {a.noLimit}
                        </p>
                        {values.mode === "blocked" ? (
                            <p
                                className="sis-results-access-form__warning"
                                role="status"
                            >
                                {a.blockedWarning}
                            </p>
                        ) : null}
                    </SheetSection>

                    <SheetSection id="teacher-access-limit" title={a.editTime}>
                        <div className="sis-admission-sheet__row">
                            {number("days", a.days, !limitOn)}
                            {number("hours", a.hours, !limitOn)}
                            {number("minutes", a.minutes, !limitOn)}
                            <SheetField
                                label={a.until}
                                name="teacher-access-until"
                            >
                                <input
                                    id="teacher-access-until"
                                    type="datetime-local"
                                    value={values.until}
                                    disabled={!limitOn}
                                    dir="ltr"
                                    className="sis-admission-sheet__control"
                                    onChange={(event) =>
                                        set({ until: event.target.value })
                                    }
                                />
                            </SheetField>
                        </div>
                        <p className="sis-results-access-form__hint">
                            {limitOn
                                ? `${a.limitOn} ${a.untilHint}`
                                : a.limitOff}
                        </p>
                    </SheetSection>

                    <SheetSection
                        id="teacher-access-device"
                        title={a.rememberDays}
                    >
                        <div className="sis-admission-sheet__row">
                            {number("rememberDays", a.rememberDays)}
                        </div>
                        <p className="sis-results-access-form__hint sis-results-access-form__hint--inline">
                            {a.rememberHint}
                        </p>
                    </SheetSection>

                    <div className="sis-admission-sheet__actions">
                        <button type="submit">{a.save}</button>
                        <button type="button" onClick={reset}>
                            {a.reset}
                        </button>
                    </div>
                </form>
            </div>
        </>
    );
}
