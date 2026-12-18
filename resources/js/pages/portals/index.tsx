import { Head, router } from "@inertiajs/react";
import {
    Ban,
    BadgeCheck,
    Check,
    Clock,
    Copy,
    ExternalLink,
    Gavel,
    GraduationCap,
    Link2,
    Presentation,
    Save,
    Settings2,
    UserCheck,
    Users,
    type LucideIcon,
} from "lucide-react";
import {
    useCallback,
    useMemo,
    useRef,
    useState,
    type CSSProperties,
    type FormEvent,
    type MutableRefObject,
} from "react";
import { PageSystemShell } from "@/components/sis/page-system-shell";
import { sisListPageClass } from "@/components/sis/page-theme";
import {
    useRegisterPageRibbon,
    type PageRibbonGroup,
} from "@/components/sis/page-ribbon-context";
import {
    RibbonFilterField,
    type FilterSpec,
} from "@/components/sis/ribbon-filter";
import { Pagination } from "@/components/attendance/attendance-chrome";
import { StatusBadge, tableStatusCellClass } from "@/components/sis/table-status-badge";
import type { SystemRailItem } from "@/components/sis/system-shell";
import { ariaSort, SortButton, useTableSort } from "@/components/sis/table-sort";
import { useAutoFitTableColumns } from "@/hooks/use-auto-fit-table-columns";
import { useFitTablePageSize } from "@/hooks/use-fit-table-page-size";
import { useSmoothVerticalScroll } from "@/hooks/use-smooth-vertical-scroll";
import { clipRowsToFitPageSize, fitAwareLastPage, useDebouncedFitPageSync } from "@/lib/sis-ribbon-layout";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { t } from "@/i18n";
import AppLayout from "@/layouts/app-layout";
import type { BreadcrumbItem } from "@/types";

type Kind = "student" | "teacher" | "committee";

type PortalCard = {
    kind: Kind;
    link: string;
    codes: number;
    devices: number;
    open: boolean;
};

type Settings = {
    students_open: boolean;
    teachers_open: boolean;
    remember_days: number;
    attempts_per_minute: number;
    attempts_per_hour: number;
};

type Props = {
    school: string;
    portals: PortalCard[];
    settings: Settings;
    canManage: boolean;
    /** DEC-086: coded teachers, and those prepared for entry from their portal. */
    teachers?: { coded: number; ready: number };
    /** The portals' permission + «إضافة مستخدم جديد» (as the route checks). */
    canPrepare?: boolean;
    /** PD-040: the placement filters' options (the year's), the filters as applied, the restricted group, the list. */
    lookups?: Lookups;
    filters?: Record<string, string | number>;
    scopeLabel?: string | null;
    people?: People;
};

type Lookups = {
    branches: Array<{ id: number; name: string }>;
    departments: Array<{ id: number; name: string; branch_id: number | null }>;
    classes: Array<{ id: number; name: string; branch_id: number | null; department_id: number | null }>;
    sections: Array<{ id: number; name: string; class_id: number }>;
};

type Person = {
    id: number;
    name: string;
    code: string | null;
    code_state: string;
    place: string | null;
    last_visit: string | null;
    devices: number;
    ready: boolean | null;
};

type People = { kind: Kind; rows: Person[]; total: number; page: number; per_page: number };

/** The side panel's card key per address key: the system's own (its icon and colour, as on every page). */
const KEY_OF: Record<string, string> = { b: "branch", d: "department", c: "class", s: "section" };

/** The address keys of the server-side filters (PD-040): placement `b d c s`, then the others. */
const SERVER_KEYS = ['b', 'd', 'c', 's', 'code', 'signed', 'device', 'ready', 'list'] as const;

type View = "links" | "people" | "settings";

/** Each portal's colour and icon — the overview cards' colours (as «اللجنة الامتحانية» and «نظام الدرجات»). */
const LOOK: Record<Kind, { icon: LucideIcon; tone: string; color: string }> = {
    student: {
        icon: GraduationCap,
        tone: "submitted",
        color: "var(--sis-admission-status-0)",
    },
    teacher: {
        icon: Presentation,
        tone: "vocational",
        color: "var(--sis-admission-status-6)",
    },
    committee: {
        icon: Gavel,
        tone: "interview",
        color: "var(--sis-admission-status-5)",
    },
};

/** Each view's colour in the rail (system tones, as the other pages' rails). */
const VIEW_TONE: Record<View, string> = { links: "sky", people: "forest", settings: "steel" };

const VIEW_ICON: Record<View, LucideIcon> = {
    links: Link2,
    people: Users,
    settings: Settings2,
};

/** Copy text: the clipboard API, or — plain http on the school network has none — a selected hidden field. */
async function copyText(
    text: string,
    field?: HTMLInputElement | null,
): Promise<void> {
    try {
        await navigator.clipboard.writeText(text);

        return;
    } catch {
        // falls through to the selection copy
    }
    const target =
        field ??
        Object.assign(document.createElement("textarea"), { value: text });
    if (field === undefined || field === null) {
        document.body.appendChild(target);
    }
    target.select();
    document.execCommand("copy");
    if (field === undefined || field === null) {
        target.remove();
    }
}

/**
 * «البوابات الأكاديمية» (PD-038): laid out as the other base-data pages (owner's request, 2026-12-18) — the rail on the
 * right lists the page's views (the links, the settings), the side column on the left its filter (which portal) and the
 * ribbon its commands (open, copy, save). The links view keeps the coloured cards: pressing one opens the portal in a new
 * tab; under it, the link to copy. Every rule is on the server.
 */
export default function PortalLinksPage(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().portal.title, href: "/portals" },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <PortalLinksBody {...props} />
        </AppLayout>
    );
}

function initialView(): View {
    if (typeof window === "undefined") {
        return "links";
    }

    const view = new URLSearchParams(window.location.search).get("view");

    return view === "settings" || view === "people" ? view : "links";
}

function PortalLinksBody({
    portals,
    settings,
    canManage,
    teachers = { coded: 0, ready: 0 },
    canPrepare = false,
    lookups = { branches: [], departments: [], classes: [], sections: [] },
    filters: applied = {},
    scopeLabel = null,
    people,
}: Props) {
    const p = t().portal;
    const g = p.page;
    const [view, setViewState] = useState<View>(initialView);
    const [portalFilter, setPortalFilter] = useState<"" | Kind>("");

    const setView = useCallback((next: View) => {
        setViewState(next);
        const url = new URL(window.location.href);
        if (next === "links") {
            url.searchParams.delete("view");
        } else {
            url.searchParams.set("view", next);
        }
        window.history.replaceState(window.history.state, "", url.toString());
    }, []);

    // ── Settings form state (lifted: the ribbon's «حفظ الإعدادات» and the form's button submit the same data) ──
    const [data, setData] = useState<Settings>(settings);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const dirty = useMemo(
        () =>
            (Object.keys(settings) as Array<keyof Settings>).some(
                (key) => settings[key] !== data[key],
            ),
        [settings, data],
    );

    const submit = useCallback(() => {
        router.put("/portals/settings", data, {
            preserveScroll: true,
            // crypto.randomUUID needs https; the local server is plain http — getRandomValues works on both.
            headers: {
                "X-Idempotency-Key": `portals-${Array.from(crypto.getRandomValues(new Uint8Array(12)), (b) => b.toString(16).padStart(2, "0")).join("")}`,
            },
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onError: (e) => setErrors(e),
            onSuccess: () => setErrors({}),
        });
    }, [data]);

    // ── «تجهيز المدرسين للإدخال» (DEC-086): the coded teachers' internal accounts — the server checks everything ──
    const [preparing, setPreparing] = useState(false);
    const unprepared = teachers.coded - teachers.ready;
    const prepare = useCallback(() => {
        if (!window.confirm(t().portalTeacher.prepare.confirm)) {
            return;
        }
        router.post("/portals/teachers/prepare", {}, {
            preserveScroll: true,
            headers: {
                "X-Idempotency-Key": `portals-prepare-${Array.from(crypto.getRandomValues(new Uint8Array(12)), (b) => b.toString(16).padStart(2, "0")).join("")}`,
            },
            onStart: () => setPreparing(true),
            onFinish: () => setPreparing(false),
        });
    }, []);

    // ── Copy feedback per portal («نُسخ» for 2 s), shared by the ribbon and the card's button ──
    const [copied, setCopied] = useState<Kind | null>(null);
    const fields = useRef<Partial<Record<Kind, HTMLInputElement | null>>>({});
    const copy = useCallback(async (portal: PortalCard) => {
        await copyText(portal.link, fields.current[portal.kind]);
        setCopied(portal.kind);
        window.setTimeout(
            () =>
                setCopied((current) =>
                    current === portal.kind ? null : current,
                ),
            2000,
        );
    }, []);

    // ── PD-040: the server-side filters (placement, code, sign-in, device, readiness) — each change is one visit ──
    const tl = t().portalTeacher.links;
    const value = (key: string): string => (applied[key] === undefined ? "" : String(applied[key]));
    const perPageRef = useRef<number | null>(null);
    const visit = useCallback(
        (changes: Record<string, string>) => {
            const next: Record<string, string> = {};
            for (const key of SERVER_KEYS) {
                const v = key in changes ? changes[key] : applied[key] === undefined ? "" : String(applied[key]);
                if (v !== "") {
                    next[key] = v;
                }
            }
            const view = new URLSearchParams(window.location.search).get("view");
            if (view) {
                next.view = view;
            }
            // The table's fitted page size travels with every filter visit (as the students' list).
            if (perPageRef.current !== null) {
                next.per_page = String(perPageRef.current);
            }
            router.get("/portals", next, { preserveScroll: true, preserveState: true });
        },
        [applied],
    );
    const placementSpecs = useMemo((): FilterSpec[] => {
        // The empty choice names the field: the side panel titles its card with it (as on every page).
        const b = value("b");
        const d = value("d");
        const c = value("c");
        const single = (key: string, label: string, options: Array<{ value: string; label: string }>, clears: string[]): FilterSpec => ({
            key: KEY_OF[key] ?? key,
            type: "single",
            label,
            value: value(key),
            options: [{ value: "", label }, ...options],
            onChange: (v) => visit({ [key]: v, ...Object.fromEntries(clears.map((k) => [k, ""])) }),
        });
        const departments = lookups.departments.filter((x) => b === "" || String(x.branch_id) === b);
        const classes = lookups.classes.filter((x) => (b === "" || String(x.branch_id) === b) && (d === "" || String(x.department_id) === d));
        const sections = lookups.sections.filter((x) => (c === "" ? classes.some((cl) => cl.id === x.class_id) : String(x.class_id) === c));
        const className = new Map(lookups.classes.map((cl) => [cl.id, cl.name]));
        // The class and the section show once the branch and the department are chosen (owner's request, 2026-12-19);
        // one already in the address stays visible, so no applied filter is hidden.
        const placed = (b !== "" && d !== "") || c !== "" || value("s") !== "";
        const specs: FilterSpec[] = [
            single("b", tl.filters.branch, lookups.branches.map((x) => ({ value: String(x.id), label: x.name })), ["d", "c", "s"]),
            single("d", tl.filters.department, departments.map((x) => ({ value: String(x.id), label: x.name })), ["c", "s"]),
            ...(placed
                ? [
                      single("c", tl.filters.class, classes.map((x) => ({ value: String(x.id), label: x.name })), ["s"]),
                      single("s", tl.filters.section, sections.map((x) => ({ value: String(x.id), label: c === "" ? `${className.get(x.class_id) ?? ""} ${x.name}`.trim() : x.name })), []),
                  ]
                : []),
            single("code", tl.filters.code, Object.entries(tl.codeStates).map(([k, v]) => ({ value: k, label: v })), []),
            single("signed", tl.filters.signed, Object.entries(tl.signed).map(([k, v]) => ({ value: k, label: v })), []),
            single("device", tl.filters.device, Object.entries(tl.device).map(([k, v]) => ({ value: k, label: v })), []),
            single("ready", tl.filters.ready, Object.entries(tl.ready).map(([k, v]) => ({ value: k, label: v })), []),
        ];

        return specs;
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [applied, lookups, tl, visit]);
    const serverFiltered = SERVER_KEYS.some((key) => key !== "list" && value(key) !== "");

    // ── The filter: one definition for the side column and the ribbon's «الرئيسية» ──
    const filterSpecs = useMemo(
        (): FilterSpec[] => [
            {
                key: "portal",
                type: "single",
                label: g.filter,
                value: portalFilter,
                options: [
                    { value: "", label: g.all },
                    ...portals.map((portal) => ({
                        value: portal.kind,
                        label: p.kinds[portal.kind],
                    })),
                ],
                onChange: (value) =>
                    setPortalFilter(
                        value === "student" || value === "teacher" ? value : "",
                    ),
            },
            ...placementSpecs,
        ],
        [g, p, portalFilter, portals, placementSpecs],
    );

    const homeRibbon = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: "portals-filters",
                label: g.filter,
                commands: [],
                custom: (
                    <div className="sis-ribbon__filters" dir="rtl">
                        <div className="sis-ribbon__filters-stack sis-ribbon__filters-stack--curriculum">
                            {filterSpecs.map((spec) => (
                                <RibbonFilterField key={spec.key} spec={spec} />
                            ))}
                        </div>
                    </div>
                ),
            },
        ],
        [g, filterSpecs],
    );
    useRegisterPageRibbon("home", homeRibbon);

    const editRibbon = useMemo((): PageRibbonGroup[] => {
        const groups: PageRibbonGroup[] = [
            {
                id: "portals-links",
                label: g.groups.portals,
                commands: portals.flatMap((portal) => [
                    {
                        id: `portals-open-${portal.kind}`,
                        label: `${p.links.open} ${p.kinds[portal.kind]}`,
                        icon: ExternalLink,
                        iconTone:
                            portal.kind === "student"
                                ? ("sky" as const)
                                : ("education" as const),
                        onSelect: () =>
                            window.open(
                                portal.link,
                                "_blank",
                                "noopener,noreferrer",
                            ),
                    },
                    {
                        id: `portals-copy-${portal.kind}`,
                        label: `${copied === portal.kind ? p.links.copied : p.links.copy} — ${p.kinds[portal.kind]}`,
                        icon: copied === portal.kind ? Check : Copy,
                        iconTone: "steel" as const,
                        onSelect: () => void copy(portal),
                    },
                ]),
            },
        ];
        if (canPrepare) {
            groups.push({
                id: "portals-teachers",
                label: t().portalTeacher.prepare.group,
                commands: [
                    {
                        id: "portals-prepare-teachers",
                        label: t().portalTeacher.prepare.button,
                        icon: UserCheck,
                        iconTone: "education" as const,
                        disabled: unprepared <= 0 || preparing,
                        onSelect: prepare,
                    },
                ],
            });
        }
        if (canManage) {
            groups.push({
                id: "portals-settings",
                label: g.groups.settings,
                commands: [
                    {
                        id: "portals-save",
                        label: p.settings.save,
                        icon: Save,
                        iconTone: "ok",
                        tone: "save",
                        disabled: !dirty || processing,
                        onSelect: submit,
                    },
                ],
            });
        }

        return groups;
    }, [g, p, portals, copied, copy, canManage, dirty, processing, submit, canPrepare, unprepared, preparing, prepare]);
    useRegisterPageRibbon("edit", editRibbon);

    // The list's «الطلبة» and «المدرسون» are rows of the rail (owner's request, 2026-12-19), between the links and
    // the settings; pressing one shows the list and, when it is the other kind, fetches it.
    const listKind: Kind = people?.kind ?? "student";
    const railItems: SystemRailItem[] = [
        { key: "links", label: g.views.links, icon: VIEW_ICON.links, tone: VIEW_TONE.links, count: portals.length, onSelect: () => setView("links") },
        ...(["student", "teacher"] as const).map((kind) => ({
            key: kind,
            label: kind === "student" ? tl.students : tl.teachers,
            icon: LOOK[kind].icon,
            tone: VIEW_TONE.people,
            count: view === "people" && listKind === kind ? people?.total : undefined,
            onSelect: () => {
                setView("people");
                if (listKind !== kind) {
                    visit({ list: kind });
                }
            },
        })),
        { key: "settings", label: g.views.settings, icon: VIEW_ICON.settings, tone: VIEW_TONE.settings, onSelect: () => setView("settings") },
    ];
    const railCurrent = view === "people" ? listKind : view;

    const shown = portals.filter(
        (portal) => portalFilter === "" || portal.kind === portalFilter,
    );

    return (
        <>
            <Head title={p.title} />
            <div
                className={sisListPageClass({
                    hiddenScroll: true,
                    flush: true,
                })}
                dir="rtl"
                lang="ar"
            >
                <div className="sis-admission-page-body">
                    <PageSystemShell
                        railLabel={p.title}
                        rail={railItems}
                        current={railCurrent}
                        filters={filterSpecs}
                        clear={{
                            active: portalFilter !== "" || serverFiltered,
                            onClear: () => {
                                setPortalFilter("");
                                if (serverFiltered) {
                                    visit(Object.fromEntries(SERVER_KEYS.filter((k) => k !== "list").map((k) => [k, ""])));
                                }
                            },
                        }}
                    >
                        <h1 className="sr-only">{p.title}</h1>
                        {view === "links" ? (
                            <section
                                aria-label={g.views.links}
                                className="flex min-h-0 flex-1 flex-col gap-4 p-4"
                            >
                                {scopeLabel ? (
                                    <p className="text-sm font-medium text-(--sis-oxford)">
                                        {tl.scope} {scopeLabel}
                                    </p>
                                ) : null}
                                <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
                                    {shown.map((portal) => (
                                        <PortalLinkCard
                                            key={portal.kind}
                                            portal={portal}
                                            copied={copied === portal.kind}
                                            onCopy={() => void copy(portal)}
                                            fieldRef={(el) => {
                                                fields.current[portal.kind] =
                                                    el;
                                            }}
                                        />
                                    ))}
                                </div>
                                {portalFilter !== "student" ? (
                                    <div className="flex flex-wrap items-center gap-3 rounded-lg border border-(--sis-mist)/40 bg-white p-3 text-sm">
                                        <UserCheck className="size-5 shrink-0 text-(--sis-steel)" aria-hidden />
                                        <div className="min-w-0 flex-1">
                                            <p>{t().portalTeacher.prepare.ready(teachers.ready, teachers.coded)}</p>
                                            <p className="text-xs text-(--sis-steel)">{t().portalTeacher.prepare.hint}</p>
                                        </div>
                                        {canPrepare ? (
                                            <Button type="button" onClick={prepare} disabled={unprepared <= 0 || preparing} className="shrink-0">
                                                {t().portalTeacher.prepare.button}
                                            </Button>
                                        ) : null}
                                    </div>
                                ) : null}
                            </section>
                        ) : view === "people" && people ? (
                            <PeopleList people={people} perPageRef={perPageRef} />
                        ) : (
                            <section
                                aria-label={g.views.settings}
                                className="flex min-h-0 flex-1 flex-col p-4"
                            >
                                <SettingsForm
                                    data={data}
                                    setData={setData}
                                    errors={errors}
                                    processing={processing}
                                    canManage={canManage}
                                    onSubmit={submit}
                                />
                            </section>
                        )}
                    </PageSystemShell>
                </div>
            </div>
        </>
    );
}

function PortalLinkCard({
    portal,
    copied,
    onCopy,
    fieldRef,
}: {
    portal: PortalCard;
    copied: boolean;
    onCopy: () => void;
    fieldRef: (el: HTMLInputElement | null) => void;
}) {
    const p = t().portal;
    const look = LOOK[portal.kind];
    const style = {
        "--card-hue": look.color,
        "--card-fill": look.color,
    } as CSSProperties;

    return (
        <div
            className="flex flex-col gap-3 rounded-xl border p-3"
            style={{
                borderColor: `color-mix(in srgb, ${look.color} 35%, transparent)`,
                background: `color-mix(in srgb, ${look.color} 7%, white)`,
            }}
        >
            <a
                href={portal.link}
                target="_blank"
                rel="noopener noreferrer"
                className={`sis-follow-up-card sis-follow-up-tone--${look.tone}`}
                style={{ ...style, width: "100%", maxWidth: "none", opacity: portal.open ? 1 : 0.6 }}
                aria-label={`${p.kinds[portal.kind]} — ${p.links.open}`}
            >
                <span
                    className="sis-follow-up-card__avatar"
                    aria-hidden
                    style={{
                        background: "transparent",
                        boxShadow: "none",
                        color: look.color,
                        width: "3rem",
                        height: "3rem",
                    }}
                >
                    <look.icon className="size-10" strokeWidth={1.75} />
                </span>
                <span
                    className="sis-follow-up-card__label"
                    style={{ flexDirection: "column", gap: "0.15rem" }}
                >
                    <span>{p.kinds[portal.kind]}</span>
                    <span className="text-xs font-normal opacity-80">
                        {portal.open
                            ? p.kindsLead[portal.kind]
                            : p.links.closed}
                    </span>
                </span>
                <span
                    className="sis-follow-up-card__count"
                    dir="ltr"
                    title={p.links.codes}
                >
                    {portal.codes}
                </span>
                <ExternalLink
                    className="size-4 shrink-0 opacity-70"
                    aria-hidden
                />
            </a>
            {/* The link in a read-only field (selected on focus) and a copy button — cyber_security's CopyLink. */}
            <div className="flex gap-2">
                <Input
                    ref={fieldRef}
                    readOnly
                    value={portal.link}
                    dir="ltr"
                    onFocus={(e) => e.currentTarget.select()}
                    className="min-w-0 flex-1 font-mono text-xs"
                    style={{
                        background: `color-mix(in srgb, ${look.color} 12%, white)`,
                        borderColor: `color-mix(in srgb, ${look.color} 45%, transparent)`,
                    }}
                    aria-label={`${p.kinds[portal.kind]} — ${p.links.copy}`}
                />
                <Button
                    type="button"
                    variant="outline"
                    onClick={onCopy}
                    className="shrink-0"
                    aria-live="polite"
                >
                    {copied ? (
                        <Check className="size-4" aria-hidden />
                    ) : (
                        <Copy className="size-4" aria-hidden />
                    )}
                    {copied ? p.links.copied : p.links.copy}
                </Button>
            </div>
        </div>
    );
}

/**
 * «الطلبة والمدرسون» (PD-040): the portal's holders under the side panel's filters, in the very table of the other
 * pages — code, place, last visit, remembered devices and (teachers) readiness, each state as a coloured cell — one
 * server page at a time with the shared pagination.
 */
function PeopleList({ people, perPageRef }: { people: People; perPageRef: MutableRefObject<number | null> }) {
    const tl = t().portalTeacher.links;
    const date = new Intl.DateTimeFormat("ar", { dateStyle: "medium", timeStyle: "short", numberingSystem: "latn" });
    const teacher = people.kind === "teacher";
    const codeTone: Record<string, string> = { active: "transfer", none: "withdrawn", ended: "rejected" };
    const tableRef = useRef<HTMLTableElement>(null);
    const scrollerRef = useRef<HTMLDivElement>(null);

    // The students' and teachers' table (owner's request, 2026-12-19): as many rows as the screen holds — the server
    // pages by that size (a quiet `per_page` visit once the layout settles; the rows are clipped meanwhile) — columns
    // fitted to their text and kept per user, the smooth scroll, header sort of the page on screen, and the pager.
    const fitPageSize = useFitTablePageSize(scrollerRef, { fallbackRows: people.per_page, enabled: true });
    perPageRef.current = fitPageSize;
    const pageRows = useMemo(() => clipRowsToFitPageSize(people.rows, fitPageSize), [people.rows, fitPageSize]);
    const { rows: displayRows, sort } = useTableSort(pageRows, (row, key) => {
        switch (key) {
            case "name":
                return row.name;
            case "code":
                return row.code ?? null;
            case "place":
                return row.place ?? null;
            case "visit":
                return row.last_visit ?? null;
            case "devices":
                return row.devices;
            case "ready":
                return row.ready === null ? null : row.ready ? 1 : 0;
            default:
                return null;
        }
    });
    const serverLastPage = Math.max(1, Math.ceil(people.total / Math.max(1, people.per_page)));
    const lastPage = fitAwareLastPage(people.total, fitPageSize, serverLastPage);
    const rowOffset = (people.page - 1) * people.per_page;

    const visitPage = useCallback((changes: { page?: number; per_page?: number }, quiet: boolean) => {
        const params: Record<string, string> = Object.fromEntries(new URLSearchParams(window.location.search));
        if (changes.page !== undefined) {
            params.page = String(changes.page);
        }
        if (changes.per_page !== undefined) {
            params.per_page = String(changes.per_page);
        }
        router.get("/portals", params, {
            preserveState: true,
            preserveScroll: true,
            replace: quiet,
            only: ["people", "filters"],
            showProgress: !quiet,
        });
    }, []);
    const syncFitPageSize = useCallback(
        (nextPerPage: number) =>
            visitPage({ per_page: nextPerPage, page: Math.min(people.page, Math.max(1, Math.ceil(people.total / Math.max(1, nextPerPage)))) }, true),
        [people.page, people.total, visitPage],
    );
    useDebouncedFitPageSync(fitPageSize, people.per_page, syncFitPageSize);

    useAutoFitTableColumns(tableRef, scrollerRef, {
        storageKey: "portals.people.v1",
        columnSignature: `${people.kind}:v1`,
        enabled: displayRows.length > 0,
        rowsKey: displayRows.map((row) => row.id).join(","),
    });
    useSmoothVerticalScroll(scrollerRef, displayRows.length > 0);

    const head = (key: string, label: string) => (
        <th aria-sort={ariaSort(sort, key)} className={key === "name" ? "sis-admission-drafts-table__name-head" : undefined}>
            <SortButton sort={sort} column={key}>
                {label}
            </SortButton>
        </th>
    );

    return (
        <section aria-label={tl.people} className="flex min-h-0 flex-1 flex-col">
            <div className="sis-admission-periods-table sis-admission-drafts-table">
                <div className="sis-admission-drafts-table__scroller" ref={scrollerRef}>
                    <table ref={tableRef}>
                        <caption className="sr-only">{teacher ? tl.teachers : tl.students}</caption>
                        <thead>
                            <tr>
                                <th className="sis-admission-drafts-table__num">#</th>
                                {head("name", tl.columns.name)}
                                {head("code", tl.columns.code)}
                                {head("place", tl.columns.place)}
                                {head("visit", tl.columns.visit)}
                                {head("devices", tl.columns.devices)}
                                {teacher ? head("ready", tl.columns.ready) : null}
                            </tr>
                        </thead>
                        <tbody>
                            {displayRows.length === 0 ? (
                                <tr className="sis-attendance-table__empty">
                                    <td colSpan={teacher ? 7 : 6}>{tl.empty}</td>
                                </tr>
                            ) : null}
                            {displayRows.map((row, index) => (
                                <tr key={row.id}>
                                    <td className="sis-admission-drafts-table__num">{rowOffset + index + 1}</td>
                                    <td className="sis-admission-drafts-table__name">
                                        <div className="sis-students-table__cell-scroll">{row.name}</div>
                                    </td>
                                    <td className={tableStatusCellClass(codeTone[row.code_state] ?? "withdrawn")}>
                                        <StatusBadge icon={row.code_state === "active" ? BadgeCheck : Ban}>
                                            <span dir={row.code ? "ltr" : undefined}>{row.code ?? tl.codeStates[row.code_state]}</span>
                                        </StatusBadge>
                                    </td>
                                    <td className="sis-admission-drafts-table__text">
                                        <div className="sis-students-table__cell-scroll">{row.place ?? "—"}</div>
                                    </td>
                                    <td className={tableStatusCellClass(row.last_visit ? "transfer" : "withdrawn")}>
                                        <StatusBadge icon={row.last_visit ? Check : Clock}>{row.last_visit ? date.format(new Date(row.last_visit)) : tl.never}</StatusBadge>
                                    </td>
                                    <td className="sis-admission-drafts-table__text">{row.devices}</td>
                                    {teacher ? (
                                        <td className={tableStatusCellClass(row.ready ? "transfer" : "rejected")}>
                                            <StatusBadge icon={row.ready ? BadgeCheck : Ban}>{row.ready ? tl.ready.yes : tl.ready.no}</StatusBadge>
                                        </td>
                                    ) : null}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
            <Pagination
                page={Math.min(people.page, lastPage)}
                lastPage={lastPage}
                onPage={(n) => {
                    if (n >= 1 && n <= lastPage && n !== people.page) {
                        visitPage({ page: n, per_page: fitPageSize }, false);
                    }
                }}
                label={teacher ? tl.teachers : tl.students}
            />
        </section>
    );
}

function SettingsForm({
    data,
    setData,
    errors,
    processing,
    canManage,
    onSubmit,
}: {
    data: Settings;
    setData: (next: Settings) => void;
    errors: Record<string, string>;
    processing: boolean;
    canManage: boolean;
    onSubmit: () => void;
}) {
    const s = t().portal.settings;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        onSubmit();
    };

    const number = (
        key: "remember_days" | "attempts_per_minute" | "attempts_per_hour",
        label: string,
        max: number,
        min: number,
        hint?: string,
    ) => (
        <div className="grid gap-1.5">
            <Label htmlFor={key}>{label}</Label>
            <Input
                id={key}
                type="number"
                inputMode="numeric"
                min={min}
                max={max}
                value={data[key]}
                disabled={!canManage}
                onChange={(e) =>
                    setData({ ...data, [key]: Number(e.target.value) })
                }
                dir="ltr"
                className="w-32"
            />
            {hint ? <p className="text-xs text-(--sis-steel)">{hint}</p> : null}
            {errors[key] ? (
                <p className="text-xs text-red-700">{errors[key]}</p>
            ) : null}
        </div>
    );

    return (
        <form
            onSubmit={submit}
            className="rounded-lg border border-(--sis-mist)/40 bg-white p-4 sm:p-6"
        >
            <h2 className="mb-4 font-semibold">{s.title}</h2>
            {!canManage ? (
                <p className="mb-4 text-sm text-(--sis-steel)">{s.readOnly}</p>
            ) : null}
            <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                <div className="flex flex-col gap-3">
                    {(["students_open", "teachers_open"] as const).map(
                        (key) => (
                            <div key={key} className="flex items-center gap-3">
                                <Checkbox
                                    id={key}
                                    checked={data[key]}
                                    disabled={!canManage}
                                    onCheckedChange={(v) =>
                                        setData({ ...data, [key]: v === true })
                                    }
                                />
                                <Label htmlFor={key}>
                                    {key === "students_open"
                                        ? s.studentsOpen
                                        : s.teachersOpen}
                                </Label>
                            </div>
                        ),
                    )}
                    {number(
                        "remember_days",
                        s.rememberDays,
                        730,
                        0,
                        s.rememberHint,
                    )}
                </div>
                <div className="flex flex-col gap-3">
                    {number("attempts_per_minute", s.perMinute, 100, 1)}
                    {number("attempts_per_hour", s.perHour, 1000, 1)}
                </div>
            </div>
            {canManage ? (
                <Button type="submit" className="mt-5" disabled={processing}>
                    {s.save}
                </Button>
            ) : null}
        </form>
    );
}
