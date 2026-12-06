import {
    ClipboardCopy,
    Copy,
    ExternalLink,
    GraduationCap,
    ShieldCheck,
    UserCog,
    type LucideIcon,
} from "lucide-react";
import { useMemo } from "react";
import {
    AttendanceTable,
    useAttendanceSelection,
    useRowViewer,
    type AttendanceColumn,
} from "@/components/attendance/attendance-chrome";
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

type LinkKey = "teacher" | "student" | "admin";

/** A personal entry link (DEC-077): one teacher's subject in one section, opening «النتائج» already chosen. */
type Personal = {
    teacher_id: number;
    teacher: string;
    subject_id: number;
    subject: string;
    part: number | null;
    branch: string;
    department: string | null;
    class: string;
    section_id: number;
    section: string;
    href: string;
};

type Props = {
    links: Record<LinkKey, string>;
    personal: Personal[];
};

type Row = {
    id: number;
    key: LinkKey | "personal";
    label: string;
    hint: string;
    href: string;
    icon: LucideIcon;
    tone: number;
};

/**
 * Copies a text. The clipboard API needs a secure page (https or localhost); on a plain http host (sis.test) it is
 * missing, so a hidden text box is selected and copied instead.
 */
async function copyText(text: string): Promise<boolean> {
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(text);

            return true;
        }
    } catch {
        // fall through to the text box
    }
    const box = document.createElement("textarea");
    box.value = text;
    box.setAttribute("readonly", "");
    box.style.position = "fixed";
    box.style.opacity = "0";
    document.body.appendChild(box);
    box.select();
    let done = false;
    try {
        done = document.execCommand("copy");
    } catch {
        done = false;
    }
    box.remove();

    return done;
}

/**
 * «روابط الدخول للمدرسين والطلاب» (owner's request, 2026-11-29; the attendance layout since 2026-11-30): the three
 * sign-in links as rows of the shared table — «المحدد» views, copies or opens them; «نسخ كل الروابط» copies the three.
 */
export default function ResultsLinks(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        { title: t().results.links.title, href: "/results/links" },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <LinksContent {...props} />
        </AppLayout>
    );
}

function LinksContent({ links, personal }: Props) {
    const l = t().results.links;
    const c = t().attendanceSystem.chrome;
    const { showSuccess, showError } = usePageError();
    const personalRows: Row[] = useMemo(
        () =>
            personal.map((one, i) => {
                const part =
                    one.part === 3
                        ? ` (${l.partPractical})`
                        : one.part === 4
                          ? ` (${l.partTheory})`
                          : "";
                const place = [one.branch, one.department, one.class, one.section]
                    .filter(Boolean)
                    .join(" · ");

                return {
                    id: 100 + i,
                    key: "personal" as const,
                    label: `${one.teacher} — ${one.subject}${part}`,
                    hint: l.personalHint
                        .replace(":subject", one.subject)
                        .replace(":place", place),
                    href: one.href,
                    icon: UserCog,
                    tone: 3,
                };
            }),
        [l, personal],
    );
    const generalRows: Row[] = useMemo(
        () => [
            {
                id: 1,
                key: "teacher",
                label: l.teacher,
                hint: l.teacherHint,
                href: links.teacher,
                icon: UserCog,
                tone: 3,
            },
            {
                id: 2,
                key: "student",
                label: l.student,
                hint: l.studentHint,
                href: links.student,
                icon: GraduationCap,
                tone: 1,
            },
            {
                id: 3,
                key: "admin",
                label: l.admin,
                hint: l.adminHint,
                href: links.admin,
                icon: ShieldCheck,
                tone: 5,
            },
        ],
        [l, links],
    );
    const rows = useMemo(
        () => [...generalRows, ...personalRows],
        [generalRows, personalRows],
    );
    const selection = useAttendanceSelection(
        rows,
        (row) => row.id,
        "results-links",
    );

    const copy = async (targets: Row[]) => {
        const text =
            targets.length === 1
                ? targets[0].href
                : targets.map((row) => `${row.label}: ${row.href}`).join("\n");
        if (await copyText(text)) {
            showSuccess(
                targets.length === rows.length ? l.copiedAll : l.copiedMessage,
            );
        } else {
            showError(l.copyFailed);
        }
    };

    const columns: AttendanceColumn<Row>[] = [
        {
            id: "link",
            header: l.ribbonLinks,
            kind: "status",
            tone: (row) => row.tone,
            cell: (row) => (
                <span className="inline-flex items-center gap-1">
                    <row.icon className="size-3.5 shrink-0" aria-hidden />
                    {row.label}
                </span>
            ),
            text: (row) => row.label,
        },
        {
            id: "href",
            header: l.address,
            kind: "name",
            cell: (row) => <span dir="ltr">{row.href}</span>,
            text: (row) => row.href,
        },
        { id: "hint", header: l.opens, kind: "text", cell: (row) => row.hint },
    ];
    const viewer = useRowViewer(columns, (row) => row.label);

    const editGroups = useMemo(
        (): PageRibbonGroup[] => [
            resultsSelectionGroup(
                "results-links-selection",
                selection.targets,
                viewer.open,
                {
                    inline: {
                        active: false,
                        start: null,
                        save: () => undefined,
                        cancel: () => undefined,
                    },
                    modify: null,
                    readOnlyTitle: t().results.editing.linksReadOnly,
                    extra: [
                        {
                            id: "results-links-copy",
                            label: l.copy,
                            icon: Copy,
                            iconTone: "education",
                            disabled: selection.targets.length === 0,
                            title:
                                selection.targets.length === 0
                                    ? c.needsSelection
                                    : l.copy,
                            onSelect: () => void copy(selection.targets),
                        },
                        {
                            id: "results-links-open",
                            label: l.open,
                            icon: ExternalLink,
                            iconTone: "sky",
                            disabled: selection.targets.length === 0,
                            title:
                                selection.targets.length === 0
                                    ? c.needsSelection
                                    : l.open,
                            onSelect: () =>
                                selection.targets.forEach((row) =>
                                    window.open(row.href, "_blank", "noopener"),
                                ),
                        },
                    ],
                },
            ),
            {
                id: "results-links-actions",
                label: c.actions,
                commands: [
                    {
                        id: "results-links-copy-all",
                        label: l.copyAll,
                        icon: ClipboardCopy,
                        iconTone: "authority",
                        onSelect: () => void copy(rows),
                    },
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets, rows],
    );
    useResultsEditRibbon("links", editGroups);

    return (
        <ResultsPage title={l.title} current="links">
            <AttendanceTable
                caption={l.title}
                storageKey="results-links"
                rows={rows}
                rowKey={(row) => row.id}
                columns={columns}
                emptyText={l.noPersonal}
                selection={selection}
                onOpen={(row) => viewer.open([row])}
            />
            {viewer.element}
        </ResultsPage>
    );
}
