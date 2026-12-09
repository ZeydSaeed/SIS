import { router } from '@inertiajs/react';
import { useState } from 'react';
import { GradingWindow, gradingPost, markText } from '@/components/grading/grading-chrome';
import { RegistryListField, RegistryTextField } from '@/components/organization/registry-sheet';
import { Button } from '@/components/ui/button';
import { t } from '@/i18n';
import { resolveUiMessage } from '@/lib/resolve-ui-message';

export type DecisionPriority = { kind: 'type' | 'subject'; id: number };
export type DecisionSettings = { budget: string | null; priorities: DecisionPriority[] };
export type DecisionPreview =
    | { error: string }
    | {
          section_id: number;
          students: number;
          helped: number;
          given: number;
          marks: string;
          before: Record<string, number>;
          after: Record<string, number>;
      };

const TYPES = [2, 1, 3, 4];
const MAX_PRIORITIES = 12;
const key = (p: DecisionPriority) => `${p.kind}:${p.id}`;
const parse = (value: string): DecisionPriority => {
    const [kind, id] = value.split(':');

    return { kind: kind === 'subject' ? 'subject' : 'type', id: Number(id) };
};

/**
 * «إضافة درجة القرار» (owner's request, 2026-12-07 — DEC-078): the decision marks of each student (one or more, never
 * above the scheme's cap), the priorities of the subjects (1 … n: a subject type or one subject), a preview that writes
 * nothing, then «توزيع درجات القرار» — which also commits the section's results (the server decides everything).
 */
export function DecisionDistributionWindow({
    yearId,
    sections,
    subjects,
    settings,
    preview,
    defaultSection,
    onClose,
}: {
    yearId: number;
    sections: Array<{ id: number; name: string; class_name: string }>;
    subjects: Array<{ id: number; name: string }>;
    settings: DecisionSettings;
    preview: DecisionPreview | undefined;
    defaultSection: number | null;
    onClose: () => void;
}) {
    const g = t().grading;
    const f = g.final;
    // The section chosen in the side panel, else the first one (the list always shows a choice).
    const [section, setSection] = useState(() => String(defaultSection ?? sections[0]?.id ?? ''));
    const [budget, setBudget] = useState(settings.budget ?? '');
    const [priorities, setPriorities] = useState<string[]>(() => settings.priorities.map(key));

    const options = [
        ...TYPES.map((id) => ({ value: `type:${id}`, label: f.typeOption.replace(':type', g.assignments.parts[id]) })),
        ...subjects.map((s) => ({ value: `subject:${s.id}`, label: f.subjectOption.replace(':name', s.name) })),
    ];
    const label = (value: string) => options.find((o) => o.value === value)?.label ?? '—';
    const sectionOptions = sections.map((s) => ({ value: String(s.id), label: `${s.class_name} — ${s.name}` }));
    // Each priority once: a later duplicate is left out (the server does the same).
    const chosen = priorities.filter((p, i) => priorities.indexOf(p) === i).map(parse);
    const runPreview = () =>
        router.reload({
            only: ['decisionPreview'],
            data: { dp_section: section, dp_budget: budget.trim(), dp_priorities: JSON.stringify(chosen) },
        });
    const shown = preview !== undefined && !('error' in preview) && String(preview.section_id) === section ? preview : null;
    const counts = (prefix: 'b' | 'a', values: Record<string, number>) => (text: string) =>
        [1, 2, 3, 4].reduce((out, v) => out.replace(`:${prefix}${v}`, String(values[v] ?? 0)), text);

    return (
        <GradingWindow
            title={f.addDecision}
            confirmLabel={f.distribute}
            confirmDisabled={section === '' || chosen.length === 0}
            onConfirm={() =>
                gradingPost(
                    '/exams/adjustments/apply',
                    { academic_year_id: yearId, section_id: Number(section), budget: budget.trim() === '' ? null : budget.trim(), priorities: chosen },
                    { onSuccess: onClose },
                )
            }
            onClose={onClose}
            footer={
                <>
                    <Button type="button" variant="outline" disabled={section === ''} onClick={runPreview}>
                        {f.preview}
                    </Button>
                    <Button type="button" variant="outline" disabled={priorities.length >= MAX_PRIORITIES} onClick={() => setPriorities([...priorities, options.find((o) => !priorities.includes(o.value))?.value ?? options[0].value])}>
                        {f.addPriority}
                    </Button>
                    <Button type="button" variant="outline" disabled={priorities.length <= 1} onClick={() => setPriorities(priorities.slice(0, -1))}>
                        {f.removePriority}
                    </Button>
                </>
            }
            sections={[
                {
                    id: 'decision-distribution-main',
                    title: f.distribute,
                    content: (
                        <>
                            <RegistryListField label={g.common.section} editing required value={section} display={sectionOptions.find((o) => o.value === section)?.label ?? '—'} options={sectionOptions} onChange={setSection} />
                            <RegistryTextField label={f.budget} editing dir="ltr" value={budget} onChange={setBudget} />
                            <p className="text-xs">{f.budgetHelp}</p>
                        </>
                    ),
                },
                {
                    id: 'decision-distribution-priorities',
                    title: f.priorities,
                    content: (
                        <>
                            {priorities.map((value, i) => (
                                <RegistryListField
                                    key={`priority-${i}`}
                                    label={f.priority.replace(':n', String(i + 1))}
                                    editing
                                    required
                                    value={value}
                                    display={label(value)}
                                    options={options}
                                    onChange={(v) => setPriorities(priorities.map((p, j) => (j === i ? v : p)))}
                                />
                            ))}
                            <p className="text-xs">{f.rules}</p>
                        </>
                    ),
                },
                {
                    id: 'decision-distribution-preview',
                    title: f.previewTitle,
                    content:
                        preview !== undefined && 'error' in preview ? (
                            <p className="text-xs">{resolveUiMessage(preview.error)}</p>
                        ) : shown !== null ? (
                            <>
                                <p>
                                    {f.previewLine
                                        .replace(':helped', String(shown.helped))
                                        .replace(':students', String(shown.students))
                                        .replace(':given', String(shown.given))
                                        .replace(':marks', markText(shown.marks))}
                                </p>
                                <p className="text-xs">{counts('a', shown.after)(counts('b', shown.before)(f.previewVerdicts))}</p>
                            </>
                        ) : (
                            <p className="text-xs">{f.previewPick}</p>
                        ),
                },
            ]}
        />
    );
}
