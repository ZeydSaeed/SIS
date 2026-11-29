import { Head } from "@inertiajs/react";
import {
    DoorClosed,
    DoorOpen,
    Eye,
    ListChecks,
    ListX,
    RotateCcw,
    Save,
    TimerReset,
} from "lucide-react";
import { useCallback, useMemo, useState } from "react";
import { SheetField, SheetSection } from "@/components/sis/admission-sheet";
import { usePageError } from "@/components/sis/page-error-context";
import { sisListPageClass } from "@/components/sis/page-theme";
import {
    useRegisterPageRibbon,
    type PageRibbonGroup,
} from "@/components/sis/page-ribbon-context";
import { useRegisterPageTitlebarHome } from "@/components/sis/page-titlebar-home-context";
import AppLayout from "@/layouts/app-layout";
import { t } from "@/i18n";
import type { BreadcrumbItem } from "@/types";

/** The parts of the result a student may see, in the cyber_security order (the owner's list, then the rest). */
const OPTIONS = [
    "absences",
    "percentage",
    "total",
    "rank",
    "mark_grade",
    "overall_grade",
    "behaviour",
    "notes",
    "failed_count",
    "exemption",
    "max_mark",
    "teachers",
    "kind",
    "student_status",
] as const;

type Option = (typeof OPTIONS)[number];

/** cyber_security's defaults (ResultDisplay): total, average, failed subjects and the «out of» mark are shown. */
const DEFAULT_SHOWN: Option[] = [
    "percentage",
    "total",
    "failed_count",
    "max_mark",
];

type NumberKey = "perMinute" | "perHour" | "maxLogins";

type Values = {
    perMinute: string;
    perHour: string;
    maxLogins: string;
    access: "allowed" | "blocked";
    shown: Option[];
};

const DEFAULTS: Values = {
    perMinute: "5",
    perHour: "20",
    maxLogins: "",
    access: "allowed",
    shown: DEFAULT_SHOWN,
};

/** Each number's range (the cyber_security form's), and whether it must be filled. */
const RANGES: Record<
    NumberKey,
    { min: number; max: number; required: boolean }
> = {
    perMinute: { min: 1, max: 100, required: true },
    perHour: { min: 1, max: 1000, required: true },
    maxLogins: { min: 1, max: 100000, required: false },
};

/**
 * «ما يراه الطالب في النتيجة» (owner's request, 2026-11-29): the cyber_security «?tab=students» page («دخول الطلاب
 * وما يرونه في النتيجة») in the system's sheet style and colours — the students' sign-in limits, whether they may
 * sign in, the parts of the result they see, their sign-ins and the appeals. The ribbon works: «الصفحة الرئيسية»
 * opens or closes the students' sign-in and ticks all or none, «تحرير» saves, restores the defaults or counts the
 * sign-ins from zero. Like the other results pages nothing is stored on the server yet.
 */
export default function ResultsStudentView() {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        { title: t().results.studentView.title, href: "/results/student-view" },
    ];

    // Inner component: the ribbon and the title bar live inside AppLayout.
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <StudentViewContent />
        </AppLayout>
    );
}

function StudentViewContent() {
    const v = t().results.studentView;
    const { showSuccess, showError, showInfo } = usePageError();
    const [values, setValues] = useState<Values>(DEFAULTS);
    const [errors, setErrors] = useState<Partial<Record<NumberKey, string>>>(
        {},
    );
    useRegisterPageTitlebarHome(
        useMemo(() => ({ href: "/results", ariaLabel: t().overview.back }), []),
    );

    const set = useCallback((patch: Partial<Values>) => {
        setValues((now) => ({ ...now, ...patch }));
        setErrors((now) => {
            const next = { ...now };
            for (const key of Object.keys(patch)) {
                delete next[key as NumberKey];
            }

            return next;
        });
    }, []);

    const toggle = useCallback((option: Option, on: boolean) => {
        setValues((now) => ({
            ...now,
            shown: on
                ? OPTIONS.filter((o) => o === option || now.shown.includes(o))
                : now.shown.filter((o) => o !== option),
        }));
    }, []);

    const save = useCallback(() => {
        const found: Partial<Record<NumberKey, string>> = {};
        for (const key of Object.keys(RANGES) as NumberKey[]) {
            const range = RANGES[key];
            const text = values[key].trim();
            const message = v.outOfRange
                .replace(":min", String(range.min))
                .replace(":max", String(range.max));
            if (text === "") {
                if (range.required) {
                    found[key] = message;
                }
                continue;
            }
            const n = Number(text);
            if (!Number.isInteger(n) || n < range.min || n > range.max) {
                found[key] = message;
            }
        }
        setErrors(found);
        if (Object.keys(found).length > 0) {
            showError(v.invalid);

            return;
        }
        showSuccess(v.saved);
    }, [showError, showSuccess, v, values]);

    const reset = useCallback(() => {
        setValues(DEFAULTS);
        setErrors({});
        showInfo(v.resetDone);
    }, [showInfo, v]);

    // No sign-ins are counted yet, so there is nothing to count from zero.
    const countFromZero = useCallback(
        () => showInfo(v.countZeroAlready),
        [showInfo, v],
    );

    // «الصفحة الرئيسية»: the students' sign-in (one pressed), and all / none of the parts of the result.
    const homeGroups = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: "access",
                label: v.ribbonAccess,
                commands: [
                    {
                        id: "access-allowed",
                        label: v.allowed,
                        title: `${v.access}: ${v.allowed}`,
                        icon: DoorOpen,
                        iconTone: "ok",
                        pressed: values.access === "allowed",
                        onSelect: () => set({ access: "allowed" }),
                    },
                    {
                        id: "access-blocked",
                        label: v.blocked,
                        title: `${v.access}: ${v.blocked}`,
                        icon: DoorClosed,
                        iconTone: "danger",
                        pressed: values.access === "blocked",
                        onSelect: () => set({ access: "blocked" }),
                    },
                ],
            },
            {
                id: "sees",
                label: v.ribbonSees,
                commands: [
                    {
                        id: "select-all",
                        label: v.selectAll,
                        icon: ListChecks,
                        iconTone: "education",
                        count: values.shown.length,
                        pressed: values.shown.length === OPTIONS.length,
                        onSelect: () => set({ shown: [...OPTIONS] }),
                    },
                    {
                        id: "clear-all",
                        label: v.clearAll,
                        icon: ListX,
                        iconTone: "steel",
                        pressed: values.shown.length === 0,
                        onSelect: () => set({ shown: [] }),
                    },
                ],
            },
        ],
        [set, v, values.access, values.shown.length],
    );
    useRegisterPageRibbon("home", homeGroups);

    // «تحرير»: save, the defaults, and counting the students' sign-ins from zero.
    const editGroups = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: "actions",
                label: v.ribbonActions,
                commands: [
                    {
                        id: "save",
                        label: v.save,
                        icon: Save,
                        iconTone: "ok",
                        onSelect: save,
                    },
                    {
                        id: "reset",
                        label: v.reset,
                        icon: RotateCcw,
                        iconTone: "steel",
                        onSelect: reset,
                    },
                    {
                        id: "count-from-zero",
                        label: v.countFromZero,
                        icon: TimerReset,
                        iconTone: "amber",
                        onSelect: countFromZero,
                    },
                ],
            },
        ],
        [countFromZero, reset, save, v],
    );
    useRegisterPageRibbon("edit", editGroups);

    const number = (key: NumberKey, label: string) => {
        const id = `student-view-${key}`;
        const range = RANGES[key];

        return (
            <SheetField label={label} name={id} error={errors[key]}>
                <input
                    id={id}
                    type="number"
                    inputMode="numeric"
                    min={range.min}
                    max={range.max}
                    value={values[key]}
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
            <Head title={v.title} />
            <div
                className={`${sisListPageClass({ enrollments: false, extra: "sis-scroll-y-thin" })} gap-2 px-3 pt-2 pb-1`}
                dir="rtl"
                lang="ar"
            >
                <h1 className="sr-only">{v.title}</h1>

                <section className="flex flex-wrap items-center gap-3 rounded-md border border-[color:var(--sis-powder-blue)] bg-white p-3">
                    <Eye
                        className="size-5 text-[color:var(--sis-steel)]"
                        aria-hidden
                    />
                    <div className="flex-1">
                        <h2 className="text-lg font-semibold">{v.heading}</h2>
                        <p className="text-sm">{v.last24}</p>
                    </div>
                </section>

                {/* The system's sheet (as «صلاحيات المدرسين»): navy banners, sheet fields, sheet buttons. */}
                <form
                    className="sis-admission-draft-form sis-admission-sheet sis-student-record-form sis-results-access-form"
                    noValidate
                    onSubmit={(event) => {
                        event.preventDefault();
                        save();
                    }}
                >
                    <SheetSection id="student-view-signin" title={v.students}>
                        <div className="sis-admission-sheet__row">
                            {number("perMinute", v.perMinute)}
                            {number("perHour", v.perHour)}
                            {number("maxLogins", v.maxLogins)}
                            <SheetField
                                label={v.access}
                                name="student-view-access"
                            >
                                <select
                                    id="student-view-access"
                                    value={values.access}
                                    onChange={(event) =>
                                        set({
                                            access: event.target
                                                .value as Values["access"],
                                        })
                                    }
                                    className="sis-admission-sheet__control"
                                    data-test="student-view-access"
                                >
                                    <option value="allowed">{v.allowed}</option>
                                    <option value="blocked">{v.blocked}</option>
                                </select>
                            </SheetField>
                        </div>
                        <p className="sis-results-access-form__hint">
                            {v.noLimit}
                        </p>
                        {values.access === "blocked" ? (
                            <p
                                className="sis-results-access-form__warning"
                                role="status"
                            >
                                {v.blockedWarning}
                            </p>
                        ) : null}
                    </SheetSection>

                    <SheetSection id="student-view-sees" title={v.sees}>
                        <fieldset className="sis-results-access-form__ticks">
                            <legend className="sr-only">{v.sees}</legend>
                            {OPTIONS.map((option) => (
                                <label
                                    key={option}
                                    className="sis-results-access-form__tick"
                                >
                                    <input
                                        type="checkbox"
                                        checked={values.shown.includes(option)}
                                        onChange={(event) =>
                                            toggle(option, event.target.checked)
                                        }
                                        data-test={`student-view-option-${option}`}
                                    />
                                    <span>{v.options[option]}</span>
                                </label>
                            ))}
                        </fieldset>
                        <p className="sis-results-access-form__hint">
                            {v.seesHint}
                        </p>
                    </SheetSection>

                    <SheetSection id="student-view-signins" title={v.signIns}>
                        <p className="sis-results-access-form__line">
                            <span>{v.signInsLine}</span>
                            <button type="button" onClick={countFromZero}>
                                {v.countFromZero}
                            </button>
                        </p>
                    </SheetSection>

                    <SheetSection id="student-view-appeals" title={v.appeals}>
                        <p className="sis-results-access-form__line">
                            <span>{v.appealsLine}</span>
                            <span>{v.appealsWaiting}</span>
                        </p>
                    </SheetSection>

                    <div className="sis-admission-sheet__actions">
                        <button type="submit">{v.save}</button>
                        <button type="button" onClick={reset}>
                            {v.reset}
                        </button>
                    </div>
                </form>
            </div>
        </>
    );
}
