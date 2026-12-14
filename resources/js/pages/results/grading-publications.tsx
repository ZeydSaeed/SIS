import { router } from "@inertiajs/react";
import { useClassSectionText } from '@/lib/sis-class-section-options';
import { ClipboardCheck, Megaphone, Undo2 } from "lucide-react";
import { useMemo, useState } from "react";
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
import { newKey } from "@/components/attendance/attendance-ui";
import { RegistryTextField } from "@/components/organization/registry-sheet";
import {
    ResultsPage,
    resultsSelectionGroup,
    useResultsEditRibbon,
} from "@/components/results/results-chrome";
import { usePageError } from "@/components/sis/page-error-context";
import type { PageRibbonGroup } from "@/components/sis/page-ribbon-context";
import AppLayout from "@/layouts/app-layout";
import { t } from "@/i18n";
import type { BreadcrumbItem } from "@/types";

type Section = {
    section_id: number;
    class_id: number;
    class_name: string;
    section_name: string;
    students: number;
    results: number;
    unfinished: number;
    without_results: number;
    stale: number;
    ready: boolean;
};

type Publication = {
    id: number;
    section_id: number;
    class_name: string;
    section_name: string;
    period_id: number | null;
    period: string | null;
    status: string;
    students: number;
    published_at: string;
    published_by: string | null;
    withdrawn_at: string | null;
    withdrawn_by: string | null;
    withdraw_reason: string | null;
    drifted: number;
};

type Props = {
    sections: Section[];
    periods: Array<{ id: number; title: string; plan: string }>;
    publications: Publication[];
    can_publish: boolean;
    filters: { academic_year_id: number | null };
};

const when = (value: string | null) =>
    value ? value.replace("T", " ").slice(0, 16) : "—";

/**
 * «نشر النتائج للطلاب» (owner's request, 2026-12-06; DEC-077 phase 4): the teachers enter on «النتائج», «نظام الدرجات»
 * approves and calculates, and here the calculated results of the chosen sections are published to the students — one
 * entry period of the scheme or the final result — only where every sheet is approved and every result up to date.
 * A publication is withdrawn with a written reason (nothing is deleted).
 */
export default function GradingPublications(props: Props) {
    const g = t().results.gradingPublications;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        { title: g.title, href: "/results/grading-publications" },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Content {...props} />
        </AppLayout>
    );
}

function Content({
    sections,
    periods,
    publications,
    can_publish: canPublish,
    filters,
}: Props) {
    const classSectionText = useClassSectionText();
    const g = t().results.gradingPublications;
    const { showSuccess, showInfo, showInertiaErrors } = usePageError();
    // «ما يُنشر»: "" = the final result, else an entry period of the scheme.
    const [period, setPeriod] = useState("");
    const periodName =
        period === ""
            ? g.final
            : (periods.find((row) => String(row.id) === period)?.title ?? "");
    const [busy, setBusy] = useState(false);

    const state = (row: Section) =>
        row.students === 0
            ? g.noStudents
            : row.ready
              ? g.ready
              : [
                    row.unfinished > 0
                        ? g.unfinished.replace(":count", String(row.unfinished))
                        : null,
                    row.without_results > 0
                        ? g.withoutResults.replace(
                              ":count",
                              String(row.without_results),
                          )
                        : null,
                    row.stale > 0
                        ? g.stale.replace(":count", String(row.stale))
                        : null,
                ]
                    .filter(Boolean)
                    .join(" · ");

    const sectionRows = useMemo(
        () => sections.map((row) => ({ ...row, id: row.section_id })),
        [sections],
    );
    const sectionSelection = useAttendanceSelection(
        sectionRows,
        (row) => row.id,
        "results-grading-publish-sections",
    );
    const sectionColumns: AttendanceColumn<Section & { id: number }>[] = [
        {
            id: "class",
            header: g.klass,
            kind: "name",
            cell: (row) => row.class_name,
            text: (row) => row.class_name,
        },
        {
            id: "section",
            header: g.section,
            kind: "text",
            cell: (row) => row.section_name,
        },
        { id: "students", header: g.students, kind: "num", cell: (row) => row.students },
        { id: "results", header: g.results, kind: "num", cell: (row) => row.results },
        {
            id: "state",
            header: g.state,
            kind: "status",
            tone: (row) => (row.ready ? 1 : row.students === 0 ? 0 : 4),
            cell: (row) => state(row),
            text: (row) => state(row),
        },
    ];
    const sectionViewer = useRowViewer(
        sectionColumns,
        (row) => classSectionText(row.class_name, row.section_name, { sectionId: row.section_id }),
    );

    const publicationRows = useMemo(() => publications, [publications]);
    const publicationSelection = useAttendanceSelection(
        publicationRows,
        (row) => row.id,
        "results-grading-publications",
    );
    const what = (row: Publication) =>
        `${row.period ?? g.final} — ${classSectionText(row.class_name, row.section_name, { sectionId: row.section_id })}`;
    const publicationColumns: AttendanceColumn<Publication>[] = [
        {
            id: "what",
            header: g.period,
            kind: "name",
            cell: (row) => what(row),
            text: (row) => what(row),
        },
        {
            id: "status",
            header: g.status,
            kind: "status",
            tone: (row) => (row.status === "published" ? (row.drifted > 0 ? 4 : 1) : 0),
            cell: (row) =>
                row.status === "published"
                    ? row.drifted > 0
                        ? `${g.active} · ${g.driftedCount.replace(":count", String(row.drifted))}`
                        : g.active
                    : g.withdrawn,
        },
        { id: "students", header: g.students, kind: "num", cell: (row) => row.students },
        {
            id: "at",
            header: g.publishedAt,
            kind: "text",
            cell: (row) => <span dir="ltr">{when(row.published_at)}</span>,
        },
        {
            id: "by",
            header: g.publishedBy,
            kind: "text",
            cell: (row) => row.published_by ?? "—",
        },
        {
            id: "reason",
            header: g.withdrawReason,
            kind: "text",
            cell: (row) => row.withdraw_reason ?? "—",
        },
    ];
    const publicationViewer = useRowViewer(publicationColumns, what);

    // ── «نشر المحدد»: one request per section (each its own snapshot) ─────────────────────────────────────────────
    const publish = (targets: Array<Section & { id: number }>) => {
        const ready = targets.filter((row) => row.ready);
        const notReady = targets.filter((row) => !row.ready);
        if (ready.length === 0) {
            showInfo(g.needSections);

            return;
        }
        if (
            !window.confirm(
                g.publishConfirm
                    .replace(":period", periodName)
                    .replace(":count", String(ready.length)),
            )
        ) {
            return;
        }
        if (notReady.length > 0) {
            showInfo(
                g.notReady.replace(
                    ":sections",
                    notReady
                        .map((row) => classSectionText(row.class_name, row.section_name, { sectionId: row.section_id }))
                        .join("، "),
                ),
            );
        }
        setBusy(true);
        const step = (index: number) => {
            if (index >= ready.length) {
                setBusy(false);

                return;
            }
            router.post(
                "/results/grading-publications",
                {
                    academic_year_id: filters.academic_year_id,
                    section_id: ready[index].section_id,
                    period_id: period === "" ? null : Number(period),
                },
                {
                    preserveScroll: true,
                    headers: { "X-Idempotency-Key": newKey("grading-publish") },
                    onError: (errors) => {
                        showInertiaErrors(errors);
                        setBusy(false);
                    },
                    onSuccess: () => step(index + 1),
                },
            );
        };
        step(0);
    };

    // ── «سحب النشر»: a written reason; the publication row stays (withdrawn) ─────────────────────────────────────
    const [withdrawing, setWithdrawing] = useState<Publication | null>(null);
    const [reason, setReason] = useState("");
    const withdraw = () => {
        if (withdrawing === null || reason.trim().length < 3) {
            showInfo(g.reason);

            return;
        }
        setBusy(true);
        router.post(
            `/results/publications/${withdrawing.id}/withdraw`,
            { reason: reason.trim() },
            {
                preserveScroll: true,
                headers: { "X-Idempotency-Key": newKey("grading-withdraw") },
                onError: (errors) => showInertiaErrors(errors),
                onSuccess: () => {
                    setWithdrawing(null);
                    setReason("");
                    showSuccess(g.withdrawn);
                },
                onFinish: () => setBusy(false),
            },
        );
    };

    const editGroups = useMemo(
        (): PageRibbonGroup[] => [
            resultsSelectionGroup(
                "results-grading-publish-selection",
                sectionSelection.targets,
                sectionViewer.open,
                {
                    inline: {
                        active: false,
                        start: null,
                        save: () => undefined,
                        cancel: () => undefined,
                    },
                    modify: null,
                    readOnlyTitle: canPublish ? g.publish : g.noRight,
                    extra: [
                        {
                            id: "results-grading-publish",
                            label: `${g.publish} — ${periodName}`,
                            icon: Megaphone,
                            iconTone: "education",
                            disabled:
                                !canPublish ||
                                busy ||
                                sectionSelection.targets.length === 0,
                            title: !canPublish ? g.noRight : g.needSections,
                            onSelect: () => publish(sectionSelection.targets),
                        },
                        {
                            id: "results-grading-withdraw",
                            label: g.withdraw,
                            icon: Undo2,
                            iconTone: "rose",
                            disabled:
                                !canPublish ||
                                busy ||
                                publicationSelection.targets.length !== 1 ||
                                publicationSelection.targets[0].status !==
                                    "published",
                            title: g.needOne,
                            onSelect: () => {
                                setReason("");
                                setWithdrawing(publicationSelection.targets[0]);
                            },
                        },
                    ],
                },
            ),
            {
                id: "results-grading-publish-actions",
                label: t().attendanceSystem.chrome.actions,
                commands: [
                    {
                        id: "results-grading-approval",
                        label: g.approval,
                        icon: ClipboardCheck,
                        iconTone: "steel",
                        onSelect: () =>
                            router.visit(
                                `/exams/results?academic_year_id=${filters.academic_year_id ?? ""}`,
                            ),
                    },
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [sectionSelection.targets, publicationSelection.targets, period, busy, canPublish],
    );
    useResultsEditRibbon("publish", editGroups);

    const yearSpec = useYearFilterSpec(filters.academic_year_id, (year) =>
        visitWith("/results/grading-publications", { academic_year_id: year }),
    );
    useAttendanceHomeFilters(
        [
            yearSpec,
            {
                key: "period",
                type: "single",
                label: g.period,
                value: period,
                options: [
                    { value: "", label: g.final },
                    ...periods.map((row) => ({
                        value: String(row.id),
                        label: `${row.title} (${row.plan})`,
                    })),
                ],
                onChange: (value: string) => setPeriod(value),
            },
        ],
        null,
        [filters.academic_year_id, period, periods.length, yearSpec.options.length],
    );
    useAttendanceMessages(
        canPublish
            ? []
            : [{ key: "results-grading-no-right", text: g.noRight, tone: "warning" as const }],
    );

    return (
        <ResultsPage title={g.title} current="publish">
            <AttendanceTable
                caption={`${g.sections} — ${periodName}`}
                storageKey="results-grading-publish-sections"
                rows={sectionRows}
                rowKey={(row) => row.id}
                columns={sectionColumns}
                emptyText={g.noSections}
                selection={sectionSelection}
                onOpen={(row) => sectionViewer.open([row])}
            />
            <AttendanceTable
                caption={g.published}
                storageKey="results-grading-publications"
                rows={publicationRows}
                rowKey={(row) => row.id}
                columns={publicationColumns}
                emptyText={g.noPublications}
                selection={publicationSelection}
                onOpen={(row) => publicationViewer.open([row])}
            />
            {sectionViewer.element}
            {publicationViewer.element}
            {withdrawing !== null ? (
                <AttendanceWindow
                    title={g.withdrawTitle.replace(":what", what(withdrawing))}
                    columns={1}
                    pending={busy}
                    confirmLabel={g.withdraw}
                    onConfirm={withdraw}
                    onClose={() => setWithdrawing(null)}
                    sections={[
                        {
                            id: "results-grading-withdraw-reason",
                            title: g.withdrawReason,
                            content: (
                                <RegistryTextField
                                    label={g.reason}
                                    editing
                                    value={reason}
                                    onChange={setReason}
                                />
                            ),
                        },
                    ]}
                />
            ) : null}
        </ResultsPage>
    );
}
