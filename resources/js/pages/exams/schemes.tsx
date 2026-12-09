import {
    ArrowDown,
    ArrowUp,
    BookmarkPlus,
    CalendarRange,
    ChevronsDownUp,
    ChevronsUpDown,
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
    Shapes,
    SquareMinus,
    SquarePlus,
    Tags,
    Trash2,
    X,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import {
    AttendanceTable,
    useAttendanceHomeFilters,
    useAttendanceSelection,
    useRowViewer,
    useYearFilterSpec,
    visitWith,
    WindowFact,
    type AttendanceColumn,
} from '@/components/attendance/attendance-chrome';
import { GradingPage, GradingWindow, gradingPost, useGradingAbility, useGradingRibbon, statusGroup, usePlaceFilters, useGradingMessages, chosenIds, toggleId, visitFilters } from '@/components/grading/grading-chrome';
import { evaluationValue, ItemFormWindow, ItemTypesWindow, itemBody, KIND_CHILDREN, TermsWindow, typeName, type FunctionDef, type FunctionParams, type ItemForm, type ItemType, type YearTerm } from '@/components/grading/scheme-tools';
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
    /** The scheme's scope rules (where it applies). */
    scope_list?: Scope[];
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
    function_code: string | null;
    function_arg: string | null;
    evaluation_type: number | null;
    function_params: FunctionParams | null;
    sources: number[];
    is_final: boolean;
    abbreviation: string | null;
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
type Term = { id: number; name: string; order: number };
type Props = {
    yearId: number;
    /** Each side-panel filter: the chosen ids (one or several), or null for all. */
    filters: { status: number[] | null; branch_id?: number[] | null; department_id?: number[] | null; class_id?: number[] | null; section_id?: number[] | null; subject_id?: number[] | null; plan_id?: number[] | null; period_id?: number[] | null; whole_school?: boolean };
    list: { rows: Scheme[]; counts: Record<string, number>; copy_sources: Array<{ id: number; code: string; name: string }> };
    templates: Template[];
    detail: Detail | null;
    terms: Term[];
    lookups: Lookups;
    itemTypes: ItemType[];
    functions: FunctionDef[];
    templateDetails: TemplateDetail[];
    yearTerms: YearTerm[];
    year: { start: string; end: string; name: string } | null;
    canEditTerms: boolean;
};
/** A template node as stored (terms by order). */
type TemplateNode = { kind: number; title: string; title_en?: string; abbreviation?: string; aggregation?: number; delivery_mode?: number; max?: string; weight?: string; pass?: string; required?: boolean; component_type?: number; function?: string; function_arg?: string; evaluation_type?: number; function_params?: FunctionParams; term_order?: number; ref?: string | number; sources?: Array<string | number>; final?: boolean; children?: TemplateNode[] };
type TemplateSettings = { pass_score?: string | null; decimals?: number; max_failed_subjects?: number | null; decision_cap?: string | null; scheme_type?: string | null };
type TemplateDetail = { id: number; name: string; description: string | null; tree: TemplateNode[]; settings: TemplateSettings; version: number };
/** «النطاق» (owner's request, 2026-12-04): the whole school, or any branches × specializations × classes × sections × subjects (empty = all). */
type ScopeForm = { whole: boolean; branches: string[]; departments: string[]; classes: string[]; sections: string[]; subjects: string[] };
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
const UNIT_CHOICES = ['1', '2', '3', '4', '5', '6', '7', '8'];
const STATUS_TONE: Record<number, number> = { 1: 4, 2: 1, 3: 4 };
/** The server accepts up to 100 scope rules on a scheme. */
const MAX_SCOPE_ROWS = 100;
const NO_SCOPE: Scope = { branch_id: null, department_id: null, class_id: null, section_id: null, subject_id: null };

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

/** A number with the scheme's decimal places (0 = whole numbers). */
function decimalsOf(v: string | null | undefined, decimals: number): string {
    return v === null || v === undefined || v === '' || !Number.isFinite(Number(v)) ? '—' : Number(v).toFixed(decimals);
}

/** Where a scheme applies, by name: «كل المدرسة», or each field's chosen names (الفرع: … · الصف: …). */
function scopeNames(scopes: Scope[], lookups: Lookups): string {
    const sc = t().grading.schemes;
    if (scopes.length === 0) {
        return sc.noScope;
    }
    if (scopes.some((s) => Object.values(s).every((v) => v === null))) {
        return sc.scopeWhole;
    }
    const names = (field: keyof Scope, list: Array<{ id: number; name: string }>, label: string) => {
        const ids = [...new Set(scopes.map((s) => s[field]).filter((v): v is number => v !== null))];

        return ids.length === 0 ? null : `${label}: ${ids.map((id) => list.find((x) => x.id === id)?.name ?? `#${id}`).join('، ')}`;
    };

    return [
        names('branch_id', lookups.branches, sc.scopeBranches),
        names('department_id', lookups.departments, sc.scopeDepartments),
        names('class_id', lookups.classes, sc.scopeClasses),
        names('section_id', lookups.sections.map((x) => ({ id: x.id, name: `${x.class_name} — ${x.name}` })), sc.scopeSections),
        names('subject_id', lookups.subjects, sc.scopeSubjects),
    ].filter(Boolean).join(' · ');
}

/** The scope rules of a form: every chosen branch × specialization × class/section × subject (an empty list = all). */
function scopeRows(s: ScopeForm, lookups: Lookups): Scope[] {
    if (s.whole) {
        return [NO_SCOPE];
    }
    const num = (v: string) => Number(v);
    const departmentBranch = (d: number) => lookups.departments.find((x) => x.id === d)?.branch_id ?? null;
    const sectionClass = (sec: number) => lookups.sections.find((x) => x.id === sec)?.class_id ?? null;

    const pairs: Array<[number | null, number | null]> = [];
    const branches = s.branches.length === 0 ? [null] : s.branches.map(num);
    const departments = s.departments.map(num);
    for (const b of branches) {
        const own = b === null ? departments : departments.filter((d) => departmentBranch(d) === b || departmentBranch(d) === null);
        if (own.length === 0) {
            pairs.push([b, null]);
        } else {
            own.forEach((d) => pairs.push([b, d]));
        }
    }

    const places: Array<[number | null, number | null]> = [];
    const classes = s.classes.map(num);
    const sections = s.sections.map(num);
    if (classes.length === 0) {
        if (sections.length === 0) {
            places.push([null, null]);
        } else {
            sections.forEach((sec) => places.push([sectionClass(sec), sec]));
        }
    } else {
        classes.forEach((c) => {
            const own = sections.filter((sec) => sectionClass(sec) === c);
            if (own.length === 0) {
                places.push([c, null]);
            } else {
                own.forEach((sec) => places.push([c, sec]));
            }
        });
        sections.filter((sec) => !classes.includes(sectionClass(sec) ?? -1)).forEach((sec) => places.push([sectionClass(sec), sec]));
    }

    const subjects = s.subjects.length === 0 ? [null] : s.subjects.map(num);
    const out = new Map<string, Scope>();
    for (const [branch_id, department_id] of pairs) {
        for (const [class_id, section_id] of places) {
            for (const subject_id of subjects) {
                const row = { branch_id, department_id, class_id, section_id, subject_id };
                out.set(Object.values(row).join(':'), row);
            }
        }
    }

    return [...out.values()];
}

/** The form of stored scope rules (each field's chosen values). */
function scopeForm(scopes: Scope[]): ScopeForm {
    const pick = (field: keyof Scope) => [...new Set(scopes.map((s) => s[field]).filter((v): v is number => v !== null))].map(String);
    const whole = scopes.length === 0 || scopes.every((s) => Object.values(s).every((v) => v === null));

    return { whole, branches: pick('branch_id'), departments: pick('department_id'), classes: pick('class_id'), sections: pick('section_id'), subjects: pick('subject_id') };
}

function SchemesContent({ yearId, filters, list, templates, detail, terms, lookups, itemTypes, functions, templateDetails, yearTerms, year, canEditTerms }: Props) {
    const schemeStatuses = chosenIds(filters.status);
    const g = t().grading;
    const sc = g.schemes;
    const { showInfo } = usePageError();
    const canConfigure = useGradingAbility('configure');
    const typeNames = [1, 2, 3, 4, 5].map((m) => g.deliveryMode[m]);

    // ── forms ────────────────────────────────────────────────────────────────────────────────────────────────────
    const wholeSchool: ScopeForm = { whole: true, branches: [], departments: [], classes: [], sections: [], subjects: [] };
    const blank = (): SchemeForm => ({ id: null, code: '', name: '', source: 'template', copy: '', units: '2', unitsOther: '', type: g.deliveryMode[1], typeOther: '', scope: wholeSchool, pass: '50', decimals: '2', cap: '', failed: '' });
    const [form, setForm] = useState<SchemeForm | null>(() => (typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('new') === '1' ? blank() : null));
    const [deleting, setDeleting] = useState<Scheme[] | null>(null);
    const [saving, setSaving] = useState<{ id: number; name: string; target: string; title: string; description: string } | null>(null);
    const [managing, setManaging] = useState(false);
    const [renaming, setRenaming] = useState<{ template: Template; name: string; description: string } | null>(null);
    const [editMode, setEditMode] = useState(false);
    const [typesOf, setTypesOf] = useState<1 | 2 | null>(null);
    const [showTerms, setShowTerms] = useState(false);
    const [editingTemplate, setEditingTemplate] = useState<TemplateDetail | null>(null);
    const [copying, setCopying] = useState<{ template: Template; copies: string } | null>(null);

    const open = (row: { id: number }, edit = false) => {
        setEditMode(edit);
        visitFilters('/exams/schemes', yearId, filters, { scheme: row.id });
    };
    const closeDetail = () => visitFilters('/exams/schemes', yearId, filters, { scheme: null });

    const startModify = (row: Scheme, scopes: Scope[] = []) => {
        if (row.status === 2) {
            showInfo(sc.editInactiveOnly);

            return;
        }
        const listed = row.scheme_type !== null && typeNames.includes(row.scheme_type);
        setForm({
            id: row.id, code: row.code, name: row.name, source: '', copy: '', units: '2', unitsOther: '',
            type: row.scheme_type === null ? '' : listed ? row.scheme_type : 'other', typeOther: listed ? '' : (row.scheme_type ?? ''),
            scope: scopeForm(scopes), pass: row.pass_score ?? '', decimals: String(row.decimals), cap: row.decision_cap ?? '', failed: row.max_failed_subjects === null ? '' : String(row.max_failed_subjects),
        });
    };
    // «القالب» / «ينسخ من»: the form takes the chosen template's or scheme's data (name, type, grading settings) — then edited.
    const fromSource = (f: SchemeForm): SchemeForm => {
        const listedType = (v: string | null | undefined) => (v ? (typeNames.includes(v) ? { type: v, typeOther: '' } : { type: 'other', typeOther: v }) : { type: f.type, typeOther: f.typeOther });
        if (f.source.startsWith('saved:')) {
            const tp = templateDetails.find((x) => `saved:${x.id}` === f.source);
            if (tp) {
                const st = tp.settings ?? {};

                return { ...f, name: tp.name, ...listedType(st.scheme_type), pass: st.pass_score ?? '', decimals: String(st.decimals ?? 2), cap: st.decision_cap ?? '', failed: st.max_failed_subjects == null ? '' : String(st.max_failed_subjects) };
            }
        }
        if (f.source === 'copy' && f.copy !== '') {
            const row = list.rows.find((x) => String(x.id) === f.copy);
            const src = list.copy_sources.find((x) => String(x.id) === f.copy);
            if (row || src) {
                return {
                    ...f,
                    name: `${row?.name ?? src?.name ?? ''} ${sc.copySuffix}`,
                    code: f.code || `${row?.code ?? src?.code ?? ''}-2`,
                    ...(row ? { ...listedType(row.scheme_type), pass: row.pass_score ?? '', decimals: String(row.decimals), cap: row.decision_cap ?? '', failed: row.max_failed_subjects === null ? '' : String(row.max_failed_subjects) } : {}),
                };
            }
        }

        return f;
    };
    const typeValue = (f: SchemeForm) => (f.type === 'other' ? f.typeOther.trim() : f.type);
    const formScopes = form === null ? [] : scopeRows(form.scope, lookups);
    const submit = () => {
        if (form === null) {
            return;
        }
        const scopes = formScopes;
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
                settings: { pass: form.pass.trim() || null, decimals: Number(form.decimals), max_failed_subjects: form.failed.trim() === '' ? null : Number(form.failed), decision_cap: form.cap.trim() || null },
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
        // «الرمز» as wide as its text (owner's request, 2026-12-08): a text column, not a narrow number one.
        { id: 'code', header: sc.code, kind: 'text', cell: (row) => <span dir="ltr">{row.code}</span>, text: (row) => row.code },
        { id: 'type', header: sc.schemeType, kind: 'text', cell: (row) => row.scheme_type ?? '—' },
        { id: 'status', header: g.common.status, kind: 'status', tone: (row) => STATUS_TONE[row.status] ?? 4, cell: (row) => g.schemeStatus[row.status] },
        { id: 'periods', header: sc.periods, kind: 'num', cell: (row) => <span dir="ltr">{row.exams}</span>, sort: (row) => row.exams },
        { id: 'items', header: sc.items, kind: 'num', cell: (row) => <span dir="ltr">{row.items}</span>, sort: (row) => row.items },
        { id: 'scopes', header: sc.scopes, kind: 'text', cell: (row) => scopeNames(row.scope_list ?? [], lookups), text: (row) => scopeNames(row.scope_list ?? [], lookups), sort: (row) => row.scopes },
        { id: 'pass', header: sc.passScore, kind: 'num', cell: (row) => <span dir="ltr">{decimalsOf(row.pass_score, row.decimals)}</span> },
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
                    { id: 'schemes-modify', label: sc.modifyScheme, icon: PencilLine, iconTone: 'education', title: sc.modifySchemeTitle, disabled: one === null || !canConfigure, onSelect: () => one && startModify(one, one.scope_list ?? []) },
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
                    { id: 'schemes-all', label: g.common.allStatuses, icon: LayoutGrid, iconTone: 'sky', count: list.rows.length, pressed: schemeStatuses.length === 0, onSelect: () => visitFilters('/exams/schemes', yearId, filters, { status: null }) },
                    { id: 'schemes-active', label: g.schemeStatus[2], icon: Power, iconTone: 'ok', count: counts.active, pressed: schemeStatuses.includes(2), onSelect: () => visitFilters('/exams/schemes', yearId, filters, { status: toggleId(schemeStatuses, 2) }) },
                    { id: 'schemes-inactive', label: g.schemeStatus[1], icon: PowerOff, iconTone: 'steel', count: counts.inactive, pressed: schemeStatuses.includes(1), onSelect: () => visitFilters('/exams/schemes', yearId, filters, { status: toggleId(schemeStatuses, 1) }) },
                ],
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [selection.targets, filters, list, templates, canConfigure],
    );
    useGradingRibbon('schemes', {
        edit,
        // «إضافة»: a scheme, a template, and the lists an item draws on (owner's request, 2026-12-04).
        add: [
            ...(canConfigure
                ? [
                      { id: 'grading-schemes-add', label: sc.new, icon: Plus, iconTone: 'ok' as const, onSelect: () => setForm(blank()) },
                      { id: 'grading-schemes-add-template', label: sc.templates, icon: Library, iconTone: 'growth' as const, onSelect: () => setManaging(true) },
                      { id: 'grading-schemes-add-component', label: sc.addComponentType, icon: Shapes, iconTone: 'education' as const, count: itemTypes.filter((x) => x.category === 1).length || undefined, onSelect: () => setTypesOf(1) },
                      { id: 'grading-schemes-add-evaluation', label: sc.addEvaluationType, icon: Tags, iconTone: 'amber' as const, count: itemTypes.filter((x) => x.category === 2).length || undefined, onSelect: () => setTypesOf(2) },
                  ]
                : []),
            { id: 'grading-schemes-add-terms', label: sc.addTerms, icon: CalendarRange, iconTone: 'sky' as const, count: yearTerms.length || undefined, title: sc.termsEdit, onSelect: () => setShowTerms(true) },
        ],
    });
    const yearSpec = useYearFilterSpec(yearId, (year) => visitWith('/exams/schemes', { academic_year_id: year }));
    const placePanel = usePlaceFilters('/exams/schemes', { academic_year_id: yearId, ...filters }, ['branch', 'department', 'class', 'section', 'subject', 'plan', 'period']);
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
    // «المخططات المحفوظة»: every scheme of the year (the list may be filtered by state).
    const storedRows = list.copy_sources.map((src) => list.rows.find((x) => x.id === src.id) ?? ({ id: src.id, code: src.code, name: src.name, status: 1, version_no: 1, effective_from: null, items: 0, exams: 0, scopes: 0, updated_at: '', pass_score: null, decimals: 2, max_failed_subjects: null, decision_cap: null, scheme_type: null } as Scheme));
    const storedSelection = useAttendanceSelection(storedRows, (row) => row.id, 'grading-scheme-stored');

    // ── «النطاق»: branch → specialization → class → section (→ subject), several of each ──────────────────────────
    const scopeFields = (f: SchemeForm) => {
        const s = f.scope;
        const set = (next: Partial<ScopeForm>) => {
            const scope = { ...s, ...next };
            // A specialization of a branch left out, or a section of a class left out, leaves the choice.
            if (scope.branches.length > 0) {
                scope.departments = scope.departments.filter((d) => {
                    const b = lookups.departments.find((x) => String(x.id) === d)?.branch_id;

                    return b === null || b === undefined || scope.branches.includes(String(b));
                });
            }
            if (scope.classes.length > 0) {
                scope.sections = scope.sections.filter((sec) => scope.classes.includes(String(lookups.sections.find((x) => String(x.id) === sec)?.class_id)));
            }
            setForm({ ...f, scope });
        };
        const departments = lookups.departments
            .filter((d) => s.branches.length === 0 || d.branch_id === null || s.branches.includes(String(d.branch_id)))
            .map((d) => ({ value: String(d.id), label: s.branches.length === 1 || d.branch_id === null ? d.name : `${d.name} — ${lookups.branches.find((b) => b.id === d.branch_id)?.name ?? ''}` }));
        const sections = lookups.sections
            .filter((x) => s.classes.length === 0 || s.classes.includes(String(x.class_id)))
            .map((x) => ({ value: String(x.id), label: `${x.class_name} — ${x.name}` }));
        const field = (label: string, values: string[], options: Array<{ value: string; label: string }>, key: keyof Omit<ScopeForm, 'whole'>) => (
            <label className="flex min-w-0 flex-col gap-1">
                <span className="sis-admission-sheet__label">{label}</span>
                <SisMultiSelect values={values} options={options} allLabel={sc.scopeAllOf} ariaLabel={label} wrapChosen onChange={(next) => set({ [key]: next })} {...multi} />
            </label>
        );

        return (
            <>
                <RegistryListField
                    label={sc.scopeKind}
                    editing
                    required
                    value={s.whole ? 'whole' : 'custom'}
                    display={s.whole ? sc.scopeWhole : sc.scopeCustom}
                    options={[{ value: 'whole', label: sc.scopeWhole }, { value: 'custom', label: sc.scopeCustom }]}
                    onChange={(v) => set({ whole: v === 'whole' })}
                />
                {s.whole ? null : (
                    <>
                        {field(sc.scopeBranches, s.branches, lookups.branches.map((b) => ({ value: String(b.id), label: b.name })), 'branches')}
                        {field(sc.scopeDepartments, s.departments, departments, 'departments')}
                        {field(sc.scopeClasses, s.classes, lookups.classes.map((c) => ({ value: String(c.id), label: c.name })), 'classes')}
                        {field(sc.scopeSections, s.sections, sections, 'sections')}
                        {field(sc.scopeSubjects, s.subjects, lookups.subjects.map((x) => ({ value: String(x.id), label: x.name })), 'subjects')}
                        <p className="sis-admission-sheet__label" role="status">
                            {formScopes.length > MAX_SCOPE_ROWS ? sc.scopeTooMany.replace(':count', String(formScopes.length)).replace(':max', String(MAX_SCOPE_ROWS)) : sc.scopeRows.replace(':count', String(formScopes.length))}
                        </p>
                    </>
                )}
            </>
        );
    };

    // «التصفية»: the schemes by state and by where they apply — the whole school, a branch, a specialization, a class,
    // a section or a subject (a scheme for the whole school applies to every place).
    const panel = [
        ...placePanel,
        statusGroup(g.common.status, { 2: g.schemeStatus[2], 1: g.schemeStatus[1] }, [2, 1], schemeStatuses, (v) => visitFilters('/exams/schemes', yearId, filters, { status: v })),
        {
            id: 'whole-school',
            title: sc.scopeKind,
            icon: Library,
            tone: 'steel',
            onClear: filters.whole_school ? () => visitFilters('/exams/schemes', yearId, filters, { whole_school: null }) : undefined,
            items: [{ key: 'whole-school', label: sc.scopeWhole, active: filters.whole_school === true, onSelect: () => visitFilters('/exams/schemes', yearId, filters, { whole_school: filters.whole_school ? null : 1 }) }],
        },

    ];
    return (
        <GradingPage title={sc.title} current="schemes" panel={panel}>
            <AttendanceTable rowClassName={(row) => `sis-scheme-tint sis-scheme-tint--${row.id % 8}`} caption={sc.title} storageKey="grading-schemes" rows={list.rows} rowKey={(row) => row.id} columns={columns} emptyText={sc.empty} selection={selection} onOpen={(row) => open(row)} />
            {viewer.element}

            {detail !== null ? (
                <SchemeWindow
                    lookups={lookups}
                    detail={detail}
                    terms={terms}
                    itemTypes={itemTypes}
                    functions={functions}
                    editMode={editMode}
                    setEditMode={setEditMode}
                    canConfigure={canConfigure}
                    onClose={closeDetail}
                    reopen={() => open(detail.plan, editMode)}
                    onModify={() => {
                        const row = list.rows.find((r) => r.id === detail.plan.id);
                        if (row) {
                            startModify(row, detail.scopes);
                        }
                    }}
                />
            ) : null}

            {form !== null ? (
                <GradingWindow
                    title={form.id === null ? sc.new : `${sc.modifyScheme} — ${form.name}`}
                    columns={2}
                    confirmLabel={form.id === null ? sc.new : g.common.save}
                    confirmDisabled={form.name.trim() === '' || form.code.trim() === '' || (form.source === 'copy' && form.copy === '') || (form.units === 'other' && !(Number(form.unitsOther) >= 1 && Number(form.unitsOther) <= 12)) || (form.type === 'other' && form.typeOther.trim() === '') || formScopes.length > MAX_SCOPE_ROWS}
                    onConfirm={submit}
                    onClose={() => setForm(null)}
                    reopen={() => setForm(form)}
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
                                        <RegistryListField label={sc.templateLabel} editing required value={form.source} display={shown(sources, form.source)} options={sources} onChange={(v) => setForm(fromSource({ ...form, source: v }))} />
                                    ) : null}
                                    {form.id === null && form.source === 'copy' ? (
                                        <RegistryListField label={sc.copyFrom} editing required value={form.copy} display={shown(copyOptions, form.copy)} options={copyOptions} onChange={(v) => setForm(fromSource({ ...form, copy: v }))} />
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
                                    {scopeFields(form)}
                                    <p className="sis-admission-sheet__label sis-branches-field--wide" role="status">{sc.scopeSummary}: {scopeNames(formScopes, lookups)} · {sc.scopeRows.replace(':count', String(formScopes.length))}</p>
                                </>
                            ),
                        },
                        ...(form.id === null && form.source.startsWith('saved:')
                            ? [
                                  {
                                      id: 'grading-scheme-form-preview',
                                      title: sc.templatePreview,
                                      plain: true,
                                      content: <TemplateTree nodes={templateDetails.find((x) => `saved:${x.id}` === form.source)?.tree ?? []} terms={terms} itemTypes={itemTypes} storageKey="grading-template-preview" />,
                                  },
                              ]
                            : []),
                        ...[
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
                              ],
                    ]}
                />
            ) : null}

            {deleting !== null ? (
                <GradingWindow
                    title={`${sc.deleteConfirm} (${deleting.length})`}
                    wide
                    danger
                    confirmLabel={sc.deleteScheme}
                    onConfirm={() => gradingPost('/exams/schemes/delete', { ids: deleting.map((row) => row.id) }, { onSuccess: () => { setDeleting(null); selection.clear(); } })}
                    onClose={() => setDeleting(null)}
                    reopen={() => setDeleting(deleting)}
                    sections={[{ id: 'grading-schemes-delete', title: sc.deleteInactive, plain: true, content: <AttendanceTable caption={sc.deleteConfirm} storageKey="grading-schemes-delete" rows={deleting} rowKey={(row) => row.id} columns={columns.slice(0, 4)} emptyText="—" fit={false} pageSize={100} /> }]}
                />
            ) : null}

            {saving !== null ? (
                <GradingWindow
                    title={`${sc.saveTemplate} — ${saving.name}`}
                    columns={2}
                    confirmLabel={sc.saveTemplate}
                    confirmDisabled={saving.title.trim() === ''}
                    onConfirm={() => gradingPost('/exams/schemes/templates', { plan_id: saving.id, template_id: saving.target === '' ? null : Number(saving.target), name: saving.title.trim(), description: saving.description.trim() || null }, { onSuccess: () => setSaving(null) })}
                    onClose={() => setSaving(null)}
                    reopen={() => setSaving(saving)}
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
                <GradingWindow
                    title={sc.templatesTitle}
                    wide
                    onClose={() => setManaging(false)}
                    reopen={() => setManaging(true)}
                    footer={
                        canConfigure ? (
                            <>
                                <Button type="button" variant="outline" disabled={templateSelection.targets.length !== 1} onClick={() => { const tp = templateSelection.targets[0]; if (tp) { setForm(fromSource({ ...blank(), source: `saved:${tp.id}` })); } }}>
                                    <Plus className="size-4" aria-hidden /> {sc.templateNewScheme}
                                </Button>
                                <Button type="button" variant="outline" disabled={templateSelection.targets.length !== 1} onClick={() => { const d = templateDetails.find((x) => x.id === templateSelection.targets[0]?.id); if (d) { setEditingTemplate(d); } }}>
                                    <Pencil className="size-4" aria-hidden /> {sc.templateEdit}
                                </Button>
                                <Button type="button" variant="outline" disabled={templateSelection.targets.length !== 1} onClick={() => { const tp = templateSelection.targets[0]; if (tp) { setCopying({ template: tp, copies: '1' }); } }}>
                                    <Library className="size-4" aria-hidden /> {sc.templateCopy}
                                </Button>
                                <Button type="button" variant="outline" disabled={templateSelection.targets.length !== 1} onClick={() => { const tp = templateSelection.targets[0]; if (tp) { setRenaming({ template: tp, name: tp.name, description: tp.description ?? '' }); } }}>
                                    {sc.templateRename}
                                </Button>
                                <Button type="button" variant="outline" disabled={templateSelection.targets.length === 0} onClick={() => gradingPost('/exams/schemes/templates/delete', { ids: templateSelection.targets.map((tp) => tp.id) }, { onSuccess: () => templateSelection.clear() })}>
                                    <Trash2 className="size-4" aria-hidden /> {sc.templateDelete}
                                </Button>
                                <Button type="button" variant="outline" disabled={storedSelection.targets.length !== 1} onClick={() => { const row = storedSelection.targets[0]; if (row) { setManaging(false); open(row, true); } }}>
                                    <FolderOpen className="size-4" aria-hidden /> {sc.storedOpen}
                                </Button>
                                <Button type="button" variant="outline" disabled={storedSelection.targets.length !== 1} onClick={() => { const row = storedSelection.targets[0]; if (row) { setSaving({ id: row.id, name: row.name, target: '', title: row.name, description: '' }); } }}>
                                    <BookmarkPlus className="size-4" aria-hidden /> {sc.saveTemplate}
                                </Button>
                                <Button type="button" variant="outline" disabled={storedSelection.targets.length !== 1} onClick={() => { const row = storedSelection.targets[0]; if (row) { setForm(fromSource({ ...blank(), source: 'copy', copy: String(row.id) })); } }}>
                                    <Plus className="size-4" aria-hidden /> {sc.storedCopy}
                                </Button>
                            </>
                        ) : undefined
                    }
                    sections={[
                        { id: 'grading-scheme-templates', title: `${sc.templatesTitle} — ${sc.builtIn}: ${sc.template} · ${sc.blank} · ${sc.copy}`, plain: true, content: <AttendanceTable caption={sc.templatesTitle} storageKey="grading-scheme-templates" rows={templates} rowKey={(row) => row.id} columns={templateColumns} emptyText={sc.templatesEmpty} selection={templateSelection} onOpen={(row) => { const d = templateDetails.find((x) => x.id === row.id); if (d && canConfigure) { setEditingTemplate(d); } }} fit={false} pageSize={50} /> },
                        { id: 'grading-scheme-stored', title: sc.storedSchemes, plain: true, content: <AttendanceTable caption={sc.storedSchemes} storageKey="grading-scheme-stored" rows={storedRows} rowKey={(row) => row.id} columns={columns.slice(0, 7)} emptyText={sc.empty} selection={storedSelection} onOpen={(row) => { setManaging(false); open(row, true); }} fit={false} pageSize={50} /> },
                    ]}
                />
            ) : null}

            {editingTemplate !== null ? (
                <TemplateEditor template={editingTemplate} terms={terms} itemTypes={itemTypes} functions={functions} typeNames={typeNames} onClose={() => setEditingTemplate(null)} reopen={() => setEditingTemplate(editingTemplate)} />
            ) : null}

            {copying !== null ? (
                <GradingWindow
                    title={`${sc.templateCopy} — ${copying.template.name}`}
                    confirmLabel={sc.templateCopy}
                    confirmDisabled={!(Number(copying.copies) >= 1 && Number(copying.copies) <= 20)}
                    onConfirm={() => gradingPost('/exams/schemes/templates/copy', { template_id: copying.template.id, copies: Number(copying.copies) }, { onSuccess: () => setCopying(null) })}
                    onClose={() => setCopying(null)}
                    reopen={() => setCopying(copying)}
                    sections={[{ id: 'grading-template-copies', title: sc.templateCopy, content: <RegistryTextField label={`${sc.templateCopies} (1–20)`} editing required dir="ltr" type="number" value={copying.copies} onChange={(v) => setCopying({ ...copying, copies: v })} /> }]}
                />
            ) : null}

            {renaming !== null ? (
                <GradingWindow
                    title={sc.templateRename}
                    columns={2}
                    confirmLabel={g.common.save}
                    confirmDisabled={renaming.name.trim() === ''}
                    onConfirm={() => gradingPost('/exams/schemes/templates', { template_id: renaming.template.id, name: renaming.name.trim(), description: renaming.description.trim() || null }, { onSuccess: () => setRenaming(null) })}
                    onClose={() => setRenaming(null)}
                    reopen={() => setRenaming(renaming)}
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

            {typesOf !== null ? <ItemTypesWindow category={typesOf} itemTypes={itemTypes} canConfigure={canConfigure} onClose={() => setTypesOf(null)} reopen={() => setTypesOf(typesOf)} /> : null}

            {showTerms ? <TermsWindow yearId={yearId} year={year} terms={yearTerms} canEdit={canEditTerms && canConfigure} onClose={() => setShowTerms(false)} reopen={() => setShowTerms(true)} /> : null}
        </GradingPage>
    );
}

/**
 * The scheme's window: «عرض البنية» lays the scheme out as it is calculated — one block per calculated item (its
 * parts, then its result), innermost first — and «تحرير البنود» edits the items in place (inactive schemes only),
 * shown as a tree: each item with branches has its own [+] / [−] (owner's request, 2026-12-04).
 */
function SchemeWindow({
    lookups,
    detail,
    terms,
    itemTypes,
    functions,
    editMode,
    setEditMode,
    canConfigure,
    onClose,
    reopen,
    onModify,
}: {
    lookups: Lookups;
    detail: Detail;
    terms: Term[];
    itemTypes: ItemType[];
    functions: FunctionDef[];
    editMode: boolean;
    setEditMode: (v: boolean) => void;
    canConfigure: boolean;
    onClose: () => void;
    reopen: () => void;
    onModify: () => void;
}) {
    const g = t().grading;
    const sc = g.schemes;
    const fx = g.functions;
    const e = t().results.editing;
    const { showInfo } = usePageError();
    const { plan, items, scopes, issues } = detail;
    const editable = plan.status !== 2 && canConfigure;
    const base = `/exams/schemes/${plan.id}`;
    const termName = (id: number | null) => terms.find((x) => x.id === id)?.name ?? '—';
    const [itemForm, setItemForm] = useState<ItemForm | null>(null);
    const [inline, setInline] = useState<Record<number, { title: string; max: string; weight: string; pass: string }> | null>(null);
    const [removing, setRemoving] = useState<Item[] | null>(null);
    const [collapsed, setCollapsed] = useState<Set<number>>(() => new Set());
    const byId = useMemo(() => new Map(items.map((row) => [row.id, row])), [items]);
    const shownItems = items.filter((row) => {
        let parent = row.parent_id === null ? undefined : byId.get(row.parent_id);
        while (parent) {
            if (collapsed.has(parent.id)) {
                return false;
            }
            parent = parent.parent_id === null ? undefined : byId.get(parent.parent_id);
        }

        return true;
    });
    const selection = useAttendanceSelection(shownItems, (row) => row.id, `grading-scheme-items-${plan.id}`);
    const selected = selection.targets.length === 1 ? selection.targets[0] : null;
    const toggle = (id: number) => setCollapsed((set) => {
        const next = new Set(set);
        if (next.has(id)) {
            next.delete(id);
        } else {
            next.add(id);
        }

        return next;
    });
    const componentName = (code: number | null) => typeName(itemTypes, 1, code);
    // Marks, weights and pass marks with the scheme's decimal places (0 = whole numbers).
    const fmt = (v: string | null | undefined) => (v === null || v === undefined || v === '' || !Number.isFinite(Number(v)) ? '—' : Number(v).toFixed(plan.decimals));
    // A soft tint per row: headings, computed items, entered marks and their parts each their own.
    const rowTint = (i: Item) => (i.kind === 1 && i.aggregation === null ? 'sis-grading-row--heading' : i.kind === 1 ? 'sis-grading-row--computed' : i.kind === 2 ? 'sis-grading-row--entered' : 'sis-grading-row--part');

    // ── «عرض البنية»: one block per calculated item, innermost first ─────────────────────────────────────────────
    const childrenOf = (id: number | null) => items.filter((i) => i.parent_id === id);
    const blocks: Item[] = [];
    const walk = (id: number | null) => {
        for (const item of childrenOf(id)) {
            walk(item.id);
            if (item.children > 0 || (item.sources ?? []).length > 0) {
                blocks.push(item);
            }
        }
    };
    walk(null);
    const aggregationText = (i: Item) => (i.aggregation === 4 && i.function_code ? `${g.aggregation[4]}: ${fx.names[i.function_code] ?? i.function_code}${i.function_arg ? ` (${i.function_arg})` : ''}` : i.aggregation ? g.aggregation[i.aggregation] : '');
    const isHeading = (i: Item) => i.kind === 1 && i.aggregation === null;
    const sourceNames = (i: Item) => (i.sources ?? []).map((id) => byId.get(id)?.title ?? `#${id}`).join('، ');
    const role = (i: Item) => (isHeading(i) ? sc.heading : i.kind === 1 ? `${sc.computed} — ${aggregationText(i)}${(i.sources ?? []).length > 0 ? ` ← ${sourceNames(i)}` : ''}${i.is_final ? ` · ★ ${sc.finalBadge}` : ''}` : i.is_final ? `${g.itemKind[i.kind]} · ★ ${sc.finalBadge}` : `${i.kind === 2 ? `${g.itemKind[2]} · ${typeName(itemTypes, 2, i.evaluation_type ?? i.delivery_mode)}` : g.itemKind[i.kind]}${i.children === 0 ? ` · ${sc.entered}` : ''}`);
    const blockColumns: AttendanceColumn<Item>[] = [
        { id: 'title', header: sc.itemTitle, kind: 'name', cell: (row) => row.title, sort: false },
        { id: 'abbr', header: sc.abbreviation, kind: 'text', cell: (row) => row.abbreviation ?? '—', sort: false },
        { id: 'role', header: sc.kind, kind: 'text', cell: role, sort: false },
        { id: 'max', header: sc.maxScore, kind: 'num', cell: (row) => <span dir="ltr">{fmt(row.max_score)}</span>, sort: false },
        { id: 'weight', header: sc.weightLabel, kind: 'num', cell: (row) => <span dir="ltr">{fmt(row.weight)}</span>, sort: false },
        { id: 'pass', header: sc.passLabel, kind: 'num', cell: (row) => <span dir="ltr">{fmt(row.pass_score)}</span>, sort: false },
        { id: 'component', header: sc.component, kind: 'text', cell: (row) => componentName(row.component_type), sort: false },
        { id: 'term', header: sc.term, kind: 'text', cell: (row) => termName(row.effective_term_id), sort: false },
        { id: 'required', header: sc.requiredLabel, kind: 'status', tone: (row) => (row.is_required ? 1 : 0), cell: (row) => (row.is_required ? g.gradebook.required : g.gradebook.optional), sort: false },
    ];
    const inputsOf = (b: Item) => ((b.sources ?? []).length > 0 ? (b.sources ?? []).map((id) => byId.get(id)).filter((x): x is Item => x !== undefined) : childrenOf(b.id).filter((c) => !isHeading(c)));
    const formula = (b: Item) => {
        if (isHeading(b)) {
            return `${b.title}: ${sc.headingHint}`;
        }
        const parts = inputsOf(b).map((c) => (c.weight && b.aggregation === 3 ? `${c.title} × ${c.weight}%` : c.title));
        if (b.kind === 1 && b.aggregation === 4 && b.function_code) {
            return `${b.title} = ${fx.names[b.function_code] ?? b.function_code}${b.function_arg ? ` [${b.function_arg}]` : ''} (${parts.join(' ، ')})`;
        }
        const glue = b.aggregation === 2 || b.kind !== 1 ? ' + ' : b.aggregation === 3 ? ' + ' : ' ، ';
        const head = b.kind !== 1 ? '' : b.aggregation === 1 ? `${g.aggregation[1]} (` : b.aggregation === 3 ? `${g.aggregation[3]} (` : '';

        return `${b.title} = ${head}${parts.join(glue)}${head ? ')' : ''}`;
    };
    const scopeText = scopes.length === 0 ? sc.noScope : `${scopeNames(scopes, lookups)} · ${sc.scopeRows.replace(':count', String(scopes.length))}`;
    const dec = (v: string | null) => decimalsOf(v, plan.decimals);

    // ── «تحرير البنود» ──────────────────────────────────────────────────────────────────────────────────────────
    const formOf = (mode: 'add' | 'edit', parent: Item | null, item: Item | null): ItemForm => {
        const kinds = KIND_CHILDREN[parent?.kind ?? 0];

        const parentId = mode === 'add' ? (parent?.id ?? null) : (item?.parent_id ?? null);

        return {
            mode,
            id: item?.id ?? null,
            parent_id: parentId,
            parent: parentId === null ? '' : String(parentId),
            sources: (item?.sources ?? []).map(String),
            isFinal: item?.is_final ?? false,
            kind: String(item?.kind ?? kinds[0] ?? 2),
            title: item?.title ?? '',
            title_en: item?.title_en ?? '',
            abbreviation: item?.abbreviation ?? '',
            max: item?.max_score ?? '',
            weight: item?.weight ?? '',
            pass: item?.pass_score ?? '',
            aggregation: item === null ? '1' : item.aggregation === null ? '' : String(item.aggregation),
            evaluation: evaluationValue(item?.delivery_mode ?? 1, item?.evaluation_type ?? null),
            component: item?.component_type ? String(item.component_type) : '',
            term: item?.term_id ? String(item.term_id) : '',
            required: item?.is_required ?? true,
            fn: item?.function_code ?? '',
            fnArg: item?.function_arg ?? '',
            fnParams: item?.function_params ?? null,
        };
    };
    const openItem = (mode: 'add' | 'edit', parent: Item | null, item: Item | null) => setItemForm(formOf(mode, parent, item));
    // «الفصل» is set once, on the item that opens a term (e.g. «الفصل الأول»): every item under it inherits it.
    const parentOf = (f: ItemForm) => (f.parent === '' ? undefined : byId.get(Number(f.parent)));
    const inheritedTerm = (f: ItemForm) => parentOf(f)?.effective_term_id ?? null;
    const submitItem = () => {
        if (itemForm === null) {
            return;
        }
        const term = inheritedTerm(itemForm) !== null || itemForm.term === '' ? null : Number(itemForm.term);
        const parentId = itemForm.parent === '' ? null : Number(itemForm.parent);
        // «موزون»: the weights typed here belong to the items this one combines — each changed one is saved after.
        const weighted = itemForm.kind === '1' && itemForm.aggregation === '3';
        const changes = weighted
            ? Object.entries(itemForm.weights ?? {}).map(([k, w]) => ({ item: byId.get(Number(k)), w: w.trim() })).filter((c): c is { item: Item; w: string } => c.item !== undefined && c.w !== (c.item.weight ?? ''))
            : [];
        const done = () => setItemForm(null);
        const saveWeights = (i: number) => (i < changes.length
            ? gradingPost(`${base}/items/${changes[i].item.id}/update`, itemBody({ ...formOf('edit', null, changes[i].item), weight: changes[i].w }, changes[i].item.term_id), { onSuccess: () => saveWeights(i + 1) })
            : done());
        if (itemForm.mode === 'add') {
            gradingPost(`${base}/items`, { ...itemBody(itemForm, term), parent_id: parentId }, { onSuccess: () => saveWeights(0) });

            return;
        }
        const id = itemForm.id;
        // «البند الرئيسي» changed: the item moves under it (at the end), then keeps its fields.
        const moved = parentId !== itemForm.parent_id;
        gradingPost(`${base}/items/${id}/update`, itemBody(itemForm, term), {
            onSuccess: () => (moved ? gradingPost(`${base}/items/${id}/move`, { parent_id: parentId, position: items.filter((x) => x.parent_id === parentId).length + 1 }, { onSuccess: () => saveWeights(0) }) : saveWeights(0)),
        });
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
            gradingPost(`${base}/items/${row.id}/update`, itemBody({ ...formOf('edit', null, row), title: d.title, max: d.max, weight: d.weight, pass: d.pass }, row.term_id), {
                onSuccess: () => (i + 1 < changed.length ? post(i + 1) : setInline(null)),
            });
        };
        post(0);
    };
    const removeItems = (targets: Item[]) => {
        const ids = new Set(targets.map((row) => row.id));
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
    const treeTitle = (row: Item) => (
        <span className="sis-grading-tree" style={{ paddingInlineStart: `${row.depth * 1.5}rem` }}>
            {row.children > 0 ? (
                <button
                    type="button"
                    className="sis-grading-tree__toggle"
                    aria-expanded={!collapsed.has(row.id)}
                    aria-label={`${collapsed.has(row.id) ? sc.expand : sc.collapse}: ${row.title}`}
                    title={collapsed.has(row.id) ? sc.expand : sc.collapse}
                    onClick={(event) => {
                        event.stopPropagation();
                        toggle(row.id);
                    }}
                >
                    {collapsed.has(row.id) ? <SquarePlus className="size-4" aria-hidden /> : <SquareMinus className="size-4" aria-hidden />}
                </button>
            ) : (
                <span className="sis-grading-tree__leaf" aria-hidden />
            )}
            <span className={row.children > 0 ? 'sis-grading-tree__title sis-grading-tree__title--branch' : 'sis-grading-tree__title'}>{row.title}</span>
            {row.children > 0 ? (
                <span className="sis-grading-tree__count" dir="ltr">
                    {row.children}
                </span>
            ) : null}
        </span>
    );
    const cellInput = (row: Item, field: 'title' | 'max' | 'weight' | 'pass', label: string, display: string | null) =>
        inline?.[row.id] && !(field === 'max' && row.kind === 1) ? (
            <ResultsCellInput label={`${label}: ${row.title}`} type={field === 'title' ? 'text' : 'number'} width={field === 'title' ? undefined : '5.5rem'} value={inline[row.id][field]} onChange={(v) => setInline({ ...inline, [row.id]: { ...inline[row.id], [field]: v } })} />
        ) : field === 'title' ? (
            treeTitle(row)
        ) : (
            <span dir="ltr">{fmt(display)}</span>
        );
    const treeColumns: AttendanceColumn<Item>[] = [
        { id: 'title', header: sc.itemTitle, kind: 'name', cell: (row) => cellInput(row, 'title', sc.itemTitle, row.title), text: (row) => row.title, sort: false },
        { id: 'abbr', header: sc.abbreviation, kind: 'text', cell: (row) => row.abbreviation ?? '—', sort: false },
        { id: 'role', header: sc.kind, kind: 'text', cell: role, sort: false },
        { id: 'max', header: sc.maxScore, kind: 'plain', cell: (row) => cellInput(row, 'max', sc.maxScore, row.max_score), sort: false },
        { id: 'weight', header: sc.weightLabel, kind: 'plain', cell: (row) => cellInput(row, 'weight', sc.weightLabel, row.weight), sort: false },
        { id: 'pass', header: sc.passLabel, kind: 'plain', cell: (row) => cellInput(row, 'pass', sc.passLabel, row.pass_score), sort: false },
        { id: 'term', header: sc.term, kind: 'text', cell: (row) => termName(row.effective_term_id), sort: false },
        { id: 'required', header: sc.requiredLabel, kind: 'status', tone: (row) => (row.is_required ? 1 : 0), cell: (row) => (row.is_required ? g.gradebook.required : g.gradebook.optional), sort: false },
    ];
    useGradingMessages(
        editMode && !editable && plan.status === 2 ? [{ key: `scheme-active-${plan.id}`, text: sc.editInactiveOnly, tone: 'info' }] : [],
        plan.name,
    );

    const kindOptions = (itemForm === null ? [] : KIND_CHILDREN[parentOf(itemForm)?.kind ?? 0]).map((k) => ({ value: String(k), label: g.itemKind[k] }));
    // «البند الرئيسي»: every item this one may sit under (not itself nor its own branches); «يُحسب من»: items with a mark.
    const subtreeOf = (id: number): Set<number> => {
        const out = new Set<number>([id]);
        let grew = true;
        while (grew) {
            grew = false;
            for (const x of items) {
                if (x.parent_id !== null && out.has(x.parent_id) && !out.has(x.id)) {
                    out.add(x.id);
                    grew = true;
                }
            }
        }

        return out;
    };
    const parentOptions = itemForm === null ? [] : (() => {
        const kind = Number(itemForm.kind);
        const banned = itemForm.id === null ? new Set<number>() : subtreeOf(itemForm.id);
        const list = items.filter((x) => !banned.has(x.id) && (KIND_CHILDREN[x.kind] ?? []).includes(kind)).map((x) => ({ value: String(x.id), label: `${'— '.repeat(x.depth)}${x.title} (${isHeading(x) ? sc.heading : x.kind === 1 ? sc.kindComputed : g.itemKind[x.kind]})` }));

        return [...((KIND_CHILDREN[0] ?? []).includes(kind) ? [{ value: '', label: sc.parentNone }] : []), ...list];
    })();
    // «يُحسب من»: each heading as a group title, the items under it below it (in the scheme's order).
    const sourceOptions = items.filter((x) => x.id !== itemForm?.id).map((x) => (isHeading(x) ? { value: `#${x.id}`, label: x.title } : { value: String(x.id), label: `${'    '.repeat(x.depth)}${x.title}` }));
    // «موزون»: the items this one combines (its chosen sources, else the items under it) and their weight.
    const weightRows = itemForm === null ? [] : (itemForm.sources.length > 0 ? itemForm.sources.map((k) => byId.get(Number(k))) : itemForm.id === null ? [] : childrenOf(itemForm.id).filter((c) => !isHeading(c)))
        .filter((x): x is Item => x !== undefined)
        .map((x) => ({ key: String(x.id), label: x.title, weight: x.weight ?? '' }));
    const termOptions = [{ value: '', label: '—' }, ...terms.map((x) => ({ value: String(x.id), label: x.name }))];
    const branches = items.filter((row) => row.children > 0).map((row) => row.id);
    const none = selection.targets.length === 0;
    const footer = editMode ? (
        <>
            <Button type="button" variant="outline" onClick={() => { setEditMode(false); setInline(null); }}>
                <Eye className="size-4" aria-hidden /> {sc.viewStructure}
            </Button>
            <Button type="button" variant="outline" title={sc.expandAll} aria-label={sc.expandAll} disabled={collapsed.size === 0} onClick={() => setCollapsed(new Set())}>
                <ChevronsUpDown className="size-4" aria-hidden />
            </Button>
            <Button type="button" variant="outline" title={sc.collapseAll} aria-label={sc.collapseAll} disabled={branches.length === 0} onClick={() => setCollapsed(new Set(branches))}>
                <ChevronsDownUp className="size-4" aria-hidden />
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
    const inherited = itemForm === null ? null : inheritedTerm(itemForm);
    const formParent = itemForm === null ? undefined : parentOf(itemForm);

    return (
        <>
            <GradingWindow
                title={`${sc.details} — ${plan.name}`}
                wide
                onClose={onClose}
                reopen={reopen}
                footer={footer}
                sections={[
                    {
                        id: 'scheme-data',
                        title: sc.data,
                        content: (
                            <div className="grid grid-cols-2 gap-x-4 md:grid-cols-4">
                                <WindowFact label={sc.name} value={plan.name} />
                                <WindowFact label={sc.code} value={<span dir="ltr">{plan.code}</span>} />
                                <WindowFact label={g.common.status} value={<span className={`sis-grading-state sis-grading-state--${plan.status === 2 ? 'active' : 'inactive'}`}>{g.schemeStatus[plan.status]}</span>} />
                                <WindowFact label={sc.schemeType} value={plan.scheme_type ?? '—'} />
                                <WindowFact label={sc.passScore} value={<span dir="ltr">{plan.pass_score === null ? sc.passHint : dec(plan.pass_score)}</span>} />
                                <WindowFact label={sc.decimals} value={<span dir="ltr">{plan.decimals}</span>} />
                                <WindowFact label={sc.decisionCap} value={<span dir="ltr">{dec(plan.decision_cap)}</span>} />
                                <WindowFact wide label={sc.scopeSummary} value={scopeText} />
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
                                  content: <AttendanceTable rowClassName={rowTint} selectColumnPx={34} caption={sc.editItems} storageKey={`grading-scheme-tree-${plan.id}`} rows={shownItems} rowKey={(row) => row.id} columns={treeColumns} emptyText={sc.empty} selection={selection} onOpen={(row) => (editable && inline === null ? openItem('edit', null, row) : undefined)} fit={false} pageSize={500} />,
                              },
                          ]
                        : blocks.map((b) => ({
                              id: `scheme-block-${b.id}`,
                              title: b.title,
                              content: (
                                  <div className="flex min-w-0 flex-col gap-2">
                                      <AttendanceTable rowClassName={rowTint} caption={b.title} storageKey="grading-scheme-block" rows={isHeading(b) ? childrenOf(b.id) : inputsOf(b)} rowKey={(row) => row.id} columns={blockColumns} emptyText="—" fit={false} pageSize={100} />
                                      <p className="sis-admission-sheet__label" dir="rtl">
                                          {sc.resultOf}: {formula(b)}
                                      </p>
                                  </div>
                              ),
                          }))),
                ]}
            />

            {itemForm !== null ? (
                <ItemFormWindow
                    parentOptions={parentOptions}
                    sourceOptions={sourceOptions}
                    weightRows={weightRows}
                    form={itemForm}
                    setForm={setItemForm}
                    title={itemForm.mode === 'add' ? (itemForm.parent_id === null ? sc.addRoot : `${sc.addChild} — ${formParent?.title ?? ''}`) : `${sc.editItem} — ${itemForm.title}`}
                    kindOptions={kindOptions}
                    termOptions={termOptions}
                    inheritedTerm={inherited === null ? null : { label: sc.termInherited.replace(':parent', formParent?.title ?? ''), name: termName(inherited) }}
                    itemTypes={itemTypes}
                    functions={functions}
                    onConfirm={submitItem}
                    onClose={() => setItemForm(null)}
                />
            ) : null}

            {removing !== null ? (
                <GradingWindow
                    title={`${sc.deleteItems} (${removing.length})`}
                    wide
                    danger
                    confirmLabel={sc.deleteScheme}
                    onConfirm={() => removeItems(removing)}
                    onClose={() => setRemoving(null)}
                    reopen={() => setRemoving(removing)}
                    sections={[{ id: 'scheme-remove', title: sc.deleteItemsNote, plain: true, content: <AttendanceTable caption={sc.deleteItems} storageKey="grading-scheme-remove" rows={removing} rowKey={(row) => row.id} columns={blockColumns.slice(0, 3)} emptyText="—" fit={false} pageSize={200} /> }]}
                />
            ) : null}
        </>
    );
}

type FlatNode = { key: number; parent: number | null; depth: number; children: number; node: TemplateNode; termOrder: number | null };

/** A template's nested nodes, flattened in tree order with each node's effective term (its own, else its parent's). */
function flatten(nodes: TemplateNode[], keys: WeakMap<TemplateNode, number>): FlatNode[] {
    const out: FlatNode[] = [];
    const walk = (list: TemplateNode[], parent: number | null, depth: number, term: number | null) => {
        for (const node of list) {
            const key = keys.get(node) ?? 0;
            const own = node.term_order ?? term;
            out.push({ key, parent, depth, children: node.children?.length ?? 0, node, termOrder: own });
            walk(node.children ?? [], key, depth + 1, own);
        }
    };
    walk(nodes, null, 0, null);

    return out;
}

function useNodeKeys() {
    const [keys] = useState(() => new WeakMap<TemplateNode, number>());
    const [counter] = useState(() => ({ n: 0 }));

    return (nodes: TemplateNode[]) => {
        const visit = (list: TemplateNode[]) =>
            list.forEach((n) => {
                if (!keys.has(n)) {
                    keys.set(n, ++counter.n);
                }
                visit(n.children ?? []);
            });
        visit(nodes);

        return keys;
    };
}

/** A template's structure as a tree ([+] / [−]) — read only (preview) or with a selection (the template editor). */
function TemplateTree({
    nodes,
    terms,
    itemTypes,
    storageKey,
    rows: given,
    selection,
    onOpen,
}: {
    nodes: TemplateNode[];
    terms: Term[];
    itemTypes: ItemType[];
    storageKey: string;
    rows?: FlatNode[];
    selection?: ReturnType<typeof useAttendanceSelection<FlatNode>>;
    onOpen?: (row: FlatNode) => void;
}) {
    const g = t().grading;
    const sc = g.schemes;
    const keysOf = useNodeKeys();
    const all = given ?? flatten(nodes, keysOf(nodes));
    const [collapsed, setCollapsed] = useState<Set<number>>(() => new Set());
    const byKey = new Map(all.map((r) => [r.key, r]));
    const shown = all.filter((r) => {
        let p = r.parent === null ? undefined : byKey.get(r.parent);
        while (p) {
            if (collapsed.has(p.key)) {
                return false;
            }
            p = p.parent === null ? undefined : byKey.get(p.parent);
        }

        return true;
    });
    const toggle = (key: number) => setCollapsed((set) => { const next = new Set(set); if (next.has(key)) { next.delete(key); } else { next.add(key); } return next; });
    const role = (n: TemplateNode) => (n.kind === 1 && (n.aggregation === undefined || n.aggregation === null) ? sc.heading : n.kind === 1 ? `${n.final ? '★ ' : ''}${sc.computed} — ${n.aggregation === 4 && n.function ? `${g.aggregation[4]}: ${g.functions.names[n.function] ?? n.function}` : g.aggregation[n.aggregation ?? 1]}` : n.kind === 2 ? `${g.itemKind[2]} · ${typeName(itemTypes, 2, n.evaluation_type ?? n.delivery_mode ?? 1)}` : g.itemKind[n.kind]);
    const columns: AttendanceColumn<FlatNode>[] = [
        {
            id: 'title',
            header: sc.itemTitle,
            kind: 'name',
            cell: (row) => (
                <span className="sis-grading-tree" style={{ paddingInlineStart: `${row.depth * 1.5}rem` }}>
                    {row.children > 0 ? (
                        <button type="button" className="sis-grading-tree__toggle" aria-expanded={!collapsed.has(row.key)} aria-label={`${collapsed.has(row.key) ? sc.expand : sc.collapse}: ${row.node.title}`} onClick={(event) => { event.stopPropagation(); toggle(row.key); }}>
                            {collapsed.has(row.key) ? <SquarePlus className="size-4" aria-hidden /> : <SquareMinus className="size-4" aria-hidden />}
                        </button>
                    ) : (
                        <span className="sis-grading-tree__leaf" aria-hidden />
                    )}
                    <span className={row.children > 0 ? 'sis-grading-tree__title sis-grading-tree__title--branch' : 'sis-grading-tree__title'}>{row.node.title}</span>
                </span>
            ),
            text: (row) => row.node.title,
            sort: false,
        },
        { id: 'abbr', header: sc.abbreviation, kind: 'text', cell: (row) => row.node.abbreviation ?? '—', sort: false },
        { id: 'role', header: sc.kind, kind: 'text', cell: (row) => role(row.node), sort: false },
        { id: 'max', header: sc.maxScore, kind: 'num', cell: (row) => <span dir="ltr">{row.node.max ?? '—'}</span>, sort: false },
        { id: 'weight', header: sc.weightLabel, kind: 'num', cell: (row) => <span dir="ltr">{row.node.weight ?? '—'}</span>, sort: false },
        { id: 'pass', header: sc.passLabel, kind: 'num', cell: (row) => <span dir="ltr">{row.node.pass ?? '—'}</span>, sort: false },
        { id: 'term', header: sc.term, kind: 'text', cell: (row) => (row.termOrder === null ? '—' : (terms.find((x) => x.order === row.termOrder)?.name ?? `${sc.termOrder} ${row.termOrder}`)), sort: false },
    ];

    return <AttendanceTable rowClassName={(row) => (row.node.kind === 1 && (row.node.aggregation === undefined || row.node.aggregation === null) ? 'sis-grading-row--heading' : row.node.kind === 1 ? 'sis-grading-row--computed' : row.node.kind === 2 ? 'sis-grading-row--entered' : 'sis-grading-row--part')} selectColumnPx={34} caption={sc.templatePreview} storageKey={storageKey} rows={shown} rowKey={(row) => row.key} columns={columns} emptyText={sc.empty} selection={selection} onOpen={onOpen} fit={false} pageSize={500} />;
}

/** «تحرير القالب»: the template's name, settings and tree — items added, changed, moved or removed, then saved as one. */
function TemplateEditor({ template, terms, itemTypes, functions, typeNames, onClose, reopen }: { template: TemplateDetail; terms: Term[]; itemTypes: ItemType[]; functions: FunctionDef[]; typeNames: string[]; onClose: () => void; reopen: () => void }) {
    const g = t().grading;
    const sc = g.schemes;
    const [tree, setTree] = useState<TemplateNode[]>(() => {
        const copy = JSON.parse(JSON.stringify(template.tree)) as TemplateNode[];
        let n = 0;
        const mark = (list: TemplateNode[]) => list.forEach((node) => { if (node.ref === undefined || node.ref === null) { node.ref = `n${++n}`; } mark(node.children ?? []); });
        mark(copy);

        return copy;
    });
    const [name, setName] = useState(template.name);
    const [description, setDescription] = useState(template.description ?? '');
    const st = template.settings ?? {};
    const [settings, setSettings] = useState({ type: st.scheme_type ?? '', pass: st.pass_score ?? '', decimals: String(st.decimals ?? 2), cap: st.decision_cap ?? '', failed: st.max_failed_subjects == null ? '' : String(st.max_failed_subjects) });
    const keysOf = useNodeKeys();
    const keys = keysOf(tree);
    const rows = flatten(tree, keys);
    const selection = useAttendanceSelection(rows, (row) => row.key, `grading-template-edit-${template.id}`);
    const selected = selection.targets.length === 1 ? selection.targets[0] : null;
    const [form, setForm] = useState<(ItemForm & { target: TemplateNode | null }) | null>(null);
    const nodeOfKey = (key: string): TemplateNode | null => (key === '' ? null : (rows.find((r) => String(r.key) === key)?.node ?? null));
    const isHeadingNode = (n: TemplateNode) => n.kind === 1 && (n.aggregation === undefined || n.aggregation === null);
    const parentOf = (node: TemplateNode | null): TemplateNode | null => (node === null ? null : (rows.find((r) => r.node === node)?.parent ?? null) === null ? null : (rows.find((r) => r.key === rows.find((x) => x.node === node)?.parent)?.node ?? null));
    const termOf = (node: TemplateNode | null) => (node === null ? null : (rows.find((r) => r.node === node)?.termOrder ?? null));
    const siblingsOf = (node: TemplateNode): TemplateNode[] => parentOf(node)?.children ?? tree;
    const update = () => setTree([...tree]);

    const formOf = (mode: 'add' | 'edit', parentNode: TemplateNode | null, node: TemplateNode | null) => {
        const kinds = KIND_CHILDREN[parentNode?.kind ?? 0];
        const parentKey = parentNode === null ? '' : String(rows.find((r) => r.node === parentNode)?.key ?? '');
        setForm({
            mode, id: null, parent_id: parentKey === '' ? null : Number(parentKey), target: node, parent: parentKey,
            sources: (node?.sources ?? []).map((ref) => String(rows.find((r) => String(r.node.ref) === String(ref))?.key ?? '')).filter((x) => x !== ''),
            isFinal: node?.final === true,
            kind: String(node?.kind ?? kinds[0] ?? 2), title: node?.title ?? '', title_en: node?.title_en ?? '', abbreviation: node?.abbreviation ?? '', max: node?.max ?? '', weight: node?.weight ?? '', pass: node?.pass ?? '',
            aggregation: node === null ? '1' : node.kind === 1 && (node.aggregation === undefined || node.aggregation === null) ? '' : String(node.aggregation ?? 1), evaluation: evaluationValue(node?.delivery_mode ?? 1, node?.evaluation_type ?? null),
            component: node?.component_type ? String(node.component_type) : '', term: node?.term_order ? String(node.term_order) : '', required: node?.required ?? true,
            fn: node?.function ?? '', fnArg: node?.function_arg ?? '', fnParams: node?.function_params ?? null,
        });
    };
    const submit = () => {
        if (form === null) {
            return;
        }
        const parentNode = nodeOfKey(form.parent);
        const inherited = termOf(parentNode) !== null;
        if (form.kind === '1' && form.aggregation === '3') {
            Object.entries(form.weights ?? {}).forEach(([k, w]) => {
                const n = nodeOfKey(k);
                if (n) {
                    n.weight = w.trim() === '' ? undefined : w.trim();
                }
            });
        }
        const b = itemBody(form, null);
        if (form.isFinal) {
            rows.forEach((r) => { r.node.final = undefined; });
        }
        const next: TemplateNode = {
            kind: b.kind, title: b.title, title_en: b.title_en ?? undefined, abbreviation: b.abbreviation ?? undefined, aggregation: b.aggregation ?? undefined, delivery_mode: b.delivery_mode ?? undefined, max: b.max ?? undefined,
            weight: b.weight ?? undefined, pass: b.pass ?? undefined, required: b.is_required, component_type: b.component_type ?? undefined, function: b.function_code ?? undefined,
            function_arg: b.function_arg ?? undefined, evaluation_type: b.evaluation_type ?? undefined, function_params: b.function_params ?? undefined,
            term_order: !inherited && b.kind <= 2 && form.term !== '' ? Number(form.term) : undefined,
            ref: form.target?.ref ?? `n${Date.now()}`,
            sources: b.sources === null ? undefined : form.sources.map((key) => nodeOfKey(key)?.ref).filter((x): x is string | number => x !== undefined),
            final: b.is_final ? true : undefined,
            children: form.target?.children ?? [],
        };
        const into = (list: TemplateNode[]) => list.push(next);
        if (form.mode === 'edit' && form.target) {
            const list = siblingsOf(form.target);
            const oldParent = parentOf(form.target);
            if (oldParent === parentNode) {
                list[list.indexOf(form.target)] = next;
            } else {
                list.splice(list.indexOf(form.target), 1);
                if (parentNode) { parentNode.children = [...(parentNode.children ?? []), next]; } else { into(tree); }
            }
        } else if (parentNode) {
            parentNode.children = [...(parentNode.children ?? []), next];
        } else {
            into(tree);
        }
        update();
        setForm(null);
    };
    const remove = () => {
        selection.targets.forEach((r) => {
            const list = siblingsOf(r.node);
            const i = list.indexOf(r.node);
            if (i >= 0) {
                list.splice(i, 1);
            }
        });
        selection.clear();
        update();
    };
    const move = (delta: number) => {
        if (selected === null) {
            return;
        }
        const list = siblingsOf(selected.node);
        const i = list.indexOf(selected.node);
        const j = i + delta;
        if (j >= 0 && j < list.length) {
            [list[i], list[j]] = [list[j], list[i]];
            update();
        }
    };
    const strip = (nodes: TemplateNode[]): TemplateNode[] => nodes.map((n) => ({ ...n, children: strip(n.children ?? []) }));
    const save = () =>
        gradingPost('/exams/schemes/templates', {
            template_id: template.id,
            name: name.trim(),
            description: description.trim() || null,
            tree: strip(tree),
            settings: { scheme_type: settings.type.trim() || null, pass_score: settings.pass.trim() || null, decimals: Number(settings.decimals), decision_cap: settings.cap.trim() || null, max_failed_subjects: settings.failed.trim() === '' ? null : Number(settings.failed) },
        }, { onSuccess: onClose });
    const termOptions = [{ value: '', label: '—' }, ...terms.map((x) => ({ value: String(x.order), label: x.name }))];
    const formParent = form === null ? null : nodeOfKey(form.parent);
    const inherited = form === null ? null : termOf(formParent);
    const subtree = (node: TemplateNode | null): Set<TemplateNode> => {
        const out = new Set<TemplateNode>();
        const add = (n: TemplateNode) => { out.add(n); (n.children ?? []).forEach(add); };
        if (node) { add(node); }

        return out;
    };
    const banned = subtree(form?.target ?? null);
    const parentOptions = form === null ? [] : [
        ...((KIND_CHILDREN[0] ?? []).includes(Number(form.kind)) ? [{ value: '', label: sc.parentNone }] : []),
        ...rows.filter((r) => !banned.has(r.node) && (KIND_CHILDREN[r.node.kind] ?? []).includes(Number(form.kind))).map((r) => ({ value: String(r.key), label: `${'— '.repeat(r.depth)}${r.node.title} (${isHeadingNode(r.node) ? sc.heading : r.node.kind === 1 ? sc.kindComputed : g.itemKind[r.node.kind]})` })),
    ];
    const sourceOptions = rows.filter((r) => r.node !== form?.target).map((r) => (isHeadingNode(r.node) ? { value: `#${r.key}`, label: r.node.title } : { value: String(r.key), label: `${'    '.repeat(r.depth)}${r.node.title}` }));
    const weightRows = form === null ? [] : (form.sources.length > 0 ? form.sources.map((k) => nodeOfKey(k)) : (form.target?.children ?? []).filter((c) => !isHeadingNode(c)))
        .filter((n): n is TemplateNode => n !== null && n !== undefined)
        .map((n) => ({ key: String(rows.find((r) => r.node === n)?.key ?? ''), label: n.title, weight: n.weight ?? '' }));

    return (
        <>
            <GradingWindow
                title={`${sc.templateEdit} — ${template.name}`}
                wide
                confirmLabel={g.common.save}
                confirmDisabled={name.trim() === '' || tree.length === 0}
                onConfirm={save}
                onClose={onClose}
                reopen={reopen}
                footer={
                    <>
                        <Button type="button" variant="outline" onClick={() => formOf('add', null, null)}>
                            <Plus className="size-4" aria-hidden /> {sc.addRoot}
                        </Button>
                        <Button type="button" variant="outline" disabled={selected === null || (KIND_CHILDREN[selected.node.kind] ?? []).length === 0} onClick={() => selected && formOf('add', selected.node, null)}>
                            <Plus className="size-4" aria-hidden /> {sc.addChild}
                        </Button>
                        <Button type="button" variant="outline" disabled={selected === null} onClick={() => selected && formOf('edit', parentOf(selected.node), selected.node)}>
                            <PencilLine className="size-4" aria-hidden /> {t().results.editing.modify}
                        </Button>
                        <Button type="button" variant="outline" disabled={selection.targets.length === 0} onClick={remove}>
                            <Trash2 className="size-4" aria-hidden /> {sc.deleteScheme}
                        </Button>
                        <Button type="button" variant="outline" disabled={selected === null} aria-label={sc.moveUp} onClick={() => move(-1)}>
                            <ArrowUp className="size-4" aria-hidden />
                        </Button>
                        <Button type="button" variant="outline" disabled={selected === null} aria-label={sc.moveDown} onClick={() => move(1)}>
                            <ArrowDown className="size-4" aria-hidden />
                        </Button>
                    </>
                }
                sections={[
                    {
                        id: 'grading-template-data',
                        title: sc.templateSettings,
                        content: (
                            <div className="grid grid-cols-1 gap-x-4 md:grid-cols-4">
                                <RegistryTextField label={sc.templateName} editing required value={name} onChange={setName} />
                                <RegistryTextField label={sc.templateDescription} editing value={description} onChange={setDescription} />
                                <RegistryListField label={sc.schemeType} editing value={settings.type} display={settings.type || '—'} options={[{ value: '', label: '—' }, ...typeNames.map((n) => ({ value: n, label: n }))]} onChange={(v) => setSettings({ ...settings, type: v })} />
                                <RegistryTextField label={sc.passScore} editing dir="ltr" value={settings.pass} onChange={(v) => setSettings({ ...settings, pass: v })} />
                                <RegistryListField label={sc.decimals} editing value={settings.decimals} display={settings.decimals} options={['0', '1', '2', '3', '4'].map((x) => ({ value: x, label: x }))} onChange={(v) => setSettings({ ...settings, decimals: v })} />
                                <RegistryTextField label={sc.decisionCap} editing dir="ltr" value={settings.cap} onChange={(v) => setSettings({ ...settings, cap: v })} />
                                <RegistryTextField label={sc.maxFailed} editing dir="ltr" value={settings.failed} onChange={(v) => setSettings({ ...settings, failed: v })} />
                            </div>
                        ),
                    },
                    { id: 'grading-template-tree', title: sc.templatePreview, plain: true, content: <TemplateTree nodes={tree} rows={rows} terms={terms} itemTypes={itemTypes} storageKey={`grading-template-tree-${template.id}`} selection={selection} onOpen={(row) => formOf('edit', parentOf(row.node), row.node)} /> },
                ]}
            />
            {form !== null ? (
                <ItemFormWindow
                    parentOptions={parentOptions}
                    sourceOptions={sourceOptions}
                    weightRows={weightRows}
                    form={form}
                    setForm={(f) => setForm({ ...form, ...f })}
                    title={form.mode === 'add' ? (formParent === null ? sc.addRoot : `${sc.addChild} — ${formParent.title}`) : `${sc.editItem} — ${form.title}`}
                    kindOptions={KIND_CHILDREN[formParent?.kind ?? 0].map((k) => ({ value: String(k), label: g.itemKind[k] }))}
                    termOptions={termOptions}
                    inheritedTerm={inherited === null ? null : { label: sc.termInherited.replace(':parent', formParent?.title ?? ''), name: terms.find((x) => x.order === inherited)?.name ?? String(inherited) }}
                    itemTypes={itemTypes}
                    functions={functions}
                    onConfirm={submit}
                    onClose={() => setForm(null)}
                />
            ) : null}
        </>
    );
}
