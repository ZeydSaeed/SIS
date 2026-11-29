import { Head } from "@inertiajs/react";
import {
    Check,
    ClipboardCopy,
    Copy,
    ExternalLink,
    GraduationCap,
    Link2,
    ShieldCheck,
    UserCog,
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
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import AppLayout from "@/layouts/app-layout";
import { t } from "@/i18n";
import type { BreadcrumbItem } from "@/types";

type LinkKey = "teacher" | "student" | "admin";

type Props = {
    links: Record<LinkKey, string>;
};

/**
 * The three links, in the cyber_security page's order. Each has its own colour (owner's request, 2026-11-29): the
 * icon in the strong shade, its field framed in it on a light wash of the same hue.
 */
const ORDER: Array<{
    key: LinkKey;
    icon: LucideIcon;
    color: string;
    wash: string;
}> = [
    {
        key: "teacher",
        icon: UserCog,
        color: "hsl(212 70% 42%)",
        wash: "hsl(212 80% 96%)",
    },
    {
        key: "student",
        icon: GraduationCap,
        color: "hsl(145 55% 32%)",
        wash: "hsl(145 55% 95%)",
    },
    {
        key: "admin",
        icon: ShieldCheck,
        color: "hsl(28 85% 42%)",
        wash: "hsl(32 90% 95%)",
    },
];

/** One colour for every «نسخ» (the system's navy chrome) and one for every «فتح» (steel). */
const COPY_BUTTON =
    "border-transparent bg-[color:var(--sis-curriculum-chrome,#17345c)] text-white hover:bg-[color:var(--sis-curriculum-chrome,#17345c)]/90 hover:text-white";
const OPEN_BUTTON =
    "border-transparent bg-[color:var(--sis-steel)] text-white hover:bg-[color:var(--sis-steel)]/90 hover:text-white";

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
 * «روابط الدخول للمدرسين والطلاب» (owner's request, 2026-11-29): the cyber_security «?tab=links» page in SIS — the
 * link for the teachers, the students and the administration, each ready to copy. In the system's style, with the
 * ribbon: «الصفحة الرئيسية» opens a link, «تحرير» copies one or all of them.
 */
export default function ResultsLinks(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        { title: t().results.links.title, href: "/results/links" },
    ];

    // Inner component: the ribbon and the title bar live inside AppLayout.
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <LinksContent {...props} />
        </AppLayout>
    );
}

function LinksContent({ links }: Props) {
    const l = t().results.links;
    const { showSuccess, showError } = usePageError();
    const [copied, setCopied] = useState<LinkKey | null>(null);
    useRegisterPageTitlebarHome(
        useMemo(() => ({ href: "/results", ariaLabel: t().overview.back }), []),
    );

    const labelOf = useCallback(
        (key: LinkKey) =>
            ({ teacher: l.teacher, student: l.student, admin: l.admin })[key],
        [l],
    );
    const hintOf = (key: LinkKey) =>
        ({
            teacher: l.teacherHint,
            student: l.studentHint,
            admin: l.adminHint,
        })[key];

    const copyOne = useCallback(
        async (key: LinkKey) => {
            if (await copyText(links[key])) {
                setCopied(key);
                window.setTimeout(
                    () => setCopied((now) => (now === key ? null : now)),
                    2000,
                );
                showSuccess(l.copiedMessage);
            } else {
                showError(l.copyFailed);
            }
        },
        [l, links, showError, showSuccess],
    );
    const copyAll = useCallback(async () => {
        const text = ORDER.map(
            ({ key }) => `${labelOf(key)}: ${links[key]}`,
        ).join("\n");
        if (await copyText(text)) {
            showSuccess(l.copiedAll);
        } else {
            showError(l.copyFailed);
        }
    }, [l, labelOf, links, showError, showSuccess]);

    // «الصفحة الرئيسية»: open each link in a new tab.
    const homeGroups = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: "links",
                label: l.ribbonLinks,
                commands: ORDER.map(({ key, icon }): PageRibbonCommand => ({
                    id: `open-${key}`,
                    label: labelOf(key),
                    title: `${l.open}: ${links[key]}`,
                    icon,
                    iconTone: "sky",
                    onSelect: () => {
                        window.open(links[key], "_blank", "noopener");
                    },
                })),
            },
        ],
        [l, labelOf, links],
    );
    useRegisterPageRibbon("home", homeGroups);

    // «تحرير»: copy one link, or all three.
    const editGroups = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: "actions",
                label: l.ribbonActions,
                commands: [
                    ...ORDER.map(({ key }): PageRibbonCommand => ({
                        id: `copy-${key}`,
                        label: labelOf(key),
                        title: `${l.copy}: ${labelOf(key)}`,
                        icon: Copy,
                        iconTone: "education",
                        onSelect: () => void copyOne(key),
                    })),
                    {
                        id: "copy-all",
                        label: l.copyAll,
                        icon: ClipboardCopy,
                        iconTone: "authority",
                        onSelect: () => void copyAll(),
                    },
                ],
            },
        ],
        [copyAll, copyOne, l, labelOf],
    );
    useRegisterPageRibbon("edit", editGroups);

    return (
        <>
            <Head title={l.title} />
            <div
                className={`${sisListPageClass({ enrollments: false, extra: "sis-scroll-y-thin" })} gap-4 p-4`}
                dir="rtl"
                lang="ar"
            >
                <h1 className="sr-only">{l.title}</h1>

                <section className="flex flex-wrap items-center gap-3 rounded-md border border-[color:var(--sis-powder-blue)] bg-white p-3">
                    <Link2
                        className="size-5 text-[color:var(--sis-steel)]"
                        aria-hidden
                    />
                    <div className="flex-1">
                        <h2 className="text-lg font-semibold">{l.title}</h2>
                        <p className="text-sm">{l.lead}</p>
                    </div>
                </section>

                {/* One link per line, stacked, on the page's right (the RTL start) — owner's request, 2026-11-29. */}
                <section className="flex flex-col items-start gap-4 rounded-md border border-[color:var(--sis-powder-blue)] bg-white p-3">
                    {ORDER.map(({ key, icon: Icon, color, wash }) => {
                        const id = `results-link-${key}`;
                        const done = copied === key;

                        return (
                            <div
                                key={key}
                                className="flex w-full max-w-3xl flex-col gap-1"
                            >
                                <div className="flex w-full items-center gap-2">
                                    <label
                                        htmlFor={id}
                                        className="flex w-40 shrink-0 items-center gap-2 text-sm font-semibold"
                                        style={{ color }}
                                    >
                                        <Icon
                                            className="size-5 shrink-0"
                                            style={{ color }}
                                            aria-hidden
                                        />
                                        {labelOf(key)}
                                    </label>
                                    <Input
                                        id={id}
                                        readOnly
                                        value={links[key]}
                                        dir="ltr"
                                        className="flex-1 font-medium"
                                        style={{
                                            borderColor: color,
                                            backgroundColor: wash,
                                            color,
                                        }}
                                        onFocus={(event) =>
                                            event.currentTarget.select()
                                        }
                                        data-test={id}
                                    />
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className={COPY_BUTTON}
                                        onClick={() => void copyOne(key)}
                                    >
                                        {done ? (
                                            <Check
                                                className="size-4"
                                                aria-hidden
                                            />
                                        ) : (
                                            <Copy
                                                className="size-4"
                                                aria-hidden
                                            />
                                        )}
                                        {done ? l.copied : l.copy}
                                    </Button>
                                    <Button
                                        asChild
                                        variant="outline"
                                        className={OPEN_BUTTON}
                                    >
                                        <a
                                            href={links[key]}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            aria-label={`${l.open}: ${labelOf(key)}`}
                                            title={l.open}
                                        >
                                            <ExternalLink
                                                className="size-4"
                                                aria-hidden
                                            />
                                        </a>
                                    </Button>
                                </div>
                                <p className="ps-42 text-sm text-[color:var(--sis-steel)]">
                                    {hintOf(key)}
                                </p>
                            </div>
                        );
                    })}
                </section>
            </div>
        </>
    );
}
