import { Head } from "@inertiajs/react";
import {
    Eye,
    EyeOff,
    ListChecks,
    ListX,
    Megaphone,
    RotateCcw,
    Save,
    Timer,
} from "lucide-react";
import { useCallback, useMemo, useState, type CSSProperties } from "react";
import { SheetSection } from "@/components/sis/admission-sheet";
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

/** What a teacher may see of their students' results, in the cyber_security order (ResultDisplay::TEACHER_OPTIONS). */
const OPTIONS = [
    "other_subjects",
    "total",
    "percentage",
    "rank",
    "failed_count",
    "mark_grade",
    "overall_grade",
    "exemption",
    "student_status",
    "behaviour",
    "notes",
] as const;

type Option = (typeof OPTIONS)[number];

type Access = "off" | "published" | "always";

/** cyber_security's defaults: shown once published; total, average and failed subjects. */
const DEFAULT_SHOWN: Option[] = ["total", "percentage", "failed_count"];
const DEFAULT_ACCESS: Access = "published";

/**
 * «ما يراه المدرسون من نتائج طلابهم» (owner's request, 2026-11-29): the cyber_security «?tab=teacher-view» page in the
 * system's sheet style and colours — when teachers may read their students' results (never / once published /
 * always) and which parts of the result they see. The ribbon works: «الصفحة الرئيسية» picks when and ticks all or
 * none, «تحرير» saves or restores the defaults. Kept on this page only, not stored yet (as the other results pages).
 */
export default function ResultsTeacherView() {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        { title: t().results.teacherView.title, href: "/results/teacher-view" },
    ];

    // Inner component: the ribbon and the title bar live inside AppLayout.
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <TeacherViewContent />
        </AppLayout>
    );
}

function TeacherViewContent() {
    const v = t().results.teacherView;
    const { showSuccess, showInfo } = usePageError();
    const [access, setAccess] = useState<Access>(DEFAULT_ACCESS);
    const [shown, setShown] = useState<Option[]>(DEFAULT_SHOWN);
    const scrollRef = useDragScroll<HTMLFormElement>(true);
    useRegisterPageTitlebarHome(
        useMemo(() => ({ href: "/results", ariaLabel: t().overview.back }), []),
    );

    const toggle = useCallback((option: Option, on: boolean) => {
        setShown((now) =>
            on
                ? OPTIONS.filter((o) => o === option || now.includes(o))
                : now.filter((o) => o !== option),
        );
    }, []);

    const save = useCallback(() => showSuccess(v.saved), [showSuccess, v]);

    const reset = useCallback(() => {
        setAccess(DEFAULT_ACCESS);
        setShown(DEFAULT_SHOWN);
        showInfo(v.resetDone);
    }, [showInfo, v]);

    // Each card its own light colour (owner's request, 2026-11-29): never red, once published blue, always amber.
    const choices: Array<{
        value: Access;
        label: string;
        hint: string;
        hue: number;
    }> = [
        { value: "off", label: v.off, hint: v.offHint, hue: 355 },
        {
            value: "published",
            label: v.published,
            hint: v.publishedHint,
            hue: 212,
        },
        { value: "always", label: v.always, hint: v.alwaysHint, hue: 38 },
    ];

    // «الصفحة الرئيسية»: when teachers may read the results (one pressed), and all / none of the parts.
    const homeGroups = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: "access",
                label: v.ribbonAccess,
                commands: [
                    {
                        id: "access-off",
                        label: v.off,
                        title: `${v.access}: ${v.off}`,
                        icon: EyeOff,
                        iconTone: "danger",
                        pressed: access === "off",
                        onSelect: () => setAccess("off"),
                    },
                    {
                        id: "access-published",
                        label: v.published,
                        title: `${v.access}: ${v.published}`,
                        icon: Megaphone,
                        iconTone: "education",
                        pressed: access === "published",
                        onSelect: () => setAccess("published"),
                    },
                    {
                        id: "access-always",
                        label: v.always,
                        title: `${v.access}: ${v.always}`,
                        icon: Timer,
                        iconTone: "amber",
                        pressed: access === "always",
                        onSelect: () => setAccess("always"),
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
                        iconTone: "ok",
                        count: shown.length,
                        pressed: shown.length === OPTIONS.length,
                        onSelect: () => setShown([...OPTIONS]),
                    },
                    {
                        id: "clear-all",
                        label: v.clearAll,
                        icon: ListX,
                        iconTone: "steel",
                        pressed: shown.length === 0,
                        onSelect: () => setShown([]),
                    },
                ],
            },
        ],
        [access, shown.length, v],
    );
    useRegisterPageRibbon("home", homeGroups);

    // «تحرير»: save, or the defaults.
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
                ],
            },
        ],
        [reset, save, v],
    );
    useRegisterPageRibbon("edit", editGroups);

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
                        <h2 className="text-lg font-semibold">{v.title}</h2>
                        <p className="text-sm">{v.lead}</p>
                    </div>
                </section>

                {/* The system's sheet; it scrolls itself (thin bar on the left, drag / wheel glide) on a short screen. */}
                <form
                    ref={scrollRef}
                    className="sis-admission-draft-form sis-admission-sheet sis-student-record-form sis-results-access-form sis-results-teacher-view sis-scroll-y-thin"
                    noValidate
                    onSubmit={(event) => {
                        event.preventDefault();
                        save();
                    }}
                >
                    <SheetSection id="teacher-view-access" title={v.access}>
                        <fieldset className="sis-results-appeals__choices sis-results-appeals__choices--3">
                            <legend className="sr-only">{v.access}</legend>
                            {choices.map((choice) => (
                                <label
                                    key={choice.value}
                                    className="sis-results-appeals__choice sis-results-appeals__choice--tinted"
                                    style={
                                        {
                                            "--tile-hue": choice.hue,
                                        } as CSSProperties
                                    }
                                >
                                    <input
                                        type="radio"
                                        name="teacher_results"
                                        value={choice.value}
                                        checked={access === choice.value}
                                        onChange={() => setAccess(choice.value)}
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

                    <SheetSection id="teacher-view-sees" title={v.sees}>
                        <fieldset
                            className="sis-results-access-form__ticks"
                            disabled={access === "off"}
                        >
                            <legend className="sr-only">{v.sees}</legend>
                            {OPTIONS.map((option) => (
                                <label
                                    key={option}
                                    className="sis-results-access-form__tick"
                                >
                                    <input
                                        type="checkbox"
                                        checked={shown.includes(option)}
                                        onChange={(event) =>
                                            toggle(option, event.target.checked)
                                        }
                                    />
                                    <span>{v.options[option]}</span>
                                </label>
                            ))}
                        </fieldset>
                        <p className="sis-results-access-form__hint">
                            {v.seesHint}
                        </p>
                        {access === "off" ? (
                            <p
                                className="sis-results-access-form__warning"
                                role="status"
                            >
                                {v.offNote}
                            </p>
                        ) : null}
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
