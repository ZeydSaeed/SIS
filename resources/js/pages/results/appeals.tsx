import {
    CalendarClock,
    ChartPie,
    MessageCircleQuestion,
    Users,
} from "lucide-react";
import {
    ResultsSettingsPage,
    type SettingDef,
    type SettingGroup,
    type SettingValues,
} from "@/components/results/results-settings";
import AppLayout from "@/layouts/app-layout";
import { t } from "@/i18n";
import type { BreadcrumbItem } from "@/types";

const allowed = (values: SettingValues) => values.enabled === true;

/**
 * «اعتراضات الطلاب» (owner's request, 2026-11-29; the attendance settings layout since 2026-11-30): the cyber_security
 * appeals tab — the appeals at a glance (facts, 0: SIS has no appeals yet), whether students may appeal, who answers,
 * when and who may appeal — the shared settings table + window, with cyber_security's checks (a time or a closing
 * date while appeals are allowed; closing after opening).
 */
export default function ResultsAppeals() {
    const a = t().results.appeals;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        { title: a.title, href: "/results/appeals" },
    ];
    const groups: SettingGroup[] = [
        {
            key: "summary",
            label: a.summary,
            icon: ChartPie,
            tone: "sky",
            statusTone: 0,
        },
        {
            key: "settings",
            label: a.settings,
            icon: MessageCircleQuestion,
            tone: "growth",
            statusTone: 1,
        },
        {
            key: "when",
            label: a.when,
            icon: CalendarClock,
            tone: "amber",
            statusTone: 2,
        },
        {
            key: "who",
            label: a.scope,
            icon: Users,
            tone: "education",
            statusTone: 3,
        },
    ];
    const defs: SettingDef[] = [
        {
            key: "pending",
            group: "summary",
            label: a.pending,
            kind: "info",
            info: "0",
        },
        {
            key: "accepted",
            group: "summary",
            label: a.accepted,
            kind: "info",
            info: "0",
        },
        {
            key: "rejected",
            group: "summary",
            label: a.rejected,
            kind: "info",
            info: "0",
        },
        {
            key: "byTeacher",
            group: "summary",
            label: a.byTeacher,
            kind: "info",
            info: "0",
        },
        {
            key: "byDepartment",
            group: "summary",
            label: a.byDepartment,
            kind: "info",
            info: "0",
        },
        {
            key: "enabled",
            group: "settings",
            label: a.enabled,
            kind: "bool",
            yes: a.allowed,
            no: a.notAllowed,
        },
        {
            key: "answeredBy",
            group: "settings",
            label: a.whoAnswers,
            kind: "list",
            required: true,
            enabledWhen: allowed,
            options: [
                { value: "teacher", label: a.teacher },
                { value: "department", label: a.department },
            ],
        },
        {
            key: "from",
            group: "when",
            label: a.from,
            kind: "date",
            enabledWhen: allowed,
        },
        {
            key: "until",
            group: "when",
            label: a.until,
            kind: "date",
            enabledWhen: allowed,
        },
        {
            key: "days",
            group: "when",
            label: a.days,
            unit: a.days,
            kind: "number",
            min: 0,
            max: 365,
            enabledWhen: allowed,
        },
        {
            key: "hours",
            group: "when",
            label: a.hours,
            unit: a.hours,
            kind: "number",
            min: 0,
            max: 8760,
            enabledWhen: allowed,
        },
        {
            key: "minutes",
            group: "when",
            label: a.minutes,
            unit: a.minutes,
            kind: "number",
            min: 0,
            max: 525600,
            enabledWhen: allowed,
        },
        {
            key: "scope",
            group: "who",
            label: a.scope,
            kind: "list",
            required: true,
            enabledWhen: allowed,
            options: [
                { value: "all", label: a.scopeAll },
                { value: "selected", label: a.scopeSelected },
            ],
        },
        {
            key: "waiting",
            group: "summary",
            label: a.waiting,
            kind: "info",
            info: "0",
        },
    ];
    const validate = (values: SettingValues): Record<string, string> => {
        const found: Record<string, string> = {};
        const minutes =
            Number(values.days || 0) * 1440 +
            Number(values.hours || 0) * 60 +
            Number(values.minutes || 0);
        if (values.enabled === true && values.until === "" && !(minutes > 0)) {
            found.until = a.needTime;
        }
        if (
            values.from !== "" &&
            values.until !== "" &&
            String(values.until) <= String(values.from)
        ) {
            found.until = a.untilAfterFrom;
        }

        return found;
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <ResultsSettingsPage
                title={a.title}
                current="appeals"
                storageKey="appeals"
                groups={groups}
                defs={defs}
                defaults={{
                    enabled: true,
                    answeredBy: "department",
                    from: "",
                    until: "",
                    days: "7",
                    hours: "",
                    minutes: "",
                    scope: "all",
                }}
                validate={validate}
                texts={{
                    saved: a.saved,
                    resetDone: a.resetDone,
                    editAll: a.settings,
                    reset: a.reset,
                }}
                messages={[
                    {
                        key: "results-appeals-note",
                        text: t().results.settingsTable.notStored,
                        tone: "info",
                    },
                ]}
            />
        </AppLayout>
    );
}
