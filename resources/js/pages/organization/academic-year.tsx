import { Head, router } from '@inertiajs/react';
import {
    ArrowRight,
    CalendarDays,
    CalendarRange,
    ClipboardList,
    PartyPopper,
    Pencil,
    Save,
    Sigma,
    Trash2,
} from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import {
    AttendanceTable,
    useAttendanceSelection,
    type AttendanceColumn,
    type AttendanceSelection,
} from '@/components/attendance/attendance-chrome';
import type { PanelGroup } from '@/components/grading/grading-chrome';
import {
    RegistryListField,
    RegistrySheetDialog,
    RegistryTextField,
    useRegistryRequest,
} from '@/components/organization/registry-sheet';
import { SheetSection } from '@/components/sis/admission-sheet';
import { PageSystemShell } from '@/components/sis/page-system-shell';
import { sisListPageClass } from '@/components/sis/page-theme';
import {
    useRegisterPageRibbon,
    type PageRibbonGroup,
} from '@/components/sis/page-ribbon-context';
import { Button } from '@/components/ui/button';
import { t } from '@/i18n';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type Dated = { key?: number; id: number | null; name: string; start_date: string; end_date: string };
type TermRow = Dated & { code: string };
type TypedRow = Dated & { type: number };
/** One row of any of the three lists, as the edit window holds it. */
type AnyRow = Dated & { code?: string; type?: number };

type YearData = {
    id: number | null;
    code: string;
    name: string;
    start_date: string;
    end_date: string;
    is_current: boolean;
    status: number;
};

type Calendar = { year: YearData; terms: TermRow[]; breaks: TypedRow[]; events: TypedRow[] };

type Props = {
    year_id: number | null;
    calendar: Calendar | null;
    default_terms: TermRow[] | null;
    authorization: { can_manage: boolean };
};

type ListKey = 'terms' | 'breaks' | 'events';

type Form = {
    code: string;
    name: string;
    start_date: string;
    end_date: string;
    status: number;
    make_current: boolean;
    terms: TermRow[];
    breaks: TypedRow[];
    events: TypedRow[];
};

/** The add / edit window of one row: which list, the row (key null = a new row). */
type RowSheet = { list: ListKey; row: AnyRow; isNew: boolean };

const BASE = '/organization/academic-years';
const STATES = [1, 3, 2, 4, 5] as const;
const BREAK_TYPES = [4, 3, 5, 1] as const;
const EVENT_TYPES = [1, 2, 3, 4] as const;

function initialForm(calendar: Calendar | null, defaults: TermRow[] | null): Form {
    const year = calendar?.year;

    return {
        code: year?.code ?? '',
        name: year?.name ?? '',
        start_date: year?.start_date ?? '',
        end_date: year?.end_date ?? '',
        status: year?.status ?? 3,
        make_current: false,
        terms: keyed(calendar?.terms ?? defaults ?? []),
        breaks: keyed(calendar?.breaks ?? []),
        events: keyed(calendar?.events ?? []),
    };
}

let nextKey = 1;
/** A client-only row key (the table needs a number per row; a new row has no id yet). */
function newKey(): number {
    nextKey += 1;

    return -nextKey;
}
function keyed<R extends Dated>(rows: R[]): R[] {
    return rows.map((row) => ({ ...row, key: row.id ?? newKey() }));
}
const rowKey = (row: Dated): number => row.key ?? 0;

/** Calendar days from → to (both included); 0 when a date is missing or reversed. */
function daysBetween(from: string, to: string): number {
    if (from === '' || to === '' || to < from) {
        return 0;
    }

    return Math.round((Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86_400_000) + 1;
}

export default function AcademicYear(props: Props) {
    const y = t().academicYears;
    const title = props.calendar?.year.id ? props.calendar.year.name : y.newTitle;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: y.title, href: BASE },
        { title, href: props.year_id ? `${BASE}/${props.year_id}` : `${BASE}/create` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <AcademicYearPage key={props.year_id ?? 'new'} {...props} />
        </AppLayout>
    );
}

/**
 * One academic year's page (owner's requests, 2026-12-13), in the «نظام الدرجات» columns: the rail = the page's
 * sections, the side column = the year's summary. The terms, breaks and other items are read-only tables like the
 * other pages' (a selection column, no fields in the cells); «إضافة» / «تعديل» open a window, «حذف» is on the
 * «تحرير» tab. One save writes the year and its lists (server-checked).
 */
function AcademicYearPage({ year_id, calendar, default_terms, authorization }: Props) {
    const i18n = t();
    const y = i18n.academicYears;
    const creating = year_id === null;
    // A closed (4) / archived (5) year is read-only everywhere — reopened from the list's «تغيير الحالة».
    const locked = calendar?.year.id != null && (calendar.year.status === 4 || calendar.year.status === 5);
    const editing = authorization.can_manage && !locked;
    const request = useRegistryRequest(['calendar', 'flash']);
    const [form, setForm] = useState<Form>(() => initialForm(calendar, default_terms));
    const [saving, setSaving] = useState(false);
    const [dirty, setDirty] = useState(false);
    const [sheet, setSheet] = useState<RowSheet | null>(null);
    /** The list the last click was in: «تعديل» / «حذف» act on its selected rows. */
    const [activeList, setActiveList] = useState<ListKey>('terms');
    const refs = {
        basic: useRef<HTMLDivElement>(null),
        terms: useRef<HTMLDivElement>(null),
        breaks: useRef<HTMLDivElement>(null),
        events: useRef<HTMLDivElement>(null),
    };
    const scope = `academic-year-${year_id ?? 'new'}`;
    const selections: Record<ListKey, AttendanceSelection<AnyRow>> = {
        terms: useAttendanceSelection<AnyRow>(form.terms, rowKey, `${scope}-terms`),
        breaks: useAttendanceSelection<AnyRow>(form.breaks, rowKey, `${scope}-breaks`),
        events: useAttendanceSelection<AnyRow>(form.events, rowKey, `${scope}-events`),
    };
    const targets = selections[activeList].targets;

    const patch = (next: Partial<Form>) => {
        setForm((current) => ({ ...current, ...next }));
        setDirty(true);
    };
    const set =
        <K extends keyof Form>(key: K) =>
        (value: Form[K]) =>
            patch({ [key]: value } as Partial<Form>);

    const save = () => {
        if (saving || !editing) {
            return;
        }
        const dated = (row: Dated) => ({ id: row.id, name: row.name.trim(), start_date: row.start_date, end_date: row.end_date });
        const payload = {
            name: form.name.trim(),
            start_date: form.start_date,
            end_date: form.end_date,
            year_status: form.status,
            make_current: form.make_current,
            terms: form.terms.map((row) => ({ ...dated(row), code: row.code.trim() })),
            breaks: form.breaks.map((row) => ({ ...dated(row), type: row.type })),
            events: form.events.map((row) => ({ ...dated(row), type: row.type })),
        };
        setSaving(true);
        void (creating ? request('post', BASE, { ...payload, code: form.code.trim() }) : request('patch', `${BASE}/${year_id}`, payload))
            .then((ok) => {
                if (ok && !creating) {
                    setDirty(false);
                }
            })
            .finally(() => setSaving(false));
    };

    const openNew = (list: ListKey) => {
        setActiveList(list);
        const n = form.terms.length + 1;
        const row: AnyRow =
            list === 'terms'
                ? { id: null, code: `T${n}`, name: '', start_date: '', end_date: '' }
                : { id: null, type: list === 'breaks' ? 4 : 1, name: '', start_date: '', end_date: '' };
        setSheet({ list, row: { ...row, key: newKey() }, isNew: true });
    };
    const openEdit = (list: ListKey, row: AnyRow) => {
        setActiveList(list);
        setSheet({ list, row: { ...row }, isNew: false });
    };
    /** The window's row back into its list (added at the end, or in place). */
    const applySheet = () => {
        if (sheet === null) {
            return;
        }
        const rows = form[sheet.list] as AnyRow[];
        const next = sheet.isNew ? [...rows, sheet.row] : rows.map((row) => (rowKey(row) === rowKey(sheet.row) ? sheet.row : row));
        patch({ [sheet.list]: next } as Partial<Form>);
        setSheet(null);
    };
    const removeSelected = () => {
        const gone = targets.map(rowKey);
        if (gone.length === 0) {
            return;
        }
        patch({ [activeList]: (form[activeList] as AnyRow[]).filter((row) => !gone.includes(rowKey(row))) } as Partial<Form>);
        selections[activeList].clear();
    };

    const ribbon = useMemo(
        (): PageRibbonGroup[] => {
            const none = targets.length === 0;
            const notOne = targets.length !== 1;

            return [
                // One group on one line; colours by meaning: back = sky, save = green, term = gold, break = rose,
                // other item = education, edit = amber, delete = red.
                {
                    id: 'academic-year-actions',
                    label: y.actions,
                    commands: [
                        { id: 'academic-year-back', label: y.back, icon: ArrowRight, iconTone: 'sky', onSelect: () => router.visit(BASE) },
                        ...(editing
                            ? [
                                  { id: 'academic-year-save', label: y.save, icon: Save, iconTone: 'ok' as const, disabled: saving, onSelect: save },
                                  { id: 'academic-year-add-term', label: y.addTerm, icon: CalendarRange, iconTone: 'authority' as const, onSelect: () => openNew('terms') },
                                  { id: 'academic-year-add-break', label: y.addBreak, icon: PartyPopper, iconTone: 'rose' as const, onSelect: () => openNew('breaks') },
                                  { id: 'academic-year-add-event', label: y.addEvent, icon: ClipboardList, iconTone: 'education' as const, onSelect: () => openNew('events') },
                                  {
                                      id: 'academic-year-edit-row',
                                      label: y.edit,
                                      icon: Pencil,
                                      iconTone: 'amber' as const,
                                      tone: 'edit' as const,
                                      disabled: notOne,
                                      title: notOne ? y.rowNeedsOne : y.edit,
                                      onSelect: () => targets.length === 1 && openEdit(activeList, targets[0]),
                                  },
                                  {
                                      id: 'academic-year-delete-row',
                                      label: y.delete,
                                      icon: Trash2,
                                      iconTone: 'danger' as const,
                                      tone: 'delete' as const,
                                      disabled: none,
                                      title: none ? y.rowNeedsSelection : y.deleteRowsHint,
                                      onSelect: removeSelected,
                                  },
                              ]
                            : []),
                    ],
                },
            ];
        },
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [i18n, editing, saving, form, targets, activeList],
    );
    useRegisterPageRibbon('edit', ribbon);

    const scrollTo = (ref: React.RefObject<HTMLDivElement | null>) => ref.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    const railItems = [
        { key: 'back', label: y.back, icon: ArrowRight, href: BASE },
        { key: 'basic', label: y.sectionBasic, icon: CalendarDays, onSelect: () => scrollTo(refs.basic) },
        { key: 'terms', label: y.sectionTerms, icon: CalendarRange, count: form.terms.length, onSelect: () => scrollTo(refs.terms) },
        { key: 'breaks', label: y.sectionBreaks, icon: PartyPopper, count: form.breaks.length, onSelect: () => scrollTo(refs.breaks) },
        { key: 'events', label: y.sectionEvents, icon: ClipboardList, count: form.events.length, onSelect: () => scrollTo(refs.events) },
    ];

    const breakDays = form.breaks.reduce((sum, row) => sum + daysBetween(row.start_date, row.end_date), 0);
    const summary: PanelGroup[] = [
        {
            id: 'academic-year-summary',
            title: y.summary,
            icon: Sigma,
            tone: 'sky',
            items: [
                { key: 'days', label: y.summaryDays, active: false, count: daysBetween(form.start_date, form.end_date), onSelect: () => scrollTo(refs.basic) },
                { key: 'terms', label: y.summaryTerms, active: false, count: form.terms.length, onSelect: () => scrollTo(refs.terms) },
                { key: 'break-days', label: y.summaryBreakDays, active: false, count: breakDays, onSelect: () => scrollTo(refs.breaks) },
                { key: 'events', label: y.summaryEvents, active: false, count: form.events.length, onSelect: () => scrollTo(refs.events) },
            ],
        },
    ];

    const stateOptions = STATES.map((state) => ({ value: String(state), label: y.statusNames[state] }));
    const title = calendar?.year.id ? calendar.year.name : y.newTitle;
    const lists: Array<{ list: ListKey; title: string; lead: string; extraHead: string; extra: (row: AnyRow) => string }> = [
        { list: 'terms', title: y.sectionTerms, lead: y.termsLead, extraHead: y.rowCode, extra: (row) => row.code ?? '' },
        { list: 'breaks', title: y.sectionBreaks, lead: y.breaksLead, extraHead: y.rowType, extra: (row) => y.breakTypes[row.type ?? 0] ?? '—' },
        { list: 'events', title: y.sectionEvents, lead: y.eventsLead, extraHead: y.rowType, extra: (row) => y.eventTypes[row.type ?? 0] ?? '—' },
    ];

    return (
        <>
            <Head title={title} />
            <div className={sisListPageClass({ hiddenScroll: true, flush: true, extra: 'sis-academic-years-page' })} dir="rtl" lang="ar">
                {locked ? <p className="sis-branches-page__notice">{y.lockedNotice}</p> : editing ? null : <p className="sis-branches-page__notice">{y.readOnly}</p>}
                <div className="sis-admission-page-body">
                    <PageSystemShell railLabel={title} rail={railItems} current="basic" filters={[]} groups={summary}>
                        {/* Hidden scrollbar; the «نظام الدرجات» glide (PageSystemShell › sis-grading-smooth) scrolls it very smoothly. */}
                        <article className="sis-admission-sheet sis-academic-year-sheet sis-scroll-hidden flex min-h-0 min-w-0 flex-1 flex-col gap-4 pb-6" dir="rtl" lang="ar">
                            <div ref={refs.basic}>
                                <SheetSection id="academic-year-basic" title={y.sectionBasic}>
                                    {/* One row, each field as wide as its content needs (owner's request, 2026-12-13). */}
                                    <div className="sis-admission-sheet__row sis-academic-year-basic">
                                        <RegistryTextField label={y.name} editing={editing} required value={form.name} onChange={set('name')} fieldClassName="sis-academic-year-field--name" />
                                        <RegistryTextField label={y.code} editing={editing && creating} required dir="ltr" value={form.code} onChange={set('code')} fieldClassName="sis-academic-year-field--code" />
                                        <RegistryTextField label={y.startDate} editing={editing} required type="date" dir="ltr" value={form.start_date} onChange={set('start_date')} fieldClassName="sis-academic-year-field--date" />
                                        <RegistryTextField label={y.endDate} editing={editing} required type="date" dir="ltr" value={form.end_date} onChange={set('end_date')} fieldClassName="sis-academic-year-field--date" />
                                        <RegistryListField
                                            label={y.state}
                                            editing={editing && calendar?.year.is_current !== true}
                                            required
                                            value={String(form.status)}
                                            display={y.statusNames[form.status] ?? '—'}
                                            options={stateOptions}
                                            onChange={(value) => patch({ status: Number(value), make_current: Number(value) === 1 ? form.make_current : false })}
                                            fieldClassName="sis-academic-year-field--state"
                                        />
                                    </div>
                                    {editing && calendar?.year.is_current !== true ? (
                                        <label className="sis-academic-year-current">
                                            <span className="flex items-center gap-2">
                                                <input
                                                    type="checkbox"
                                                    checked={form.make_current}
                                                    disabled={form.status !== 1}
                                                    onChange={(event) => set('make_current')(event.target.checked)}
                                                />
                                                {y.makeCurrentOnSave}
                                            </span>
                                        </label>
                                    ) : null}
                                    {creating ? null : <p className="sis-timetable-sheet__hint">{y.codeFixed}</p>}
                                </SheetSection>
                            </div>

                            {lists.map((spec) => (
                                <div key={spec.list} ref={refs[spec.list]} onPointerDownCapture={() => setActiveList(spec.list)}>
                                    <RowsSection
                                        id={`academic-year-${spec.list}`}
                                        title={spec.title}
                                        lead={spec.lead}
                                        rows={form[spec.list] as AnyRow[]}
                                        extraHead={spec.extraHead}
                                        extra={spec.extra}
                                        selection={editing ? selections[spec.list] : undefined}
                                        onOpen={editing ? (row) => openEdit(spec.list, row) : undefined}
                                    />
                                </div>
                            ))}

                            {editing ? (
                                <div className="sis-admission-sheet__actions">
                                    {dirty ? <span className="text-sm opacity-80">{y.unsaved}</span> : null}
                                    <Button type="button" variant="outline" disabled={saving} onClick={() => router.visit(BASE)}>
                                        {y.back}
                                    </Button>
                                    <Button type="button" disabled={saving} onClick={save}>
                                        <Save aria-hidden />
                                        {saving ? y.saving : y.save}
                                    </Button>
                                </div>
                            ) : null}
                        </article>
                    </PageSystemShell>
                </div>
            </div>

            {sheet !== null ? <RowWindow sheet={sheet} onChange={(row) => setSheet({ ...sheet, row })} onApply={applySheet} onClose={() => setSheet(null)} /> : null}
        </>
    );
}

/**
 * One list of the year (terms, breaks or other items) as a read-only table like the other pages' tables: a selection
 * column, then name, the list's own column, dates and days. Editing is in the window (double-click or «تعديل»).
 */
function RowsSection({
    id,
    title,
    lead,
    rows,
    extraHead,
    extra,
    selection,
    onOpen,
}: {
    id: string;
    title: string;
    lead: string;
    rows: AnyRow[];
    extraHead: string;
    extra: (row: AnyRow) => string;
    selection?: AttendanceSelection<AnyRow>;
    onOpen?: (row: AnyRow) => void;
}) {
    const y = t().academicYears;
    const columns: AttendanceColumn<AnyRow>[] = [
        { id: 'name', header: y.rowName, kind: 'name', cell: (row) => row.name || '—' },
        { id: 'kind', header: extraHead, kind: 'text', cell: (row) => extra(row) || '—' },
        { id: 'from', header: y.rowFrom, kind: 'text', cell: (row) => <span dir="ltr">{row.start_date || '—'}</span>, sort: (row) => row.start_date },
        { id: 'to', header: y.rowTo, kind: 'text', cell: (row) => <span dir="ltr">{row.end_date || '—'}</span>, sort: (row) => row.end_date },
        { id: 'days', header: y.rowDays, kind: 'num', cell: (row) => daysBetween(row.start_date, row.end_date) || '—', sort: (row) => daysBetween(row.start_date, row.end_date) },
    ];

    return (
        <SheetSection id={id} title={title}>
            <p className="sis-timetable-sheet__hint">{lead}</p>
            <AttendanceTable
                caption={title}
                storageKey={id}
                rows={rows}
                rowKey={rowKey}
                columns={columns}
                emptyText={y.noRows}
                selection={selection}
                onOpen={onOpen}
                fit={false}
                pageSize={100}
            />
        </SheetSection>
    );
}

/** «إضافة» / «تعديل» of one row of a list, in the window of the other pages; applied to the page, saved with the year. */
function RowWindow({ sheet, onChange, onApply, onClose }: { sheet: RowSheet; onChange: (row: AnyRow) => void; onApply: () => void; onClose: () => void }) {
    const i18n = t();
    const y = i18n.academicYears;
    const row = sheet.row;
    const set = <K extends keyof AnyRow>(key: K) => (value: AnyRow[K]) => onChange({ ...row, [key]: value });
    const types = sheet.list === 'breaks' ? BREAK_TYPES : EVENT_TYPES;
    const names = sheet.list === 'breaks' ? y.breakTypes : y.eventTypes;
    const typeOptions = types.map((type) => ({ value: String(type), label: names[type] ?? String(type) }));
    const title = { terms: y.sectionTerms, breaks: y.sectionBreaks, events: y.sectionEvents }[sheet.list];
    const valid =
        row.name.trim() !== '' &&
        row.start_date !== '' &&
        row.end_date !== '' &&
        row.end_date >= row.start_date &&
        (sheet.list !== 'terms' || (row.code ?? '').trim() !== '');

    return (
        <RegistrySheetDialog
            title={`${sheet.isNew ? y.addRow : y.edit} — ${title}`}
            className="sis-branches-sheet sis-timetable-sheet sis-rooms-form sis-rooms-sheet sis-rooms-three sis-leave-window"
            onClose={onClose}
        >
            <SheetSection id="academic-year-row" title={title}>
                <div className="sis-admission-sheet__row sis-admission-sheet__row--full sis-branches-sheet__row">
                    <RegistryTextField label={y.rowName} editing required value={row.name} onChange={set('name')} fieldClassName="sis-branches-field--wide" />
                    {sheet.list === 'terms' ? (
                        <RegistryTextField label={y.rowCode} editing required dir="ltr" value={row.code ?? ''} onChange={set('code')} />
                    ) : (
                        <RegistryListField
                            label={y.rowType}
                            editing
                            required
                            value={String(row.type ?? types[0])}
                            display={names[row.type ?? 0] ?? '—'}
                            options={typeOptions}
                            onChange={(value) => set('type')(Number(value))}
                        />
                    )}
                    <RegistryTextField label={y.rowFrom} editing required type="date" dir="ltr" value={row.start_date} onChange={set('start_date')} />
                    <RegistryTextField label={y.rowTo} editing required type="date" dir="ltr" value={row.end_date} onChange={set('end_date')} />
                    <p className="sis-timetable-sheet__hint sis-branches-field--wide">{y.rowSavedWithYear}</p>
                </div>
            </SheetSection>
            <div className="sis-admission-sheet__actions">
                <Button type="button" variant="outline" onClick={onClose}>
                    {y.cancel}
                </Button>
                <Button type="button" disabled={!valid} onClick={onApply}>
                    {sheet.isNew ? y.addRow : y.applyRow}
                </Button>
            </div>
        </RegistrySheetDialog>
    );
}
