import { Eye, Megaphone } from "lucide-react";
import {
    ResultsSettingsPage,
    type SettingDef,
    type SettingGroup,
    type SettingValues,
} from "@/components/results/results-settings";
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

/** cyber_security's defaults: total, average and failed subjects. */
const SHOWN = new Set<string>(["total", "percentage", "failed_count"]);

const readable = (values: SettingValues) => values.access !== "off";

/**
 * «ما يراه المدرسون من نتائج طلابهم» (owner's request, 2026-11-29; the attendance settings layout since 2026-11-30):
 * when teachers may read their students' results, and each part as a «يظهر / لا يظهر» setting (editable unless
 * «أبدًا») — the shared settings table + window.
 */
export default function ResultsTeacherView() {
    const v = t().results.teacherView;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        { title: v.title, href: "/results/teacher-view" },
    ];
    const groups: SettingGroup[] = [
        {
            key: "access",
            label: v.access,
            icon: Megaphone,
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
    ];
    const defs: SettingDef[] = [
        {
            key: "access",
            group: "access",
            label: v.access,
            kind: "list",
            required: true,
            options: [
                { value: "off", label: v.off },
                { value: "published", label: v.published },
                { value: "always", label: v.always },
            ],
        },
        ...OPTIONS.map((option): SettingDef => ({
            key: option,
            group: "sees",
            label: v.options[option],
            kind: "bool",
            yes: v.shown,
            no: v.hidden,
            enabledWhen: readable,
        })),
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <ResultsSettingsPage
                title={v.title}
                current="teacher-view"
                storageKey="teacher-view"
                groups={groups}
                defs={defs}
                defaults={{
                    access: "published",
                    ...Object.fromEntries(
                        OPTIONS.map((option) => [option, SHOWN.has(option)]),
                    ),
                }}
                texts={{
                    saved: v.saved,
                    resetDone: v.resetDone,
                    editAll: v.title,
                    reset: v.reset,
                }}
                messages={[
                    {
                        key: "results-teacher-view-note",
                        text: t().results.settingsTable.notStored,
                        tone: "info",
                    },
                ]}
            />
        </AppLayout>
    );
}
