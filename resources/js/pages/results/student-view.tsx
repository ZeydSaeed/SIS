import { Eye, KeyRound, LogIn, MessageCircleQuestion } from "lucide-react";
import {
    ResultsSettingsPage,
    type SettingDef,
    type SettingGroup,
} from "@/components/results/results-settings";
import AppLayout from "@/layouts/app-layout";
import { t } from "@/i18n";
import type { BreadcrumbItem } from "@/types";

/** The parts of the result a student may see, in the cyber_security order (the owner's list, then the rest). */
const OPTIONS = [
    "absences",
    "percentage",
    "total",
    "rank",
    "mark_grade",
    "overall_grade",
    "behaviour",
    "notes",
    "failed_count",
    "exemption",
    "max_mark",
    "teachers",
    "kind",
    "student_status",
] as const;

/** cyber_security's defaults (ResultDisplay): total, average, failed subjects and the «out of» mark are shown. */
const SHOWN = new Set<string>([
    "percentage",
    "total",
    "failed_count",
    "max_mark",
]);

/**
 * «ما يراه الطالب في النتيجة» (owner's request, 2026-11-29; the attendance settings layout since 2026-11-30): the
 * cyber_security students tab — the students' sign-in limits and whether they may sign in, each part of the result
 * as a «يظهر / لا يظهر» setting, and the students' sign-ins and appeals as facts — the shared settings table + window.
 */
export default function ResultsStudentView() {
    const v = t().results.studentView;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        { title: v.title, href: "/results/student-view" },
    ];
    const groups: SettingGroup[] = [
        {
            key: "signin",
            label: v.students,
            icon: KeyRound,
            tone: "education",
            statusTone: 3,
        },
        {
            key: "sees",
            label: v.sees,
            icon: Eye,
            tone: "growth",
            statusTone: 1,
        },
        {
            key: "signins",
            label: v.signIns,
            icon: LogIn,
            tone: "sky",
            statusTone: 0,
        },
        {
            key: "appeals",
            label: v.appeals,
            icon: MessageCircleQuestion,
            tone: "rose",
            statusTone: 5,
        },
    ];
    const defs: SettingDef[] = [
        {
            key: "perMinute",
            group: "signin",
            label: v.perMinute,
            kind: "number",
            min: 1,
            max: 100,
            required: true,
        },
        {
            key: "perHour",
            group: "signin",
            label: v.perHour,
            kind: "number",
            min: 1,
            max: 1000,
            required: true,
        },
        {
            key: "maxLogins",
            group: "signin",
            label: v.maxLogins,
            kind: "number",
            min: 1,
            max: 100000,
        },
        {
            key: "access",
            group: "signin",
            label: v.access,
            kind: "list",
            required: true,
            options: [
                { value: "allowed", label: v.allowed },
                { value: "blocked", label: v.blocked },
            ],
        },
        ...OPTIONS.map((option): SettingDef => ({
            key: option,
            group: "sees",
            label: v.options[option],
            kind: "bool",
            yes: v.shown,
            no: v.hidden,
        })),
        {
            key: "signInsLine",
            group: "signins",
            label: v.signIns,
            kind: "info",
            info: v.signInsLine,
        },
        {
            key: "appealsLine",
            group: "appeals",
            label: v.appealsLine,
            kind: "info",
            info: v.appealsWaiting,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <ResultsSettingsPage
                title={v.title}
                current="students"
                storageKey="student-view"
                groups={groups}
                defs={defs}
                defaults={{
                    perMinute: "5",
                    perHour: "20",
                    maxLogins: "",
                    access: "allowed",
                    ...Object.fromEntries(
                        OPTIONS.map((option) => [option, SHOWN.has(option)]),
                    ),
                }}
                texts={{
                    saved: v.saved,
                    resetDone: v.resetDone,
                    editAll: v.heading,
                    reset: v.reset,
                }}
                messages={[
                    {
                        key: "results-student-view-note",
                        text: t().results.settingsTable.notStored,
                        tone: "info",
                    },
                ]}
            />
        </AppLayout>
    );
}
