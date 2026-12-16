import { useMemo, useState } from 'react';
import {
    RegistryListField,
    RegistrySheetDialog,
    RegistryTextField,
} from '@/components/organization/registry-sheet';
import { SheetSection } from '@/components/sis/admission-sheet';
import { Button } from '@/components/ui/button';
import { t } from '@/i18n';

export type IdCodeCategory = {
    id: number;
    kind: number;
    name: string;
    prefix: string;
    role_code: string | null;
    validity_mode: number;
    validity_value: number | null;
    renew_on_promotion: boolean;
    active: boolean;
    active_codes: number;
    open_duties: number;
};

export type IdCodePerson = { type: string; id: number; name: string };

export type IdCodeHistoryRow = {
    id: number;
    code: string;
    previous_code: string | null;
    status: number;
    end_reason: number | null;
    valid_from: string;
    valid_until: string | null;
    issued_at: string;
    ended_at: string | null;
    category: string;
    issued_by: string | null;
    ended_by: string | null;
};

type Send = (method: 'post' | 'patch', url: string, data: Record<string, unknown>) => Promise<boolean>;

const LOOK_ALIKE = ['I', 'O', 'L'];

/** The «أخرى» choice in a list: the user types their own value instead of a listed one. */
export const OTHER = '__other';

/** What «إضافة منصب» had filled in, kept while a new position is added through «أخرى». */
export type DutyDraft = { category_id: string; person: string; title: string; effective_from: string; issue_code: boolean };

/**
 * «إضافة فئة» / «تعديل الفئة»: the name, the first letter (all of A–Z), the validity, and for students the promotion rule.
 * `presetKind` opens a new category on that kind (from «إضافة منصب» › «أخرى»); `onSaved` gets the saved name.
 */
export function CategoryDialog({
    category,
    categories,
    letters,
    saving,
    send,
    onClose,
    presetKind,
    onSaved,
}: {
    category: IdCodeCategory | null;
    categories: IdCodeCategory[];
    letters: string[];
    saving: boolean;
    send: Send;
    onClose: () => void;
    presetKind?: number;
    onSaved?: (name: string) => void;
}) {
    const c = t().idCodes;
    const [suggestion, setSuggestion] = useState('');
    // «الفئة لـ» › «أخرى» (owner's choice, 2026-12-15): a group the school names itself (السائقون، الحراس…). It is held
    // like a position — a teacher, employee or account is given it from «إضافة منصب» — so it is saved as kind 3.
    const [otherKind, setOtherKind] = useState(false);
    const [form, setForm] = useState({
        kind: String(category?.kind ?? presetKind ?? 3),
        name: category?.name ?? '',
        prefix: category?.prefix ?? '',
        role_code: category?.role_code ?? '',
        validity_mode: String(category?.validity_mode ?? 1),
        validity_value: category?.validity_value !== null && category?.validity_value !== undefined ? String(category.validity_value) : '',
        renew_on_promotion: category?.renew_on_promotion ?? false,
        is_active: category?.active ?? true,
    });
    const set = (key: keyof typeof form) => (value: string | boolean) => setForm((current) => ({ ...current, [key]: value }));
    const used = useMemo(
        () => new Map(categories.filter((item) => item.active && item.id !== category?.id).map((item) => [item.prefix, item.name])),
        [categories, category],
    );
    const takesValue = form.validity_mode === '2' || form.validity_mode === '3';
    const isStudents = form.kind === '1';
    const valid = form.name.trim() !== '' && /^[A-Z]$/.test(form.prefix) && (!takesValue || Number(form.validity_value) >= 1);

    const save = async () => {
        const payload = {
            kind: Number(form.kind),
            name: form.name.trim(),
            prefix: form.prefix,
            role_code: form.role_code.trim() === '' ? null : form.role_code.trim(),
            validity_mode: Number(form.validity_mode),
            validity_value: takesValue ? Number(form.validity_value) : null,
            renew_on_promotion: isStudents && form.renew_on_promotion,
            is_active: form.is_active,
        };
        const ok = category === null ? await send('post', '/id-codes/categories', payload) : await send('patch', `/id-codes/categories/${category.id}`, payload);
        if (ok) {
            if (onSaved !== undefined) {
                onSaved(payload.name);
            } else {
                onClose();
            }
        }
    };

    return (
        <RegistrySheetDialog
            title={category === null ? (presetKind === 3 ? c.actions.addPosition : c.actions.addCategory) : c.actions.editCategory}
            className="sis-branches-sheet sis-timetable-sheet sis-rooms-form sis-rooms-sheet sis-rooms-three sis-leave-window"
            onClose={onClose}
        >
            <SheetSection id="id-code-category" title={c.category.section}>
                <div className="sis-admission-sheet__row sis-admission-sheet__row--full sis-branches-sheet__row">
                    <RegistryListField
                        label={c.category.kind}
                        editing={category === null && presetKind === undefined}
                        required
                        value={otherKind ? OTHER : form.kind}
                        display={otherKind ? c.category.other : (c.kinds[Number(form.kind)] ?? '—')}
                        options={[...[1, 2, 3].map((kind) => ({ value: String(kind), label: c.kinds[kind] })), { value: OTHER, label: c.category.other }]}
                        onChange={(value) => {
                            const other = value === OTHER;
                            setOtherKind(other);
                            setSuggestion('');
                            setForm((current) => ({ ...current, kind: other ? '3' : value, ...(other ? { name: '', role_code: '' } : {}) }));
                        }}
                        fieldClassName="sis-branches-field--wide"
                    />
                    {form.kind === '3' && category === null && !otherKind ? (
                        <RegistryListField
                            label={c.category.suggestion}
                            editing
                            value={suggestion}
                            display={suggestion === OTHER ? c.category.other : suggestion || '—'}
                            options={[
                                { value: '', label: '—' },
                                ...c.dutySuggestions.map((item) => ({ value: item.name, label: item.name })),
                                { value: OTHER, label: c.category.other },
                            ]}
                            onChange={(value) => {
                                setSuggestion(value);
                                if (value === OTHER) {
                                    // «أخرى»: a position not in the list — the user types its name below.
                                    setForm((current) => ({ ...current, name: '', role_code: '' }));

                                    return;
                                }
                                const picked = c.dutySuggestions.find((item) => item.name === value);
                                if (picked !== undefined) {
                                    setForm((current) => ({ ...current, name: picked.name, role_code: picked.role }));
                                }
                            }}
                            fieldClassName="sis-branches-field--wide"
                        />
                    ) : null}
                    <RegistryTextField
                        label={form.kind === '3' && !otherKind ? c.category.positionName : c.category.name}
                        editing
                        required
                        value={form.name}
                        onChange={set('name')}
                        fieldClassName="sis-branches-field--wide"
                    />
                    {otherKind ? <p className="sis-timetable-sheet__hint sis-branches-field--wide">{c.category.otherKindHint}</p> : null}
                    {suggestion === OTHER ? <p className="sis-timetable-sheet__hint sis-branches-field--wide">{c.category.otherHint}</p> : null}
                    <RegistryListField
                        label={c.category.prefix}
                        editing
                        required
                        value={form.prefix}
                        display={form.prefix || '—'}
                        options={letters.map((letter) => {
                            const owner = used.get(letter);
                            const notes = [owner !== undefined ? `${c.category.prefixUsed}: ${owner}` : null, LOOK_ALIKE.includes(letter) ? c.category.lookAlike : null].filter(Boolean);

                            return { value: letter, label: notes.length > 0 ? `${letter} — ${notes.join('، ')}` : letter };
                        })}
                        onChange={set('prefix')}
                    />
                    <RegistryListField
                        label={c.category.validityMode}
                        editing
                        required
                        value={form.validity_mode}
                        display={c.validity[Number(form.validity_mode)] ?? '—'}
                        options={[1, 2, 3, 4].map((mode) => ({ value: String(mode), label: c.validity[mode] }))}
                        onChange={set('validity_mode')}
                    />
                    {takesValue ? (
                        <RegistryTextField
                            label={`${c.category.validityValue} (${c.validity[Number(form.validity_mode)]})`}
                            editing
                            required
                            type="number"
                            dir="ltr"
                            value={form.validity_value}
                            onChange={set('validity_value')}
                        />
                    ) : null}
                    {isStudents ? (
                        <RegistryListField
                            label={c.category.renewOnPromotion}
                            editing
                            value={form.renew_on_promotion ? '1' : '0'}
                            display={form.renew_on_promotion ? c.category.yes : c.category.no}
                            options={[
                                { value: '0', label: c.category.no },
                                { value: '1', label: c.category.yes },
                            ]}
                            onChange={(value) => set('renew_on_promotion')(value === '1')}
                            fieldClassName="sis-branches-field--wide"
                        />
                    ) : null}
                    <RegistryListField
                        label={c.category.active}
                        editing
                        value={form.is_active ? '1' : '0'}
                        display={form.is_active ? c.category.yes : c.category.no}
                        options={[
                            { value: '1', label: c.category.yes },
                            { value: '0', label: c.category.no },
                        ]}
                        onChange={(value) => set('is_active')(value === '1')}
                    />
                    <p className="sis-timetable-sheet__hint sis-branches-field--wide">{c.category.prefixHint}</p>
                    {isStudents ? <p className="sis-timetable-sheet__hint sis-branches-field--wide">{c.category.renewOnPromotionHint}</p> : null}
                </div>
            </SheetSection>
            <div className="sis-admission-sheet__actions">
                <Button type="button" variant="outline" disabled={saving} onClick={onClose}>
                    {c.category.cancel}
                </Button>
                <Button type="button" disabled={saving || !valid} onClick={() => void save()}>
                    {c.category.save}
                </Button>
            </div>
        </RegistrySheetDialog>
    );
}

/**
 * «إضافة منصب»: a position (duty category), the person (teacher / employee / account), the start date, and whether to
 * issue its code now. «أخرى» in the position list hands the draft to `onAddPosition`, which adds the new position and
 * reopens this dialog with `draft` and `pickName` (the new position is then selected).
 */
export function DutyDialog({
    categories,
    people,
    saving,
    send,
    onClose,
    onAddPosition,
    draft,
    pickName,
}: {
    categories: IdCodeCategory[];
    people: IdCodePerson[];
    saving: boolean;
    send: Send;
    onClose: () => void;
    onAddPosition?: (draft: DutyDraft) => void;
    draft?: DutyDraft | null;
    pickName?: string | null;
}) {
    const c = t().idCodes;
    const duties = categories.filter((item) => item.kind === 3 && item.active);
    const picked = pickName ? duties.find((item) => item.name === pickName.trim()) : undefined;
    const [form, setForm] = useState<DutyDraft>(() => ({
        ...(draft ?? {
            category_id: duties[0] !== undefined ? String(duties[0].id) : '',
            person: '',
            title: '',
            effective_from: new Date().toISOString().slice(0, 10),
            issue_code: true,
        }),
        ...(picked !== undefined ? { category_id: String(picked.id) } : {}),
    }));
    const set = (key: keyof typeof form) => (value: string | boolean) => setForm((current) => ({ ...current, [key]: value }));
    const personOptions = people.map((person) => ({
        value: `${person.type}:${person.id}`,
        label: `${person.name} — ${c.duty.personTypes[person.type] ?? person.type}`,
    }));
    const valid = form.category_id !== '' && form.person !== '' && form.effective_from !== '';

    const save = async () => {
        const [personType, personId] = form.person.split(':');
        const ok = await send('post', '/id-codes/duties', {
            category_id: Number(form.category_id),
            person_type: personType,
            person_id: Number(personId),
            title: form.title.trim() === '' ? null : form.title.trim(),
            effective_from: form.effective_from,
            issue_code: form.issue_code,
        });
        if (ok) {
            onClose();
        }
    };

    return (
        <RegistrySheetDialog
            title={c.actions.addDuty}
            className="sis-branches-sheet sis-timetable-sheet sis-rooms-form sis-rooms-sheet sis-rooms-three sis-leave-window"
            onClose={onClose}
        >
            <SheetSection id="id-code-duty" title={c.duty.section}>
                <div className="sis-admission-sheet__row sis-admission-sheet__row--full sis-branches-sheet__row">
                    {duties.length === 0 ? <p className="sis-timetable-sheet__hint sis-branches-field--wide">{c.duty.noCategories}</p> : null}
                    <RegistryListField
                        label={c.duty.category}
                        editing
                        required
                        value={form.category_id}
                        display={duties.find((item) => String(item.id) === form.category_id)?.name ?? '—'}
                        options={[
                            ...duties.map((item) => ({ value: String(item.id), label: `${item.name} (${item.prefix})` })),
                            ...(onAddPosition !== undefined ? [{ value: OTHER, label: c.duty.other }] : []),
                        ]}
                        onChange={(value) => {
                            if (value === OTHER) {
                                onAddPosition?.(form);

                                return;
                            }
                            set('category_id')(value);
                        }}
                        fieldClassName="sis-branches-field--wide"
                    />
                    <RegistryListField
                        label={c.duty.person}
                        editing
                        required
                        value={form.person}
                        display={personOptions.find((option) => option.value === form.person)?.label ?? '—'}
                        options={personOptions}
                        onChange={set('person')}
                        fieldClassName="sis-branches-field--wide"
                    />
                    <RegistryTextField label={c.duty.title} editing value={form.title} onChange={set('title')} fieldClassName="sis-branches-field--wide" />
                    <RegistryTextField label={c.duty.from} editing required type="date" dir="ltr" value={form.effective_from} onChange={set('effective_from')} />
                    <RegistryListField
                        label={c.duty.issueCode}
                        editing
                        value={form.issue_code ? '1' : '0'}
                        display={form.issue_code ? c.category.yes : c.category.no}
                        options={[
                            { value: '1', label: c.category.yes },
                            { value: '0', label: c.category.no },
                        ]}
                        onChange={(value) => set('issue_code')(value === '1')}
                    />
                </div>
            </SheetSection>
            <div className="sis-admission-sheet__actions">
                <Button type="button" variant="outline" disabled={saving} onClick={onClose}>
                    {c.duty.cancel}
                </Button>
                <Button type="button" disabled={saving || !valid} onClick={() => void save()}>
                    {c.duty.save}
                </Button>
            </div>
        </RegistrySheetDialog>
    );
}

/** «السجل»: every code a holder was given, newest first. */
export function HistoryDialog({ name, rows, onClose }: { name: string; rows: IdCodeHistoryRow[] | null; onClose: () => void }) {
    const h = t().idCodes.history;

    return (
        <RegistrySheetDialog
            title={`${h.title} — ${name}`}
            className="sis-branches-sheet sis-timetable-sheet sis-rooms-form sis-rooms-sheet sis-leave-window sis-idcode-history-sheet"
            onClose={onClose}
        >
            <div className="sis-admission-periods-table sis-admission-drafts-table">
                {/* The table scrolls inside the window (both ways) — the window keeps its smaller, centred size. */}
                <div className="sis-admission-drafts-table__scroller" data-allow-x-scroll>
                    <table>
                        <caption className="sr-only">{h.title}</caption>
                        <thead>
                            <tr>
                                <th>{h.code}</th>
                                <th>{h.status}</th>
                                <th>{h.validFrom}</th>
                                <th>{h.validUntil}</th>
                                <th>{h.category}</th>
                                <th>{h.issuedBy}</th>
                                <th>{h.endedAt}</th>
                                <th>{h.previous}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows === null || rows.length === 0 ? (
                                <tr className="sis-attendance-table__empty">
                                    <td colSpan={8}>{rows === null ? '…' : h.empty}</td>
                                </tr>
                            ) : (
                                rows.map((row) => (
                                    <tr key={row.id}>
                                        <td className="sis-admission-drafts-table__text">
                                            <bdi dir="ltr">{row.code}</bdi>
                                        </td>
                                        <td className="sis-admission-drafts-table__text">
                                            {h.statuses[row.status] ?? '—'}
                                            {row.end_reason !== null ? ` — ${h.reasons[row.end_reason] ?? ''}` : ''}
                                        </td>
                                        <td className="sis-admission-drafts-table__text">
                                            <bdi dir="ltr">{row.valid_from}</bdi>
                                        </td>
                                        <td className="sis-admission-drafts-table__text">
                                            <bdi dir="ltr">{row.valid_until ?? '—'}</bdi>
                                        </td>
                                        <td className="sis-admission-drafts-table__text">{row.category}</td>
                                        <td className="sis-admission-drafts-table__text">{row.issued_by ?? '—'}</td>
                                        <td className="sis-admission-drafts-table__text">
                                            <bdi dir="ltr">{row.ended_at?.slice(0, 16) ?? '—'}</bdi>
                                        </td>
                                        <td className="sis-admission-drafts-table__text">
                                            <bdi dir="ltr">{row.previous_code ?? '—'}</bdi>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
            <div className="sis-admission-sheet__actions">
                <Button type="button" variant="outline" onClick={onClose}>
                    {h.close}
                </Button>
            </div>
        </RegistrySheetDialog>
    );
}
