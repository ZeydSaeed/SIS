import { Head } from "@inertiajs/react";
import { FileCog, Palette, Eraser, RotateCcw, Save, Sigma } from "lucide-react";
import { useCallback, useMemo, useState } from "react";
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

const BANDS = ["excellent", "very_good", "good", "fair", "pass"] as const;
type Band = (typeof BANDS)[number];

const TONES = ["none", "success", "warning", "info", "danger"] as const;
type Tone = (typeof TONES)[number];

const TONED = ["fail", "fair", "exempt", "excellent"] as const;
type Toned = (typeof TONED)[number];

type Values = {
    pass: string;
    exemptSubject: string;
    exemptOverall: string;
    absenceFlag: string;
    bands: Record<Band, string>;
    tones: Record<Toned, Tone>;
};

/** cyber_security's defaults (GradeBands::DEFAULTS, ResultDisplay::TONED; pass at 50%). */
const DEFAULT_BANDS: Record<Band, string> = {
    excellent: "90",
    very_good: "80",
    good: "70",
    fair: "60",
    pass: "50",
};
const DEFAULT_TONES: Record<Toned, Tone> = {
    fail: "danger",
    fair: "warning",
    exempt: "success",
    excellent: "none",
};
const NO_TONES: Record<Toned, Tone> = {
    fail: "none",
    fair: "none",
    exempt: "none",
    excellent: "none",
};

const DEFAULTS: Values = {
    pass: "50",
    exemptSubject: "",
    exemptOverall: "",
    absenceFlag: "",
    bands: DEFAULT_BANDS,
    tones: DEFAULT_TONES,
};

type FieldKey = "pass" | "exemptSubject" | "exemptOverall" | "absenceFlag";

/** The cyber_security form's ranges (pass is required, the others may stay empty). */
const RANGES: Record<
    FieldKey,
    { min: number; max: number; required: boolean }
> = {
    pass: { min: 1, max: 100, required: true },
    exemptSubject: { min: 0, max: 100, required: false },
    exemptOverall: { min: 0, max: 100, required: false },
    absenceFlag: { min: 1, max: 50, required: false },
};

/**
 * «إعدادات نتائج الطلبة» (owner's request, 2026-11-29): the cyber_security «?tab=card» page («بطاقة النتيجة») in the
 * system's sheet style and colours — pass and exemption percentages, the absence flag, the grade bands (lowest
 * percentage of each) and the colours of marks with a sample. The ribbon works: «الصفحة الرئيسية» restores the
 * default grades, the default colours or no colours; «تحرير» saves or restores every default. Kept on this page only,
 * not stored yet (as the other results pages). A thin scrollbar and smooth drag / wheel scrolling on a short screen.
 */
export default function ResultsCardSettings() {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        {
            title: t().results.cardSettings.title,
            href: "/results/card-settings",
        },
    ];

    // Inner component: the ribbon and the title bar live inside AppLayout.
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <CardSettingsContent />
        </AppLayout>
    );
}

function CardSettingsContent() {
    const c = t().results.cardSettings;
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

    const range = (r: { min: number; max: number }) =>
        c.outOfRange
            .replace(":min", String(r.min))
            .replace(":max", String(r.max));

    const save = useCallback(() => {
        const found: Record<string, string> = {};
        for (const key of Object.keys(RANGES) as FieldKey[]) {
            const r = RANGES[key];
            const text = values[key].trim();
            if (text === "") {
                if (r.required) {
                    found[key] = c.required;
                }
                continue;
            }
            const n = Number(text);
            if (!Number.isInteger(n) || n < r.min || n > r.max) {
                found[key] = range(r);
            }
        }
        let previous = 101;
        for (const band of BANDS) {
            const text = values.bands[band].trim();
            const n = Number(text);
            if (text === "" || !Number.isInteger(n) || n < 0 || n > 100) {
                found[`band-${band}`] =
                    text === "" ? c.required : range({ min: 0, max: 100 });
            } else if (n >= previous) {
                found[`band-${band}`] = c.bandsOrder;
            }
            previous = Number.isInteger(n) ? n : previous;
        }
        setErrors(found);
        if (Object.keys(found).length > 0) {
            showError(c.invalid);

            return;
        }
        showSuccess(c.saved);
        // range only builds a message from this page's wording.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [c, showError, showSuccess, values]);

    const reset = useCallback(() => {
        setValues(DEFAULTS);
        setErrors({});
        showInfo(c.resetDone);
    }, [c, showInfo]);

    // «الصفحة الرئيسية»: the default grades, the default colours, or no colours.
    const homeGroups = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: "bands",
                label: c.ribbonBands,
                commands: [
                    {
                        id: "default-bands",
                        label: c.defaultBands,
                        icon: Sigma,
                        iconTone: "education",
                        pressed: BANDS.every(
                            (band) =>
                                values.bands[band] === DEFAULT_BANDS[band],
                        ),
                        onSelect: () => {
                            set({ bands: DEFAULT_BANDS });
                            showInfo(c.bandsReset);
                        },
                    },
                ],
            },
            {
                id: "tones",
                label: c.ribbonTones,
                commands: [
                    {
                        id: "default-tones",
                        label: c.defaultTones,
                        icon: Palette,
                        iconTone: "amber",
                        pressed: TONED.every(
                            (key) => values.tones[key] === DEFAULT_TONES[key],
                        ),
                        onSelect: () => {
                            set({ tones: DEFAULT_TONES });
                            showInfo(c.tonesReset);
                        },
                    },
                    {
                        id: "no-tones",
                        label: c.noTones,
                        icon: Eraser,
                        iconTone: "steel",
                        pressed: TONED.every(
                            (key) => values.tones[key] === "none",
                        ),
                        onSelect: () => {
                            set({ tones: NO_TONES });
                            showInfo(c.tonesOff);
                        },
                    },
                ],
            },
        ],
        [c, set, showInfo, values.bands, values.tones],
    );
    useRegisterPageRibbon("home", homeGroups);

    // «تحرير»: save, or every default.
    const editGroups = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: "actions",
                label: c.ribbonActions,
                commands: [
                    {
                        id: "save",
                        label: c.save,
                        icon: Save,
                        iconTone: "ok",
                        onSelect: save,
                    },
                    {
                        id: "reset",
                        label: c.reset,
                        icon: RotateCcw,
                        iconTone: "steel",
                        onSelect: reset,
                    },
                ],
            },
        ],
        [c, reset, save],
    );
    useRegisterPageRibbon("edit", editGroups);

    const field = (
        key: FieldKey,
        label: string,
        r: { min: number; max: number },
    ) => (
        <SheetField
            label={label}
            name={`card-${key}`}
            error={errors[key]}
            required={RANGES[key].required}
        >
            <input
                id={`card-${key}`}
                type="number"
                inputMode="numeric"
                min={r.min}
                max={r.max}
                value={values[key]}
                dir="ltr"
                className="sis-admission-sheet__control"
                aria-invalid={errors[key] ? true : undefined}
                onChange={(event) => set({ [key]: event.target.value })}
            />
        </SheetField>
    );

    return (
        <>
            <Head title={c.title} />
            <div
                className={`${sisListPageClass({ enrollments: false, extra: "sis-scroll-y-thin" })} gap-2 px-3 pt-2 pb-1`}
                dir="rtl"
                lang="ar"
            >
                <h1 className="sr-only">{c.title}</h1>

                <section className="flex flex-wrap items-center gap-3 rounded-md border border-[color:var(--sis-powder-blue)] bg-white p-3">
                    <FileCog
                        className="size-5 text-[color:var(--sis-steel)]"
                        aria-hidden
                    />
                    <div className="flex-1">
                        <h2 className="text-lg font-semibold">{c.heading}</h2>
                        <p className="text-sm">{c.lead}</p>
                    </div>
                </section>

                {/* The system's sheet; it scrolls itself (thin bar on the left, drag / wheel glide) on a short screen. */}
                <form
                    ref={scrollRef}
                    className="sis-admission-draft-form sis-admission-sheet sis-student-record-form sis-results-access-form sis-results-card sis-scroll-y-thin"
                    noValidate
                    onSubmit={(event) => {
                        event.preventDefault();
                        save();
                    }}
                >
                    <SheetSection id="card-passing" title={c.passing}>
                        <div className="sis-admission-sheet__row sis-results-card__row-3">
                            {field("pass", c.pass, RANGES.pass)}
                            {field(
                                "exemptSubject",
                                c.exemptSubject,
                                RANGES.exemptSubject,
                            )}
                            {field(
                                "exemptOverall",
                                c.exemptOverall,
                                RANGES.exemptOverall,
                            )}
                        </div>
                        <p className="sis-results-access-form__hint">
                            {c.passHint} {c.exemptSubjectHint}{" "}
                            {c.exemptOverallHint}
                        </p>
                    </SheetSection>

                    <SheetSection id="card-absences" title={c.absences}>
                        <div className="sis-admission-sheet__row">
                            {field(
                                "absenceFlag",
                                c.absenceFlag,
                                RANGES.absenceFlag,
                            )}
                        </div>
                        <p className="sis-results-access-form__hint sis-results-access-form__hint--inline">
                            {c.absenceHint}
                        </p>
                    </SheetSection>

                    <SheetSection id="card-bands" title={c.bands}>
                        <div className="sis-admission-sheet__row sis-results-card__row-5">
                            {BANDS.map((band) => (
                                <SheetField
                                    key={band}
                                    label={c.bandNames[band]}
                                    name={`card-band-${band}`}
                                    error={errors[`band-${band}`]}
                                    required
                                >
                                    <input
                                        id={`card-band-${band}`}
                                        type="number"
                                        inputMode="numeric"
                                        min={0}
                                        max={100}
                                        value={values.bands[band]}
                                        dir="ltr"
                                        className="sis-admission-sheet__control"
                                        aria-invalid={
                                            errors[`band-${band}`]
                                                ? true
                                                : undefined
                                        }
                                        onChange={(event) =>
                                            set({
                                                bands: {
                                                    ...values.bands,
                                                    [band]: event.target.value,
                                                },
                                            })
                                        }
                                    />
                                </SheetField>
                            ))}
                        </div>
                        <p className="sis-results-access-form__hint">
                            {c.bandsHint}
                        </p>
                    </SheetSection>

                    <SheetSection id="card-tones" title={c.tones}>
                        <div className="sis-admission-sheet__row">
                            {TONED.map((key) => (
                                <SheetField
                                    key={key}
                                    label={c.toneFor[key]}
                                    name={`card-tone-${key}`}
                                >
                                    <select
                                        id={`card-tone-${key}`}
                                        value={values.tones[key]}
                                        onChange={(event) =>
                                            set({
                                                tones: {
                                                    ...values.tones,
                                                    [key]: event.target
                                                        .value as Tone,
                                                },
                                            })
                                        }
                                        className="sis-admission-sheet__control"
                                    >
                                        {TONES.map((tone) => (
                                            <option key={tone} value={tone}>
                                                {c.toneNames[tone]}
                                            </option>
                                        ))}
                                    </select>
                                    <span
                                        className="sis-results-card__sample"
                                        data-tone={values.tones[key]}
                                    >
                                        {c.sample}
                                    </span>
                                </SheetField>
                            ))}
                        </div>
                        <p className="sis-results-access-form__hint">
                            {c.tonesHint}
                        </p>
                    </SheetSection>

                    <div className="sis-admission-sheet__actions">
                        <button type="submit">{c.save}</button>
                        <button type="button" onClick={reset}>
                            {c.reset}
                        </button>
                    </div>
                </form>
            </div>
        </>
    );
}
