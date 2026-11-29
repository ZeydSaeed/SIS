import { Head, router } from "@inertiajs/react";
import { FileSpreadsheet, Printer, Rows3, ScrollText } from "lucide-react";
import {
    useCallback,
    useEffect,
    useMemo,
    useState,
    type CSSProperties,
} from "react";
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

type Place = {
    section_id: number;
    class_id: number;
    class: string;
    section: string;
};

type Props = {
    places: Place[];
    section_id: number | null;
    subjects: Array<{ id: number; name: string }>;
    students: Array<{ id: number; name: string }>;
    can_view_students: boolean;
    filters: { academic_year_id: number | null };
};

/** Each subject's own light hue (owner's request, 2026-11-29): the golden angle by its place, so no two are alike. */
const subjectHue = (place: number) => Math.round((place * 137.508 + 25) % 360);

/**
 * The results table moves sideways smoothly (owner's request, 2026-11-29): dragging its content moves it left / right
 * and the page up / down together, and keeps gliding after release, slowing down; a sideways wheel (or Shift + wheel)
 * eases it left / right. A press that barely moves is still a click. The page's own drag scroll leaves the table to
 * this one (the drag is marked handled).
 */
function useTableGlide(
    table: HTMLDivElement | null,
    page: HTMLDivElement | null,
): void {
    useEffect(() => {
        if (table === null) {
            return;
        }
        let pointerId: number | null = null;
        let moved = false;
        let startX = 0;
        let startY = 0;
        let startLeft = 0;
        let startTop = 0;
        let lastX = 0;
        let lastY = 0;
        let lastTime = 0;
        let vx = 0;
        let vy = 0;
        let glide = 0;
        let wheelTarget: number | null = null;
        const stop = () => {
            if (glide !== 0) {
                cancelAnimationFrame(glide);
                glide = 0;
            }
            wheelTarget = null;
        };

        const onDown = (event: PointerEvent) => {
            const marked = event as PointerEvent & {
                sisDragScrollHandled?: boolean;
            };
            if (
                event.button !== 0 ||
                (event.target instanceof Element &&
                    event.target.closest(
                        "input, textarea, select, button, a",
                    ) !== null)
            ) {
                return;
            }
            marked.sisDragScrollHandled = true;
            stop();
            event.preventDefault();
            pointerId = event.pointerId;
            moved = false;
            startX = lastX = event.clientX;
            startY = lastY = event.clientY;
            startLeft = table.scrollLeft;
            startTop = page?.scrollTop ?? 0;
            lastTime = performance.now();
            vx = vy = 0;
        };
        const onMove = (event: PointerEvent) => {
            if (pointerId !== event.pointerId) {
                return;
            }
            const dx = event.clientX - startX;
            const dy = event.clientY - startY;
            if (!moved) {
                if (Math.hypot(dx, dy) < 6) {
                    return;
                }
                moved = true;
                table.setPointerCapture(event.pointerId);
                table.style.scrollBehavior = "auto";
                if (page) {
                    page.style.scrollBehavior = "auto";
                }
                table.style.cursor = "grabbing";
            }
            event.preventDefault();
            table.scrollLeft = startLeft - dx;
            if (page) {
                page.scrollTop = startTop - dy;
            }
            const now = performance.now();
            const elapsed = Math.max(1, now - lastTime);
            vx = (event.clientX - lastX) / elapsed;
            vy = (event.clientY - lastY) / elapsed;
            lastX = event.clientX;
            lastY = event.clientY;
            lastTime = now;
        };
        const onUp = (event: PointerEvent) => {
            if (pointerId !== event.pointerId) {
                return;
            }
            pointerId = null;
            if (!moved) {
                return;
            }
            table.style.cursor = "";
            let gx = vx * 16;
            let gy = vy * 16;
            const step = () => {
                table.scrollLeft -= gx;
                if (page) {
                    page.scrollTop -= gy;
                }
                gx *= 0.92;
                gy *= 0.92;
                glide =
                    Math.abs(gx) > 0.4 || Math.abs(gy) > 0.4
                        ? requestAnimationFrame(step)
                        : 0;
            };
            glide = requestAnimationFrame(step);
        };
        const onWheel = (event: WheelEvent) => {
            const sideways = Math.abs(event.deltaX) > Math.abs(event.deltaY);
            if (!sideways && !event.shiftKey) {
                return;
            }
            // A sideways wheel as the browser moves it; Shift + wheel down shows the next columns (towards the end, the left).
            const delta = sideways ? event.deltaX : -event.deltaY;
            const max = table.scrollWidth - table.clientWidth;
            if (max <= 0) {
                return;
            }
            event.preventDefault();
            const from = wheelTarget ?? table.scrollLeft;
            // As the browser's own sideways scroll; RTL: scrollLeft runs from 0 (start) to -max (end).
            wheelTarget = Math.max(-max, Math.min(0, from + delta));
            table.style.scrollBehavior = "auto";
            if (glide === 0) {
                const step = () => {
                    if (wheelTarget === null) {
                        glide = 0;

                        return;
                    }
                    const gap = wheelTarget - table.scrollLeft;
                    if (Math.abs(gap) < 0.5) {
                        table.scrollLeft = wheelTarget;
                        wheelTarget = null;
                        glide = 0;

                        return;
                    }
                    table.scrollLeft += gap * 0.16;
                    glide = requestAnimationFrame(step);
                };
                glide = requestAnimationFrame(step);
            }
        };

        table.addEventListener("pointerdown", onDown);
        table.addEventListener("pointermove", onMove);
        table.addEventListener("pointerup", onUp);
        table.addEventListener("pointercancel", onUp);
        table.addEventListener("wheel", onWheel, { passive: false });

        return () => {
            stop();
            table.removeEventListener("pointerdown", onDown);
            table.removeEventListener("pointermove", onMove);
            table.removeEventListener("pointerup", onUp);
            table.removeEventListener("pointercancel", onUp);
            table.removeEventListener("wheel", onWheel);
        };
    }, [page, table]);
}

/**
 * «النتائج» (owner's request, 2026-11-29): the cyber_security results page in the system's style — one section at a
 * time: a row per student, a column per subject (each in its own light colour), then total, %, failed subjects,
 * absences, rank and grade. Owner's choice: students and subjects are read, marks are not («—»). No name search
 * (owner's request). The table glides left / right by drag or sideways wheel; the page scrolls with a thin left bar.
 * The ribbon works: «الصفحة الرئيسية» picks the section, «تحرير» prints it or downloads its Excel file.
 */
export default function ResultsSheet(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        { title: t().results.resultsSheet.title, href: "/results/sheet" },
    ];

    // Inner component: the ribbon and the title bar live inside AppLayout.
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <SheetContent {...props} />
        </AppLayout>
    );
}

function SheetContent({
    places,
    section_id: sectionId,
    subjects,
    students,
    can_view_students: canView,
    filters,
}: Props) {
    const s = t().results.resultsSheet;
    const { showSuccess } = usePageError();
    const pageDrag = useDragScroll<HTMLDivElement>(true);
    const [pageEl, setPageEl] = useState<HTMLDivElement | null>(null);
    const [tableEl, setTableEl] = useState<HTMLDivElement | null>(null);
    useTableGlide(tableEl, pageEl);
    const pageRef = useCallback(
        (node: HTMLDivElement | null) => {
            pageDrag(node);
            setPageEl(node);
        },
        [pageDrag],
    );
    useRegisterPageTitlebarHome(
        useMemo(() => ({ href: "/results", ariaLabel: t().overview.back }), []),
    );

    const place = places.find((row) => row.section_id === sectionId) ?? null;

    const go = useCallback(
        (id: number) =>
            router.get(
                "/results/sheet",
                {
                    section_id: id,
                    ...(filters.academic_year_id === null
                        ? {}
                        : { academic_year_id: filters.academic_year_id }),
                },
                { preserveScroll: true },
            ),
        [filters.academic_year_id],
    );

    const exportExcel = useCallback(() => {
        const head = [
            s.number,
            s.name,
            ...subjects.map((subject) => subject.name),
            s.total,
            s.percent,
            s.failed,
            s.absences,
            s.rank,
            s.grade,
        ];
        const rows = students.map((student, i) => [
            String(i + 1),
            student.name,
            ...subjects.map(() => "—"),
            "—",
            "—",
            "—",
            "—",
            "—",
            "—",
        ]);
        const csv = [head, ...rows]
            .map((row) =>
                row.map((cell) => `"${cell.replace(/"/g, '""')}"`).join(","),
            )
            .join("\r\n");
        // A UTF-8 mark so Excel reads the Arabic text.
        const blob = new Blob(["﻿" + csv], {
            type: "text/csv;charset=utf-8",
        });
        const link = document.createElement("a");
        link.href = URL.createObjectURL(blob);
        link.download = `${s.title} - ${place ? `${place.class} ${place.section}` : ""}.csv`;
        link.click();
        URL.revokeObjectURL(link.href);
        showSuccess(s.exported);
    }, [place, s, showSuccess, students, subjects]);

    // «الصفحة الرئيسية»: the sections of the year (the one shown pressed).
    const homeGroups = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: "distribution-sections",
                label: s.ribbonSections,
                commands: places.map((row) => ({
                    id: `section-${row.section_id}`,
                    label: `${row.class} ${row.section}`,
                    icon: Rows3,
                    iconTone: "education" as const,
                    pressed: row.section_id === sectionId,
                    onSelect: () => go(row.section_id),
                })),
            },
        ],
        [go, places, s, sectionId],
    );
    useRegisterPageRibbon("home", homeGroups);

    // «تحرير»: print the section, or its Excel file.
    const editGroups = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: "actions",
                label: s.ribbonActions,
                commands: [
                    {
                        id: "print",
                        label: s.print,
                        icon: Printer,
                        iconTone: "authority",
                        onSelect: () => window.print(),
                    },
                    {
                        id: "excel",
                        label: s.excel,
                        icon: FileSpreadsheet,
                        iconTone: "ok",
                        onSelect: exportExcel,
                    },
                ],
            },
        ],
        [exportExcel, s],
    );
    useRegisterPageRibbon("edit", editGroups);

    const empty = students.length === 0 || subjects.length === 0;
    const hueStyle = (index: number) =>
        ({ "--tile-hue": subjectHue(index) }) as CSSProperties;

    return (
        <>
            <Head title={s.title} />
            <div
                ref={pageRef}
                className={`${sisListPageClass({ enrollments: false, extra: "sis-scroll-y-thin sis-results-progress-page sis-results-sheet-page" })} gap-2 px-3 pt-2 pb-1`}
                dir="rtl"
                lang="ar"
            >
                <h1 className="sr-only">{s.title}</h1>

                <section className="flex flex-wrap items-center gap-3 rounded-md border border-[color:var(--sis-powder-blue)] bg-white p-3 print:hidden">
                    <ScrollText
                        className="size-5 text-[color:var(--sis-steel)]"
                        aria-hidden
                    />
                    <div className="min-w-0 flex-1">
                        <h2 className="text-lg font-semibold">
                            {s.title}
                            {place ? ` — ${place.class} ${place.section}` : ""}
                        </h2>
                        <p className="text-sm">
                            {s.students.replace(
                                ":count",
                                String(students.length),
                            )}{" "}
                            ·{" "}
                            {s.subjects.replace(
                                ":count",
                                String(subjects.length),
                            )}{" "}
                            · {s.marksNote}
                        </p>
                    </div>
                </section>

                {places.length === 0 ? (
                    <p className="sis-results-access-form__hint">
                        {s.noSections}
                    </p>
                ) : !canView ? (
                    <p className="sis-results-access-form__warning">
                        {s.noPermission}
                    </p>
                ) : empty ? (
                    <section className="rounded-md border border-[color:var(--sis-powder-blue)] bg-white p-4 text-center">
                        <h3 className="font-semibold">{s.nothing}</h3>
                        <p className="text-sm text-[color:var(--sis-steel)]">
                            {s.nothingHint}
                        </p>
                    </section>
                ) : (
                    <div className="sis-admission-periods-table sis-admission-drafts-table sis-results-sheet__table">
                        <div
                            ref={setTableEl}
                            className="sis-admission-drafts-table__scroller sis-scroll-x-thin sis-results-sheet__scroller"
                            tabIndex={0}
                            role="region"
                            aria-label={s.title}
                        >
                            <table>
                                <caption className="sr-only">
                                    {place
                                        ? `${place.class} ${place.section}`
                                        : s.title}
                                </caption>
                                <thead>
                                    <tr>
                                        <th
                                            scope="col"
                                            className="sis-admission-drafts-table__name-head"
                                        >
                                            {s.number}
                                        </th>
                                        <th
                                            scope="col"
                                            className="sis-admission-drafts-table__name-head sis-results-sheet__name-col"
                                        >
                                            {s.name}
                                        </th>
                                        {subjects.map((subject, index) => (
                                            <th
                                                key={subject.id}
                                                scope="col"
                                                className="sis-admission-drafts-table__name-head sis-results-sheet__subject"
                                                style={hueStyle(index)}
                                            >
                                                <bdi>{subject.name}</bdi>
                                            </th>
                                        ))}
                                        <th
                                            scope="col"
                                            className="sis-admission-drafts-table__name-head"
                                        >
                                            {s.total}
                                        </th>
                                        <th
                                            scope="col"
                                            className="sis-admission-drafts-table__name-head"
                                        >
                                            {s.percent}
                                        </th>
                                        <th
                                            scope="col"
                                            className="sis-admission-drafts-table__name-head"
                                        >
                                            {s.failed}
                                        </th>
                                        <th
                                            scope="col"
                                            className="sis-admission-drafts-table__name-head"
                                        >
                                            {s.absences}
                                        </th>
                                        <th
                                            scope="col"
                                            className="sis-admission-drafts-table__name-head"
                                        >
                                            {s.rank}
                                        </th>
                                        <th
                                            scope="col"
                                            className="sis-admission-drafts-table__name-head"
                                        >
                                            {s.grade}
                                        </th>
                                        <th
                                            scope="col"
                                            className="sis-admission-drafts-table__name-head print:hidden"
                                        >
                                            {s.resultCard}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {students.map((student, i) => (
                                        <tr
                                            key={student.id}
                                            data-student={student.id}
                                        >
                                            <td className="sis-admission-drafts-table__num">
                                                {i + 1}
                                            </td>
                                            <td className="sis-admission-drafts-table__name sis-results-sheet__name-col">
                                                <bdi>{student.name}</bdi>
                                            </td>
                                            {subjects.map((subject, index) => (
                                                <td
                                                    key={subject.id}
                                                    className="sis-admission-drafts-table__num sis-results-sheet__subject"
                                                    style={hueStyle(index)}
                                                >
                                                    —
                                                </td>
                                            ))}
                                            <td className="sis-admission-drafts-table__num">
                                                —
                                            </td>
                                            <td className="sis-admission-drafts-table__num">
                                                —
                                            </td>
                                            <td className="sis-admission-drafts-table__num">
                                                —
                                            </td>
                                            <td className="sis-admission-drafts-table__num">
                                                —
                                            </td>
                                            <td className="sis-admission-drafts-table__num">
                                                —
                                            </td>
                                            <td className="sis-admission-drafts-table__num">
                                                —
                                            </td>
                                            <td className="sis-admission-drafts-table__text print:hidden">
                                                <span
                                                    className="sis-results-sheet__later"
                                                    title={s.notReady}
                                                >
                                                    {s.resultCard} · {s.notes}
                                                </span>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}
