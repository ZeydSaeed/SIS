import { Head } from "@inertiajs/react";
import {
    ChartPie,
    ChevronsDownUp,
    ChevronsUpDown,
    GraduationCap,
    LayoutGrid,
    UserX,
} from "lucide-react";
import { useCallback, useMemo, useState, type CSSProperties } from "react";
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

type Stage = {
    id: number;
    name: string;
    grade_level_id: number;
    sections: Array<{ id: number; name: string; students: number }>;
    subjects: Array<{
        id: number;
        name: string;
        teachers: Record<string, string | null>;
    }>;
};

type Props = {
    stages: Stage[];
    can_view_teachers: boolean;
    filters: { academic_year_id: number | null };
};

type View = "all" | "missing";

/** Sections of a subject without a main teacher. */
const missingOf = (stage: Stage) =>
    stage.subjects.reduce(
        (sum, subject) =>
            sum +
            stage.sections.filter(
                (section) => !subject.teachers[String(section.id)],
            ).length,
        0,
    );

/**
 * «نسب إنجاز إدخال الدرجات» (owner's request, 2026-11-29): the cyber_security «?tab=subjects» page («المواد والمدرسون»)
 * in the system's sheet style — one block per class of the year: its sections with their students, then each subject
 * taught there with its teacher in each section and «أُدخلت X من Y» per section. Owner's choice: the structure, the
 * teachers and the counts are read; marks are not, so X is 0. The ribbon works: «الصفحة الرئيسية» shows every class,
 * those missing a teacher, or one class; «تحرير» opens or folds every class. Thin left scrollbar, drag / wheel glide.
 */
export default function ResultsEntryProgress(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        {
            title: t().results.entryProgress.title,
            href: "/results/entry-progress",
        },
    ];

    // Inner component: the ribbon and the title bar live inside AppLayout.
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <EntryProgressContent {...props} />
        </AppLayout>
    );
}

function EntryProgressContent({ stages, can_view_teachers: canView }: Props) {
    const e = t().results.entryProgress;
    const { showInfo } = usePageError();
    const [view, setView] = useState<View>("all");
    const [onlyClass, setOnlyClass] = useState<number | null>(null);
    const [folded, setFolded] = useState<Set<number>>(() => new Set());
    const scrollRef = useDragScroll<HTMLDivElement>(true);
    useRegisterPageTitlebarHome(
        useMemo(() => ({ href: "/results", ariaLabel: t().overview.back }), []),
    );

    const totals = useMemo(() => {
        const due = stages.reduce(
            (sum, stage) => sum + stage.subjects.length * stage.sections.length,
            0,
        );
        const missing = stages.reduce(
            (sum, stage) => sum + missingOf(stage),
            0,
        );

        return {
            subjects: stages.reduce(
                (sum, stage) => sum + stage.subjects.length,
                0,
            ),
            classes: stages.length,
            due,
            staffed: due - missing,
            missingClasses: stages.filter((stage) => missingOf(stage) > 0)
                .length,
        };
    }, [stages]);

    const shown = useMemo(
        () =>
            stages.filter(
                (stage) =>
                    (onlyClass === null || stage.id === onlyClass) &&
                    (view === "all" || missingOf(stage) > 0),
            ),
        [onlyClass, stages, view],
    );

    const foldAll = useCallback(
        (fold: boolean) => {
            if (stages.length === 0) {
                showInfo(e.noClasses);

                return;
            }
            setFolded(
                fold ? new Set(stages.map((stage) => stage.id)) : new Set(),
            );
        },
        [e, showInfo, stages],
    );

    // «الصفحة الرئيسية»: every class or those missing a teacher (with counts), and one class at a time.
    const homeGroups = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: "view",
                label: e.ribbonView,
                commands: [
                    {
                        id: "view-all",
                        label: e.viewAll,
                        icon: LayoutGrid,
                        iconTone: "sky",
                        count: stages.length,
                        pressed: view === "all" && onlyClass === null,
                        onSelect: () => {
                            setView("all");
                            setOnlyClass(null);
                        },
                    },
                    {
                        id: "view-missing",
                        label: e.viewMissing,
                        icon: UserX,
                        iconTone: "danger",
                        count: totals.missingClasses,
                        pressed: view === "missing",
                        onSelect: () =>
                            setView((now) =>
                                now === "missing" ? "all" : "missing",
                            ),
                    },
                ],
            },
            {
                id: "distribution-classes",
                label: e.ribbonClasses,
                commands: stages.map((stage) => ({
                    id: `class-${stage.id}`,
                    label: stage.name,
                    icon: GraduationCap,
                    iconTone: "authority" as const,
                    pressed: onlyClass === stage.id,
                    onSelect: () =>
                        setOnlyClass((now) =>
                            now === stage.id ? null : stage.id,
                        ),
                })),
            },
        ],
        [e, onlyClass, stages, totals.missingClasses, view],
    );
    useRegisterPageRibbon("home", homeGroups);

    // «تحرير»: open or fold every class.
    const editGroups = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: "actions",
                label: e.ribbonActions,
                commands: [
                    {
                        id: "expand-all",
                        label: e.expandAll,
                        icon: ChevronsUpDown,
                        iconTone: "ok",
                        pressed: stages.length > 0 && folded.size === 0,
                        onSelect: () => foldAll(false),
                    },
                    {
                        id: "collapse-all",
                        label: e.collapseAll,
                        icon: ChevronsDownUp,
                        iconTone: "steel",
                        pressed:
                            stages.length > 0 && folded.size === stages.length,
                        onSelect: () => foldAll(true),
                    },
                ],
            },
        ],
        [e, foldAll, folded.size, stages.length],
    );
    useRegisterPageRibbon("edit", editGroups);

    const toggleFold = (id: number) =>
        setFolded((now) => {
            const next = new Set(now);
            if (next.has(id)) {
                next.delete(id);
            } else {
                next.add(id);
            }

            return next;
        });

    return (
        <>
            <Head title={e.title} />
            <div
                ref={scrollRef}
                className={`${sisListPageClass({ enrollments: false, extra: "sis-scroll-y-thin sis-results-progress-page" })} gap-2 px-3 pt-2 pb-1`}
                dir="rtl"
                lang="ar"
            >
                <h1 className="sr-only">{e.title}</h1>

                <section className="flex flex-wrap items-center gap-3 rounded-md border border-[color:var(--sis-powder-blue)] bg-white p-3">
                    <ChartPie
                        className="size-5 text-[color:var(--sis-steel)]"
                        aria-hidden
                    />
                    <div className="flex-1">
                        <h2 className="text-lg font-semibold">{e.heading}</h2>
                        <p className="text-sm">
                            {e.summary
                                .replace(":subjects", String(totals.subjects))
                                .replace(":classes", String(totals.classes))
                                .replace(":staffed", String(totals.staffed))
                                .replace(":due", String(totals.due))}{" "}
                            {e.marksNote}
                        </p>
                    </div>
                </section>

                {/* Every class its own card, one under the other with a gap; the page itself scrolls (thin bar on the left,
                    drag / wheel), so no frame can cross a card (owner's report, 2026-11-29). */}
                <div className="sis-admission-draft-form sis-admission-sheet sis-student-record-form sis-results-access-form sis-results-progress sis-scroll-y-thin">
                    {!canView ? (
                        <p className="sis-results-access-form__warning sis-results-progress__note">
                            {e.noPermission}
                        </p>
                    ) : null}
                    {stages.length === 0 ? (
                        <p className="sis-results-access-form__hint sis-results-progress__note">
                            {e.noClasses}
                        </p>
                    ) : shown.length === 0 ? (
                        <p className="sis-results-access-form__hint sis-results-progress__note">
                            {e.noneInView}
                        </p>
                    ) : (
                        shown.map((stage) => {
                            const open = !folded.has(stage.id);
                            const headingId = `progress-class-${stage.id}`;
                            // Each stage its own light background (owner's request, 2026-11-29): a golden-angle hue by its
                            // place among the year's classes, so it keeps its colour whatever the filters show.
                            const hue = Math.round(
                                (stages.indexOf(stage) * 137.508 + 200) % 360,
                            );

                            return (
                                <section
                                    key={stage.id}
                                    className="sis-admission-sheet__section sis-results-progress__stage"
                                    style={
                                        {
                                            "--tile-hue": hue,
                                        } as CSSProperties
                                    }
                                    aria-labelledby={headingId}
                                >
                                    <h3
                                        id={headingId}
                                        className="sis-admission-sheet__banner sis-admission-sheet__banner--accent"
                                    >
                                        <button
                                            type="button"
                                            className="sis-results-progress__toggle"
                                            aria-expanded={open}
                                            onClick={() => toggleFold(stage.id)}
                                        >
                                            {open ? (
                                                <ChevronsDownUp
                                                    className="size-3.5"
                                                    aria-hidden
                                                />
                                            ) : (
                                                <ChevronsUpDown
                                                    className="size-3.5"
                                                    aria-hidden
                                                />
                                            )}
                                            <span>{stage.name}</span>
                                            <span className="sis-results-progress__sections">
                                                {stage.sections
                                                    .map((section) =>
                                                        e.sectionStudents
                                                            .replace(
                                                                ":label",
                                                                section.name,
                                                            )
                                                            .replace(
                                                                ":count",
                                                                String(
                                                                    section.students,
                                                                ),
                                                            ),
                                                    )
                                                    .join(" · ")}
                                            </span>
                                        </button>
                                    </h3>
                                    {open ? (
                                        <div className="sis-admission-sheet__body">
                                            {stage.subjects.length === 0 ? (
                                                <p className="sis-results-access-form__hint">
                                                    {canView
                                                        ? e.noSubjects
                                                        : e.noPermission}
                                                </p>
                                            ) : (
                                                <div className="sis-admission-periods-table sis-admission-drafts-table sis-results-progress__table">
                                                    <div className="sis-admission-drafts-table__scroller sis-scroll-x-thin">
                                                        <table>
                                                            <caption className="sr-only">
                                                                {stage.name}
                                                            </caption>
                                                            <thead>
                                                                <tr>
                                                                    <th
                                                                        scope="col"
                                                                        className="sis-admission-drafts-table__name-head"
                                                                    >
                                                                        {
                                                                            e.subject
                                                                        }
                                                                    </th>
                                                                    <th
                                                                        scope="col"
                                                                        className="sis-admission-drafts-table__name-head"
                                                                    >
                                                                        {
                                                                            e.teacher
                                                                        }
                                                                    </th>
                                                                    {stage.sections.map(
                                                                        (
                                                                            section,
                                                                        ) => (
                                                                            <th
                                                                                key={
                                                                                    section.id
                                                                                }
                                                                                scope="col"
                                                                                className="sis-admission-drafts-table__name-head"
                                                                            >
                                                                                {
                                                                                    section.name
                                                                                }
                                                                            </th>
                                                                        ),
                                                                    )}
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                {stage.subjects.map(
                                                                    (
                                                                        subject,
                                                                    ) => (
                                                                        <tr
                                                                            key={
                                                                                subject.id
                                                                            }
                                                                        >
                                                                            <td className="sis-admission-drafts-table__name">
                                                                                <bdi>
                                                                                    {
                                                                                        subject.name
                                                                                    }
                                                                                </bdi>
                                                                            </td>
                                                                            <td className="sis-admission-drafts-table__text">
                                                                                {stage.sections.map(
                                                                                    (
                                                                                        section,
                                                                                    ) => {
                                                                                        const name =
                                                                                            subject
                                                                                                .teachers[
                                                                                                String(
                                                                                                    section.id,
                                                                                                )
                                                                                            ] ??
                                                                                            null;

                                                                                        return (
                                                                                            <span
                                                                                                key={
                                                                                                    section.id
                                                                                                }
                                                                                                className="sis-results-progress__teacher"
                                                                                            >
                                                                                                {stage
                                                                                                    .sections
                                                                                                    .length >
                                                                                                1 ? (
                                                                                                    <span className="sis-results-permissions__note sis-results-progress__inline">
                                                                                                        {`${section.name}: `}
                                                                                                    </span>
                                                                                                ) : null}
                                                                                                {name ? (
                                                                                                    <bdi>
                                                                                                        {
                                                                                                            name
                                                                                                        }
                                                                                                    </bdi>
                                                                                                ) : (
                                                                                                    <span className="sis-results-progress__missing">
                                                                                                        {
                                                                                                            e.noTeacher
                                                                                                        }
                                                                                                    </span>
                                                                                                )}
                                                                                            </span>
                                                                                        );
                                                                                    },
                                                                                )}
                                                                            </td>
                                                                            {stage.sections.map(
                                                                                (
                                                                                    section,
                                                                                ) => (
                                                                                    <td
                                                                                        key={
                                                                                            section.id
                                                                                        }
                                                                                        className="sis-admission-drafts-table__num"
                                                                                    >
                                                                                        {e.entered
                                                                                            .replace(
                                                                                                ":entered",
                                                                                                "0",
                                                                                            )
                                                                                            .replace(
                                                                                                ":students",
                                                                                                String(
                                                                                                    section.students,
                                                                                                ),
                                                                                            )}
                                                                                    </td>
                                                                                ),
                                                                            )}
                                                                        </tr>
                                                                    ),
                                                                )}
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                </div>
                                            )}
                                        </div>
                                    ) : null}
                                </section>
                            );
                        })
                    )}
                </div>
            </div>
        </>
    );
}
