import { KeyRound, ShieldCheck, Smartphone, Timer } from "lucide-react";
import {
    ResultsSettingsPage,
    type SettingDef,
    type SettingGroup,
    type SettingValues,
} from "@/components/results/results-settings";
import AppLayout from "@/layouts/app-layout";
import { t } from "@/i18n";
import type { BreadcrumbItem } from "@/types";

/** The time limit applies only while marks may change (cyber_security). */
const usesLimit = (values: SettingValues) =>
    values.mode === "edit" || values.mode === "timed";

/**
 * «صلاحيات المدرسين» (owner's request, 2026-11-29; the attendance settings layout since 2026-11-30): the cyber_security
 * teachers tab's settings — sign-in limits, what teachers may do with marks, how long a mark stays changeable and how
 * long a device is remembered — as the shared settings table + window. Kept on the page (not stored yet).
 */
export default function ResultsTeacherAccess() {
    const a = t().results.teacherAccess;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        { title: a.title, href: "/results/teacher-access" },
    ];
    const groups: SettingGroup[] = [
        {
            key: "signin",
            label: a.teachers,
            icon: KeyRound,
            tone: "education",
            statusTone: 3,
        },
        {
            key: "mode",
            label: a.mode,
            icon: ShieldCheck,
            tone: "authority",
            statusTone: 1,
        },
        {
            key: "limit",
            label: a.editTime,
            icon: Timer,
            tone: "amber",
            statusTone: 2,
        },
        {
            key: "device",
            label: a.rememberDays,
            icon: Smartphone,
            tone: "forest",
            statusTone: 5,
        },
    ];
    const defs: SettingDef[] = [
        {
            key: "perMinute",
            group: "signin",
            label: a.perMinute,
            kind: "number",
            min: 1,
            max: 100,
            required: true,
        },
        {
            key: "perHour",
            group: "signin",
            label: a.perHour,
            kind: "number",
            min: 1,
            max: 1000,
            required: true,
        },
        {
            key: "maxLogins",
            group: "signin",
            label: a.maxLogins,
            kind: "number",
            min: 1,
            max: 100000,
        },
        {
            key: "mode",
            group: "mode",
            label: a.mode,
            kind: "list",
            required: true,
            options: [
                { value: "edit", label: a.modeEdit },
                { value: "timed", label: a.modeTimed },
                { value: "view_only", label: a.modeViewOnly },
                { value: "blocked", label: a.modeBlocked },
            ],
        },
        {
            key: "days",
            group: "limit",
            label: a.days,
            unit: a.days,
            kind: "number",
            min: 0,
            max: 365,
            enabledWhen: usesLimit,
        },
        {
            key: "hours",
            group: "limit",
            label: a.hours,
            unit: a.hours,
            kind: "number",
            min: 0,
            max: 8760,
            enabledWhen: usesLimit,
        },
        {
            key: "minutes",
            group: "limit",
            label: a.minutes,
            unit: a.minutes,
            kind: "number",
            min: 0,
            max: 525600,
            enabledWhen: usesLimit,
        },
        {
            key: "until",
            group: "limit",
            label: a.until,
            kind: "date",
            enabledWhen: usesLimit,
        },
        {
            key: "rememberDays",
            group: "device",
            label: a.rememberDays,
            unit: a.days,
            kind: "number",
            min: 0,
            max: 365,
            required: true,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <ResultsSettingsPage
                title={a.title}
                current="teachers"
                storageKey="teacher-access"
                groups={groups}
                defs={defs}
                defaults={{
                    perMinute: "5",
                    perHour: "20",
                    maxLogins: "",
                    mode: "edit",
                    days: "",
                    hours: "",
                    minutes: "",
                    until: "",
                    rememberDays: "30",
                }}
                texts={{
                    saved: a.saved,
                    resetDone: a.resetDone,
                    editAll: a.heading,
                    reset: a.reset,
                }}
                messages={[
                    {
                        key: "results-teacher-access-note",
                        text: t().results.settingsTable.notStored,
                        tone: "info",
                    },
                ]}
            />
        </AppLayout>
    );
}
