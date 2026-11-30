import { Head, router } from "@inertiajs/react";
import {
    AlertOctagon,
    AlertTriangle,
    BadgeCheck,
    BookOpen,
    CheckCircle2,
    CircleDashed,
    ClipboardCheck,
    Eye,
    FileChartColumn,
    Hourglass,
    Info,
    Lightbulb,
    LogIn,
    MessageSquareWarning,
    Percent,
    Printer,
    RefreshCw,
    ScrollText,
    UserRound,
    UsersRound,
    XCircle,
    type LucideIcon,
} from "lucide-react";
import {
    useCallback,
    useMemo,
    useState,
    type CSSProperties,
    type ReactNode,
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

type Teacher = {
    id: number;
    name: string;
    active: boolean;
    subject_sections: number;
};

type Props = {
    stages: Stage[];
    teachers: Teacher[];
    can_view_teachers: boolean;
    generated_at: string;
    filters: { academic_year_id: number | null };
};

const TABS = [
    "overview",
    "results",
    "subjects",
    "teachers",
    "students",
    "appeals",
    "marks",
    "advice",
] as const;
type Tab = (typeof TABS)[number];

const TAB_ICONS: Record<Tab, LucideIcon> = {
    overview: FileChartColumn,
    results: ScrollText,
    subjects: BookOpen,
    teachers: UsersRound,
    students: LogIn,
    appeals: MessageSquareWarning,
    marks: ClipboardCheck,
    advice: Lightbulb,
};

type Advice = {
    level: "critical" | "warning" | "info";
    text: string;
    action: string;
};

const hue = (place: number) => Math.round((place * 137.508 + 200) % 360);
const tint = (place: number) => ({ "--tile-hue": hue(place) }) as CSSProperties;

/** A counter tile in its own light colour (as «اعتراضات الطلاب»). */
type TileSpec = {
    key: string;
    label: string;
    value: ReactNode;
    icon: LucideIcon;
    hue: number;
};

function Tiles({ items }: { items: TileSpec[] }) {
    return (
        <ul className="sis-results-appeals__tiles sis-results-report__tiles">
            {items.map((item) => (
                <li
                    key={item.key}
                    className="sis-results-appeals__tile"
                    style={{ "--tile-hue": item.hue } as CSSProperties}
                >
                    <item.icon
                        className="sis-results-appeals__tile-icon"
                        aria-hidden
                    />
                    <span className="sis-results-appeals__tile-count">
                        {item.value}
                    </span>
                    <span className="sis-results-appeals__tile-label">
                        {item.label}
                    </span>
                </li>
            ))}
        </ul>
    );
}

/** A titled block in the system's colours: the bar, then its content (each block its own hue). */
function Panel({
    title,
    place,
    children,
}: {
    title: string;
    place: number;
    children: ReactNode;
}) {
    return (
        <section
            className="sis-admission-sheet__section sis-results-progress__stage"
            style={tint(place)}
        >
            <h3 className="sis-admission-sheet__banner sis-admission-sheet__banner--accent">
                {title}
            </h3>
            <div className="sis-admission-sheet__body">{children}</div>
        </section>
    );
}

/** A table in the panel's hue. */
function Table({
    caption,
    head,
    children,
}: {
    caption: string;
    head: string[];
    children: ReactNode;
}) {
    return (
        <div className="sis-admission-periods-table sis-admission-drafts-table sis-results-progress__table sis-results-report__table">
            <div className="sis-admission-drafts-table__scroller sis-scroll-x-thin">
                <table>
                    <caption className="sr-only">{caption}</caption>
                    <thead>
                        <tr>
                            {head.map((cell) => (
                                <th
                                    key={cell}
                                    scope="col"
                                    className="sis-admission-drafts-table__name-head"
                                >
                                    {cell}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>{children}</tbody>
                </table>
            </div>
        </div>
    );
}

/** Horizontal bars (a label, the bar, its value); an empty value shows «—». */
function Bars({
    rows,
}: {
    rows: Array<{ key: string; label: string; value: number | null }>;
}) {
    return (
        <ul className="sis-results-report__bars">
            {rows.map((row) => (
                <li key={row.key} className="sis-results-report__bar">
                    <span className="sis-results-report__bar-label">
                        {row.label}
                    </span>
                    <span className="sis-results-report__bar-track" aria-hidden>
                        <span
                            className="sis-results-report__bar-fill"
                            style={{ width: `${row.value ?? 0}%` }}
                        />
                    </span>
                    <span className="sis-results-report__bar-value">
                        {row.value === null ? "—" : `${row.value}%`}
                    </span>
                </li>
            ))}
        </ul>
    );
}

const Hint = ({ children }: { children: ReactNode }) => (
    <p className="sis-results-access-form__hint">{children}</p>
);

/**
 * «التقارير الأكاديمية» (owner's request, 2026-11-30): the cyber_security academic reports in the system's style —
 * eight tabs (summary, results, subjects, teachers, students' sign-ins, appeals, marks' history, recommendations) of
 * tiles, coloured tables and bars, and the recommendations the figures call for. As on «نسب إنجاز إدخال الدرجات»
 * (the owner's choice): the structure, teachers and counts are read; marks are not, so the result figures are empty
 * («—» / 0) and no student is named. The ribbon works: «الصفحة الرئيسية» picks the tab, «تحرير» prints or refreshes.
 */
export default function ResultsReports(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        { title: t().results.reports.title, href: "/results/reports" },
    ];

    // Inner component: the ribbon and the title bar live inside AppLayout.
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <ReportsContent {...props} />
        </AppLayout>
    );
}

function ReportsContent({
    stages,
    teachers,
    can_view_teachers: canView,
    generated_at: generatedAt,
}: Props) {
    const r = t().results.reports;
    const { showSuccess } = usePageError();
    const scrollRef = useDragScroll<HTMLDivElement>(true);
    const [tab, setTab] = useState<Tab>(() => {
        if (typeof window === "undefined") {
            return "overview";
        }
        const hash = window.location.hash.slice(1) as Tab;

        return TABS.includes(hash) ? hash : "overview";
    });
    useRegisterPageTitlebarHome(
        useMemo(() => ({ href: "/results", ariaLabel: t().overview.back }), []),
    );

    const choose = useCallback((next: Tab) => {
        setTab(next);
        window.history.replaceState(null, "", `#${next}`);
    }, []);

    const sections = useMemo(
        () =>
            stages.flatMap((stage) =>
                stage.sections.map((section) => ({
                    ...section,
                    stage: stage.name,
                })),
            ),
        [stages],
    );
    const studentTotal = sections.reduce((sum, row) => sum + row.students, 0);
    const unassigned = useMemo(
        () =>
            stages.flatMap((stage) =>
                stage.subjects.flatMap((subject) =>
                    stage.sections
                        .filter(
                            (section) => !subject.teachers[String(section.id)],
                        )
                        .map((section) => ({
                            key: `${stage.id}-${subject.id}-${section.id}`,
                            subject: subject.name,
                            place: `${stage.name} ${section.name}`,
                        })),
                ),
            ),
        [stages],
    );
    const busy = teachers.filter((row) => row.subject_sections > 0).length;
    const idle = teachers.length - busy;

    // The recommendations the figures call for (cyber_security's levels: urgent, follow up, worth knowing).
    const advice = useMemo((): Advice[] => {
        const list: Advice[] = [];
        if (canView && unassigned.length > 0) {
            list.push({
                level: "critical",
                text: r.adviceUnassigned.replace(
                    ":count",
                    String(unassigned.length),
                ),
                action: r.adviceUnassignedAction,
            });
        }
        const bare = stages.filter(
            (stage) => stage.subjects.length === 0,
        ).length;
        if (canView && bare > 0) {
            list.push({
                level: "warning",
                text: r.adviceNoSubjects.replace(":count", String(bare)),
                action: r.adviceNoSubjectsAction,
            });
        }
        const empty = sections.filter((row) => row.students === 0).length;
        if (empty > 0) {
            list.push({
                level: "warning",
                text: r.adviceEmptySections.replace(":count", String(empty)),
                action: r.adviceEmptySectionsAction,
            });
        }
        if (canView && idle > 0) {
            list.push({
                level: "info",
                text: r.adviceIdle.replace(":count", String(idle)),
                action: r.adviceIdleAction,
            });
        }
        list.push({
            level: "info",
            text: r.adviceMarks,
            action: r.adviceMarksAction,
        });

        return list;
    }, [canView, idle, r, sections, stages, unassigned.length]);
    const critical = advice.filter((one) => one.level === "critical").length;

    // «الصفحة الرئيسية»: the eight reports (the one shown pressed).
    const homeGroups = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: "tabs",
                label: r.ribbonTabs,
                commands: TABS.map((key) => ({
                    id: `tab-${key}`,
                    label: r.tabs[key],
                    icon: TAB_ICONS[key],
                    iconTone:
                        key === "advice" && critical > 0
                            ? ("danger" as const)
                            : ("education" as const),
                    count:
                        key === "advice" && critical > 0 ? critical : undefined,
                    pressed: tab === key,
                    onSelect: () => choose(key),
                })),
            },
        ],
        [choose, critical, r, tab],
    );
    useRegisterPageRibbon("home", homeGroups);

    // «تحرير»: print, or fetch the figures again.
    const editGroups = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: "actions",
                label: r.ribbonActions,
                commands: [
                    {
                        id: "print",
                        label: r.print,
                        icon: Printer,
                        iconTone: "authority",
                        onSelect: () => window.print(),
                    },
                    {
                        id: "refresh",
                        label: r.refresh,
                        icon: RefreshCw,
                        iconTone: "ok",
                        onSelect: () =>
                            router.reload({
                                onSuccess: () => showSuccess(r.refreshed),
                            }),
                    },
                ],
            },
        ],
        [r, showSuccess],
    );
    useRegisterPageRibbon("edit", editGroups);

    const asOf = new Date(generatedAt).toLocaleString("ar-IQ", {
        dateStyle: "medium",
        timeStyle: "short",
    });

    const overview = (
        <>
            <Panel title={r.studentsResults} place={0}>
                <Tiles
                    items={[
                        {
                            key: "passed",
                            label: r.passedAll,
                            value: 0,
                            icon: CheckCircle2,
                            hue: 145,
                        },
                        {
                            key: "incomplete",
                            label: r.incomplete,
                            value: studentTotal,
                            icon: CircleDashed,
                            hue: 38,
                        },
                        {
                            key: "failed",
                            label: r.failed,
                            value: 0,
                            icon: XCircle,
                            hue: 355,
                        },
                        {
                            key: "exempt",
                            label: r.exempt,
                            value: 0,
                            icon: BadgeCheck,
                            hue: 275,
                        },
                        {
                            key: "students",
                            label: r.students,
                            value: studentTotal,
                            icon: UsersRound,
                            hue: 212,
                        },
                        {
                            key: "rate",
                            label: r.passRate,
                            value: "—",
                            icon: Percent,
                            hue: 175,
                        },
                        {
                            key: "appeals",
                            label: r.appealsWaiting,
                            value: 0,
                            icon: MessageSquareWarning,
                            hue: 20,
                        },
                    ]}
                />
            </Panel>
            <Panel title={r.passBySection} place={1}>
                {sections.length === 0 ? (
                    <Hint>{r.noComplete}</Hint>
                ) : (
                    <Bars
                        rows={sections.map((row) => ({
                            key: String(row.id),
                            label: `${row.stage} ${row.name}`,
                            value: null,
                        }))}
                    />
                )}
            </Panel>
            <Panel title={r.attention} place={2}>
                <AdviceItems
                    advice={advice.filter((one) => one.level !== "info")}
                    empty={r.noAdvice}
                />
            </Panel>
        </>
    );

    const results = (
        <>
            <Panel title={r.bySectionStage} place={3}>
                <Table
                    caption={r.bySectionStage}
                    head={[
                        r.stageSection,
                        r.students,
                        r.everyMarkIn,
                        r.passed,
                        r.failed,
                        r.exempt,
                        r.incompleteShort,
                        r.passRate,
                        r.failRate,
                        r.exemptRate,
                        r.mean,
                        r.failedTwo,
                    ]}
                >
                    {stages.map((stage) => (
                        <OutcomeRows key={stage.id} stage={stage} />
                    ))}
                    <OutcomeRow
                        label={r.department}
                        students={studentTotal}
                        strong
                    />
                </Table>
            </Panel>
            <Panel title={r.passByStage} place={4}>
                <Bars
                    rows={stages.map((stage) => ({
                        key: String(stage.id),
                        label: stage.name,
                        value: null,
                    }))}
                />
            </Panel>
            <Panel title={r.overallGrades} place={5}>
                <Tiles
                    items={(
                        [
                            "امتياز",
                            "جيد جدًا",
                            "جيد",
                            "متوسط",
                            "مقبول",
                            "راسب",
                        ] as const
                    ).map((label, i) => ({
                        key: label,
                        label,
                        value: 0,
                        icon: BadgeCheck,
                        hue: [145, 175, 212, 38, 275, 355][i],
                    }))}
                />
            </Panel>
            <Panel title={r.topTen} place={6}>
                {stages.map((stage) => (
                    <p key={stage.id} className="sis-results-access-form__hint">
                        <strong>{stage.name}:</strong> {r.noComplete}
                    </p>
                ))}
            </Panel>
        </>
    );

    const subjects = !canView ? (
        <Hint>{r.noPermission}</Hint>
    ) : (
        <>
            {stages.map((stage, i) => (
                <Panel
                    key={stage.id}
                    title={`${r.passBySubject} — ${stage.name}`}
                    place={7 + i}
                >
                    {stage.subjects.length === 0 ? (
                        <Hint>{r.noComplete}</Hint>
                    ) : (
                        <Table
                            caption={stage.name}
                            head={[
                                r.subject,
                                r.sectionsWithTeacher,
                                r.marksEntered,
                                r.passed,
                                r.absent,
                                r.exempt,
                                r.passRate,
                                r.mean,
                                r.highest,
                                r.lowest,
                            ]}
                        >
                            {stage.subjects.map((subject) => {
                                const staffed = stage.sections.filter(
                                    (section) =>
                                        subject.teachers[String(section.id)],
                                ).length;
                                const students = stage.sections.reduce(
                                    (sum, section) => sum + section.students,
                                    0,
                                );

                                return (
                                    <tr key={subject.id}>
                                        <td className="sis-admission-drafts-table__name">
                                            <bdi>{subject.name}</bdi>
                                        </td>
                                        <td className="sis-admission-drafts-table__num">
                                            {staffed} / {stage.sections.length}
                                        </td>
                                        <td className="sis-admission-drafts-table__num">
                                            0 / {students}
                                        </td>
                                        <td className="sis-admission-drafts-table__num">
                                            0
                                        </td>
                                        <td className="sis-admission-drafts-table__num">
                                            0
                                        </td>
                                        <td className="sis-admission-drafts-table__num">
                                            0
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
                                    </tr>
                                );
                            })}
                        </Table>
                    )}
                </Panel>
            ))}
        </>
    );

    const teacherTab = !canView ? (
        <Hint>{r.noPermission}</Hint>
    ) : (
        <>
            <Panel title={r.teachersProgress} place={8}>
                <Tiles
                    items={[
                        {
                            key: "approved",
                            label: r.approvedAll,
                            value: 0,
                            icon: BadgeCheck,
                            hue: 145,
                        },
                        {
                            key: "complete",
                            label: r.completeNotApproved,
                            value: 0,
                            icon: CheckCircle2,
                            hue: 175,
                        },
                        {
                            key: "under-way",
                            label: r.underWay,
                            value: 0,
                            icon: Hourglass,
                            hue: 38,
                        },
                        {
                            key: "none",
                            label: r.noMarks,
                            value: busy,
                            icon: CircleDashed,
                            hue: 355,
                        },
                        {
                            key: "free",
                            label: r.teachesNothing,
                            value: idle,
                            icon: UserRound,
                            hue: 212,
                        },
                    ]}
                />
            </Panel>
            <Panel title={`${r.unassigned} (${unassigned.length})`} place={9}>
                {unassigned.length === 0 ? (
                    <Hint>{r.noUnassigned}</Hint>
                ) : (
                    <Table
                        caption={r.unassigned}
                        head={[r.subject, r.stageSection]}
                    >
                        {unassigned.map((row) => (
                            <tr key={row.key}>
                                <td className="sis-admission-drafts-table__name">
                                    <bdi>{row.subject}</bdi>
                                </td>
                                <td className="sis-admission-drafts-table__text">
                                    {row.place}
                                </td>
                            </tr>
                        ))}
                    </Table>
                )}
            </Panel>
            <Panel title={r.teachersProgress} place={10}>
                <Table
                    caption={r.teachersProgress}
                    head={[
                        r.teacher,
                        r.state,
                        r.subjectSections,
                        r.signIns,
                        r.lastSignIn,
                    ]}
                >
                    {teachers.map((row) => (
                        <tr key={row.id}>
                            <td className="sis-admission-drafts-table__name">
                                <bdi>{row.name}</bdi>
                            </td>
                            <td className="sis-admission-drafts-table__text">
                                {row.subject_sections > 0
                                    ? r.noMarks
                                    : r.teachesNothing}
                            </td>
                            <td className="sis-admission-drafts-table__num">
                                {row.subject_sections}
                            </td>
                            <td className="sis-admission-drafts-table__num">
                                0
                            </td>
                            <td className="sis-admission-drafts-table__text">
                                {r.never}
                            </td>
                        </tr>
                    ))}
                </Table>
            </Panel>
        </>
    );

    const studentsTab = (
        <Panel title={r.studentsAccess} place={11}>
            <Tiles
                items={[
                    {
                        key: "looked",
                        label: r.looked,
                        value: 0,
                        icon: Eye,
                        hue: 145,
                    },
                    {
                        key: "signed",
                        label: r.signedNotLooked,
                        value: 0,
                        icon: LogIn,
                        hue: 38,
                    },
                    {
                        key: "never",
                        label: r.neverSigned,
                        value: studentTotal,
                        icon: CircleDashed,
                        hue: 355,
                    },
                    {
                        key: "student-logins",
                        label: r.studentSignIns,
                        value: 0,
                        icon: UsersRound,
                        hue: 212,
                    },
                    {
                        key: "teacher-logins",
                        label: r.teacherSignIns,
                        value: 0,
                        icon: UserRound,
                        hue: 275,
                    },
                ]}
            />
            <Hint>{r.noActivity}</Hint>
        </Panel>
    );

    const appealsTab = (
        <Panel title={r.appealsOutcome} place={12}>
            <Tiles
                items={[
                    {
                        key: "accepted",
                        label: r.accepted,
                        value: 0,
                        icon: CheckCircle2,
                        hue: 145,
                    },
                    {
                        key: "waiting",
                        label: r.waiting,
                        value: 0,
                        icon: Hourglass,
                        hue: 38,
                    },
                    {
                        key: "rejected",
                        label: r.rejected,
                        value: 0,
                        icon: XCircle,
                        hue: 355,
                    },
                    {
                        key: "rate",
                        label: r.acceptRate,
                        value: "—",
                        icon: Percent,
                        hue: 212,
                    },
                ]}
            />
            <Hint>{r.noAppeals}</Hint>
        </Panel>
    );

    const marksTab = (
        <Panel title={r.marksDates} place={13}>
            <Hint>{r.noMarksYet}</Hint>
        </Panel>
    );

    const adviceTab = (
        <Panel title={r.toAdministration} place={14}>
            <AdviceItems advice={advice} empty={r.noAdvice} />
        </Panel>
    );

    const panels: Record<Tab, ReactNode> = {
        overview,
        results,
        subjects,
        teachers: teacherTab,
        students: studentsTab,
        appeals: appealsTab,
        marks: marksTab,
        advice: adviceTab,
    };

    return (
        <>
            <Head title={r.title} />
            <div
                ref={scrollRef}
                className={`${sisListPageClass({ enrollments: false, extra: "sis-scroll-y-thin sis-results-progress-page" })} gap-2 px-3 pt-2 pb-1`}
                dir="rtl"
                lang="ar"
            >
                <h1 className="sr-only">{r.title}</h1>

                <section className="flex flex-wrap items-center gap-3 rounded-md border border-[color:var(--sis-powder-blue)] bg-white p-3">
                    <FileChartColumn
                        className="size-5 text-[color:var(--sis-steel)]"
                        aria-hidden
                    />
                    <div className="min-w-0 flex-1">
                        <h2 className="text-lg font-semibold">{r.heading}</h2>
                        <p className="text-sm">
                            {r.published
                                .replace(":count", "0")
                                .replace(
                                    ":total",
                                    String(sections.length),
                                )}{" "}
                            {r.entryClosed} {r.marksNote}
                        </p>
                    </div>
                    <p className="text-xs text-[color:var(--sis-steel)]">
                        {r.asOf.replace(":date", asOf)}
                    </p>
                </section>

                <div
                    role="tablist"
                    aria-label={r.title}
                    className="sis-results-report__tabs print:hidden"
                >
                    {TABS.map((key) => {
                        const Icon = TAB_ICONS[key];

                        return (
                            <button
                                key={key}
                                type="button"
                                role="tab"
                                id={`report-tab-${key}`}
                                aria-selected={tab === key}
                                aria-controls={`report-panel-${key}`}
                                className="sis-results-report__tab"
                                onClick={() => choose(key)}
                            >
                                <Icon className="size-4" aria-hidden />
                                {r.tabs[key]}
                                {key === "advice" && critical > 0 ? (
                                    <span className="sis-results-report__badge">
                                        {critical}
                                    </span>
                                ) : null}
                            </button>
                        );
                    })}
                </div>

                <div
                    role="tabpanel"
                    id={`report-panel-${tab}`}
                    aria-labelledby={`report-tab-${tab}`}
                    className="sis-admission-draft-form sis-admission-sheet sis-student-record-form sis-results-access-form sis-results-progress"
                >
                    {panels[tab]}
                </div>
            </div>
        </>
    );
}

/** A stage's sections, then the stage's own line. */
function OutcomeRows({ stage }: { stage: Stage }) {
    const total = stage.sections.reduce(
        (sum, section) => sum + section.students,
        0,
    );

    return (
        <>
            {stage.sections.map((section) => (
                <OutcomeRow
                    key={section.id}
                    label={`${stage.name} ${section.name}`}
                    students={section.students}
                />
            ))}
            <OutcomeRow label={stage.name} students={total} strong />
        </>
    );
}

/** One line of «النتائج»: the students, the rest empty until marks are read. */
function OutcomeRow({
    label,
    students,
    strong = false,
}: {
    label: string;
    students: number;
    strong?: boolean;
}) {
    return (
        <tr className={strong ? "sis-results-report__total" : undefined}>
            <td className="sis-admission-drafts-table__name">{label}</td>
            <td className="sis-admission-drafts-table__num">{students}</td>
            <td className="sis-admission-drafts-table__num">0</td>
            <td className="sis-admission-drafts-table__num">0</td>
            <td className="sis-admission-drafts-table__num">0</td>
            <td className="sis-admission-drafts-table__num">0</td>
            <td className="sis-admission-drafts-table__num">{students}</td>
            <td className="sis-admission-drafts-table__num">—</td>
            <td className="sis-admission-drafts-table__num">—</td>
            <td className="sis-admission-drafts-table__num">—</td>
            <td className="sis-admission-drafts-table__num">—</td>
            <td className="sis-admission-drafts-table__num">0</td>
        </tr>
    );
}

/** The recommendations by level (urgent, follow up, worth knowing). */
function AdviceItems({ advice, empty }: { advice: Advice[]; empty: string }) {
    const r = t().results.reports;
    const levels: Array<{
        level: Advice["level"];
        label: string;
        icon: LucideIcon;
    }> = [
        { level: "critical", label: r.urgent, icon: AlertOctagon },
        { level: "warning", label: r.followUp, icon: AlertTriangle },
        { level: "info", label: r.worthKnowing, icon: Info },
    ];
    if (advice.length === 0) {
        return <p className="sis-results-access-form__hint">{empty}</p>;
    }

    return (
        <ul className="sis-results-report__advice">
            {advice.map((one, i) => {
                const level = levels.find((row) => row.level === one.level)!;

                return (
                    <li
                        key={i}
                        className="sis-results-report__advice-item"
                        data-level={one.level}
                    >
                        <level.icon
                            className="sis-results-report__advice-icon"
                            aria-hidden
                        />
                        <span>
                            <strong>{level.label}:</strong> {one.text}
                            <span className="sis-results-report__advice-action">
                                {r.recommendation} {one.action}
                            </span>
                        </span>
                    </li>
                );
            })}
        </ul>
    );
}
