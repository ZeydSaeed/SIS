import { router, usePage } from '@inertiajs/react';
import { Send, Save } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { t } from '@/i18n';
import { resolveUiMessage } from '@/lib/resolve-ui-message';

type Column = { id: number; title: string; max: string | null; required: boolean };
type Cell = { value: string | null; editable: boolean };
type Row = { enrollment_id: number; name: string; code: string | null; cells: Record<string, Cell> };

export type Teaching = {
    ready: boolean;
    reason?: 'not_prepared' | 'no_year';
    section_id?: number | null;
    subject_id?: number | null;
    item_id?: number | null;
    error?: string | null;
    /** The gradebook's own entry rules read beforehand (DEC-086): closed = shown read only. */
    entry?: { open: boolean; reason: 'blocked' | 'closed' | 'window' | 'view' | null };
    /** DEC-087: a granted subject is shown read only (approved marks only). */
    view_only?: boolean;
    picker?: {
        sections: Array<{ id: number; name: string; class_name: string }>;
        subjects: Array<{ id: number; name: string; view_only?: boolean }>;
        periods: Array<{ id: number; title: string; status: number }>;
    } | null;
    sheet?: {
        period: { id: number; title: string };
        columns: Column[];
        rows: Row[];
        status: number;
        lock_version: number | null;
        steps: string[];
        stats: { students: number; missing: number };
    } | null;
};

/** A fresh key per write — getRandomValues works on plain http too (the school network). */
function newKey(prefix: string): string {
    return `${prefix}-${Array.from(crypto.getRandomValues(new Uint8Array(12)), (b) => b.toString(16).padStart(2, '0')).join('')}`;
}

/**
 * «موادي» on the teacher's code portal (DEC-086, part 4a): the teacher's own section → subject → period, then one card
 * per student with a field per component. Only the cells the server marks editable can be typed in; saving sends only
 * what changed; «إرسال للاعتماد» when the server offers that step. Every rule is the gradebook's, on the server.
 */
export function TeacherEntry({ teaching, homePath }: { teaching: Teaching; homePath: string }) {
    const tt = t().portalTeacher;
    const flash = (usePage().props as { flash?: { success?: string | null; error?: string | null } }).flash;
    const sheet = teaching.sheet ?? null;
    const original = useMemo(() => {
        const map: Record<string, string> = {};
        for (const row of sheet?.rows ?? []) {
            for (const [itemId, cell] of Object.entries(row.cells)) {
                map[`${row.enrollment_id}:${itemId}`] = cell.value ?? '';
            }
        }

        return map;
    }, [sheet]);
    const [values, setValues] = useState<Record<string, string>>(original);
    const [busy, setBusy] = useState(false);
    useEffect(() => setValues(original), [original]);

    const changed = Object.entries(values).filter(([key, value]) => value.trim() !== (original[key] ?? '').trim());

    if (!teaching.ready) {
        return <Notice>{teaching.reason === 'no_year' ? tt.noYear : tt.notPrepared}</Notice>;
    }
    const picker = teaching.picker;
    const visit = (next: Partial<Record<'section_id' | 'subject_id' | 'item_id', number | null>>) => {
        const query = { section_id: teaching.section_id, subject_id: teaching.subject_id, item_id: teaching.item_id, ...next };
        router.get(homePath, Object.fromEntries(Object.entries(query).filter(([, v]) => v !== null && v !== undefined)) as Record<string, number>, {
            preserveScroll: true,
            preserveState: true,
            only: ['teaching'],
        });
    };
    const base = { section_id: teaching.section_id, subject_id: teaching.subject_id, item_id: teaching.item_id, lock_version: sheet?.lock_version ?? null };
    const save = () => {
        const rows = changed.map(([key, value]) => {
            const [enrollmentId, itemId] = key.split(':').map(Number);

            return { enrollment_id: enrollmentId, item_id: itemId, value: value.trim() };
        });
        router.post(`${homePath.replace(/\/home$/, '')}/marks`, { ...base, rows }, {
            preserveScroll: true,
            headers: { 'X-Idempotency-Key': newKey('portal-marks') },
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });
    };
    const submit = () => {
        if (!window.confirm(tt.submitConfirm)) {
            return;
        }
        router.post(`${homePath.replace(/\/home$/, '')}/submit`, base, {
            preserveScroll: true,
            headers: { 'X-Idempotency-Key': newKey('portal-submit') },
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });
    };
    const entryOpen = teaching.entry?.open !== false;
    const editable = entryOpen && (sheet?.rows ?? []).some((row) => Object.values(row.cells).some((c) => c.editable));

    return (
        <section className="flex flex-col gap-4" aria-label={tt.title}>
            <h2 className="text-lg font-semibold">{tt.title}</h2>
            <FlashLine flash={flash} />

            {picker && picker.sections.length === 0 ? (
                <Notice>{tt.nothingAssigned}</Notice>
            ) : picker ? (
                <div className="grid grid-cols-1 gap-3 rounded-lg border border-(--sis-mist)/40 bg-white p-4 sm:grid-cols-3">
                    <Choice label={tt.section} value={teaching.section_id} onChange={(v) => visit({ section_id: v, item_id: null })}
                        options={picker.sections.map((s) => ({ id: s.id, label: `${s.class_name} ${s.name}`.trim() }))} />
                    <Choice label={tt.subject} value={teaching.subject_id} onChange={(v) => visit({ subject_id: v, item_id: null })}
                        options={picker.subjects.map((s) => ({ id: s.id, label: s.view_only ? `${s.name} — ${tt.viewOthers.badge}` : s.name }))} />
                    <Choice label={tt.period} value={teaching.item_id} disabled={!teaching.section_id || !teaching.subject_id}
                        onChange={(v) => visit({ item_id: v })}
                        options={picker.periods.map((p) => ({ id: p.id, label: `${p.title} — ${tt.status[p.status] ?? ''}` }))} />
                </div>
            ) : null}

            {teaching.error === 'portal.teacher.not_approved' ? (
                <Notice>{tt.viewOthers.notApproved}</Notice>
            ) : teaching.error ? (
                <Notice tone="error">{resolveUiMessage(teaching.error)}</Notice>
            ) : null}

            {sheet ? (
                <div className="flex flex-col gap-3">
                    <div className="flex flex-wrap items-center justify-between gap-2 text-sm text-(--sis-steel)">
                        <span className="rounded-full bg-(--sis-steel) px-3 py-1 text-white">{tt.status[sheet.status] ?? ''}</span>
                        <span>
                            {sheet.stats.students} {tt.students} · {sheet.stats.missing} {tt.missing}
                        </span>
                    </div>
                    {editable ? <p className="text-xs text-(--sis-steel)">{tt.hint}</p> : <Notice>{teaching.view_only ? tt.viewOthers.hint : entryOpen ? tt.readOnly : tt.entryClosed[teaching.entry?.reason ?? 'closed']}</Notice>}

                    <ul className="flex flex-col gap-2">
                        {sheet.rows.map((row) => (
                            <li key={row.enrollment_id} className="rounded-lg border border-(--sis-mist)/40 bg-white p-3">
                                <p className="mb-2 font-medium wrap-break-word">{row.name}</p>
                                <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                    {sheet.columns.map((col) => {
                                        const key = `${row.enrollment_id}:${col.id}`;
                                        const cell = row.cells[String(col.id)];
                                        const dirty = (values[key] ?? '').trim() !== (original[key] ?? '').trim();

                                        return (
                                            <label key={col.id} className="flex flex-col gap-1 text-xs text-(--sis-steel)">
                                                <span className="truncate">
                                                    {col.title}
                                                    {col.max ? <span dir="ltr"> /{Number(col.max)}</span> : null}
                                                </span>
                                                <input
                                                    value={values[key] ?? ''}
                                                    onChange={(e) => setValues({ ...values, [key]: e.target.value })}
                                                    disabled={!cell?.editable || !entryOpen || busy}
                                                    inputMode="decimal"
                                                    enterKeyHint="next"
                                                    dir="ltr"
                                                    maxLength={20}
                                                    aria-label={`${row.name} — ${col.title}`}
                                                    className={`h-11 rounded-md border px-2 text-center text-base text-(--sis-oxford) tabular-nums disabled:bg-(--sis-pearl)/60 ${dirty ? 'border-amber-500 bg-amber-50' : 'border-(--sis-mist)'}`}
                                                />
                                            </label>
                                        );
                                    })}
                                </div>
                            </li>
                        ))}
                    </ul>

                    {editable || (entryOpen && sheet.steps.includes('submit')) ? (
                        <div className="sticky bottom-0 flex flex-wrap items-center gap-2 border-t border-(--sis-mist)/40 bg-(--sis-pearl) py-3"
                            style={{ paddingBottom: 'max(0.75rem, env(safe-area-inset-bottom))' }}>
                            {editable ? (
                                <button type="button" onClick={save} disabled={busy || changed.length === 0}
                                    className="inline-flex h-11 flex-1 items-center justify-center gap-2 rounded-md bg-(--sis-night) px-4 text-white disabled:opacity-50 sm:flex-none">
                                    <Save className="size-4" aria-hidden />
                                    {busy ? tt.saving : tt.save}
                                    {changed.length > 0 ? <span className="rounded-full bg-white/20 px-2 text-xs">{changed.length}</span> : null}
                                </button>
                            ) : null}
                            {entryOpen && sheet.steps.includes('submit') ? (
                                <button type="button" onClick={submit} disabled={busy || changed.length > 0}
                                    title={changed.length > 0 ? tt.unsaved : undefined}
                                    className="inline-flex h-11 flex-1 items-center justify-center gap-2 rounded-md border border-(--sis-night) bg-white px-4 disabled:opacity-50 sm:flex-none">
                                    <Send className="size-4" aria-hidden />
                                    {tt.submit}
                                </button>
                            ) : null}
                        </div>
                    ) : null}
                </div>
            ) : teaching.ready && picker && picker.sections.length > 0 ? (
                <Notice>{tt.pickHint}</Notice>
            ) : null}
        </section>
    );
}

function Choice({ label, value, options, onChange, disabled }: {
    label: string;
    value: number | null | undefined;
    options: Array<{ id: number; label: string }>;
    onChange: (id: number | null) => void;
    disabled?: boolean;
}) {
    const tt = t().portalTeacher;

    return (
        <label className="flex flex-col gap-1 text-sm">
            <span className="text-xs text-(--sis-steel)">{label}</span>
            <select
                value={value ?? ''}
                disabled={disabled}
                onChange={(e) => onChange(e.target.value === '' ? null : Number(e.target.value))}
                className="h-11 rounded-md border border-(--sis-mist) bg-white px-2 disabled:opacity-50"
            >
                <option value="">{tt.choose}</option>
                {options.map((o) => (
                    <option key={o.id} value={o.id}>
                        {o.label}
                    </option>
                ))}
            </select>
        </label>
    );
}

function Notice({ children, tone }: { children: React.ReactNode; tone?: 'error' }) {
    return (
        <p role={tone === 'error' ? 'alert' : 'status'}
            className={`rounded-lg border border-dashed p-4 text-center text-sm ${tone === 'error' ? 'border-red-300 bg-red-50 text-red-800' : 'border-(--sis-mist) text-(--sis-steel)'}`}>
            {children}
        </p>
    );
}

function FlashLine({ flash }: { flash?: { success?: string | null; error?: string | null } }) {
    const tt = t().portalTeacher;
    if (flash?.error) {
        return <Notice tone="error">{flash.error === 'portal.teacher.not_prepared' ? tt.notPrepared : resolveUiMessage(flash.error)}</Notice>;
    }
    if (flash?.success) {
        const saved = /^portal\.teacher\.saved\?saved=(\d+)$/.exec(flash.success);
        const text = saved ? tt.saved(Number(saved[1])) : flash.success === 'portal.teacher.submitted' ? tt.submitted : null;

        return text ? (
            <p role="status" className="rounded-lg bg-emerald-50 p-3 text-center text-sm text-emerald-900">
                {text}
            </p>
        ) : null;
    }

    return null;
}
