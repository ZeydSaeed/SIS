import { Plus, RotateCcw, SquareFunction, Trash2, PencilLine, Search } from 'lucide-react';
import { useState } from 'react';
import { AttendanceTable, useAttendanceSelection, WindowFact, type AttendanceColumn } from '@/components/attendance/attendance-chrome';
import { SisMultiSelect } from '@/components/sis/sis-multi-select';
import { GradingWindow, gradingPost } from '@/components/grading/grading-chrome';
import { RegistryListField, RegistryTextField } from '@/components/organization/registry-sheet';
import { ResultsCellInput } from '@/components/results/results-chrome';
import { Button } from '@/components/ui/button';
import { t } from '@/i18n';

/** «مخططات الدرجات» tools (owner's requests, 2026-12-04): function library, school types, terms, item form. */

export type FunctionDef = { code: string; excel: string; category: string; arg: string | null; default: string | null; conditional: boolean; branches: boolean };
export type FunctionParams = { op: string; value: string; then?: string; else?: string; then_value?: string; else_value?: string };
export type ItemType = { id: number; category: number; code: number; name: string; status: number };
export type YearTerm = { id: number; code: string; name: string; order: number; start: string; end: string; used: boolean };

/** Built-in types a school may rename or hide («أخرى» / «مخصص» are no longer offered). */
export const BUILT_IN_COMPONENTS = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13];
export const BUILT_IN_EVALUATIONS = [1, 2, 3, 4, 5];

/** One list per category: the system's types (renamed / hidden by the school) then the school's own. */
export function typeRows(itemTypes: ItemType[], category: 1 | 2): Array<{ key: string; code: number; name: string; system: boolean; hidden: boolean; id: number | null }> {
    const g = t().grading;
    const builtIn = category === 1 ? BUILT_IN_COMPONENTS : BUILT_IN_EVALUATIONS;
    const base = (code: number) => (category === 1 ? g.componentType[code] : g.deliveryMode[code]);
    const system = builtIn.map((code) => {
        const o = itemTypes.find((x) => x.category === category && x.code === code);

        return { key: `s${code}`, code, name: o && o.status === 1 ? o.name : base(code), system: true, hidden: o?.status === 2, id: o?.id ?? null };
    });
    const own = itemTypes.filter((x) => x.category === category && x.code >= 100 && x.status === 1).map((x) => ({ key: `o${x.id}`, code: x.code, name: x.name, system: false, hidden: false, id: x.id }));

    return [...system, ...own];
}

/** The name of a type code (renamed built-in, school type, else the system's). */
export function typeName(itemTypes: ItemType[], category: 1 | 2, code: number | null): string {
    if (code === null) {
        return '—';
    }
    const o = itemTypes.find((x) => x.category === category && x.code === code && (x.status === 1 || code >= 100));
    const g = t().grading;

    return o?.status === 1 ? o.name : (category === 1 ? g.componentType[code] : g.deliveryMode[code]) ?? String(code);
}

// ── «إدراج دالة» ──────────────────────────────────────────────────────────────────────────────────────────────────

const RECENT_KEY = 'sis.grading.functions.recent';

function recentFunctions(): string[] {
    try {
        return JSON.parse(window.localStorage.getItem(RECENT_KEY) ?? '[]') as string[];
    } catch {
        return [];
    }
}

/** «إدراج دالة» — the spreadsheet's «Insert Function»: search, category, the list, its syntax and description, its arguments. */
export function FunctionPicker({ functions, value, arg, params, onPick, onClose }: { functions: FunctionDef[]; value: string; arg: string; params: FunctionParams | null; onPick: (code: string, arg: string, params: FunctionParams | null) => void; onClose: () => void }) {
    const f = t().grading.functions;
    const [recent] = useState(recentFunctions);
    const [category, setCategory] = useState(recent.length > 0 ? 'recent' : 'all');
    const [typed, setTyped] = useState('');
    const [search, setSearch] = useState('');
    const [chosen, setChosen] = useState(value || (functions[0]?.code ?? ''));
    const [number, setNumber] = useState(arg);
    const [cond, setCond] = useState<FunctionParams>(params ?? { op: '>=', value: '50', then: 'average', else: 'min' });
    const words = search.trim().toLowerCase();
    const rows = functions.filter((x) =>
        words !== ''
            ? [x.code, x.excel, f.names[x.code], f.descriptions[x.code]].some((s) => (s ?? '').toLowerCase().includes(words))
            : category === 'recent'
              ? recent.includes(x.code)
              : category === 'all' || x.category === category,
    );
    const def = functions.find((x) => x.code === chosen) ?? null;
    const columns: AttendanceColumn<FunctionDef>[] = [
        {
            id: 'excel',
            header: f.excel,
            kind: 'name',
            cell: (row) => (
                <button type="button" dir="ltr" className="sis-grading-fn" aria-pressed={row.code === chosen} onClick={() => setChosen(row.code)}>
                    {row.excel}
                </button>
            ),
            text: (row) => row.excel,
            sort: false,
        },
        { id: 'arabic', header: f.arabic, kind: 'text', cell: (row) => f.names[row.code], sort: false },
        { id: 'category', header: f.categoryColumn, kind: 'text', cell: (row) => f.categories[row.category], sort: false },
    ];
    const pick = () => {
        if (def === null) {
            return;
        }
        try {
            window.localStorage.setItem(RECENT_KEY, JSON.stringify([def.code, ...recent.filter((c) => c !== def.code)].slice(0, 10)));
        } catch {
            // Storage may be unavailable.
        }
        onPick(def.code, def.arg ? number.trim() || def.default || '' : '', def.conditional ? cond : null);
    };
    const numeric = (v: string | undefined) => v !== undefined && v.trim() !== '' && Number.isFinite(Number(v)) && Number(v) >= 0 && Number(v) <= 100;
    const condOk = def === null || !def.conditional || (numeric(cond.value) && (!def.branches || ((cond.then !== 'value' || numeric(cond.then_value)) && (cond.else !== 'value' || numeric(cond.else_value)))));
    const resultOptions = Object.entries(f.results).map(([v, label]) => ({ value: v, label }));

    return (
        <GradingWindow
            title={f.title}
            wide
            confirmLabel={f.pick}
            confirmDisabled={def === null || !condOk}
            onConfirm={pick}
            onClose={onClose}
            sections={[
                {
                    id: 'grading-function-find',
                    title: f.title,
                    content: (
                        <div className="grid grid-cols-1 gap-x-4 md:grid-cols-[1fr_auto_1fr] md:items-end">
                            <RegistryTextField label={f.searchLabel} editing value={typed} onChange={setTyped} />
                            <Button type="button" variant="outline" onClick={() => setSearch(typed)}>
                                <Search className="size-4" aria-hidden /> {f.go}
                            </Button>
                            <RegistryListField
                                label={f.category}
                                editing
                                value={category}
                                display={f.categories[category]}
                                options={['recent', 'all', 'math', 'statistical', 'logical'].map((c) => ({ value: c, label: f.categories[c] }))}
                                onChange={(v) => {
                                    setCategory(v);
                                    setSearch('');
                                    setTyped('');
                                }}
                            />
                        </div>
                    ),
                },
                {
                    id: 'grading-function-list',
                    title: f.list,
                    plain: true,
                    content: (
                        <div className="sis-grading-fn-list">
                            <AttendanceTable caption={f.list} storageKey="grading-functions" rows={rows} rowKey={(row) => functions.indexOf(row)} columns={columns} emptyText="—" onOpen={(row) => { setChosen(row.code); }} fit={false} pageSize={60} />
                        </div>
                    ),
                },
                {
                    id: 'grading-function-detail',
                    title: def === null ? f.description : `${def.excel} — ${f.names[def.code]}`,
                    content:
                        def === null ? (
                            <p className="sis-admission-sheet__label">—</p>
                        ) : (
                            <div className="flex min-w-0 flex-col gap-2">
                                <p dir="ltr" className="sis-grading-fn-syntax">
                                    {f.syntaxes[def.code]}
                                </p>
                                <p className="sis-admission-sheet__label">{f.descriptions[def.code]}</p>
                                <div className="grid grid-cols-1 gap-x-4 md:grid-cols-3">
                                    {def.arg ? <RegistryTextField label={f.argNames[def.arg]} editing dir="ltr" value={number === '' ? (def.default ?? '') : number} onChange={setNumber} /> : null}
                                    {def.conditional ? (
                                        <>
                                            <RegistryListField label={f.operator} editing value={cond.op} display={f.operators[cond.op]} options={Object.entries(f.operators).map(([v, label]) => ({ value: v, label }))} onChange={(v) => setCond({ ...cond, op: v })} />
                                            <RegistryTextField label={f.conditionValue} editing dir="ltr" value={cond.value} onChange={(v) => setCond({ ...cond, value: v })} />
                                        </>
                                    ) : null}
                                    {def.branches ? (
                                        <>
                                            <RegistryListField label={f.then} editing value={cond.then ?? 'average'} display={f.results[cond.then ?? 'average']} options={resultOptions} onChange={(v) => setCond({ ...cond, then: v })} />
                                            {cond.then === 'value' ? <RegistryTextField label={f.thenValue} editing dir="ltr" value={cond.then_value ?? ''} onChange={(v) => setCond({ ...cond, then_value: v })} /> : null}
                                            <RegistryListField label={f.else} editing value={cond.else ?? 'min'} display={f.results[cond.else ?? 'min']} options={resultOptions} onChange={(v) => setCond({ ...cond, else: v })} />
                                            {cond.else === 'value' ? <RegistryTextField label={f.elseValue} editing dir="ltr" value={cond.else_value ?? ''} onChange={(v) => setCond({ ...cond, else_value: v })} /> : null}
                                        </>
                                    ) : null}
                                </div>
                                <p className="sis-admission-sheet__label">{f.help}</p>
                            </div>
                        ),
                },
            ]}
        />
    );
}

// ── «أنواع المكوّن / التقويم» ────────────────────────────────────────────────────────────────────────────────────

type TypeRow = ReturnType<typeof typeRows>[number] & { n: number };
type TypeForm = { row: TypeRow | null; name: string; source: 'system' | 'school'; code: string; active: boolean };

/**
 * The system's types and the school's own in one table: «تحرير» edits names and states in the table, «تعديل» opens
 * the form (name, source, state, code); a removed type can be brought back.
 */
export function ItemTypesWindow({ category, itemTypes, canConfigure, onClose, reopen }: { category: 1 | 2; itemTypes: ItemType[]; canConfigure: boolean; onClose: () => void; reopen: () => void }) {
    const sc = t().grading.schemes;
    const g = t().grading;
    const rows: TypeRow[] = typeRows(itemTypes, category).map((r, i) => ({ ...r, n: i + 1 }));
    const selection = useAttendanceSelection(rows, (row) => row.n, `grading-item-types-${category}`);
    const picked = selection.targets.length === 1 ? selection.targets[0] : null;
    const [form, setForm] = useState<TypeForm | null>(null);
    const [inline, setInline] = useState<Record<number, { name: string; active: boolean }> | null>(null);
    const title = category === 1 ? sc.typesComponent : sc.typesEvaluation;
    const builtIn = category === 1 ? BUILT_IN_COMPONENTS : BUILT_IN_EVALUATIONS;
    const usedCodes = new Set(itemTypes.filter((x) => x.category === category).map((x) => x.code));
    const nextCodes = (() => {
        const out: number[] = [];
        for (let c = 100; out.length < 20 && c < 1000; c++) {
            if (!usedCodes.has(c)) {
                out.push(c);
            }
        }

        return out;
    })();
    const stateOptions = [{ value: '1', label: sc.typeActive }, { value: '0', label: sc.typeHidden }];
    // One row's save: a system type → its school override; a school type → itself (new: with the chosen code).
    const body = (f: TypeForm): Record<string, unknown> => {
        const name = f.name.trim();
        if (f.source === 'system') {
            return f.active ? { category, built_in_code: Number(f.code), name } : { category, built_in_code: Number(f.code), archive: true };
        }
        if (f.row === null) {
            return { category, name, code: Number(f.code) };
        }

        return f.active ? { category, type_id: f.row.id, name } : { category, type_id: f.row.id, archive: true };
    };
    const openForm = (row: TypeRow | null) =>
        setForm(row === null
            ? { row: null, name: '', source: 'school', code: String(nextCodes[0] ?? 100), active: true }
            : { row, name: row.name, source: row.system ? 'system' : 'school', code: String(row.code), active: !row.hidden });
    const saveInline = () => {
        if (inline === null) {
            return;
        }
        const changed = rows.filter((r) => inline[r.n] && (inline[r.n].name.trim() !== r.name || inline[r.n].active === r.hidden));
        const next = (i: number) => {
            if (i >= changed.length) {
                setInline(null);
                selection.clear();

                return;
            }
            const r = changed[i];
            gradingPost('/exams/schemes/types', body({ row: r, name: inline[r.n].name, source: r.system ? 'system' : 'school', code: String(r.code), active: inline[r.n].active }), { onSuccess: () => next(i + 1) });
        };
        next(0);
    };
    const codeOptions = form === null
        ? []
        : form.row !== null
          ? [{ value: form.code, label: form.code }]
          : form.source === 'system'
            ? builtIn.map((c) => ({ value: String(c), label: `${c} — ${category === 1 ? g.componentType[c] : g.deliveryMode[c]}` }))
            : nextCodes.map((c) => ({ value: String(c), label: String(c) }));

    return (
        <>
            <GradingWindow
                title={title}
                wide
                onClose={onClose}
                reopen={reopen}
                footer={
                    canConfigure ? (
                        <>
                            <Button type="button" variant="outline" onClick={() => openForm(null)}>
                                <Plus className="size-4" aria-hidden /> {sc.typeNew}
                            </Button>
                            {inline === null ? (
                                <Button type="button" variant="outline" disabled={selection.targets.length === 0} onClick={() => { const next: Record<number, { name: string; active: boolean }> = {}; selection.targets.forEach((r) => { next[r.n] = { name: r.name, active: !r.hidden }; }); setInline(next); }}>
                                    <PencilLine className="size-4" aria-hidden /> {sc.typeEdit}
                                </Button>
                            ) : (
                                <>
                                    <Button type="button" onClick={saveInline}>
                                        {sc.typeSaveAll}
                                    </Button>
                                    <Button type="button" variant="outline" onClick={() => setInline(null)}>
                                        {g.common.cancel}
                                    </Button>
                                </>
                            )}
                            <Button type="button" variant="outline" disabled={picked === null || inline !== null} onClick={() => picked && openForm(picked)}>
                                <PencilLine className="size-4" aria-hidden /> {sc.typeModify}
                            </Button>
                            {picked?.hidden ? (
                                <Button type="button" variant="outline" onClick={() => picked && openForm(picked)}>
                                    <RotateCcw className="size-4" aria-hidden /> {sc.typeRestore}
                                </Button>
                            ) : (
                                <Button type="button" variant="outline" disabled={selection.targets.length === 0 || inline !== null} onClick={() => {
                                    const list = selection.targets.filter((r) => !r.hidden);
                                    const next = (i: number) => (i < list.length ? gradingPost('/exams/schemes/types', body({ row: list[i], name: list[i].name, source: list[i].system ? 'system' : 'school', code: String(list[i].code), active: false }), { onSuccess: () => next(i + 1) }) : selection.clear());
                                    next(0);
                                }}>
                                    <Trash2 className="size-4" aria-hidden /> {sc.typeArchive}
                                </Button>
                            )}
                        </>
                    ) : undefined
                }
                sections={[
                    {
                        id: `grading-types-${category}`,
                        title,
                        plain: true,
                        content: (
                            <AttendanceTable
                                caption={title}
                                storageKey={`grading-item-types-${category}`}
                                rows={rows}
                                rowKey={(row) => row.n}
                                columns={[
                                    {
                                        id: 'name',
                                        header: sc.typeName,
                                        kind: 'plain',
                                        sort: false,
                                        cell: (row) => (inline?.[row.n] ? <ResultsCellInput label={`${sc.typeName}: ${row.name}`} value={inline[row.n].name} onChange={(v) => setInline({ ...inline, [row.n]: { ...inline[row.n], name: v } })} /> : row.hidden ? <s>{row.name}</s> : row.name),
                                    },
                                    { id: 'source', header: sc.typeSource, kind: 'text', sort: false, cell: (row) => (row.system ? sc.typeSystem : sc.typeSchool) },
                                    {
                                        id: 'state',
                                        header: g.common.status,
                                        kind: 'plain',
                                        sort: false,
                                        cell: (row) =>
                                            inline?.[row.n] ? (
                                                <select className="sis-att-cell-input" aria-label={`${g.common.status}: ${row.name}`} value={inline[row.n].active ? '1' : '0'} onChange={(e) => setInline({ ...inline, [row.n]: { ...inline[row.n], active: e.target.value === '1' } })}>
                                                    {stateOptions.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                                                </select>
                                            ) : row.hidden ? sc.typeHidden : sc.typeActive,
                                    },
                                    { id: 'code', header: sc.code, kind: 'num', sort: false, cell: (row) => <span dir="ltr">{row.code}</span> },
                                ]}
                                emptyText={sc.typeEmpty}
                                selection={selection}
                                onOpen={(row) => canConfigure && inline === null && openForm(row)}
                                fit={false}
                                pageSize={100}
                            />
                        ),
                    },
                ]}
            />
            {form !== null ? (
                <GradingWindow
                    title={form.row === null ? `${sc.typeNew} — ${title}` : `${sc.typeModify} — ${form.row.name}`}
                    columns={2}
                    confirmLabel={g.common.save}
                    confirmDisabled={form.active && form.name.trim() === ''}
                    onConfirm={() => gradingPost('/exams/schemes/types', body(form), { onSuccess: () => { setForm(null); selection.clear(); } })}
                    onClose={() => setForm(null)}
                    sections={[
                        {
                            id: 'grading-type-form',
                            title,
                            content: (
                                <>
                                    <RegistryTextField label={sc.typeName} editing required value={form.name} onChange={(v) => setForm({ ...form, name: v })} />
                                    <RegistryListField
                                        label={sc.typeSource}
                                        editing={form.row === null}
                                        value={form.source}
                                        display={form.source === 'system' ? sc.typeSystem : sc.typeSchool}
                                        options={[{ value: 'school', label: sc.typeSchool }, { value: 'system', label: sc.typeSystem }]}
                                        onChange={(v) => setForm({ ...form, source: v as 'system' | 'school', code: v === 'system' ? String(builtIn[0]) : String(nextCodes[0] ?? 100) })}
                                    />
                                    <RegistryListField label={g.common.status} editing value={form.active ? '1' : '0'} display={form.active ? sc.typeActive : sc.typeHidden} options={stateOptions} onChange={(v) => setForm({ ...form, active: v === '1' })} />
                                    <RegistryListField label={sc.code} editing={form.row === null} value={form.code} display={codeOptions.find((o) => o.value === form.code)?.label ?? form.code} options={codeOptions} onChange={(v) => setForm({ ...form, code: v, name: form.source === 'system' && form.name === '' ? (codeOptions.find((o) => o.value === v)?.label.split(' — ')[1] ?? '') : form.name })} />
                                </>
                            ),
                        },
                    ]}
                />
            ) : null}
        </>
    );
}

// ── «الفصول الدراسية» ────────────────────────────────────────────────────────────────────────────────────────────

type TermRow = { key: number; id: number | null; code: string; name: string; order: string; start: string; end: string; used: boolean };

/** The year's terms split evenly over the year by a pattern (two terms, courses, Bologna …); existing terms kept by order. */
function patternRows(pattern: string, year: { start: string; end: string }, current: TermRow[]): TermRow[] {
    const sc = t().grading.schemes;
    const names = sc.patternNames[pattern] ?? [];
    const start = new Date(`${year.start}T00:00:00Z`).getTime();
    const end = new Date(`${year.end}T00:00:00Z`).getTime();
    const day = 86400000;
    const span = Math.floor((end - start) / day) + 1;
    const iso = (ms: number) => new Date(ms).toISOString().slice(0, 10);

    return names.map((name, i) => {
        const from = start + Math.floor((span * i) / names.length) * day;
        const to = start + (Math.floor((span * (i + 1)) / names.length) - 1) * day;
        const old = current.find((r) => Number(r.order) === i + 1);

        return { key: old?.key ?? Date.now() + i, id: old?.id ?? null, code: `${sc.patternCodes[pattern] ?? 'T'}${i + 1}`, name, order: String(i + 1), start: iso(from), end: iso(to), used: old?.used ?? false };
    });
}

/** «الفصول الدراسية»: the year's terms (shared by every school), edited as one list, from a pattern or by hand. */
export function TermsWindow({ yearId, year, terms, canEdit, onClose, reopen }: { yearId: number; year: { start: string; end: string; name: string } | null; terms: YearTerm[]; canEdit: boolean; onClose: () => void; reopen: () => void }) {
    const sc = t().grading.schemes;
    const g = t().grading;
    const [rows, setRows] = useState<TermRow[]>(() => terms.map((x) => ({ key: x.id, id: x.id, code: x.code, name: x.name, order: String(x.order), start: x.start, end: x.end, used: x.used })));
    const [pattern, setPattern] = useState('custom');
    const set = (key: number, patch: Partial<TermRow>) => setRows(rows.map((r) => (r.key === key ? { ...r, ...patch } : r)));
    const cell = (row: TermRow, field: 'code' | 'name' | 'order' | 'start' | 'end', label: string, type: 'text' | 'number' | 'date' = 'text', width?: string) =>
        canEdit ? <ResultsCellInput label={`${label}: ${row.name}`} type={type} width={width} value={row[field]} onChange={(v) => set(row.key, { [field]: v })} /> : <span dir={type === 'text' ? undefined : 'ltr'}>{row[field]}</span>;
    const columns: AttendanceColumn<TermRow>[] = [
        { id: 'order', header: sc.termOrder, kind: 'plain', cell: (row) => cell(row, 'order', sc.termOrder, 'number', '4rem'), sort: false },
        { id: 'code', header: sc.termCode, kind: 'plain', cell: (row) => cell(row, 'code', sc.termCode, 'text', '6rem'), sort: false },
        { id: 'name', header: sc.termName, kind: 'plain', cell: (row) => cell(row, 'name', sc.termName), sort: false },
        { id: 'start', header: sc.termStart, kind: 'plain', cell: (row) => cell(row, 'start', sc.termStart, 'date'), sort: false },
        { id: 'end', header: sc.termEnd, kind: 'plain', cell: (row) => cell(row, 'end', sc.termEnd, 'date'), sort: false },
        {
            id: 'remove',
            header: sc.termsRemove,
            kind: 'plain',
            cell: (row) =>
                row.used ? (
                    <span className="sis-admission-sheet__label">{sc.termUsed}</span>
                ) : canEdit ? (
                    <Button type="button" variant="outline" aria-label={`${sc.termsRemove}: ${row.name}`} onClick={() => setRows(rows.filter((r) => r.key !== row.key))}>
                        <Trash2 className="size-4" aria-hidden />
                    </Button>
                ) : null,
            sort: false,
        },
    ];
    const save = () =>
        gradingPost('/exams/schemes/terms', {
            academic_year_id: yearId,
            terms: rows.map((r) => ({ id: r.id, code: r.code.trim(), name: r.name.trim(), order: Number(r.order), start: r.start, end: r.end })),
        }, { onSuccess: onClose });
    const lastEnd = rows.reduce((m, r) => (r.end > m ? r.end : m), year?.start ?? '');

    return (
        <GradingWindow
            title={`${sc.termsEdit}${year ? ` — ${year.name}` : ''}`}
            wide
            confirmLabel={canEdit ? g.common.save : undefined}
            confirmDisabled={rows.length === 0 || rows.some((r) => r.code.trim() === '' || r.name.trim() === '' || r.start === '' || r.end === '')}
            onConfirm={canEdit ? save : undefined}
            onClose={onClose}
            reopen={reopen}
            footer={
                canEdit ? (
                    <Button type="button" variant="outline" onClick={() => setRows([...rows, { key: Date.now(), id: null, code: `T${rows.length + 1}`, name: '', order: String(rows.length + 1), start: lastEnd, end: year?.end ?? lastEnd, used: false }])}>
                        <Plus className="size-4" aria-hidden /> {sc.termsAdd}
                    </Button>
                ) : undefined
            }
            sections={[
                {
                    id: 'grading-terms-pattern',
                    title: sc.termsPattern,
                    content: (
                        <div className="grid grid-cols-1 gap-x-4 md:grid-cols-[1fr_auto] md:items-end">
                            <RegistryListField label={sc.termsPattern} editing={canEdit} value={pattern} display={sc.patterns[pattern]} options={Object.entries(sc.patterns).map(([v, label]) => ({ value: v, label }))} onChange={setPattern} />
                            <Button type="button" variant="outline" disabled={!canEdit || pattern === 'custom' || year === null} onClick={() => year && setRows(patternRows(pattern, year, rows))}>
                                {sc.termsApply}
                            </Button>
                            <p className="sis-admission-sheet__label md:col-span-2">{canEdit ? sc.termsShared : sc.termsNoRight}</p>
                            {year ? <WindowFact label={sc.termsTitle} value={<span dir="ltr">{`${year.start} → ${year.end}`}</span>} /> : null}
                        </div>
                    ),
                },
                { id: 'grading-terms-list', title: sc.termsTitle, plain: true, content: <AttendanceTable caption={sc.termsTitle} storageKey="grading-year-terms" rows={rows} rowKey={(row) => row.key} columns={columns} emptyText="—" fit={false} pageSize={20} /> },
            ]}
        />
    );
}

// ── The item form (a scheme's item, or a template's node) ────────────────────────────────────────────────────

export type ItemForm = {
    mode: 'add' | 'edit';
    id: number | null;
    parent_id: number | null;
    kind: string;
    title: string;
    title_en: string;
    /** «رمز الاختصار»: the short code shown as the item's column heading (e.g. «ش 1»). */
    abbreviation: string;
    max: string;
    weight: string;
    pass: string;
    /** '' = «بلا»: a heading («عنوان») that only groups the items under it. */
    aggregation: string;
    /** «نوع الامتحان»: `d:1`…`d:5` (system) or `e:100`… (the school's own). */
    evaluation: string;
    component: string;
    term: string;
    required: boolean;
    fn: string;
    fnArg: string;
    fnParams: FunctionParams | null;
    /** «البند الرئيسي»: the parent's key ('' = top level). */
    parent: string;
    /** «يُحسب من»: the keys of the items this computed item combines. */
    sources: string[];
    isFinal: boolean;
    /** «موزون»: the weights given here to the items this one combines (key → %). */
    weights?: Record<string, string>;
};

export const KIND_CHILDREN: Record<number, number[]> = { 0: [1, 2], 1: [1, 2], 2: [3], 3: [4], 4: [] };

/** The delivery mode and evaluation type stored for a form's «نوع التقويم» choice. */
export function evaluationOf(value: string): { delivery: number; evaluation: number | null } {
    const [kind, code] = value.split(':');

    return kind === 'e' ? { delivery: 6, evaluation: Number(code) } : { delivery: Number(code) || 1, evaluation: null };
}

export function evaluationValue(delivery: number | null, evaluation: number | null): string {
    return evaluation !== null ? `e:${evaluation}` : `d:${delivery ?? 1}`;
}

export function ItemFormWindow({
    form,
    setForm,
    title,
    kindOptions,
    termOptions,
    inheritedTerm,
    parentOptions,
    sourceOptions,
    weightRows,
    itemTypes,
    functions,
    onConfirm,
    onClose,
}: {
    form: ItemForm;
    setForm: (f: ItemForm) => void;
    title: string;
    kindOptions: Array<{ value: string; label: string }>;
    termOptions: Array<{ value: string; label: string }>;
    /** «الفصل الدراسي (موروث من …)»: the label and term name when the chosen parent sets the term. */
    inheritedTerm: { label: string; name: string } | null;
    /** «البند الرئيسي»: the items this item may sit under ('' = top level). */
    parentOptions: Array<{ value: string; label: string }>;
    /** «يُحسب من»: the items with a mark this item may combine (values starting with «#» are heading rows). */
    sourceOptions: Array<{ value: string; label: string }>;
    /** «موزون»: the items this one combines and their current weight. */
    weightRows: Array<{ key: string; label: string; weight: string }>;
    itemTypes: ItemType[];
    functions: FunctionDef[];
    onConfirm: () => void;
    onClose: () => void;
}) {
    const g = t().grading;
    const sc = g.schemes;
    const fx = g.functions;
    const [picking, setPicking] = useState(false);
    const heading = form.kind === '1' && form.aggregation === '';
    const computed = form.kind === '1' && form.aggregation !== '';
    const components = [{ value: '', label: '—' }, ...typeRows(itemTypes, 1).filter((r) => !r.hidden || String(r.code) === form.component).map((r) => ({ value: String(r.code), label: r.name }))];
    const evaluations = typeRows(itemTypes, 2).filter((r) => !r.hidden || (r.system ? `d:${r.code}` : `e:${r.code}`) === form.evaluation).map((r) => ({ value: r.system ? `d:${r.code}` : `e:${r.code}`, label: r.name }));
    if (!evaluations.some((o) => o.value === form.evaluation)) {
        evaluations.push({ value: form.evaluation, label: typeName(itemTypes, 2, Number(form.evaluation.split(':')[1])) });
    }
    const fnLabel = form.fn === '' ? sc.functionPick : `${functions.find((x) => x.code === form.fn)?.excel ?? form.fn} — ${fx.names[form.fn] ?? ''}${form.fnArg ? ` (${form.fnArg})` : ''}${form.fnParams ? ` [${form.fnParams.op} ${form.fnParams.value}%]` : ''}`;
    const multi = { className: 'sis-admission-sheet-list-select', triggerClassName: 'sis-admission-sheet__control sis-admission-draft-select', menuClassName: 'sis-admission-sheet-list-select__menu' };
    const yesNo = [{ value: '1', label: sc.yes }, { value: '0', label: sc.no }];
    // «نوع البند»: محسوب / درجة مُدخلة / عنوان (a heading is a calculated-kind item without aggregation); the parts
    // (مكوّن / مكوّن فرعي) only where the chosen parent takes them. An item being edited may change its type too
    // (the server refuses it once marks were entered on it, or when the items under it do not fit the new type).
    const kindValue = form.kind === '1' ? (form.aggregation === '' ? 'h' : 'c') : form.kind === '2' ? 'e' : form.kind;
    const allowed = kindOptions.map((o) => o.value);
    const kindChoices = [
        ...(allowed.includes('1') ? [{ value: 'c', label: sc.kindComputed }] : []),
        ...(allowed.includes('2') ? [{ value: 'e', label: g.itemKind[2] }] : []),
        ...(allowed.includes('1') ? [{ value: 'h', label: sc.heading }] : []),
        ...kindOptions.filter((o) => o.value === '3' || o.value === '4'),
    ];
    const chooseKind = (v: string) =>
        setForm(
            v === 'h'
                ? { ...form, kind: '1', aggregation: '', sources: [], isFinal: false, weight: '', pass: '', component: '', term: '' }
                : v === 'c'
                  ? { ...form, kind: '1', aggregation: form.aggregation === '' ? '1' : form.aggregation }
                  : v === 'e'
                    ? { ...form, kind: '2', max: form.max === '' ? '100' : form.max, sources: [] }
                    : { ...form, kind: v },
        );

    return (
        <>
            <GradingWindow
                title={title}
                columns={2}
                confirmLabel={g.common.save}
                confirmDisabled={form.title.trim() === '' || (form.kind === '1' && form.aggregation === '4' && form.fn === '')}
                onConfirm={onConfirm}
                onClose={onClose}
                sections={[
                    {
                        id: 'scheme-item',
                        title: heading ? sc.heading : g.itemKind[Number(form.kind)],
                        content: (
                            <>
                                <RegistryListField label={sc.kind} editing required value={kindValue} display={kindChoices.find((o) => o.value === kindValue)?.label ?? '—'} options={kindChoices} onChange={chooseKind} />
                                <RegistryListField label={sc.parentLabel} editing value={form.parent} display={parentOptions.find((o) => o.value === form.parent)?.label ?? sc.parentNone} options={parentOptions} onChange={(v) => setForm({ ...form, parent: v })} />
                                <RegistryTextField label={sc.itemTitle} editing required value={form.title} onChange={(v) => setForm({ ...form, title: v })} />
                                <RegistryTextField label={sc.abbreviation} editing value={form.abbreviation} onChange={(v) => setForm({ ...form, abbreviation: v })} />
                                <RegistryTextField label={sc.titleEn} editing dir="ltr" value={form.title_en} onChange={(v) => setForm({ ...form, title_en: v })} />
                                {heading ? null : form.kind === '1' ? (
                                    <RegistryListField
                                        label={sc.aggregationLabel}
                                        editing
                                        value={form.aggregation}
                                        display={g.aggregation[Number(form.aggregation)] ?? '—'}
                                        options={[1, 2, 3, 4].map((x) => ({ value: String(x), label: g.aggregation[x] }))}
                                        onChange={(v) => {
                                            setForm({ ...form, aggregation: v, ...(v === '' ? { sources: [], isFinal: false } : {}) });
                                            if (v === '4' && form.fn === '') {
                                                setPicking(true);
                                            }
                                        }}
                                    />
                                ) : (
                                    <RegistryTextField label={sc.maxScore} editing required dir="ltr" value={form.max} onChange={(v) => setForm({ ...form, max: v })} />
                                )}
                                {form.kind === '1' && form.aggregation === '4' ? (
                                    <label className="sis-admission-sheet__field">
                                        <span className="sis-admission-sheet__label">
                                            {sc.functionLabel}
                                            <span aria-hidden="true"> *</span>
                                        </span>
                                        <Button type="button" variant="outline" className="justify-start" onClick={() => setPicking(true)}>
                                            <SquareFunction className="size-4" aria-hidden />
                                            {fnLabel}
                                        </Button>
                                    </label>
                                ) : null}
                                {computed ? (
                                    <label className="flex min-w-0 flex-col gap-1">
                                        <span className="sis-admission-sheet__label">{sc.sourcesLabel}</span>
                                        <SisMultiSelect values={form.sources} options={sourceOptions} allLabel="—" ariaLabel={sc.sourcesLabel} wrapChosen onChange={(values) => setForm({ ...form, sources: values })} {...multi} />
                                    </label>
                                ) : null}
                                {form.kind === '2' ? <RegistryListField label={sc.delivery} editing required value={form.evaluation} display={evaluations.find((o) => o.value === form.evaluation)?.label ?? '—'} options={evaluations} onChange={(v) => setForm({ ...form, evaluation: v })} /> : null}
                                {form.kind === '2' || computed ? (
                                    inheritedTerm !== null ? (
                                        <RegistryTextField label={inheritedTerm.label} editing={false} value={inheritedTerm.name} onChange={() => undefined} />
                                    ) : (
                                        <RegistryListField label={sc.academicTerm} editing value={form.term} display={termOptions.find((o) => o.value === form.term)?.label ?? '—'} options={termOptions} onChange={(v) => setForm({ ...form, term: v })} />
                                    )
                                ) : null}
                                {heading ? null : (
                                    <>
                                        <RegistryTextField label={sc.passLabel} editing dir="ltr" value={form.pass} onChange={(v) => setForm({ ...form, pass: v })} />
                                        <RegistryListField label={sc.component} editing value={form.component} display={components.find((o) => o.value === form.component)?.label ?? '—'} options={components} onChange={(v) => setForm({ ...form, component: v })} />
                                        <RegistryListField label={sc.requiredLabel} editing value={form.required ? '1' : '0'} display={form.required ? g.gradebook.required : g.gradebook.optional} options={[{ value: '1', label: g.gradebook.required }, { value: '0', label: g.gradebook.optional }]} onChange={(v) => setForm({ ...form, required: v === '1' })} />
                                    </>
                                )}
                                {computed && form.aggregation === '3' ? (
                                    <div className="sis-branches-field--wide flex min-w-0 flex-col gap-1">
                                        <span className="sis-admission-sheet__label">{sc.weightsTitle.replace(':sum', String(weightRows.reduce((sum, w) => sum + (Number(form.weights?.[w.key] ?? w.weight) || 0), 0)))}</span>
                                        {weightRows.length === 0 ? (
                                            <p className="sis-admission-sheet__label">{sc.weightsEmpty}</p>
                                        ) : (
                                            <div className="grid grid-cols-1 gap-x-4 md:grid-cols-2">
                                                {weightRows.map((w) => (
                                                    <RegistryTextField key={w.key} label={`${w.label} — ${sc.weightLabel}`} editing dir="ltr" value={form.weights?.[w.key] ?? w.weight} onChange={(v) => setForm({ ...form, weights: { ...(form.weights ?? {}), [w.key]: v } })} />
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                ) : null}
                                {computed ? <RegistryListField label={sc.finalLabel} editing value={form.isFinal ? '1' : '0'} display={form.isFinal ? sc.yes : sc.no} options={yesNo} onChange={(v) => setForm({ ...form, isFinal: v === '1' })} /> : null}
                                <p className="sis-admission-sheet__label sis-branches-field--wide">{heading ? sc.headingHint : computed ? `${sc.sourcesHint} ${sc.finalHint}` : sc.termHint}</p>
                            </>
                        ),
                    },
                ]}
            />
            {picking ? (
                <FunctionPicker
                    functions={functions}
                    value={form.fn}
                    arg={form.fnArg}
                    params={form.fnParams}
                    onPick={(code, arg, params) => {
                        setForm({ ...form, aggregation: '4', fn: code, fnArg: arg, fnParams: params });
                        setPicking(false);
                    }}
                    onClose={() => setPicking(false)}
                />
            ) : null}
        </>
    );
}

/** The request body of an item form (scheme item, or a template node with `term_order`). */
export function itemBody(f: ItemForm, term: number | null) {
    const kind = Number(f.kind);
    const ev = evaluationOf(f.evaluation);
    const formula = kind === 1 && f.aggregation === '4';

    return {
        kind,
        title: f.title.trim(),
        titles: [f.title.trim()],
        title_en: f.title_en.trim() || null,
        abbreviation: f.abbreviation.trim() || null,
        max: kind === 1 ? null : f.max.trim() || null,
        weight: f.weight.trim() || null,
        pass: f.pass.trim() || null,
        aggregation: kind === 1 && f.aggregation !== '' ? Number(f.aggregation) : null,
        delivery_mode: kind === 2 ? ev.delivery : null,
        evaluation_type: kind === 2 ? ev.evaluation : null,
        component_type: f.component === '' ? null : Number(f.component),
        term_id: kind <= 2 ? term : null,
        is_required: f.required,
        function_code: formula ? f.fn || null : null,
        function_arg: formula ? f.fnArg || null : null,
        function_params: formula ? f.fnParams : null,
        sources: kind === 1 && f.aggregation !== '' && f.sources.length > 0 ? f.sources.map(Number) : null,
        is_final: f.isFinal && kind === 1 && f.aggregation !== '',
    };
}
