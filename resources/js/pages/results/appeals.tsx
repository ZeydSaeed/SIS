import { Head } from "@inertiajs/react";
import {
    Building2,
    CircleCheck,
    CircleX,
    GraduationCap,
    MessageCircleOff,
    MessageCircleQuestion,
    RotateCcw,
    Save,
    Search,
    type LucideIcon,
} from "lucide-react";
import { useCallback, useMemo, useState, type CSSProperties } from "react";
import { SheetField, SheetSection } from "@/components/sis/admission-sheet";
import { usePageError } from "@/components/sis/page-error-context";
import { sisListPageClass } from "@/components/sis/page-theme";
import {
    useRegisterPageRibbon,
    type PageRibbonGroup,
} from "@/components/sis/page-ribbon-context";
import { useRegisterPageTitlebarHome } from "@/components/sis/page-titlebar-home-context";
import { useDragScroll } from "@/hooks/use-drag-scroll";
import AppLayout from "@/layouts/app-layout";
import { t } from "@/i18n";
import type { BreadcrumbItem } from "@/types";

type AnsweredBy = "teacher" | "department";

type Values = {
    enabled: boolean;
    answeredBy: AnsweredBy;
    from: string;
    until: string;
    days: string;
    hours: string;
    minutes: string;
    scope: "all" | "selected";
};

type NumberKey = "days" | "hours" | "minutes";

const DEFAULTS: Values = {
    enabled: true,
    answeredBy: "department",
    from: "",
    until: "",
    days: "7",
    hours: "",
    minutes: "",
    scope: "all",
};

/** The cyber_security duration fields' ranges. */
const RANGES: Record<NumberKey, { min: number; max: number }> = {
    days: { min: 0, max: 365 },
    hours: { min: 0, max: 8760 },
    minutes: { min: 0, max: 525600 },
};

/**
 * «اعتراضات الطلاب» (owner's request, 2026-11-29): the cyber_security «?tab=appeals» page in the system's sheet style
 * and colours — the appeals at a glance, their settings (allowed or not, who answers, when, who may appeal) and the
 * appeals waiting. SIS has no appeals yet, so every count is 0; the settings are kept on this page only. The ribbon
 * works: «الصفحة الرئيسية» allows or stops appeals and picks who answers, «تحرير» saves or restores the defaults. A
 * thin scrollbar and smooth drag / wheel scrolling when the screen is short.
 */
export default function ResultsAppeals() {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        { title: t().results.appeals.title, href: "/results/appeals" },
    ];

    // Inner component: the ribbon and the title bar live inside AppLayout.
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <AppealsContent />
        </AppLayout>
    );
}

function AppealsContent() {
    const a = t().results.appeals;
    const { showSuccess, showError, showInfo } = usePageError();
    const [values, setValues] = useState<Values>(DEFAULTS);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const scrollRef = useDragScroll<HTMLFormElement>(true);
    useRegisterPageTitlebarHome(
        useMemo(() => ({ href: "/results", ariaLabel: t().overview.back }), []),
    );

    const set = useCallback((patch: Partial<Values>) => {
        setValues((now) => ({ ...now, ...patch }));
        setErrors({});
    }, []);

    const save = useCallback(() => {
        const found: Record<string, string> = {};
        for (const key of Object.keys(RANGES) as NumberKey[]) {
            const text = values[key].trim();
            if (text === "") {
                continue;
            }
            const n = Number(text);
            const range = RANGES[key];
            if (!Number.isInteger(n) || n < range.min || n > range.max) {
                found[key] = a.outOfRange
                    .replace(":min", String(range.min))
                    .replace(":max", String(range.max));
            }
        }
        const minutes =
            Number(values.days || 0) * 1440 +
            Number(values.hours || 0) * 60 +
            Number(values.minutes || 0);
        if (values.enabled && values.until === "" && !(minutes > 0)) {
            found.until = a.needTime;
        }
        if (
            values.from !== "" &&
            values.until !== "" &&
            values.until <= values.from
        ) {
            found.until = a.untilAfterFrom;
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

    // «الصفحة الرئيسية»: appeals allowed or not, and who answers them (one pressed in each).
    const homeGroups = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: "appeals",
                label: a.ribbonAppeals,
                commands: [
                    {
                        id: "appeals-allowed",
                        label: a.allowed,
                        title: a.enabled,
                        icon: MessageCircleQuestion,
                        iconTone: "ok",
                        pressed: values.enabled,
                        onSelect: () => set({ enabled: true }),
                    },
                    {
                        id: "appeals-stopped",
                        label: a.notAllowed,
                        icon: MessageCircleOff,
                        iconTone: "danger",
                        pressed: !values.enabled,
                        onSelect: () => set({ enabled: false }),
                    },
                ],
            },
            {
                id: "who",
                label: a.ribbonWho,
                commands: [
                    {
                        id: "who-teacher",
                        label: a.teacher,
                        icon: GraduationCap,
                        iconTone: "education",
                        pressed: values.answeredBy === "teacher",
                        onSelect: () => set({ answeredBy: "teacher" }),
                    },
                    {
                        id: "who-department",
                        label: a.department,
                        icon: Building2,
                        iconTone: "authority",
                        pressed: values.answeredBy === "department",
                        onSelect: () => set({ answeredBy: "department" }),
                    },
                ],
            },
        ],
        [a, set, values.answeredBy, values.enabled],
    );
    useRegisterPageRibbon("home", homeGroups);

    // «تحرير»: save, or the defaults.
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

    // Each tile its own light colour, its icon outlined in the same hue (owner's request, 2026-11-29).
    const tiles: Array<{
        key: string;
        label: string;
        icon: LucideIcon;
        hue: number;
    }> = [
        { key: "pending", label: a.pending, icon: Search, hue: 38 },
        { key: "accepted", label: a.accepted, icon: CircleCheck, hue: 145 },
        { key: "rejected", label: a.rejected, icon: CircleX, hue: 355 },
        {
            key: "by-teacher",
            label: a.byTeacher,
            icon: GraduationCap,
            hue: 212,
        },
        {
            key: "by-department",
            label: a.byDepartment,
            icon: Building2,
            hue: 275,
        },
    ];

    const number = (key: NumberKey, label: string) => (
        <SheetField label={label} name={`appeals-${key}`} error={errors[key]}>
            <input
                id={`appeals-${key}`}
                type="number"
                inputMode="numeric"
                min={RANGES[key].min}
                max={RANGES[key].max}
                value={values[key]}
                disabled={!values.enabled}
                dir="ltr"
                className="sis-admission-sheet__control"
                aria-invalid={errors[key] ? true : undefined}
                onChange={(event) => set({ [key]: event.target.value })}
            />
        </SheetField>
    );

    const moment = (key: "from" | "until", label: string) => (
        <SheetField label={label} name={`appeals-${key}`} error={errors[key]}>
            <input
                id={`appeals-${key}`}
                type="datetime-local"
                value={values[key]}
                disabled={!values.enabled}
                dir="ltr"
                className="sis-admission-sheet__control"
                aria-invalid={errors[key] ? true : undefined}
                onChange={(event) => set({ [key]: event.target.value })}
            />
        </SheetField>
    );

    return (
        <>
            <Head title={a.title} />
            <div
                className={`${sisListPageClass({ enrollments: false, extra: "sis-scroll-y-thin" })} gap-2 px-3 pt-2 pb-1`}
                dir="rtl"
                lang="ar"
            >
                <h1 className="sr-only">{a.title}</h1>

                <section className="flex flex-wrap items-center gap-3 rounded-md border border-[color:var(--sis-powder-blue)] bg-white p-3">
                    <MessageCircleQuestion
                        className="size-5 text-[color:var(--sis-steel)]"
                        aria-hidden
                    />
                    <div className="flex-1">
                        <h2 className="text-lg font-semibold">{a.title}</h2>
                        <p className="text-sm">{a.lead}</p>
                    </div>
                </section>

                {/* The system's sheet; it scrolls itself (thin bar on the left, drag / wheel glide) when the screen is short. */}
                <form
                    ref={scrollRef}
                    className="sis-admission-draft-form sis-admission-sheet sis-student-record-form sis-results-access-form sis-results-appeals sis-scroll-y-thin"
                    noValidate
                    onSubmit={(event) => {
                        event.preventDefault();
                        save();
                    }}
                >
                    <SheetSection id="appeals-summary" title={a.summary}>
                        <ul className="sis-results-appeals__tiles">
                            {tiles.map(({ key, label, icon: Icon, hue }) => (
                                <li
                                    key={key}
                                    className="sis-results-appeals__tile"
                                    style={
                                        {
                                            "--tile-hue": hue,
                                        } as CSSProperties
                                    }
                                >
                                    <Icon
                                        className="sis-results-appeals__tile-icon"
                                        aria-hidden
                                    />
                                    <span className="sis-results-appeals__tile-count">
                                        0
                                    </span>
                                    <span className="sis-results-appeals__tile-label">
                                        {label}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </SheetSection>

                    <SheetSection id="appeals-settings" title={a.settings}>
                        <label className="sis-results-access-form__tick">
                            <input
                                type="checkbox"
                                checked={values.enabled}
                                onChange={(event) =>
                                    set({ enabled: event.target.checked })
                                }
                            />
                            <span>{a.enabled}</span>
                        </label>
                        <fieldset
                            className="sis-results-appeals__choices"
                            disabled={!values.enabled}
                        >
                            <legend className="sis-admission-sheet__label">
                                {a.whoAnswers}
                            </legend>
                            {(
                                [
                                    {
                                        value: "teacher",
                                        label: a.teacher,
                                        hint: a.teacherHint,
                                    },
                                    {
                                        value: "department",
                                        label: a.department,
                                        hint: a.departmentHint,
                                    },
                                ] as const
                            ).map((choice) => (
                                <label
                                    key={choice.value}
                                    className="sis-results-appeals__choice"
                                >
                                    <input
                                        type="radio"
                                        name="answered_by"
                                        value={choice.value}
                                        checked={
                                            values.answeredBy === choice.value
                                        }
                                        onChange={() =>
                                            set({ answeredBy: choice.value })
                                        }
                                    />
                                    <span>
                                        <span className="sis-results-appeals__choice-label">
                                            {choice.label}
                                        </span>
                                        <span className="sis-results-access-form__hint">
                                            {choice.hint}
                                        </span>
                                    </span>
                                </label>
                            ))}
                        </fieldset>
                    </SheetSection>

                    <SheetSection id="appeals-when" title={a.when}>
                        <div className="sis-admission-sheet__row sis-results-appeals__row-6">
                            {moment("from", a.from)}
                            {moment("until", a.until)}
                            {number("days", a.days)}
                            {number("hours", a.hours)}
                            {number("minutes", a.minutes)}
                            <SheetField label={a.scope} name="appeals-scope">
                                <select
                                    id="appeals-scope"
                                    value={values.scope}
                                    disabled={!values.enabled}
                                    onChange={(event) =>
                                        set({
                                            scope: event.target
                                                .value as Values["scope"],
                                        })
                                    }
                                    className="sis-admission-sheet__control"
                                >
                                    <option value="all">{a.scopeAll}</option>
                                    <option value="selected">
                                        {a.scopeSelected}
                                    </option>
                                </select>
                            </SheetField>
                        </div>
                        <p className="sis-results-access-form__hint">
                            {a.fromHint} {a.untilHint} {a.keepOpen}:{" "}
                            {a.keepOpenHint} {a.scopeHint}
                        </p>
                    </SheetSection>

                    <SheetSection
                        id="appeals-waiting"
                        title={`${a.waiting} (0)`}
                    >
                        <p className="sis-results-access-form__hint">
                            {a.noneWaiting}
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
