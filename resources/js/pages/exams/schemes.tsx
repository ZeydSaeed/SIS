import {
    ArrowDown,
    ArrowUp,
    BookmarkPlus,
    Eye,
    FolderOpen,
    LayoutGrid,
    Library,
    Pencil,
    PencilLine,
    Plus,
    Power,
    PowerOff,
    Save,
    Trash2,
    X,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import {
    AttendanceTable,
    AttendanceWindow,
    useAttendanceHomeFilters,
    useAttendanceMessages,
    useAttendanceSelection,
    useRowViewer,
    useYearFilterSpec,
    visitWith,
    WindowFact,
    type AttendanceColumn,
} from '@/components/attendance/attendance-chrome';
import { GradingPage, gradingPost, useGradingAbility, useGradingRibbon } from '@/components/grading/grading-chrome';
import { RegistryListField, RegistryTextField } from '@/components/organization/registry-sheet';
import { ResultsCellInput } from '@/components/results/results-chrome';
import { usePageError } from '@/components/sis/page-error-context';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import { SisMultiSelect } from '@/components/sis/sis-multi-select';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/i18n';
import { resolveUiMessage } from '@/lib/resolve-ui-message';
import type { BreadcrumbItem } from '@/types';

type Scheme = {
    id: number;
    code: string;
    name: string;
    status: number;
    version_no: number;
    effective_from: string | null;
    items: number;
    exams: number;
    scopes: number;
    updated_at: string;
    pass_score: string | null;
    decimals: number;
    max_failed_subjects: number | null;
    decision_cap: string | null;
    scheme_type: string | null;
};
type Item = {
    id: number;
    parent_id: number | null;
    depth: number;
    children: number;
    kind: number;
    title: string;
    term_id: number | null;
    effective_term_id: number | null;
    delivery_mode: number | null;
    aggregation: number | null;
    max_score: string | null;
    weight: string | null;
    title_en: string | null;
    pass_score: string | null;
    is_required: boolean;
    component_type: number | null;
};
type Scope = { branch_id: number | null; department_id: number | null; class_id: number | null; section_id: number | null; subject_id: number | null };
type Detail = {
    plan: { id: number; code: string; name: string; status: number; version_no: number; effective_from: string | null; pass_score: string | null; decimals: number; max_failed_subjects: number | null; decision_cap: string | null; scheme_type: string | null };
    items: Item[];
    scopes: Scope[];
    issues: Array<{ code: string; item_id: number | null; params: Record<string, string> }>;
};
type Option = { id: number; name: string };
type Lookups = { branches: Option[]; departments: Array<Option & { branch_id: number | null }>; classes: Option[]; sections: Array<Option & { class_id: number; class_name: string }>; subjects: Option[] };
type Template = { id: number; name: string; description: string | null; version: number; nodes: number; periods: number; updated_at: string };
type Props = {
    yearId: number;
    filters: { status: number | null };
    list: { rows: Scheme[]; counts: Record<string, number>; copy_sources: Array<{ id: number; code: string; name: string }> };
    templates: Template[];
    detail: Detail | null;
    terms: Array<{ id: number; name: string; order: number }>;
    lookups: Lookups;
};
type ScopeKind = 'school' | 'branch' | 'department' | 'class' | 'section' | 'subject';
type ScopeForm = { kind: ScopeKind; values: string[] };
type SchemeForm = {
    id: number | null;
    code: string;
    name: string;
    source: string;
    copy: string;
    units: string;
    unitsOther: string;
    type: string;
    typeOther: string;
    scope: ScopeForm;
    pass: string;
    decimals: string;
    cap: string;
    failed: string;
};
type ItemForm = { mode: 'add' | 'edit'; id: number | null; parent_id: number | null; kind: string; title: string; title_en: string; max: string; weight: string; pass: string; aggregation: string; delivery: string; component: string; term: string; required: boolean };

const KIND_CHILDREN: Record<number, number[]> = { 0: [1, 2], 1: [1, 2], 2: [3], 3: [4], 4: [] };
const UNIT_CHOICES = ['1', '2', '3', '4', '5', '6', '7', '8'];
const SCOPE_FIELD: Record<Exclude<ScopeKind, 'school'>, keyof Scope> = { branch: 'branch_id', department: 'department_id', class: 'class_id', section: 'section_id', subject: 'subject_id' };
const STATUS_TONE: Record<number, number> = { 1: 4, 2: 1, 3: 4 };

/** «مخططات الدرجات» — one page (owner's request, 2026-12-04): the schemes, each opened in its window over the list. */
export default function GradingSchemes(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t().grading.title, href: '/exams' },
        { title: t().grading.schemes.title, href: '/exams/schemes' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <SchemesContent {...props} />
        </AppLayout>
    );
}

function SchemesContent({ yearId, filters, list, templates, detail, terms, lookups }: Props) {
    const g = t().grading;
    const sc = g.schemes;
    const { showInfo } = usePageError();
    const canConfigure = useGradingAbility('configure');
    const typeNames = [1, 2, 3, 4, 5].map((m) => g.deliveryMode[m]);

    // ── forms ────────────────────────────────────────────────────────────────────────────────────────────────────
    const blank = (): SchemeForm => ({ id: null, code: '', name: '', source: 'template', copy: '', units: '2', unitsOther: '', type: g.deliveryMode[1], typeOther: '', scope: { kind: 'school', values: [] }, pass: '50', decimals: '2', cap: '', failed: '' });
    const [form, setForm] = useState<SchemeForm | null>(() => (typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('new') === '1' ? blank() : null));
    const [deleting, setDeleting] = useState<Scheme[] | null>(null);
    const [saving, setSaving] = useState<{ id: number; name: string; target: string; title: string; description: string } | null>(null);
    const [managing, setManaging] = useState(false);
    const [renaming, setRenaming] = useState<{ template: Template; name: string; description: string } | null>(null);
    const [editMode, setEditMode] = useState(false);

    const open = (row: Scheme, edit = false) => {
        setEditMode(edit);
        visitWith('/exams/schemes', { academic_year_id: yearId, status: filters.status, scheme: row.id });
    };
    const closeDetail = () => visitWith('/exams/schemes', { academic_year_id: yearId, status: filters.status });

    const scopeOf = (scopes: Scope[]): ScopeForm => {
        if (scopes.length === 0 || scopes.every((s) => Object.values(s).every((v) => v === null))) {
            return { kind: 'school', values: [] };
        }
        const kind = (Object.keys(SCOPE_FIELD) as Array<Exclude<ScopeKind, 'school'>>).find((k) => scopes.every((s) => s[SCOPE_FIELD[k]] !== null)) ?? 'branch';

        return { kind, values: scopes.map((s) => String(s[SCOPE_FIELD[kind]])) };
    };
    const startModify = (row: Scheme, scopes: Scope[] = []) => {
        if (row.status === 2) {
            showInfo(sc.editInactiveOnly);

            return;
        }
        const listed = row.scheme_type !== null && typeNames.includes(row.scheme_type);
        setForm({
            id: row.id, code: row.code, name: row.name, source: '', copy: '', units: '2', unitsOther: '',
            type: row.scheme_type === null ? '' : listed ? row.scheme_type : 'other', typeOther: listed ? '' : (row.scheme_type ?? ''),
            scope: scopeOf(scopes), pass: row.pass_score ?? '', decimals: String(row.decimals), cap: row.decision_cap ?? '', failed: row.max_failed_subjects === null ? '' : String(row.max_failed_subjects),
        });
    };
    const scopeRows = (s: ScopeForm): Scope[] => {
        const none: Scope = { branch_id: null, department_id: null, class_id: null, section_id: null, subject_id: null };
        if (s.kind === 'school') {
            return [none];
        }
        const field = SCOPE_FIELD[s.kind];
        const all = scopeOptions(s.kind).map((o) => o.value);
        const chosen = s.values.length === 0 ? all : s.values;
        if (s.kind === 'section') {
            return chosen.map((v) => ({ ...none, section_id: Number(v), class_id: lookups.sections.find((x) => String(x.id) === v)?.class_id ?? null }));
        }

        return chosen.map((v) => ({ ...none, [field]: Number(v) }));
    };
    const scopeOptions = (kind: ScopeKind): Array<{ value: string; label: string }> =>
        kind === 'branch' ? lookups.branches.map((x) => ({ value: String(x.id), label: x.name }))
            : kind === 'department' ? lookups.departments.map((x) => ({ value: String(x.id), label: x.name }))
                : kind === 'class' ? lookups.classes.map((x) => ({ value: String(x.id), label: x.name }))
                    : kind === 'section' ? lookups.sections.map((x) => ({ value: String(x.id), label: `${x.class_name} — ${x.name}` }))
                        : kind === 'subject' ? lookups.subjects.map((x) => ({ value: String(x.id), label: x.name }))
                            : [];
    const typeValue = (f: SchemeForm) => (f.type === 'other' ? f.typeOther.trim() : f.type);
    const submit = () => {
        if (form === null) {
            return;
        }
        const scopes = scopeRows(form.scope);
        if (form.id === null) {
            const saved = form.source.startsWith('saved:');
            const units = form.units === 'other' ? Number(form.unitsOther) : Number(form.units);
            const typeIndex = typeNames.indexOf(form.type);
            gradingPost('/exams/schemes', {
                academic_year_id: yearId,
                code: form.code.trim(),
                name: form.name.trim(),
                source: saved ? 'saved' : form.source,
                template_id: saved ? Number(form.source.slice(6)) : null,
                copy_from_plan_id: form.source === 'copy' ? Number(form.copy) : null,
                months_per_term: Math.max(1, Math.min(12, units || 1)),
                delivery_mode: typeIndex >= 0 ? typeIndex + 1 : 6,
                scheme_type: typeValue(form) || null,
                scopes,
            }, { onSuccess: () => setForm(null) });

            return;
        }
        const base = `/exams/schemes/${form.id}`;
        const id = form.id;
        gradingPost(`${base}/rename`, { name: form.name.trim(), scheme_type: typeValue(form) || null }, {
            onSuccess: () =>
                gradingPost(`${base}/settings`, { pass: form.pass.trim() || null, decimals: Number(form.decimals), max_failed_subjects: form.failed.trim() === '' ? null : Number(form.failed), decision_cap: form.cap.trim() || null }, {
                    onSuccess: () => gradingPost(`/exams/schemes/${id}/scopes`, { scopes }, { onSuccess: () => setForm(null) }),
                }),
        });
    };

    // ── list ─────────────────────────────────────────────────────────────────────────────────────────────────────
    const selection = useAttendanceSelection(list.rows, (row) => row.id, 'grading-schemes');
    const one = selection.targets.length === 1 ? selection.targets[0] : null;
    const columns: AttendanceColumn<Scheme>[] = [
        { id: 'name', header: sc.name, kind: 'name', cell: (row) => row.name },
        { id: 'code', header: sc.code, kind: 'num', cell: (row) => <span dir="ltr">{row.code}</span>, text: (row) => row.code },
        { id: 'type', header: sc.schemeType, kind: 'text', cell: (row) => row.scheme_type ?? '—' },
        { id: 'status', header: g.common.status, kind: 'status', tone: (row) => STATUS_TONE[row.status] ?? 4, cell: (row) => g.schemeStatus[row.status] },
        { id: 'periods', header: sc.periods, kind: 'num', cell: (row) => <span dir="ltr">{row.exams}</span>, sort: (row) => row.exams },
        { id: 'items', header: sc.items, kind: 'num', cell: (row) => <span dir="ltr">{row.items}</span>, sort: (row) => row.items },
        { id: 'scopes', header: sc.scopes, kind: 'num', cell: (row) => <span dir="ltr">{row.scopes}</span>, sort: (row) => row.scopes },
        { id: 'pass', header: sc.passScore, kind: 'num', cell: (row) => <span dir="ltr">{row.pass_score ?? '—'}</span> },
        { id: 'from', header: sc.effective, kind: 'text', cell: (row) => <span dir="ltr">{row.status === 2 ? (row.effective_from ?? '—') : '—'}</span>, text: (row) => row.effective_from ?? '' },
    ];
    const viewer = useRowViewer(columns, (row) => row.name);
    const activeOf = (rows: Scheme[]) => rows.filter((r) => r.status === 2);
    const inactiveOf = (rows: Scheme[]) => rows.filter((r) => r.status !== 2);
    const sequential = (urls: string[], done: () => void) => {
        const next = (i: number) => (i < urls.length ? gradingPost(urls[i], {}, { onSuccess: () => next(i + 1) }) : done());
        next(0);
    };
    const counts = { active: list.counts.active ?? 0, inactive: (list.counts.draft ?? 0) + (list.counts.retired ?? 0) };

    const edit = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: 'grading-schemes-picked',
                label: sc.selected,
                commands: [
                    { id: 'schemes-view', label: g.common.view, icon: Eye, iconTone: 'sky', disabled: one === null, onSelect: () => one && open(one) },
                    { id: 'schemes-edit', label: sc.editScheme, icon: Pencil, iconTone: 'ok', title: sc.editSchemeTitle, disabled: one === null, onSelect: () => one && open(one, true) },
                    { id: 'schemes-modify', label: sc.modifyScheme, icon: PencilLine, iconTone: 'education', title: sc.modifySchemeTitle, disabled: one === null || !canConfigure, onSelect: () => one && startModify(one) },
                    { id: 'schemes-delete', label: sc.deleteScheme, icon: Trash2, iconTone: 'danger', tone: 'delete', title: sc.deleteInactive, count: inactiveOf(selection.targets).length || undefined, disabled: inactiveOf(selection.targets).length === 0 || !canConfigure, onSelect: () => setDeleting(inactiveOf(selection.targets)) },
                ],
            },
            {
                id: 'grading-schemes-state',
                label: sc.activationGroup,
                commands: [
                    { id: 'schemes-activate', label: sc.activate, icon: Power, iconTone: 'ok', title: sc.activateTitle, count: inactiveOf(selection.targets).length || undefined, disabled: inactiveOf(selection.targets).length === 0 || !canConfigure, onSelect: () => sequential(inactiveOf(selection.targets).map((r) => `/exams/schemes/${r.id}/activate`), () => selection.clear()) },
                    { id: 'schemes-deactivate', label: sc.deactivate, icon: PowerOff, iconTone: 'warning', title: sc.deactivateTitle, count: activeOf(selection.targets).length || undefined, disabled: activeOf(selection.targets).length === 0 || !canConfigure, onSelect: () => sequential(activeOf(selection.targets).map((r) => `/exams/schemes/${r.id}/retire`), () => selection.clear()) },
                ],
            },
            {
                id: 'grading-schemes-scheme',
                label: sc.schemeGroup,
                commands: [
                    { id: 'schemes-new', label: sc.new, icon: Plus, iconTone: 'ok', disabled: !canConfigure, onSelect: () => setForm(blank()) },
                    { id: 'schemes-save-template', label: sc.saveTemplate, icon: BookmarkPlus, iconTone: 'authority', title: sc.saveTemplateTitle, disabled: one === null || !canConfigure, onSelect: () => one && setSaving({ id: one.id, name: one.name, target: '', title: one.name, description: '' }) },
                    { id: 'schemes-templates', label: sc.templates, icon: Library, iconTone: 'growth', count: templates.length || undefined, title: sc.templateHelp, onSelect: () => setManaging(true) },
                ],
            },
            {
                id: 'grading-schemes-filter',
                label: g.common.status,
                commands: [
                    { id: 'schemes-all', label: g.common.allStatuses, icon: LayoutGrid, iconTone: 'sky', count: list.rows.length, pressed: filters.status === null, onSelect: () => visitWith('/exams/schemes', { academic_year_id: yearId }) },
                    { id: 'schemes-active', label: g.schemeStatus[2], icon: Power, iconTone: 'ok', count: counts.active, pressed: filters.status === 2, onSelect: () => visitWith('/exams/schemes', { academic_year_id: yearId, status: 2 }) },
                    { id: 'schemes-inactive', label: g.schemeStatus[1], icon: PowerOff, iconTone: 'steel', count: counts.inactive, pressed: filters.status === 1, onSelect: () => visitWith('/exams/schemes', { academic_year_id: yearId, status: 1 }) },
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets, filters, list, templates, canConfigure],
    );
    useGradingRibbon('schemes', {
        edit,
        add: canConfigure
            ? [
                  { id: 'grading-schemes-add', label: sc.new, icon: Plus, iconTone: 'ok', onSelect: () => setForm(blank()) },
                  { id: 'grading-schemes-add-template', label: sc.templates, icon: Library, iconTone: 'growth', onSelect: () => setManaging(true) },
              ]
            : [],
    });
    const yearSpec = useYearFilterSpec(yearId, (year) => visitWith('/exams/schemes', { academic_year_id: year }));
    useAttendanceHomeFilters([yearSpec], null, [yearId, yearSpec.options.length]);

    // ── «القالب» choices: three built-in, then the school's own templates ────────────────────────────────────────
    const sources = [
        { value: 'template', label: sc.template },
        { value: 'blank', label: sc.blank },
        { value: 'copy', label: sc.copy },
        ...templates.map((tp) => ({ value: `saved:${tp.id}`, label: `${tp.name} (${sc.periodsCount}: ${tp.periods})` })),
    ];
    const copyOptions = list.copy_sources.map((p) => ({ value: String(p.id), label: `${p.name} (${p.code})` }));
    const shown = (opts: Array<{ value: string; label: string }>, v: string) => opts.find((o) => o.value === v)?.label ?? '—';
    const multi = { className: 'sis-admission-sheet-list-select', triggerClassName: 'sis-admission-sheet__control sis-admission-draft-select', menuClassName: 'sis-admission-sheet-list-select__menu' };
    const templateColumns: AttendanceColumn<Template>[] = [
        { id: 'name', header: sc.templateName, kind: 'name', cell: (row) => row.name },
        { id: 'periods', header: sc.periodsCount, kind: 'num', cell: (row) => <span dir="ltr">{row.periods}</span> },
        { id: 'nodes', header: sc.itemsCount, kind: 'num', cell: (row) => <span dir="ltr">{row.nodes}</span> },
        { id: 'version', header: g.common.version, kind: 'num', cell: (row) => <span dir="ltr">{row.version}</span> },
        { id: 'description', header: sc.templateDescription, kind: 'text', cell: (row) => row.description ?? '—' },
    ];
    const templateSelection = useAttendanceSelection(templates, (row) => row.id, 'grading-scheme-templates');
    const kinds: ScopeKind[] = ['school', 'branch', 'department', 'class', 'section', 'subject'];

    return (
        <GradingPage title={sc.title} current="schemes">
            <AttendanceTable caption={sc.title} storageKey="grading-schemes" rows={list.rows} rowKey={(row) => row.id} columns={columns} emptyText={sc.empty} selection={selection} onOpen={(row) => open(row)} />
            {viewer.element}

            {detail !== null ? (
                <SchemeWindow
                    detail={detail}
                    terms={terms}
                    editMode={editMode}
                    setEditMode={setEditMode}
                    canConfigure={canConfigure}
                    onClose={closeDetail}
                    onModify={() => {
                        const row = list.rows.find((r) => r.id === detail.plan.id);
                        if (row) {
                            startModify(row, detail.scopes);
                        }
                    }}
                />
            ) : null}

            {form !== null ? (
                <AttendanceWindow
                    title={form.id === null ? sc.new : `${sc.modifyScheme} — ${form.name}`}
                    columns={2}
                    confirmLabel={form.id === null ? sc.new : g.common.save}
                    confirmDisabled={form.name.trim() === '' || form.code.trim() === '' || (form.source === 'copy' && form.copy === '') || (form.units === 'other' && !(Number(form.unitsOther) >= 1 && Number(form.unitsOther) <= 12)) || (form.type === 'other' && form.typeOther.trim() === '')}
                    onConfirm={submit}
                    onClose={() => setForm(null)}
                    footer={
                        canConfigure && form.id === null ? (
                            <Button type="button" variant="outline" onClick={() => setManaging(true)}>
                                {sc.templates}
                            </Button>
                        ) : undefined
                    }
                    sections={[
                        {
                            id: 'grading-scheme-form-main',
                            title: sc.data,
                            content: (
                                <>
                                    <RegistryTextField label={sc.name} editing required value={form.name} onChange={(v) => setForm({ ...form, name: v })} />
                                    {form.id === null ? <RegistryTextField label={sc.code} editing required dir="ltr" value={form.code} onChange={(v) => setForm({ ...form, code: v })} /> : <RegistryTextField label={sc.code} editing={false} dir="ltr" value={form.code} onChange={() => undefined} />}
                                    {form.id === null ? (
                                        <RegistryListField label={sc.templateLabel} editing required value={form.source} display={shown(sources, form.source)} options={sources} onChange={(v) => setForm({ ...form, source: v })} />
                                    ) : null}
                                    {form.id === null && form.source === 'copy' ? (
                                        <RegistryListField label={sc.copyFrom} editing required value={form.copy} display={shown(copyOptions, form.copy)} options={copyOptions} onChange={(v) => setForm({ ...form, copy: v })} />
                                    ) : null}
                                    {form.id === null && form.source === 'template' ? (
                                        <>
                                            <RegistryListField
                                                label={sc.units}
                                                editing
                                                value={form.units}
                                                display={form.units === 'other' ? sc.other : form.units}
                                                options={[...UNIT_CHOICES.map((m) => ({ value: m, label: m })), { value: 'other', label: sc.other }]}
                                                onChange={(v) => setForm({ ...form, units: v })}
                                            />
                                            {form.units === 'other' ? <RegistryTextField label={sc.unitsOther} editing required dir="ltr" type="number" value={form.unitsOther} onChange={(v) => setForm({ ...form, unitsOther: v })} /> : null}
                                        </>
                                    ) : null}
                                    <RegistryListField
                                        label={sc.schemeType}
                                        editing
                                        value={form.type}
                                        display={form.type === 'other' ? sc.other : form.type || '—'}
                                        options={[...typeNames.map((n) => ({ value: n, label: n })), { value: 'other', label: sc.other }]}
                                        onChange={(v) => setForm({ ...form, type: v })}
                                    />
                                    {form.type === 'other' ? <RegistryTextField label={sc.schemeTypeOther} editing required value={form.typeOther} onChange={(v) => setForm({ ...form, typeOther: v })} /> : null}
                                </>
                            ),
                        },
                        {
                            id: 'grading-scheme-form-scope',
                            title: sc.scopeKind,
                            content: (
                                <>
                                    <RegistryListField
                                        label={sc.scopeKind}
                                        editing
                                        required
                                        value={form.scope.kind}
                                        display={sc.scopeKinds[form.scope.kind]}
                                        options={kinds.map((k) => ({ value: k, label: sc.scopeKinds[k] }))}
                                        onChange={(v) => setForm({ ...form, scope: { kind: v as ScopeKind, values: [] } })}
                                    />
                                    {form.scope.kind !== 'school' ? (
                                        <label className="flex min-w-0 flex-col gap-1">
                                            <span className="sis-admission-sheet__label">{sc.scopeValues}</span>
                                            <SisMultiSelect values={form.scope.values} options={scopeOptions(form.scope.kind)} allLabel={sc.scopeAllOf} ariaLabel={sc.scopeValues} wrapChosen onChange={(values) => setForm({ ...form, scope: { ...form.scope, values } })} {...multi} />
                                        </label>
                                    ) : null}
                                </>
                            ),
                        },
                        ...(form.id !== null
                            ? [
                                  {
                                      id: 'grading-scheme-form-settings',
                                      title: sc.settings,
                                      content: (
                                          <>
                                              <RegistryTextField label={`${sc.passScore} — ${sc.passHint}`} editing dir="ltr" value={form.pass} onChange={(v) => setForm({ ...form, pass: v })} />
                                              <RegistryListField label={sc.decimals} editing value={form.decimals} display={form.decimals} options={['0', '1', '2', '3', '4'].map((x) => ({ value: x, label: x }))} onChange={(v) => setForm({ ...form, decimals: v })} />
                                              <RegistryTextField label={sc.decisionCap} editing dir="ltr" value={form.cap} onChange={(v) => setForm({ ...form, cap: v })} />
                                              <RegistryTextField label={sc.maxFailed} editing dir="ltr" value={form.failed} onChange={(v) => setForm({ ...form, failed: v })} />
                                          </>
                                      ),
                                  },
                              ]
                            : []),
                    ]}
                />
            ) : null}

            {deleting !== null ? (
                <AttendanceWindow
                    title={`${sc.deleteConfirm} (${deleting.length})`}
                    wide
                    danger
                    confirmLabel={sc.deleteScheme}
                    onConfirm={() => gradingPost('/exams/schemes/delete', { ids: deleting.map((row) => row.id) }, { onSuccess: () => { setDeleting(null); selection.clear(); } })}
                    onClose={() => setDeleting(null)}
                    sections={[{ id: 'grading-schemes-delete', title: sc.deleteInactive, plain: true, content: <AttendanceTable caption={sc.deleteConfirm} storageKey="grading-schemes-delete" rows={deleting} rowKey={(row) => row.id} columns={columns.slice(0, 4)} emptyText="—" fit={false} pageSize={100} /> }]}
                />
            ) : null}

            {saving !== null ? (
                <AttendanceWindow
                    title={`${sc.saveTemplate} — ${saving.name}`}
                    columns={2}
                    confirmLabel={sc.saveTemplate}
                    confirmDisabled={saving.title.trim() === ''}
                    onConfirm={() => gradingPost('/exams/schemes/templates', { plan_id: saving.id, template_id: saving.target === '' ? null : Number(saving.target), name: saving.title.trim(), description: saving.description.trim() || null }, { onSuccess: () => setSaving(null) })}
                    onClose={() => setSaving(null)}
                    sections={[
                        {
                            id: 'grading-scheme-save-template',
                            title: sc.templateHelp,
                            content: (
                                <>
                                    <RegistryListField
                                        label={sc.templateTarget}
                                        editing
                                        value={saving.target}
                                        display={saving.target === '' ? sc.newTemplate : (templates.find((tp) => String(tp.id) === saving.target)?.name ?? '—')}
                                        options={[{ value: '', label: sc.newTemplate }, ...templates.map((tp) => ({ value: String(tp.id), label: tp.name }))]}
                                        onChange={(v) => setSaving({ ...saving, target: v, title: v === '' ? saving.title : (templates.find((tp) => String(tp.id) === v)?.name ?? saving.title) })}
                                    />
                                    <RegistryTextField label={sc.templateName} editing required value={saving.title} onChange={(v) => setSaving({ ...saving, title: v })} />
                                    <RegistryTextField label={sc.templateDescription} editing value={saving.description} onChange={(v) => setSaving({ ...saving, description: v })} />
                                </>
                            ),
                        },
                    ]}
                />
            ) : null}

            {managing ? (
                <AttendanceWindow
                    title={sc.templatesTitle}
                    wide
                    onClose={() => setManaging(false)}
                    footer={
                        canConfigure ? (
                            <>
                                <Button type="button" variant="outline" disabled={templateSelection.targets.length !== 1} onClick={() => { const tp = templateSelection.targets[0]; if (tp) { setRenaming({ template: tp, name: tp.name, description: tp.description ?? '' }); } }}>
                                    {sc.templateRename}
                                </Button>
                                <Button type="button" variant="outline" disabled={templateSelection.targets.length === 0} onClick={() => gradingPost('/exams/schemes/templates/delete', { ids: templateSelection.targets.map((tp) => tp.id) }, { onSuccess: () => templateSelection.clear() })}>
                                    {sc.templateDelete}
                                </Button>
                            </>
                        ) : undefined
                    }
                    sections={[{ id: 'grading-scheme-templates', title: `${sc.builtIn}: ${sc.template} · ${sc.blank} · ${sc.copy} — ${sc.templateHelp}`, plain: true, content: <AttendanceTable caption={sc.templatesTitle} storageKey="grading-scheme-templates" rows={templates} rowKey={(row) => row.id} columns={templateColumns} emptyText={sc.templatesEmpty} selection={templateSelection} fit={false} pageSize={50} /> }]}
                />
            ) : null}

            {renaming !== null ? (
                <AttendanceWindow
                    title={sc.templateRename}
                    columns={2}
                    confirmLabel={g.common.save}
                    confirmDisabled={renaming.name.trim() === ''}
                    onConfirm={() => gradingPost('/exams/schemes/templates', { template_id: renaming.template.id, name: renaming.name.trim(), description: renaming.description.trim() || null }, { onSuccess: () => setRenaming(null) })}
                    onClose={() => setRenaming(null)}
                    sections={[
                        {
                            id: 'grading-template-rename',
                            title: sc.templateRename,
                            content: (
                                <>
                                    <RegistryTextField label={sc.templateName} editing required value={renaming.name} onChange={(v) => setRenaming({ ...renaming, name: v })} />
                                    <RegistryTextField label={sc.templateDescription} editing value={renaming.description} onChange={(v) => setRenaming({ ...renaming, description: v })} />
                                </>
                            ),
                        },
                    ]}
                />
            ) : null}
        </GradingPage>
    );
}

/**
 * The scheme's window: «عرض البنية» lays the scheme out as it is calculated — one block per calculated item (its
 * parts, then its result), innermost first — and «تحرير البنود» edits the items in place (inactive schemes only).
 */
function SchemeWindow({
    detail,
    terms,
    editMode,
    setEditMode,
    canConfigure,
    onClose,
    onModify,
}: {
    detail: Detail;
    terms: Array<{ id: number; name: string }>;
    editMode: boolean;
    setEditMode: (v: boolean) => void;
    canConfigure: boolean;
    onClose: () => void;
    onModify: () => void;
}) {
    const g = t().grading;
    const sc = g.schemes;
    const e = t().results.editing;
    const { showInfo } = usePageError();
    const { plan, items, scopes, issues } = detail;
    const editable = plan.status !== 2 && canConfigure;
    const base = `/exams/schemes/${plan.id}`;
    const termName = (id: number | null) => terms.find((x) => x.id === id)?.name ?? '—';
    const [itemForm, setItemForm] = useState<ItemForm | null>(null);
    const [inline, setInline] = useState<Record<number, { title: string; max: string; weight: string; pass: string }> | null>(null);
    const [removing, setRemoving] = useState<Item[] | null>(null);
    const selection = useAttendanceSelection(items, (row) => row.id, `grading-scheme-items-${plan.id}`);
    const selected = selection.targets.length === 1 ? selection.targets[0] : null;

    // ── «عرض البنية»: one block per calculated item, innermost first ─────────────────────────────────────────────
    const childrenOf = (id: number | null) => items.filter((i) => i.parent_id === id);
    const blocks: Item[] = [];
    const walk = (id: number | null) => {
        for (const item of childrenOf(id)) {
            walk(item.id);
            if (item.children > 0) {
                blocks.push(item);
            }
        }
    };
    walk(null);
    const role = (i: Item) => (i.kind === 1 ? `${sc.computed} — ${i.aggregation ? g.aggregation[i.aggregation] : ''}` : `${g.itemKind[i.kind]}${i.children === 0 ? ` · ${sc.entered}` : ''}`);
    const blockColumns: AttendanceColumn<Item>[] = [
        { id: 'title', header: sc.itemTitle, kind: 'name', cell: (row) => row.title, sort: false },
        { id: 'role', header: sc.kind, kind: 'text', cell: role, sort: false },
        { id: 'max', header: sc.maxScore, kind: 'num', cell: (row) => <span dir="ltr">{row.max_score ?? '—'}</span>, sort: false },
        { id: 'weight', header: sc.weightLabel, kind: 'num', cell: (row) => <span dir="ltr">{row.weight ?? '—'}</span>, sort: false },
        { id: 'pass', header: sc.passLabel, kind: 'num', cell: (row) => <span dir="ltr">{row.pass_score ?? '—'}</span>, sort: false },
        { id: 'component', header: sc.component, kind: 'text', cell: (row) => (row.component_type ? g.componentType[row.component_type] : '—'), sort: false },
        { id: 'term', header: sc.term, kind: 'text', cell: (row) => termName(row.effective_term_id), sort: false },
        { id: 'required', header: sc.requiredLabel, kind: 'status', tone: (row) => (row.is_required ? 1 : 0), cell: (row) => (row.is_required ? g.gradebook.required : g.gradebook.optional), sort: false },
    ];
    const formula = (b: Item) => {
        const parts = childrenOf(b.id).map((c) => (c.weight && b.aggregation === 3 ? `${c.title} × ${c.weight}%` : c.title));
        const glue = b.aggregation === 2 || b.kind !== 1 ? ' + ' : b.aggregation === 3 ? ' + ' : ' ، ';
        const head = b.kind !== 1 ? '' : b.aggregation === 1 ? `${g.aggregation[1]} (` : b.aggregation === 3 ? `${g.aggregation[3]} (` : '';

        return `${b.title} = ${head}${parts.join(glue)}${head ? ')' : ''}`;
    };
    const scopeText = scopes.length === 0 ? sc.noScope : `${scopes.length}`;

    // ── «تحرير البنود» ──────────────────────────────────────────────────────────────────────────────────────────
    const openItem = (mode: 'add' | 'edit', parent: Item | null, item: Item | null) => {
        const kinds = KIND_CHILDREN[parent?.kind ?? 0];
        setItemForm({
            mode,
            id: item?.id ?? null,
            parent_id: mode === 'add' ? (parent?.id ?? null) : (item?.parent_id ?? null),
            kind: String(item?.kind ?? kinds[0] ?? 2),
            title: item?.title ?? '',
            title_en: item?.title_en ?? '',
            max: item?.max_score ?? '',
            weight: item?.weight ?? '',
            pass: item?.pass_score ?? '',
            aggregation: String(item?.aggregation ?? 1),
            delivery: String(item?.delivery_mode ?? 1),
            component: item?.component_type ? String(item.component_type) : '',
            term: item?.term_id ? String(item.term_id) : '',
            required: item?.is_required ?? true,
        });
    };
    const body = (kind: number, f: { title: string; title_en: string | null; max: string; weight: string; pass: string; aggregation: number | null; delivery: number | null; component: number | null; term: number | null; required: boolean }) => ({
        kind,
        title: f.title.trim(),
        titles: [f.title.trim()],
        title_en: f.title_en?.trim() || null,
        max: kind === 1 ? null : f.max.trim() || null,
        weight: f.weight.trim() || null,
        pass: f.pass.trim() || null,
        aggregation: kind === 1 ? f.aggregation : null,
        delivery_mode: kind === 2 ? f.delivery : null,
        component_type: f.component,
        term_id: kind <= 2 ? f.term : null,
        is_required: f.required,
    });
    const submitItem = () => {
        if (itemForm === null) {
            return;
        }
        const kind = Number(itemForm.kind);
        const data = body(kind, {
            title: itemForm.title, title_en: itemForm.title_en, max: itemForm.max, weight: itemForm.weight, pass: itemForm.pass,
            aggregation: Number(itemForm.aggregation), delivery: Number(itemForm.delivery), component: itemForm.component === '' ? null : Number(itemForm.component),
            term: itemForm.term === '' ? null : Number(itemForm.term), required: itemForm.required,
        });
        gradingPost(itemForm.mode === 'add' ? `${base}/items` : `${base}/items/${itemForm.id}/update`, { ...data, parent_id: itemForm.parent_id }, { onSuccess: () => setItemForm(null) });
    };
    const saveInline = () => {
        if (inline === null) {
            return;
        }
        const changed = items.filter((row) => {
            const d = inline[row.id];

            return d !== undefined && (d.title.trim() !== row.title || d.max.trim() !== (row.max_score ?? '') || d.weight.trim() !== (row.weight ?? '') || d.pass.trim() !== (row.pass_score ?? ''));
        });
        if (changed.length === 0) {
            setInline(null);
            showInfo(e.nothingChanged);

            return;
        }
        const post = (i: number) => {
            const row = changed[i];
            const d = inline[row.id];
            gradingPost(`${base}/items/${row.id}/update`, body(row.kind, { title: d.title, title_en: row.title_en, max: d.max, weight: d.weight, pass: d.pass, aggregation: row.aggregation, delivery: row.delivery_mode, component: row.component_type, term: row.term_id, required: row.is_required }), {
                onSuccess: () => (i + 1 < changed.length ? post(i + 1) : setInline(null)),
            });
        };
        post(0);
    };
    const removeItems = (targets: Item[]) => {
        const ids = new Set(targets.map((row) => row.id));
        const byId = new Map(items.map((row) => [row.id, row]));
        const top = targets.filter((row) => {
            let parent = row.parent_id === null ? undefined : byId.get(row.parent_id);
            while (parent) {
                if (ids.has(parent.id)) {
                    return false;
                }
                parent = parent.parent_id === null ? undefined : byId.get(parent.parent_id);
            }

            return true;
        });
        const post = (i: number) => gradingPost(`${base}/items/${top[i].id}/remove`, {}, { onSuccess: () => (i + 1 < top.length ? post(i + 1) : (setRemoving(null), selection.clear())) });
        if (top.length > 0) {
            post(0);
        }
    };
    const move = (item: Item, delta: number) => {
        const siblings = items.filter((x) => x.parent_id === item.parent_id);
        const index = siblings.findIndex((x) => x.id === item.id);
        const target = index + delta;
        if (target >= 0 && target < siblings.length) {
            gradingPost(`${base}/items/${item.id}/move`, { parent_id: item.parent_id, position: target + 1 });
        }
    };
    const cellInput = (row: Item, field: 'title' | 'max' | 'weight' | 'pass', label: string, display: string | null) =>
        inline?.[row.id] && !(field === 'max' && row.kind === 1) ? (
            <ResultsCellInput label={`${label}: ${row.title}`} type={field === 'title' ? 'text' : 'number'} width={field === 'title' ? undefined : '5.5rem'} value={inline[row.id][field]} onChange={(v) => setInline({ ...inline, [row.id]: { ...inline[row.id], [field]: v } })} />
        ) : field === 'title' ? (
            <span style={{ display: 'inline-block', paddingInlineStart: `${row.depth * 1.25}rem` }}>{row.title}</span>
        ) : (
            <span dir="ltr">{display ?? '—'}</span>
        );
    const treeColumns: AttendanceColumn<Item>[] = [
        { id: 'title', header: sc.itemTitle, kind: 'name', cell: (row) => cellInput(row, 'title', sc.itemTitle, row.title), text: (row) => row.title, sort: false },
        { id: 'role', header: sc.kind, kind: 'text', cell: role, sort: false },
        { id: 'max', header: sc.maxScore, kind: 'plain', cell: (row) => cellInput(row, 'max', sc.maxScore, row.max_score) },
        { id: 'weight', header: sc.weightLabel, kind: 'plain', cell: (row) => cellInput(row, 'weight', sc.weightLabel, row.weight) },
        { id: 'pass', header: sc.passLabel, kind: 'plain', cell: (row) => cellInput(row, 'pass', sc.passLabel, row.pass_score) },
        { id: 'term', header: sc.term, kind: 'text', cell: (row) => termName(row.effective_term_id), sort: false },
        { id: 'required', header: sc.requiredLabel, kind: 'status', tone: (row) => (row.is_required ? 1 : 0), cell: (row) => (row.is_required ? g.gradebook.required : g.gradebook.optional), sort: false },
    ];
    useAttendanceMessages(
        editMode && !editable && plan.status === 2 ? [{ key: `scheme-active-${plan.id}`, text: sc.editInactiveOnly, tone: 'info' }] : [],
        plan.name,
    );

    const kindOptions = (itemForm === null ? [] : KIND_CHILDREN[items.find((x) => x.id === itemForm.parent_id)?.kind ?? 0]).map((k) => ({ value: String(k), label: g.itemKind[k] }));
    const termOptions = [{ value: '', label: '—' }, ...terms.map((x) => ({ value: String(x.id), label: x.name }))];
    const none = selection.targets.length === 0;
    const footer = editMode ? (
        <>
            <Button type="button" variant="outline" onClick={() => { setEditMode(false); setInline(null); }}>
                <Eye className="size-4" aria-hidden /> {sc.viewStructure}
            </Button>
            {editable ? (
                <>
                    <Button type="button" variant="outline" onClick={() => openItem('add', null, null)}>
                        <Plus className="size-4" aria-hidden /> {sc.addRoot}
                    </Button>
                    <Button type="button" variant="outline" disabled={selected === null || (KIND_CHILDREN[selected.kind] ?? []).length === 0} onClick={() => selected && openItem('add', selected, null)}>
                        <Plus className="size-4" aria-hidden /> {sc.addChild}
                    </Button>
                    {inline !== null ? (
                        <>
                            <Button type="button" onClick={saveInline}>
                                <Save className="size-4" aria-hidden /> {g.common.save}
                            </Button>
                            <Button type="button" variant="outline" onClick={() => setInline(null)}>
                                <X className="size-4" aria-hidden /> {g.common.cancel}
                            </Button>
                        </>
                    ) : (
                        <Button type="button" variant="outline" disabled={none} title={e.editTitle} onClick={() => { const next: Record<number, { title: string; max: string; weight: string; pass: string }> = {}; selection.targets.forEach((row) => { next[row.id] = { title: row.title, max: row.max_score ?? '', weight: row.weight ?? '', pass: row.pass_score ?? '' }; }); setInline(next); }}>
                            <Pencil className="size-4" aria-hidden /> {e.edit}
                        </Button>
                    )}
                    <Button type="button" variant="outline" disabled={selected === null || inline !== null} onClick={() => selected && openItem('edit', null, selected)}>
                        <PencilLine className="size-4" aria-hidden /> {e.modify}
                    </Button>
                    <Button type="button" variant="outline" disabled={none || inline !== null} onClick={() => setRemoving(selection.targets)}>
                        <Trash2 className="size-4" aria-hidden /> {sc.deleteScheme}
                    </Button>
                    <Button type="button" variant="outline" disabled={selected === null} aria-label={sc.moveUp} onClick={() => selected && move(selected, -1)}>
                        <ArrowUp className="size-4" aria-hidden />
                    </Button>
                    <Button type="button" variant="outline" disabled={selected === null} aria-label={sc.moveDown} onClick={() => selected && move(selected, 1)}>
                        <ArrowDown className="size-4" aria-hidden />
                    </Button>
                </>
            ) : null}
        </>
    ) : (
        <>
            <Button type="button" variant="outline" onClick={() => setEditMode(true)}>
                <FolderOpen className="size-4" aria-hidden /> {sc.editItems}
            </Button>
            {editable ? (
                <Button type="button" variant="outline" onClick={onModify}>
                    <PencilLine className="size-4" aria-hidden /> {sc.modifyScheme}
                </Button>
            ) : null}
        </>
    );

    return (
        <>
            <AttendanceWindow
                title={`${sc.details} — ${plan.name}`}
                wide
                onClose={onClose}
                footer={footer}
                sections={[
                    {
                        id: 'scheme-data',
                        title: sc.data,
                        content: (
                            <div className="grid grid-cols-2 gap-x-4 md:grid-cols-4">
                                <WindowFact label={sc.name} value={plan.name} />
                                <WindowFact label={sc.code} value={<span dir="ltr">{plan.code}</span>} />
                                <WindowFact label={g.common.status} value={g.schemeStatus[plan.status]} />
                                <WindowFact label={sc.schemeType} value={plan.scheme_type ?? '—'} />
                                <WindowFact label={sc.passScore} value={<span dir="ltr">{plan.pass_score ?? sc.passHint}</span>} />
                                <WindowFact label={sc.decimals} value={<span dir="ltr">{plan.decimals}</span>} />
                                <WindowFact label={sc.decisionCap} value={<span dir="ltr">{plan.decision_cap ?? '—'}</span>} />
                                <WindowFact label={sc.scopeSummary} value={scopeText} />
                            </div>
                        ),
                    },
                    ...(issues.length > 0 && plan.status !== 2
                        ? [{ id: 'scheme-issues', title: sc.issues, content: <ul className="list-disc ps-5">{issues.map((i, n) => <li key={n}>{Object.entries(i.params ?? {}).reduce((out, [k, v]) => out.replace(`:${k}`, String(v)), resolveUiMessage(i.code))}</li>)}</ul> }]
                        : []),
                    ...(editMode
                        ? [
                              {
                                  id: 'scheme-tree',
                                  title: sc.editItems,
                                  plain: true,
                                  content: <AttendanceTable caption={sc.editItems} storageKey={`grading-scheme-tree-${plan.id}`} rows={items} rowKey={(row) => row.id} columns={treeColumns} emptyText={sc.empty} selection={selection} onOpen={(row) => (editable && inline === null ? openItem('edit', null, row) : undefined)} fit={false} pageSize={500} />,
                              },
                          ]
                        : blocks.map((b) => ({
                              id: `scheme-block-${b.id}`,
                              title: b.title,
                              content: (
                                  <div className="flex min-w-0 flex-col gap-2">
                                      <AttendanceTable caption={b.title} storageKey="grading-scheme-block" rows={childrenOf(b.id)} rowKey={(row) => row.id} columns={blockColumns} emptyText="—" fit={false} pageSize={100} />
                                      <p className="sis-admission-sheet__label" dir="rtl">
                                          {sc.resultOf}: {formula(b)}
                                      </p>
                                  </div>
                              ),
                          }))),
                ]}
            />

            {itemForm !== null ? (
                <AttendanceWindow
                    title={itemForm.mode === 'add' ? (itemForm.parent_id === null ? sc.addRoot : sc.addChild) : sc.editItem}
                    columns={2}
                    confirmLabel={g.common.save}
                    confirmDisabled={itemForm.title.trim() === ''}
                    onConfirm={submitItem}
                    onClose={() => setItemForm(null)}
                    sections={[
                        {
                            id: 'scheme-item',
                            title: g.itemKind[Number(itemForm.kind)],
                            content: (
                                <>
                                    {itemForm.mode === 'add' ? <RegistryListField label={sc.kind} editing required value={itemForm.kind} display={g.itemKind[Number(itemForm.kind)]} options={kindOptions} onChange={(v) => setItemForm({ ...itemForm, kind: v })} /> : null}
                                    <RegistryTextField label={sc.itemTitle} editing required value={itemForm.title} onChange={(v) => setItemForm({ ...itemForm, title: v })} />
                                    <RegistryTextField label={sc.titleEn} editing dir="ltr" value={itemForm.title_en} onChange={(v) => setItemForm({ ...itemForm, title_en: v })} />
                                    {itemForm.kind === '1' ? (
                                        <RegistryListField label={sc.aggregationLabel} editing required value={itemForm.aggregation} display={g.aggregation[Number(itemForm.aggregation)]} options={[1, 2, 3].map((x) => ({ value: String(x), label: g.aggregation[x] }))} onChange={(v) => setItemForm({ ...itemForm, aggregation: v })} />
                                    ) : (
                                        <RegistryTextField label={sc.maxScore} editing required dir="ltr" value={itemForm.max} onChange={(v) => setItemForm({ ...itemForm, max: v })} />
                                    )}
                                    {itemForm.kind === '2' ? <RegistryListField label={sc.delivery} editing required value={itemForm.delivery} display={g.deliveryMode[Number(itemForm.delivery)]} options={[1, 2, 3, 4, 5, 6].map((x) => ({ value: String(x), label: g.deliveryMode[x] }))} onChange={(v) => setItemForm({ ...itemForm, delivery: v })} /> : null}
                                    {Number(itemForm.kind) <= 2 ? <RegistryListField label={sc.term} editing value={itemForm.term} display={termOptions.find((o) => o.value === itemForm.term)?.label ?? '—'} options={termOptions} onChange={(v) => setItemForm({ ...itemForm, term: v })} /> : null}
                                    <RegistryTextField label={sc.weightLabel} editing dir="ltr" value={itemForm.weight} onChange={(v) => setItemForm({ ...itemForm, weight: v })} />
                                    <RegistryTextField label={sc.passLabel} editing dir="ltr" value={itemForm.pass} onChange={(v) => setItemForm({ ...itemForm, pass: v })} />
                                    <RegistryListField label={sc.component} editing value={itemForm.component} display={itemForm.component === '' ? '—' : g.componentType[Number(itemForm.component)]} options={[{ value: '', label: '—' }, ...[1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 99].map((x) => ({ value: String(x), label: g.componentType[x] }))]} onChange={(v) => setItemForm({ ...itemForm, component: v })} />
                                    <RegistryListField label={sc.requiredLabel} editing value={itemForm.required ? '1' : '0'} display={itemForm.required ? g.gradebook.required : g.gradebook.optional} options={[{ value: '1', label: g.gradebook.required }, { value: '0', label: g.gradebook.optional }]} onChange={(v) => setItemForm({ ...itemForm, required: v === '1' })} />
                                </>
                            ),
                        },
                    ]}
                />
            ) : null}

            {removing !== null ? (
                <AttendanceWindow
                    title={`${sc.deleteItems} (${removing.length})`}
                    wide
                    danger
                    confirmLabel={sc.deleteScheme}
                    onConfirm={() => removeItems(removing)}
                    onClose={() => setRemoving(null)}
                    sections={[{ id: 'scheme-remove', title: sc.deleteItemsNote, plain: true, content: <AttendanceTable caption={sc.deleteItems} storageKey="grading-scheme-remove" rows={removing} rowKey={(row) => row.id} columns={blockColumns.slice(0, 3)} emptyText="—" fit={false} pageSize={200} /> }]}
                />
            ) : null}
        </>
    );
}

