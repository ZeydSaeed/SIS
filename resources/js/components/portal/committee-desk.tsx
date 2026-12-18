import { router, usePage } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { useState } from 'react';
import { t } from '@/i18n';
import { resolveUiMessage } from '@/lib/resolve-ui-message';

type Sheet = {
    id: number;
    status: number;
    item: string;
    subject: string;
    section: string;
    class_name: string;
    teachers: string | null;
    entered: number;
    expected: number;
    percent: number;
    audit: { verdict: number; note: string | null } | null;
};

export type Desk = {
    ready: boolean;
    memberships: Array<{ committee_id: number; committee: string; role: number }>;
    abilities: string[];
    counts?: Record<string, number>;
    sheets?: { rows: Sheet[]; total: number; page: number; per_page: number; status: number };
    deadlines?: Array<{ id: number; title: string; closes_at: string }>;
    teachers?: Array<{ id: number; name: string; sheets: number; approved: number; in_review: number; draft: number; late: number }>;
    members?: Array<{ id: number; name: string; role: number; committee: string }>;
};

function newKey(prefix: string): string {
    return `${prefix}-${Array.from(crypto.getRandomValues(new Uint8Array(12)), (b) => b.toString(16).padStart(2, '0')).join('')}`;
}

/**
 * The exam committee's desk on the code portal (DEC-088): the member's committees and roles, then only what those
 * roles allow — monitoring every sheet of the year (everyone), auditing (auditor / member / chair), approving and
 * returning (chair), notices (rapporteur / chair), extensions (chair), the minutes (rapporteur / chair). Every action is
 * checked again on the server.
 */
export function CommitteeDesk({ desk, homePath }: { desk: Desk; homePath: string }) {
    const d = t().portalTeacher.desk;
    const status = t().portalTeacher.status;
    const flash = (usePage().props as { flash?: { success?: string | null; error?: string | null } }).flash;
    const can = (a: string) => desk.abilities.includes(a);
    const tabs = ['monitor', 'notify', 'extend', 'minutes'].filter((tab) => (tab === 'monitor' ? can('monitor') : can(tab)));
    const [tab, setTab] = useState(tabs[0] ?? 'monitor');
    const [busy, setBusy] = useState(false);
    const base = homePath.replace(/\/home$/, '');
    const post = (path: string, data: Record<string, unknown>) =>
        router.post(`${base}/${path}`, data as never, {
            preserveScroll: true,
            headers: { 'X-Idempotency-Key': newKey(`desk-${path}`) },
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });
    const write = desk.ready;

    return (
        <section className="flex flex-col gap-4" aria-label={d.title}>
            <h2 className="text-lg font-semibold">{d.title}</h2>
            {flash?.error ? (
                <p role="alert" className="rounded-lg bg-red-50 p-3 text-center text-sm text-red-800">
                    {d.flash[flash.error] ?? resolveUiMessage(flash.error)}
                </p>
            ) : flash?.success && d.flash[flash.success] ? (
                <p role="status" className="rounded-lg bg-emerald-50 p-3 text-center text-sm text-emerald-900">
                    {d.flash[flash.success]}
                </p>
            ) : null}

            <div className="rounded-lg border border-(--sis-mist)/40 bg-white p-3 text-sm">
                <span className="text-(--sis-steel)">{d.memberships}: </span>
                {desk.memberships.map((m) => `${m.committee} (${d.roles[m.role] ?? ''})`).join('، ')}
            </div>
            {!write ? <p className="rounded-lg border border-dashed border-(--sis-mist) p-3 text-center text-sm text-(--sis-steel)">{d.notPrepared}</p> : null}

            {desk.counts ? (
                <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                    {(['sheets', 'draft', 'in_review', 'approved', 'late', 'correction'] as const).map((key) => (
                        <div key={key} className="rounded-lg border border-(--sis-mist)/40 bg-white p-3">
                            <p className="text-xs text-(--sis-steel)">{d.counts[key]}</p>
                            <p className="text-xl font-semibold tabular-nums" dir="ltr">{desk.counts?.[key] ?? 0}</p>
                        </div>
                    ))}
                </div>
            ) : null}

            {tabs.length > 1 ? (
                <div className="flex flex-wrap gap-2" role="tablist">
                    {tabs.map((key) => (
                        <button key={key} type="button" role="tab" aria-selected={tab === key} onClick={() => setTab(key)}
                            className={`min-h-10 rounded-md px-3 text-sm ${tab === key ? 'bg-(--sis-night) text-white' : 'border border-(--sis-mist) bg-white'}`}>
                            {d.tabs[key]}
                        </button>
                    ))}
                </div>
            ) : null}

            {tab === 'monitor' && desk.sheets ? (
                <div className="flex flex-col gap-2">
                    <select
                        value={desk.sheets.status}
                        onChange={(e) => router.get(homePath, e.target.value === '0' ? {} : { status: e.target.value }, { preserveScroll: true, preserveState: true, only: ['desk'] })}
                        className="h-11 w-full rounded-md border border-(--sis-mist) bg-white px-2 sm:w-64"
                        aria-label={d.columns.status}
                    >
                        <option value="0">{d.statusAll}</option>
                        {[1, 2, 3, 4, 5].map((s) => (
                            <option key={s} value={s}>{status[s]}</option>
                        ))}
                    </select>
                    {desk.sheets.rows.length === 0 ? <p className="p-4 text-center text-sm text-(--sis-steel)">{d.empty}</p> : null}
                    <ul className="flex flex-col gap-2">
                        {desk.sheets.rows.map((sheet) => (
                            <li key={sheet.id} className="rounded-lg border border-(--sis-mist)/40 bg-white p-3">
                                <div className="flex flex-wrap items-baseline justify-between gap-2">
                                    <p className="font-medium">{sheet.subject} — {`${sheet.class_name} ${sheet.section}`.trim()}</p>
                                    <span className="rounded-full bg-(--sis-pearl) px-2 py-0.5 text-xs">{status[sheet.status]}</span>
                                </div>
                                <p className="mt-1 text-xs text-(--sis-steel)">
                                    {sheet.item} · {sheet.teachers ?? '—'} · <span dir="ltr">{sheet.entered}/{sheet.expected} ({sheet.percent}%)</span>
                                    {sheet.audit ? ` · ${d.columns.audit}: ${sheet.audit.verdict === 1 ? d.audit.ok : d.audit.fix}` : ''}
                                </p>
                                {write ? (
                                    <div className="mt-2 flex flex-wrap gap-2">
                                        {can('audit') ? (
                                            <>
                                                <button type="button" disabled={busy} onClick={() => post('audit', { sheet_ids: [sheet.id], verdict: 1 })}
                                                    className="min-h-10 rounded-md border border-emerald-600 px-3 text-sm text-emerald-800">{d.audit.ok}</button>
                                                <button type="button" disabled={busy}
                                                    onClick={() => { const note = window.prompt(d.audit.notePrompt); if (note && note.trim().length >= 3) post('audit', { sheet_ids: [sheet.id], verdict: 2, note }); }}
                                                    className="min-h-10 rounded-md border border-amber-600 px-3 text-sm text-amber-800">{d.audit.fix}</button>
                                            </>
                                        ) : null}
                                        {can('decide') && (sheet.status === 2 || sheet.status === 3) ? (
                                            <>
                                                <button type="button" disabled={busy} onClick={() => post('decide', { sheet_id: sheet.id, decision: 'approve' })}
                                                    className="min-h-10 rounded-md bg-(--sis-night) px-3 text-sm text-white">{d.approve}</button>
                                                <button type="button" disabled={busy}
                                                    onClick={() => { const note = window.prompt(d.returnPrompt); if (note && note.trim() !== '') post('decide', { sheet_id: sheet.id, decision: 'return', note }); }}
                                                    className="min-h-10 rounded-md border border-red-600 px-3 text-sm text-red-700">{d.return}</button>
                                            </>
                                        ) : null}
                                    </div>
                                ) : null}
                            </li>
                        ))}
                    </ul>
                    {desk.sheets.total > desk.sheets.per_page ? (
                        <div className="flex items-center justify-center gap-3 text-sm">
                            {(['prev', 'next'] as const).map((dir) => {
                                const page = (desk.sheets?.page ?? 1) + (dir === 'next' ? 1 : -1);
                                const last = Math.ceil((desk.sheets?.total ?? 0) / (desk.sheets?.per_page ?? 20));

                                return (
                                    <button key={dir} type="button" disabled={page < 1 || page > last}
                                        onClick={() => router.get(homePath, { page, ...(desk.sheets?.status ? { status: desk.sheets.status } : {}) }, { preserveScroll: true, preserveState: true, only: ['desk'] })}
                                        className="min-h-10 rounded-md border border-(--sis-mist) px-3 disabled:opacity-40">
                                        {dir === 'next' ? '‹' : '›'}
                                    </button>
                                );
                            })}
                            <span dir="ltr">{desk.sheets.page} / {Math.ceil(desk.sheets.total / desk.sheets.per_page)}</span>
                        </div>
                    ) : null}
                </div>
            ) : null}

            {tab === 'notify' && write ? <NoticeForm busy={busy} onSend={(data) => post('notice', data)} /> : null}
            {tab === 'extend' && write ? <ExtendForm desk={desk} busy={busy} onGrant={(data) => post('extend', data)} /> : null}
            {tab === 'minutes' ? <Minutes desk={desk} /> : null}
        </section>
    );
}

function NoticeForm({ busy, onSend }: { busy: boolean; onSend: (data: Record<string, unknown>) => void }) {
    const d = t().portalTeacher.desk.notice;
    const [title, setTitle] = useState('');
    const [body, setBody] = useState('');

    return (
        <form className="flex flex-col gap-2 rounded-lg border border-(--sis-mist)/40 bg-white p-3" onSubmit={(e) => { e.preventDefault(); onSend({ title, body }); }}>
            <label className="flex flex-col gap-1 text-sm">{d.title}
                <input required maxLength={200} value={title} onChange={(e) => setTitle(e.target.value)} className="h-11 rounded-md border border-(--sis-mist) px-2" />
            </label>
            <label className="flex flex-col gap-1 text-sm">{d.body}
                <textarea required maxLength={2000} rows={4} value={body} onChange={(e) => setBody(e.target.value)} className="rounded-md border border-(--sis-mist) p-2" />
            </label>
            <button type="submit" disabled={busy} className="h-11 rounded-md bg-(--sis-night) text-white">{d.send}</button>
        </form>
    );
}

function ExtendForm({ desk, busy, onGrant }: { desk: Desk; busy: boolean; onGrant: (data: Record<string, unknown>) => void }) {
    const d = t().portalTeacher.desk.extend;
    const [deadline, setDeadline] = useState('');
    const [teacher, setTeacher] = useState('');
    const [until, setUntil] = useState('');
    const [reason, setReason] = useState('');

    return (
        <form className="flex flex-col gap-2 rounded-lg border border-(--sis-mist)/40 bg-white p-3"
            onSubmit={(e) => { e.preventDefault(); onGrant({ deadline_id: Number(deadline), teacher_ids: [Number(teacher)], until, reason }); }}>
            <label className="flex flex-col gap-1 text-sm">{d.deadline}
                <select required value={deadline} onChange={(e) => setDeadline(e.target.value)} className="h-11 rounded-md border border-(--sis-mist) bg-white px-2">
                    <option value="" />
                    {(desk.deadlines ?? []).map((x) => <option key={x.id} value={x.id}>{x.title} — {x.closes_at}</option>)}
                </select>
            </label>
            <label className="flex flex-col gap-1 text-sm">{d.teacher}
                <select required value={teacher} onChange={(e) => setTeacher(e.target.value)} className="h-11 rounded-md border border-(--sis-mist) bg-white px-2">
                    <option value="" />
                    {(desk.teachers ?? []).map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}
                </select>
            </label>
            <label className="flex flex-col gap-1 text-sm">{d.until}
                <input required type="datetime-local" value={until} onChange={(e) => setUntil(e.target.value)} className="h-11 rounded-md border border-(--sis-mist) px-2" dir="ltr" />
            </label>
            <label className="flex flex-col gap-1 text-sm">{d.reason}
                <input required maxLength={500} value={reason} onChange={(e) => setReason(e.target.value)} className="h-11 rounded-md border border-(--sis-mist) px-2" />
            </label>
            <button type="submit" disabled={busy} className="h-11 rounded-md bg-(--sis-night) text-white">{d.grant}</button>
        </form>
    );
}

function Minutes({ desk }: { desk: Desk }) {
    const d = t().portalTeacher.desk;

    return (
        <div className="flex flex-col gap-3 rounded-lg border border-(--sis-mist)/40 bg-white p-3">
            <button type="button" onClick={() => window.print()} className="inline-flex min-h-10 items-center gap-2 self-start rounded-md border border-(--sis-mist) px-3 text-sm print:hidden">
                <Printer className="size-4" aria-hidden /> {d.minutes.print}
            </button>
            <h3 className="font-semibold">{d.minutes.members}</h3>
            <ul className="text-sm">
                {(desk.members ?? []).map((m) => <li key={m.id}>{m.name} — {d.roles[m.role] ?? ''} ({m.committee})</li>)}
            </ul>
            <h3 className="font-semibold">{d.minutes.teachers}</h3>
            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead>
                        <tr className="text-(--sis-steel)">
                            <th className="p-1 text-start">{d.columns.teachers}</th>
                            <th className="p-1">{d.counts.sheets}</th>
                            <th className="p-1">{d.counts.approved}</th>
                            <th className="p-1">{d.counts.in_review}</th>
                            <th className="p-1">{d.counts.draft}</th>
                            <th className="p-1">{d.counts.late}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {(desk.teachers ?? []).map((x) => (
                            <tr key={x.id} className="border-t border-(--sis-pearl)">
                                <td className="p-1">{x.name}</td>
                                <td className="p-1 text-center" dir="ltr">{x.sheets}</td>
                                <td className="p-1 text-center" dir="ltr">{x.approved}</td>
                                <td className="p-1 text-center" dir="ltr">{x.in_review}</td>
                                <td className="p-1 text-center" dir="ltr">{x.draft}</td>
                                <td className="p-1 text-center" dir="ltr">{x.late}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}
