import { Head, router } from '@inertiajs/react';
import {
    Archive,
    CalendarCheck,
    CirclePause,
    Copy,
    FolderOpen,
    Layers,
    Lock,
    Palette,
    Pencil,
    PencilRuler,
    PlusCircle,
    Star,
    Trash2,
    type LucideIcon,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { useRegistryRequest } from '@/components/organization/registry-sheet';
import { AppearanceDialog, hueStyle } from '@/components/sis/appearance-fields';
import { ConfirmDialog } from '@/components/sis/confirm-dialog';
import {
    isContextMenuKey,
    SisContextMenu,
    useContextMenu,
    type ContextMenuItem,
} from '@/components/sis/context-menu';
import { PageSystemShell } from '@/components/sis/page-system-shell';
import { sisListPageClass } from '@/components/sis/page-theme';
import {
    useRegisterPageRibbon,
    type PageRibbonCommand,
    type PageRibbonGroup,
} from '@/components/sis/page-ribbon-context';
import { useRegisterPageTitlebarSearch } from '@/components/sis/page-titlebar-search-context';
import { RibbonFilterField, type FilterSpec } from '@/components/sis/ribbon-filter';
import {
    StatusBadge,
    tableStatusCellClass,
} from '@/components/sis/table-status-badge';
import {
    tableActionIds,
    toggleTableRowChecked,
    toggleTableSelectAll,
} from '@/components/sis/table-row-selection';
import { Button } from '@/components/ui/button';
import { useAutoFitTableColumns } from '@/hooks/use-auto-fit-table-columns';
import { t } from '@/i18n';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type Year = {
    id: number;
    code: string;
    name: string;
    start_date: string;
    end_date: string;
    is_current: boolean;
    status: number;
    abbreviation: string | null;
    color_hue: number | null;
    terms_count: number;
    breaks_count: number;
    events_count: number;
};

type Props = {
    years: Year[];
    counts: Record<number, number>;
    total: number;
    filters: { state: number | null; search: string };
    authorization: { can_manage: boolean };
};

const BASE = '/organization/academic-years';
const RELOAD = ['years', 'counts', 'total', 'flash'];
const STATES = [1, 3, 2, 4, 5] as const;

/** Status → table tone and icon (the same badge cells as the other list pages). */
const STATE_LOOK: Record<number, { tone: string; icon: LucideIcon; ribbon: PageRibbonCommand['iconTone'] }> = {
    // Ribbon colour by meaning: active = green, draft = sky, inactive (paused) = orange, closed = steel, archived = amber.
    1: { tone: 'transfer', icon: CalendarCheck, ribbon: 'ok' },
    2: { tone: 'withdrawn', icon: CirclePause, ribbon: 'warning' },
    3: { tone: 'waitlisted', icon: PencilRuler, ribbon: 'sky' },
    4: { tone: 'submitted', icon: Lock, ribbon: 'steel' },
    5: { tone: 'under-review', icon: Archive, ribbon: 'amber' },
};

export default function AcademicYears(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [{ title: t().academicYears.title, href: BASE }];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <AcademicYearsPage {...props} />
        </AppLayout>
    );
}

/**
 * «السنوات الدراسية»: the list, with the «نظام الدرجات» columns (the rail = the states, the side column = the
 * filters). Opening, adding and copying go to the year's own page; the rest acts on the selected rows.
 */
function AcademicYearsPage({ years, counts, total, filters, authorization }: Props) {
    const i18n = t();
    const y = i18n.academicYears;
    const canManage = authorization.can_manage;
    const request = useRegistryRequest(RELOAD);
    const menu = useContextMenu<Year>();
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const [checkedIds, setCheckedIds] = useState<number[]>([]);
    const [confirmCurrent, setConfirmCurrent] = useState<Year | null>(null);
    const [confirmDelete, setConfirmDelete] = useState<Year[] | null>(null);
    const [colorFor, setColorFor] = useState<Year[] | null>(null);
    /** «إغلاق» / «أرشفة» lock the years in every module — asked first. */
    const [confirmLock, setConfirmLock] = useState<{ items: Year[]; state: number } | null>(null);
    const [saving, setSaving] = useState(false);
    const selectAllRef = useRef<HTMLInputElement>(null);
    const tableRef = useRef<HTMLTableElement>(null);
    const scrollerRef = useRef<HTMLDivElement>(null);

    const actionIds = useMemo(() => tableActionIds(checkedIds, selectedId), [checkedIds, selectedId]);
    const targets = useMemo(() => years.filter((year) => actionIds.includes(year.id)), [actionIds, years]);
    const selected = targets.length === 1 ? targets[0] : null;

    useAutoFitTableColumns(tableRef, scrollerRef, {
        storageKey: 'academic.years.v2',
        columnSignature: `academic-years:${canManage ? 'select' : 'readonly'}:v2`,
        rowsKey: years.map((year) => year.id).join(','),
        enabled: true,
    });

    const rowIds = useMemo(() => years.map((year) => year.id), [years]);
    const pageChecked = rowIds.filter((id) => checkedIds.includes(id));
    const allChecked = rowIds.length > 0 && pageChecked.length === rowIds.length;
    const someChecked = pageChecked.length > 0 && !allChecked;
    useEffect(() => {
        if (selectAllRef.current) {
            selectAllRef.current.indeterminate = someChecked;
        }
    }, [someChecked]);
    // Drop selections of years that left the list after a reload / filter.
    useEffect(() => {
        setCheckedIds((current) => current.filter((id) => years.some((year) => year.id === id)));
        setSelectedId((current) => (current !== null && years.some((year) => year.id === current) ? current : null));
    }, [years]);
    const selectRow = (id: number) => {
        setSelectedId(id);
        setCheckedIds([id]);
    };
    const toggleChecked = (id: number) => {
        const next = toggleTableRowChecked(checkedIds, id);
        setCheckedIds(next.checkedIds);
        setSelectedId(next.selectedId);
    };
    const toggleAll = () => {
        const next = toggleTableSelectAll(checkedIds, rowIds, selectedId);
        setCheckedIds(next.checkedIds);
        setSelectedId(next.selectedId);
    };

    const visit = (patch: Partial<Props['filters']>) => {
        const next = { ...filters, ...patch };
        router.get(
            BASE,
            { state: next.state ?? undefined, search: next.search || undefined },
            { preserveState: true, preserveScroll: true, replace: true, only: ['years', 'counts', 'total', 'filters'] },
        );
    };

    const run = async (action: () => Promise<boolean>, after?: () => void) => {
        if (saving) {
            return;
        }
        setSaving(true);
        try {
            if (await action()) {
                after?.();
            }
        } finally {
            setSaving(false);
        }
    };
    const openYear = (year: Year) => router.visit(`${BASE}/${year.id}`);
    const addYear = () => router.visit(`${BASE}/create`);
    const copyYear = (year: Year) => router.visit(`${BASE}/create?from=${year.id}`);
    const applyState = (items: Year[], state: number) =>
        void run(() => request('post', `${BASE}/status`, { ids: items.map((item) => item.id), year_status: state }), () => setConfirmLock(null));
    const setState = (items: Year[], state: number) => (state === 4 || state === 5 ? setConfirmLock({ items, state }) : applyState(items, state));
    const makeCurrent = (year: Year) =>
        void run(() => request('post', `${BASE}/${year.id}/current`), () => setConfirmCurrent(null));
    const deleteYears = (items: Year[]) =>
        void run(() => request('post', `${BASE}/delete`, { ids: items.map((item) => item.id) })).finally(() => setConfirmDelete(null));

    const menuItems = (year: Year): ContextMenuItem[] => [
        { id: 'open', label: y.open, icon: FolderOpen, onSelect: () => openYear(year) },
        ...(canManage
            ? [
                  { id: 'color', label: y.color, icon: Palette, onSelect: () => setColorFor([year]) },
                  { id: 'copy', label: y.copy, icon: Copy, onSelect: () => copyYear(year) },
                  ...(year.is_current || year.status !== 1
                      ? []
                      : [{ id: 'current', label: y.makeCurrent, icon: Star, separator: true, onSelect: () => setConfirmCurrent(year) }]),
                  ...STATES.filter((state) => state !== year.status).map((state, index) => ({
                      id: `state-${state}`,
                      label: y.statusActions[state],
                      icon: STATE_LOOK[state].icon,
                      separator: index === 0,
                      onSelect: () => setState([year], state),
                  })),
                  { id: 'delete', label: y.delete, icon: Trash2, danger: true, separator: true, onSelect: () => setConfirmDelete([year]) },
              ]
            : []),
    ];

    // ── Ribbon «تحرير»: the actions on the selected years ─────────────────────────────────────────────
    const ribbon = useMemo((): PageRibbonGroup[] => {
        const none = targets.length === 0;
        const notOne = selected === null;
        const busy = saving;
        const open: PageRibbonCommand = {
            id: 'academic-years-open',
            label: y.open,
            icon: FolderOpen,
            iconTone: 'sky',
            disabled: notOne,
            title: notOne ? y.needsOne : y.open,
            onSelect: () => selected && openYear(selected),
        };
        if (!canManage) {
            return [{ id: 'academic-years-actions', label: y.actions, commands: [open] }];
        }
        const stateCommand = (state: number): PageRibbonCommand => ({
            id: `academic-years-state-${state}`,
            label: y.statusActions[state],
            icon: STATE_LOOK[state].icon,
            iconTone: STATE_LOOK[state].ribbon,
            disabled: none || busy || targets.every((year) => year.status === state),
            title: none ? y.needsSelection : y.statusActions[state],
            onSelect: () => setState(targets.filter((year) => year.status !== state), state),
        });

        // Two groups, each on one line (owner's request, 2026-12-13): the actions in working order, then the states.
        // Every command has its own icon and colour by meaning: open = sky, add = green, edit = amber, colour = rose,
        // copy = education, current = authority (gold), delete = red.
        return [
            {
                id: 'academic-years-actions',
                label: y.actions,
                commands: [
                    open,
                    { id: 'academic-years-add', label: y.add, icon: PlusCircle, iconTone: 'ok', disabled: busy, onSelect: addYear },
                    {
                        id: 'academic-years-edit',
                        label: y.edit,
                        icon: Pencil,
                        iconTone: 'amber',
                        tone: 'edit',
                        disabled: notOne || busy,
                        title: notOne ? y.needsOne : y.edit,
                        onSelect: () => selected && openYear(selected),
                    },
                    {
                        id: 'academic-years-color',
                        label: y.color,
                        icon: Palette,
                        iconTone: 'rose',
                        disabled: none || busy,
                        title: none ? y.needsSelection : y.color,
                        onSelect: () => setColorFor(targets),
                    },
                    {
                        id: 'academic-years-copy',
                        label: y.copy,
                        icon: Copy,
                        iconTone: 'education',
                        disabled: notOne || busy,
                        title: notOne ? y.needsOne : y.copyHint,
                        onSelect: () => selected && copyYear(selected),
                    },
                    {
                        id: 'academic-years-make-current',
                        label: y.makeCurrent,
                        icon: Star,
                        iconTone: 'authority',
                        disabled: notOne || selected?.is_current === true || selected?.status !== 1 || busy,
                        title: notOne ? y.needsOne : y.makeCurrent,
                        onSelect: () => selected && setConfirmCurrent(selected),
                    },
                    {
                        id: 'academic-years-delete',
                        label: y.delete,
                        icon: Trash2,
                        iconTone: 'danger',
                        tone: 'delete',
                        disabled: none || busy,
                        title: none ? y.needsSelection : y.delete,
                        onSelect: () => setConfirmDelete(targets),
                    },
                ],
            },
            { id: 'academic-years-state', label: y.groupState, commands: STATES.map(stateCommand) },
        ];
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [i18n, targets, selected, canManage, saving]);
    useRegisterPageRibbon('edit', ribbon);

    // One filter source: the home ribbon draws it and the side column shows it as a card.
    const filterSpecs = useMemo(
        (): FilterSpec[] => [
            {
                key: 'state',
                type: 'single',
                label: y.states,
                value: filters.state === null ? '' : String(filters.state),
                options: [
                    { value: '', label: y.states },
                    ...STATES.map((state) => ({ value: String(state), label: y.statusNames[state] })),
                ],
                onChange: (value: string) => visit({ state: value === '' ? null : Number(value) }),
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [i18n, filters],
    );
    const homeRibbon = useMemo(
        (): PageRibbonGroup[] => [
            {
                id: 'academic-years-filters',
                label: y.states,
                commands: [],
                custom: (
                    <div className="sis-ribbon__filters" dir="rtl">
                        <div className="sis-ribbon__filters-stack sis-ribbon__filters-stack--curriculum">
                            {filterSpecs.map((spec) => (
                                <RibbonFilterField key={spec.key} spec={spec} />
                            ))}
                        </div>
                    </div>
                ),
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [i18n, filterSpecs],
    );
    useRegisterPageRibbon('home', homeRibbon);

    const titlebarSearch = useMemo(
        () => ({
            committedQuery: filters.search,
            label: y.search,
            placeholder: y.search,
            onDraftChange: () => undefined,
            onCommit: (query: string) => visit({ search: query.trim() }),
        }),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [filters, y.search],
    );
    useRegisterPageTitlebarSearch(titlebarSearch);

    // The rail: «الكل» and one view per state, with their counts.
    const railItems = [
        { key: 'all', label: y.all, icon: Layers, count: total, onSelect: () => visit({ state: null }) },
        ...STATES.map((state) => ({
            key: String(state),
            label: y.statusNames[state],
            icon: STATE_LOOK[state].icon,
            count: counts[state] ?? 0,
            onSelect: () => visit({ state }),
        })),
    ];

    const columns = [
        { key: 'color', label: y.color_short },
        { key: 'name', label: y.name },
        { key: 'code', label: y.code },
        { key: 'start', label: y.startDate },
        { key: 'end', label: y.endDate },
        { key: 'terms', label: y.terms, num: true },
        { key: 'breaks', label: y.breaks, num: true },
        { key: 'events', label: y.events, num: true },
        { key: 'current', label: y.current },
        { key: 'state', label: y.state },
    ];

    return (
        <>
            <Head title={y.title} />
            <div className={sisListPageClass({ hiddenScroll: true, flush: true, extra: 'sis-academic-years-page sis-academic-years-list' })} dir="rtl" lang="ar">
                {canManage ? null : <p className="sis-branches-page__notice">{y.readOnly}</p>}
                <div className="sis-admission-page-body">
                    <PageSystemShell railLabel={y.title} rail={railItems} current={filters.state === null ? 'all' : String(filters.state)} filters={filterSpecs}>
                        <section aria-label={y.tableCaption} className="flex min-h-0 flex-1 flex-col">
                            <div className="sis-admission-periods-table sis-admission-drafts-table">
                                <div className="sis-admission-drafts-table__scroller" ref={scrollerRef}>
                                    <table ref={tableRef}>
                                        <caption className="sr-only">{y.tableCaption}</caption>
                                        <thead>
                                            <tr>
                                                {canManage ? (
                                                    <th className="sis-admission-drafts-table__select">
                                                        <input
                                                            ref={selectAllRef}
                                                            type="checkbox"
                                                            checked={allChecked}
                                                            disabled={saving}
                                                            aria-label={y.selectAll}
                                                            onChange={toggleAll}
                                                        />
                                                    </th>
                                                ) : null}
                                                <th className="sis-admission-drafts-table__num">#</th>
                                                {columns.map((column) => (
                                                    <th key={column.key} className={column.num ? 'sis-admission-drafts-table__num' : undefined}>
                                                        {column.label}
                                                    </th>
                                                ))}
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {years.length === 0 ? (
                                                <tr className="sis-attendance-table__empty">
                                                    <td colSpan={columns.length + (canManage ? 2 : 1)}>
                                                        {total === 0 ? y.empty : y.noResult}
                                                        {canManage && total === 0 ? (
                                                            <>
                                                                {' '}
                                                                <Button type="button" size="sm" variant="outline" onClick={addYear}>
                                                                    <PlusCircle aria-hidden />
                                                                    {y.add}
                                                                </Button>
                                                            </>
                                                        ) : null}
                                                    </td>
                                                </tr>
                                            ) : null}
                                            {years.map((year, index) => {
                                                const checked = checkedIds.includes(year.id);
                                                const rowSelected = selectedId === year.id || checked;
                                                const look = STATE_LOOK[year.status] ?? STATE_LOOK[1];
                                                const StateIcon = look.icon;

                                                return (
                                                    <tr
                                                        key={year.id}
                                                        tabIndex={0}
                                                        className={rowSelected ? 'sis-admission-periods-table__row--selected' : undefined}
                                                        aria-selected={rowSelected}
                                                        onClick={() => selectRow(year.id)}
                                                        onDoubleClick={() => openYear(year)}
                                                        onContextMenu={(event) => {
                                                            if (!checked) {
                                                                selectRow(year.id);
                                                            }
                                                            menu.open(event, year);
                                                        }}
                                                        onKeyDown={(event) => {
                                                            if (isContextMenuKey(event)) {
                                                                event.preventDefault();
                                                                if (!checked) {
                                                                    selectRow(year.id);
                                                                }
                                                                menu.openAt(event.currentTarget, year);
                                                            } else if (event.key === 'Enter') {
                                                                openYear(year);
                                                            }
                                                        }}
                                                    >
                                                        {canManage ? (
                                                            <td className="sis-admission-drafts-table__select">
                                                                <input
                                                                    type="checkbox"
                                                                    checked={checked}
                                                                    disabled={saving}
                                                                    aria-label={`${y.selectYear}: ${year.name}`}
                                                                    onClick={(event) => event.stopPropagation()}
                                                                    onChange={() => toggleChecked(year.id)}
                                                                />
                                                            </td>
                                                        ) : null}
                                                        <td className="sis-admission-drafts-table__num">
                                                            <span dir="ltr">{index + 1}</span>
                                                        </td>
                                                        <td>
                                                            <span className="sis-timetable-card sis-timetable-card--tray" style={hueStyle(year.color_hue ?? 205)}>
                                                                <span className="sis-timetable-card__subject" dir="ltr">
                                                                    {year.abbreviation ?? year.code}
                                                                </span>
                                                            </span>
                                                        </td>
                                                        <td className="sis-admission-drafts-table__name">
                                                            <div className="sis-students-table__cell-scroll">{year.name}</div>
                                                        </td>
                                                        <td className="sis-admission-drafts-table__text sis-students-table__nowrap">
                                                            <div className="sis-students-table__cell-scroll" dir="ltr">{year.code}</div>
                                                        </td>
                                                        <td className="sis-admission-drafts-table__text sis-students-table__nowrap">
                                                            <div className="sis-students-table__cell-scroll" dir="ltr">{year.start_date}</div>
                                                        </td>
                                                        <td className="sis-admission-drafts-table__text sis-students-table__nowrap">
                                                            <div className="sis-students-table__cell-scroll" dir="ltr">{year.end_date}</div>
                                                        </td>
                                                        <td className="sis-admission-drafts-table__num">{year.terms_count}</td>
                                                        <td className="sis-admission-drafts-table__num">{year.breaks_count}</td>
                                                        <td className="sis-admission-drafts-table__num">{year.events_count}</td>
                                                        <td className="sis-admission-drafts-table__text">
                                                            {year.is_current ? (
                                                                <StatusBadge icon={Star}>{y.current}</StatusBadge>
                                                            ) : (
                                                                '—'
                                                            )}
                                                        </td>
                                                        <td className={tableStatusCellClass(look.tone)}>
                                                            <div className="sis-students-table__cell-scroll">
                                                                <StatusBadge icon={StateIcon}>{y.statusNames[year.status] ?? '—'}</StatusBadge>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </section>
                    </PageSystemShell>
                </div>
            </div>

            <SisContextMenu controller={menu} items={menuItems} label={y.menu} />

            {colorFor !== null && colorFor.length > 0 ? (
                <AppearanceDialog
                    title={i18n.appearance.edit}
                    entityName={colorFor.map((year) => year.name).join('، ')}
                    initial={{ abbreviation: colorFor[0].abbreviation ?? '', color_hue: colorFor[0].color_hue }}
                    suggested={colorFor.length === 1 ? colorFor[0].code : null}
                    defaultHue={205}
                    url={`${BASE}/appearance`}
                    payload={{ ids: colorFor.map((year) => year.id).join(',') }}
                    reloadProps={RELOAD}
                    canEdit={canManage}
                    sheetClassName="sis-rooms-form sis-rooms-three"
                    compact
                    onClose={() => setColorFor(null)}
                />
            ) : null}

            <ConfirmDialog
                open={confirmCurrent !== null}
                title={y.makeCurrent}
                description={`${confirmCurrent?.name ?? ''} — ${y.makeCurrentConfirm}`}
                confirmLabel={y.makeCurrent}
                confirmPending={saving}
                onConfirm={() => confirmCurrent !== null && makeCurrent(confirmCurrent)}
                onOpenChange={(open) => {
                    if (!open && !saving) {
                        setConfirmCurrent(null);
                    }
                }}
            />
            <ConfirmDialog
                open={confirmLock !== null}
                title={confirmLock === null ? '' : y.statusActions[confirmLock.state]}
                description={`${confirmLock?.items.map((item) => item.name).join('، ') ?? ''} — ${y.lockConfirm}`}
                confirmLabel={confirmLock === null ? '' : y.statusActions[confirmLock.state]}
                tone="danger"
                confirmPending={saving}
                onConfirm={() => confirmLock !== null && applyState(confirmLock.items, confirmLock.state)}
                onOpenChange={(open) => {
                    if (!open && !saving) {
                        setConfirmLock(null);
                    }
                }}
            />
            <ConfirmDialog
                open={confirmDelete !== null}
                title={y.deleteTitle}
                description={`${y.deleteConfirm}: ${confirmDelete?.length ?? 0}`}
                confirmLabel={y.delete}
                tone="danger"
                confirmPending={saving}
                onConfirm={() => confirmDelete !== null && deleteYears(confirmDelete)}
                onOpenChange={(open) => {
                    if (!open && !saving) {
                        setConfirmDelete(null);
                    }
                }}
            />
        </>
    );
}

