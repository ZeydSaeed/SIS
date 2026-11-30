import { CalendarX, Palette, Percent, Sigma } from "lucide-react";
import {
    ResultsSettingsPage,
    type SettingDef,
    type SettingGroup,
    type SettingValues,
} from "@/components/results/results-settings";
import AppLayout from "@/layouts/app-layout";
import { t } from "@/i18n";
import type { BreadcrumbItem } from "@/types";

const BANDS = ["excellent", "very_good", "good", "fair", "pass"] as const;
const TONED = ["fail", "fair", "exempt", "excellent"] as const;
const TONES = ["none", "success", "warning", "info", "danger"] as const;

/**
 * «إعدادات نتائج الطلبة» (owner's request, 2026-11-29; the attendance settings layout since 2026-11-30): the
 * cyber_security result card tab — pass and exemption percentages, the absence flag, the grade bands (each above the
 * next) and the colours of marks — the shared settings table + window. cyber_security's defaults.
 */
export default function ResultsCardSettings() {
    const c = t().results.cardSettings;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().modules.results, href: "/results" },
        { title: c.title, href: "/results/card-settings" },
    ];
    const groups: SettingGroup[] = [
        {
            key: "passing",
            label: c.passing,
            icon: Percent,
            tone: "ok",
            statusTone: 1,
        },
        {
            key: "absences",
            label: c.absences,
            icon: CalendarX,
            tone: "warning",
            statusTone: 5,
        },
        {
            key: "bands",
            label: c.bands,
            icon: Sigma,
            tone: "education",
            statusTone: 3,
        },
        {
            key: "tones",
            label: c.tones,
            icon: Palette,
            tone: "amber",
            statusTone: 2,
        },
    ];
    const defs: SettingDef[] = [
        {
            key: "pass",
            group: "passing",
            label: c.pass,
            unit: "%",
            kind: "number",
            min: 1,
            max: 100,
            required: true,
        },
        {
            key: "exemptSubject",
            group: "passing",
            label: c.exemptSubject,
            unit: "%",
            kind: "number",
            min: 0,
            max: 100,
        },
        {
            key: "exemptOverall",
            group: "passing",
            label: c.exemptOverall,
            unit: "%",
            kind: "number",
            min: 0,
            max: 100,
        },
        {
            key: "absenceFlag",
            group: "absences",
            label: c.absenceFlag,
            kind: "number",
            min: 1,
            max: 50,
        },
        ...BANDS.map((band): SettingDef => ({
            key: `band_${band}`,
            group: "bands",
            label: c.bandNames[band],
            unit: "%",
            kind: "number",
            min: 0,
            max: 100,
            required: true,
        })),
        ...TONED.map((key): SettingDef => ({
            key: `tone_${key}`,
            group: "tones",
            label: c.toneFor[key],
            kind: "list",
            required: true,
            options: TONES.map((tone) => ({
                value: tone,
                label: c.toneNames[tone],
            })),
        })),
    ];
    // cyber_security: each band's lowest percentage above the next one's.
    const validate = (values: SettingValues): Record<string, string> => {
        const found: Record<string, string> = {};
        BANDS.slice(1).forEach((band, i) => {
            if (
                Number(values[`band_${band}`]) >=
                Number(values[`band_${BANDS[i]}`])
            ) {
                found[`band_${band}`] = c.bandsOrder;
            }
        });

        return found;
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <ResultsSettingsPage
                title={c.title}
                current="card"
                storageKey="card-settings"
                groups={groups}
                defs={defs}
                defaults={{
                    pass: "50",
                    exemptSubject: "",
                    exemptOverall: "",
                    absenceFlag: "",
                    band_excellent: "90",
                    band_very_good: "80",
                    band_good: "70",
                    band_fair: "60",
                    band_pass: "50",
                    tone_fail: "danger",
                    tone_fair: "warning",
                    tone_exempt: "success",
                    tone_excellent: "none",
                }}
                validate={validate}
                texts={{
                    saved: c.saved,
                    resetDone: c.resetDone,
                    editAll: c.heading,
                    reset: c.reset,
                }}
                messages={[
                    {
                        key: "results-card-note",
                        text: t().results.settingsTable.notStored,
                        tone: "info",
                    },
                ]}
            />
        </AppLayout>
    );
}
