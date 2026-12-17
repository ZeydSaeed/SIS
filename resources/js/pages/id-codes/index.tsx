import { Head, router } from '@inertiajs/react';
import {
    Ban,
    BadgeCheck,
    Briefcase,
    CalendarX2,
    CircleDashed,
    GraduationCap,
    History,
    Hourglass,
    KeyRound,
    Layers,
    ListChecks,
    Pencil,
    PlusCircle,
    RefreshCw,
    Settings2,
    UserPlus,
    Users,
    UserX,
    type LucideIcon,
} from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Pagination } from '@/components/attendance/attendance-chrome';
import {
    CategoryDialog,
    DutyDialog,
    HistoryDialog,
    type DutyDraft,
    type IdCodeCategory,
    type IdCodeHistoryRow,
    type IdCodePerson,
} from '@/components/id-codes/id-code-dialogs';
import { useRegistryRequest } from '@/components/organization/registry-sheet';
import { ConfirmDialog } from '@/components/sis/confirm-dialog';
import { useIdCardsFileRibbon } from '@/components/sis/id-cards';
import { PageSystemShell } from '@/components/sis/page-system-shell';
import { sisListPageClass } from '@/components/sis/page-theme';
import {
    useRegisterPageRibbon,
    type PageRibbonCommand,
    type PageRibbonGroup,
} from '@/components/sis/page-ribbon-context';
import { useRegisterPageTitlebarSearch } from '@/components/sis/page-titlebar-search-context';
import { RibbonFilterField, type FilterSpec } from '@/components/sis/ribbon-filter';
import { StatusBadge, tableStatusCellClass } from '@/components/sis/table-status-badge';
import {
    tableActionIds,
    toggleTableRowChecked,
    toggleTableSelectAll,
} from '@/components/sis/table-row-selection';
import type { EnrollmentFilterOptions } from '@/components/enrollments/enrollment-types';
import { useAutoFitTableColumns } from '@/hooks/use-auto-fit-table-columns';
import { useFitTablePageSize } from '@/hooks/use-fit-table-page-size';
import { t } from '@/i18n';
import AppLayout from '@/layouts/app-layout';
import { encodeIds } from '@/lib/filter-values';
import {
    resolveSisClassIds,
    resolveSisSectionCode,
    sisClassFilterKey,
    sisClassSelectOptions,
    sisSectionSelectOptions,
} from '@/lib/sis-class-section-options';
import { clipRowsToFitPageSize, fitAwareLastPage, useDebouncedFitPageSync } from '@/lib/sis-ribbon-layout';
import type { BreadcrumbItem } from '@/types';

type Holder = {
    id: number;
    name: string;
    detail: string | null;
    holder_status: number;
    state: string;
    code: string | null;
    follows_rule: boolean;
    valid_from: string | null;
    valid_until: string | null;
    issued_at: string | null;
    end_reason: number | null;
    ended_at: string | null;
    category_id: number | null;
    effective_from: string | null;
    effective_to: string | null;
    /** The year's placement: a student's enrollment, a teacher's teaching assignments (names joined). */
    branch_name: string | null;
    department_name: string | null;
    class_name: string | null;
    section_name: string | null;
};

type PlacementFilters = { branch_id: number[]; department_id: number[]; class_id: number[]; section_id: number[] };

type Props = {
    tab: string;
    categories: IdCodeCategory[];
    holders: Holder[];
    counts: Record<string, number>;
    total: number;
    page: number;
    per_page: number;
    people: IdCodePerson[];
    letters: string[];
    filters: { state: string; search: string } & Partial<PlacementFilters>;
    /** The students / teachers tabs only. */
    filterOptions: Pick<EnrollmentFilterOptions, 'branches' | 'departments' | 'classes' | 'sections'> | null;
    inline_limit: number;
    history?: IdCodeHistoryRow[];
    authorization: { can_manage: boolean };
};

type Target = 'missing' | 'expired' | 'selected' | 'all';

const BASE = '/id-codes';
const RELOAD = ['holders', 'counts', 'total', 'categories', 'flash'];
const TABS = ['students', 'teachers', 'duties', 'settings'] as const;
const KIND_OF_TAB: Record<string, number> = { students: 1, teachers: 2, duties: 3 };
const STATES = ['current', 'expired', 'ended', 'legacy', 'none'] as const;

const TAB_ICON: Record<string, LucideIcon> = { students: GraduationCap, teachers: Users, duties: Briefcase, settings: Settings2 };

/** Code state → table tone and icon (the same badge cells as the other list pages). */
const STATE_LOOK: Record<string, { tone: string; icon: LucideIcon }> = {
    current: { tone: 'transfer', icon: BadgeCheck },
    expired: { tone: 'withdrawn', icon: Hourglass },
    ended: { tone: 'under-review', icon: Ban },
    legacy: { tone: 'waitlisted', icon: KeyRound },
    none: { tone: 'submitted', icon: CircleDashed },
};

export default function IdCodes(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [{ title: t().idCodes.title, href: BASE }];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <IdCodesPage {...props} />
        </AppLayout>
    );
}

/**
 * «الأرقام التعريفية»: the rail = students / teachers / duties / settings; the side column = the code-state filter.
 * Issuing (bulk or for the selection), a new code, revoking and the history act on the list; the settings tab holds
 * each category's first letter and validity.
 */
function IdCodesPage(props: Props) {
    const { tab, categories, holders, counts, total, page, per_page: perPage, people, letters, filters, filterOptions, inline_limit: inlineLimit, history, authorization } = props;
    const i18n = t();
    const c = i18n.idCodes;
    const e = i18n.enrollments;
    const canManage = authorization.can_manage;
    const isSettings = tab === 'settings';
    const kind = KIND_OF_TAB[tab] ?? 1;
    // Branch / department / class / section: the students and teachers tabs (owner's request, 2026-12-17).
    const placed = !isSettings && kind !== 3 && filterOptions !== null;
    const placement: PlacementFilters = {
        branch_id: filters.branch_id ?? [],
        department_id: filters.department_id ?? [],
        class_id: filters.class_id ?? [],
        section_id: filters.section_id ?? [],
    };
    const placementActive = Object.values(placement).some((ids) => ids.length > 0);
    const request = useRegistryRequest(RELOAD);
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const [checkedIds, setCheckedIds] = useState<number[]>([]);
    const [saving, setSaving] = useState(false);
    const [confirmIssue, setConfirmIssue] = useState<Target | null>(null);
    const [confirmRevoke, setConfirmRevoke] = useState(false);
    const [confirmEndDuty, setConfirmEndDuty] = useState<Holder | null>(null);
    const [categoryFor, setCategoryFor] = useState<IdCodeCategory | 'new' | null>(null);
    const [addingDuty, setAddingDuty] = useState(false);
    const [historyFor, setHistoryFor] = useState<Holder | null>(null);
    // «إضافة منصب» › «أخرى»: the duty dialog's draft while the new position is added, then the name to select.
    const [dutyDraft, setDutyDraft] = useState<DutyDraft | null>(null);
    const [addingPosition, setAddingPosition] = useState(false);
    const [pickPosition, setPickPosition] = useState<string | null>(null);
    const selectAllRef = useRef<HTMLInputElement>(null);
    const tableRef = useRef<HTMLTableElement>(null);
    const scrollerRef = useRef<HTMLDivElement>(null);

    // Same list mechanics as «القاعات» / «الطلاب»: rows fit the visible height (page size follows the window).
    const fitPageSize = useFitTablePageSize(scrollerRef, { fallbackRows: perPage, enabled: !isSettings });
    const fitPageSizeRef = useRef(fitPageSize);
    fitPageSizeRef.current = fitPageSize;
    const displayHolders = useMemo(() => (isSettings ? holders : clipRowsToFitPageSize(holders, fitPageSize)), [isSettings, fitPageSize, holders]);

    const rows = useMemo(
        () => (isSettings ? categories.map((item) => ({ id: item.id })) : displayHolders.map((item) => ({ id: item.id }))),
        [isSettings, categories, displayHolders],
    );
    const rowIds = useMemo(() => rows.map((row) => row.id), [rows]);
    const actionIds = useMemo(() => tableActionIds(checkedIds, selectedId), [checkedIds, selectedId]);
    const targets = useMemo(() => holders.filter((holder) => actionIds.includes(holder.id)), [actionIds, holders]);
    const selected = targets.length === 1 ? targets[0] : null;
    const selectedCategory = isSettings && actionIds.length === 1 ? (categories.find((item) => item.id === actionIds[0]) ?? null) : null;
    const kindCategory = categories.find((item) => item.kind === kind && item.active) ?? null;

    useAutoFitTableColumns(tableRef, scrollerRef, {
        storageKey: `id-codes.${tab}.v2`,
        columnSignature: `id-codes:${tab}:${canManage ? 'select' : 'readonly'}:${placed ? 'placed' : 'plain'}:v2`,
        rowsKey: rowIds.join(','),
        enabled: true,
    });

    const pageChecked = rowIds.filter((id) => checkedIds.includes(id));
    const allChecked = rowIds.length > 0 && pageChecked.length === rowIds.length;
    const someChecked = pageChecked.length > 0 && !allChecked;
    useEffect(() => {
        if (selectAllRef.current) {
            selectAllRef.current.indeterminate = someChecked;
        }
    }, [someChecked]);
    useEffect(() => {
        setCheckedIds((current) => current.filter((id) => rowIds.includes(id)));
        setSelectedId((current) => (current !== null && rowIds.includes(current) ? current : null));
    }, [rowIds]);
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

    const visit = (patch: { tab?: string; state?: string; search?: string; page?: number; per_page?: number } & Partial<PlacementFilters>) => {
        const next = { tab, state: filters.state, search: filters.search, page: 1, per_page: fitPageSizeRef.current, ...placement, ...patch };
        const tabChanged = next.tab !== tab;
        const ids = (values: number[]) => (tabChanged ? undefined : encodeIds(values));
        router.get(
            BASE,
            {
                tab: next.tab,
                state: tabChanged || next.state === 'all' ? undefined : next.state,
                search: tabChanged ? undefined : next.search || undefined,
                branch_id: ids(next.branch_id),
                department_id: ids(next.department_id),
                class_id: ids(next.class_id),
                section_id: ids(next.section_id),
                page: next.page > 1 ? next.page : undefined,
                per_page: next.tab === 'settings' ? undefined : next.per_page,
            },
            { preserveState: !tabChanged, preserveScroll: !tabChanged, replace: true },
        );
    };

    const syncFitPageSize = useCallback(
        (nextPerPage: number) => visit({ per_page: nextPerPage, page }),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [tab, filters, page],
    );
    useDebouncedFitPageSync(fitPageSize, perPage, syncFitPageSize, !isSettings);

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
    const send = (method: 'post' | 'patch', url: string, data: Record<string, unknown>) => {
        let result: Promise<boolean> = Promise.resolve(false);
        void run(() => {
            result = request(method, url, data as Parameters<typeof request>[2]);

            return result;
        });

        return result;
    };
    const issue = (target: Target) =>
        void run(
            () => request('post', `${BASE}/issue`, { kind: tab, target, ids: target === 'selected' ? targets.map((holder) => holder.id) : [] }),
            () => setConfirmIssue(null),
        );
    const revoke = () =>
        void run(() => request('post', `${BASE}/revoke`, { kind: tab, ids: targets.map((holder) => holder.id) }), () => setConfirmRevoke(false));
    const endDuty = (holder: Holder) =>
        void run(
            () => request('post', `${BASE}/duties/${holder.id}/end`, { effective_to: new Date().toISOString().slice(0, 10) }),
            () => setConfirmEndDuty(null),
        );
    const openHistory = (holder: Holder) => {
        setHistoryFor(holder);
        router.reload({ only: ['history'], data: { holder: holder.id } });
    };

    // ── Ribbon «تحرير» ─────────────────────────────────────────────────────────────────────────────
    const ribbon = useMemo((): PageRibbonGroup[] => {
        const none = targets.length === 0;
        const busy = saving;
        if (isSettings) {
            return canManage
                ? [
                      {
                          id: 'id-codes-categories',
                          label: c.groups.categories,
                          commands: [
                              { id: 'id-codes-category-add', label: c.actions.addCategory, icon: PlusCircle, iconTone: 'ok', disabled: busy, onSelect: () => setCategoryFor('new') },
                              {
                                  id: 'id-codes-category-edit',
                                  label: c.actions.editCategory,
                                  icon: Pencil,
                                  iconTone: 'amber',
                                  tone: 'edit',
                                  disabled: selectedCategory === null || busy,
                                  title: selectedCategory === null ? c.needsOne : c.actions.editCategory,
                                  onSelect: () => selectedCategory !== null && setCategoryFor(selectedCategory),
                              },
                          ],
                      },
                  ]
                : [];
        }
        const historyCommand: PageRibbonCommand = {
            id: 'id-codes-history',
            label: c.actions.history,
            icon: History,
            iconTone: 'sky',
            disabled: selected === null,
            title: selected === null ? c.needsOne : c.actions.history,
            onSelect: () => selected !== null && openHistory(selected),
        };
        if (!canManage) {
            return [{ id: 'id-codes-manage', label: c.groups.manage, commands: [historyCommand] }];
        }
        const noCategory = kind !== 3 && kindCategory === null;
        const issueCommand = (target: Target, icon: LucideIcon, tone: PageRibbonCommand['iconTone'], label: string, hint: string): PageRibbonCommand => ({
            id: `id-codes-issue-${target}`,
            label,
            icon,
            iconTone: tone,
            disabled: busy || noCategory || (target === 'selected' && none),
            title: noCategory ? c.confirm.noCategory : target === 'selected' && none ? c.needsSelection : hint,
            onSelect: () => setConfirmIssue(target),
        });
        const groups: PageRibbonGroup[] = [
            {
                id: 'id-codes-issue',
                label: c.groups.issue,
                commands: [
                    issueCommand('missing', UserPlus, 'ok', c.actions.missing, c.actions.missingHint),
                    issueCommand('expired', RefreshCw, 'education', c.actions.expired, c.actions.expiredHint),
                    issueCommand('selected', ListChecks, 'authority', c.actions.selected, c.actions.selectedHint),
                    issueCommand('all', Layers, 'warning', c.actions.all, c.actions.allHint),
                ],
            },
            {
                id: 'id-codes-manage',
                label: c.groups.manage,
                commands: [
                    {
                        id: 'id-codes-revoke',
                        label: c.actions.revoke,
                        icon: UserX,
                        iconTone: 'danger',
                        tone: 'delete',
                        disabled: none || busy,
                        title: none ? c.needsSelection : c.actions.revokeHint,
                        onSelect: () => setConfirmRevoke(true),
                    },
                    historyCommand,
                ],
            },
        ];
        if (kind === 3) {
            groups.push({
                id: 'id-codes-duties',
                label: c.groups.duties,
                commands: [
                    { id: 'id-codes-duty-add', label: c.actions.addDuty, icon: PlusCircle, iconTone: 'ok', disabled: busy, onSelect: () => setAddingDuty(true) },
                    {
                        id: 'id-codes-duty-end',
                        label: c.actions.endDuty,
                        icon: CalendarX2,
                        iconTone: 'rose',
                        disabled: selected === null || selected.effective_to !== null || busy,
                        title: selected === null ? c.needsOne : c.confirm.endDutyNote,
                        onSelect: () => selected !== null && setConfirmEndDuty(selected),
                    },
                ],
            });
        }

        return groups;
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [i18n, targets, selected, selectedCategory, canManage, saving, tab, kindCategory]);
    useRegisterPageRibbon('edit', ribbon);

    const stateSpec = useMemo(
        (): FilterSpec[] =>
            isSettings
                ? []
                : [
                      {
                          key: 'state',
                          type: 'single',
                          label: c.stateFilter,
                          value: filters.state === 'all' ? '' : filters.state,
                          options: [{ value: '', label: c.stateFilter }, ...STATES.map((state) => ({ value: state, label: `${c.states[state]} (${counts[state] ?? 0})` }))],
                          onChange: (value: string) => visit({ state: value === '' ? 'all' : value }),
                      },
                  ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [i18n, filters, counts, isSettings],
    );
    /** The same four filters as «التسجيل» (one behaviour): a class = every class of that grade, a section letter = that
     * section of every chosen class; the server intersects them with the branch / department. */
    const placementSpecs = useMemo((): FilterSpec[] => {
        if (!placed || filterOptions === null) {
            return [];
        }
        const branchIds = placement.branch_id.map(String);
        const departments = filterOptions.departments.filter(
            (item) => branchIds.length === 0 || item.branch_id === null || branchIds.includes(String(item.branch_id)),
        );
        const classKeys = [...new Set(placement.class_id.map((id) => sisClassFilterKey(id, filterOptions.classes)).filter((key) => key !== ''))];
        const sectionCodes = [...new Set(placement.section_id.map((id) => resolveSisSectionCode(id, filterOptions.sections)).filter((code) => code !== ''))];

        return [
            {
                key: 'branch',
                type: 'multi',
                label: e.filterByBranch,
                allLabel: e.allBranches,
                values: branchIds,
                options: filterOptions.branches.map((item) => ({ value: String(item.id), label: item.name })),
                onChange: (values) => visit({ branch_id: values.map(Number), department_id: [] }),
            },
            {
                key: 'department',
                type: 'multi',
                label: e.filterByDepartment,
                allLabel: e.allDepartments,
                values: placement.department_id.map(String),
                options: departments.map((item) => ({ value: String(item.id), label: item.name })),
                onChange: (values) => visit({ department_id: values.map(Number) }),
            },
            {
                key: 'class',
                type: 'multi',
                label: e.filterByClass,
                allLabel: e.allClasses,
                values: classKeys,
                options: sisClassSelectOptions(),
                onChange: (values) =>
                    visit({ class_id: values.flatMap((key) => resolveSisClassIds(key, filterOptions.classes)), section_id: [] }),
            },
            {
                key: 'section',
                type: 'multi',
                label: e.filterBySection,
                allLabel: e.allSections,
                values: sectionCodes,
                options: sisSectionSelectOptions(),
                onChange: (codes) =>
                    visit({
                        section_id: filterOptions.sections
                            .filter(
                                (section) =>
                                    codes.includes(resolveSisSectionCode(section.id, filterOptions.sections))
                                    && (placement.class_id.length === 0 || placement.class_id.includes(section.class_id)),
                            )
                            .map((section) => section.id),
                    }),
            },
        ];
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [i18n, filters, filterOptions, placed]);
    const filterSpecs = useMemo(() => [...stateSpec, ...placementSpecs], [stateSpec, placementSpecs]);
    const homeRibbon = useMemo(
        (): PageRibbonGroup[] =>
            filterSpecs.length === 0
                ? []
                : [
                      {
                          id: 'id-codes-filters',
                          label: c.stateFilter,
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

    // «ملف» › «طباعة البيانات» + the tab's ID cards (owner's request, 2026-12-18): the very cards pages of «المعلمون»
    // and «الطلاب» (one source), opened with this page's branch / department / class / section; the duties have theirs.
    const cardsHref = useMemo(() => {
        if (isSettings) {
            return null;
        }
        if (kind === 3) {
            return '/id-codes/duties/cards';
        }
        const query = new URLSearchParams({ from: 'id-codes' });
        (['branch_id', 'department_id', 'class_id', 'section_id'] as const).forEach((key) => {
            const ids = encodeIds(placement[key]);
            if (ids !== undefined) {
                query.set(key, ids);
            }
        });

        return `${kind === 2 ? '/teachers/cards' : '/students/cards'}?${query.toString()}`;
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [isSettings, kind, filters]);
    useIdCardsFileRibbon('id-codes', kind === 2 ? 'teachers' : kind === 3 ? 'duties' : 'students', cardsHref);

    const titlebarSearch = useMemo(
        () => ({
            committedQuery: filters.search,
            label: c.search,
            placeholder: c.search,
            onDraftChange: () => undefined,
            onCommit: (query: string) => visit({ search: query.trim() }),
        }),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [filters, c.search, tab],
    );
    useRegisterPageTitlebarSearch(titlebarSearch);

    const railItems = TABS.map((key) => ({
        key,
        label: c.tabs[key],
        icon: TAB_ICON[key],
        count: key === tab && !isSettings ? Object.values(counts).reduce((sum, n) => sum + n, 0) : key === 'settings' ? categories.length : undefined,
        onSelect: () => visit({ tab: key }),
    }));

    const detailLabel = kind === 1 ? c.columns.studentDetail : kind === 2 ? c.columns.teacherDetail : c.columns.dutyDetail;
    const lastPage = fitAwareLastPage(total, fitPageSize, Math.max(1, Math.ceil(total / perPage)));
    const issueCount = confirmIssue === 'selected' ? targets.length : null;
    const colCount = (isSettings ? 7 : kind === 3 ? 8 : 6) + (placed ? 4 : 0) + (canManage ? 2 : 1);

    return (
        <>
            <Head title={c.title} />
            <div className={sisListPageClass({ hiddenScroll: true, flush: true, extra: 'sis-id-codes-page' })} dir="rtl" lang="ar">
                {canManage ? null : <p className="sis-branches-page__notice">{c.readOnly}</p>}
                <div className="sis-admission-page-body">
                    <PageSystemShell
                        railLabel={c.title}
                        rail={railItems}
                        current={tab}
                        filters={filterSpecs}
                        clear={
                            isSettings
                                ? undefined
                                : {
                                      active: filters.state !== 'all' || placementActive,
                                      onClear: () => visit({ state: 'all', branch_id: [], department_id: [], class_id: [], section_id: [] }),
                                  }
                        }
                    >
                        <section aria-label={c.tableCaption} className="flex min-h-0 flex-1 flex-col">
                            <div className="sis-admission-periods-table sis-admission-drafts-table">
                                <div className="sis-admission-drafts-table__scroller" ref={scrollerRef}>
                                    <table ref={tableRef}>
                                        <caption className="sr-only">{`${c.tableCaption} — ${c.tabs[tab]}`}</caption>
                                        <thead>
                                            <tr>
                                                {canManage ? (
                                                    <th className="sis-admission-drafts-table__select">
                                                        <input ref={selectAllRef} type="checkbox" checked={allChecked} disabled={saving} aria-label={c.selectAll} onChange={toggleAll} />
                                                    </th>
                                                ) : null}
                                                <th className="sis-admission-drafts-table__num">#</th>
                                                {isSettings ? (
                                                    <>
                                                        <th>{c.category.prefix}</th>
                                                        <th>{c.category.name}</th>
                                                        <th>{c.category.kind}</th>
                                                        <th>{c.category.validityMode}</th>
                                                        <th>{c.category.renewOnPromotion}</th>
                                                        <th className="sis-admission-drafts-table__num">{`${c.category.activeCodes} / ${c.category.openDuties}`}</th>
                                                        <th>{c.category.active}</th>
                                                    </>
                                                ) : (
                                                    <>
                                                        <th>{c.columns.name}</th>
                                                        <th>{detailLabel}</th>
                                                        {placed ? (
                                                            <>
                                                                <th>{e.branchName}</th>
                                                                <th>{e.departmentName}</th>
                                                                <th>{e.className}</th>
                                                                <th>{e.sectionName}</th>
                                                            </>
                                                        ) : null}
                                                        <th>{c.columns.code}</th>
                                                        <th>{c.columns.state}</th>
                                                        <th>{c.columns.validUntil}</th>
                                                        <th>{c.columns.issuedAt}</th>
                                                        {kind === 3 ? (
                                                            <>
                                                                <th>{c.columns.from}</th>
                                                                <th>{c.columns.to}</th>
                                                            </>
                                                        ) : null}
                                                    </>
                                                )}
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {rows.length === 0 ? (
                                                <tr className="sis-attendance-table__empty">
                                                    <td colSpan={colCount}>{total === 0 && filters.search === '' ? c.empty : c.noResult}</td>
                                                </tr>
                                            ) : null}
                                            {isSettings
                                                ? categories.map((item, index) => {
                                                      const checked = checkedIds.includes(item.id);
                                                      const rowSelected = selectedId === item.id || checked;

                                                      return (
                                                          <tr
                                                              key={item.id}
                                                              tabIndex={0}
                                                              className={rowSelected ? 'sis-admission-periods-table__row--selected' : undefined}
                                                              aria-selected={rowSelected}
                                                              onClick={() => selectRow(item.id)}
                                                              onDoubleClick={() => canManage && setCategoryFor(item)}
                                                              onKeyDown={(event) => event.key === 'Enter' && canManage && setCategoryFor(item)}
                                                          >
                                                              {canManage ? (
                                                                  <td className="sis-admission-drafts-table__select">
                                                                      <input
                                                                          type="checkbox"
                                                                          checked={checked}
                                                                          disabled={saving}
                                                                          aria-label={`${c.selectRow}: ${item.name}`}
                                                                          onClick={(event) => event.stopPropagation()}
                                                                          onChange={() => toggleChecked(item.id)}
                                                                      />
                                                                  </td>
                                                              ) : null}
                                                              <td className="sis-admission-drafts-table__num">
                                                                  <span dir="ltr">{index + 1}</span>
                                                              </td>
                                                              <td className="sis-admission-drafts-table__text">
                                                                  <bdi dir="ltr">{item.prefix}</bdi>
                                                              </td>
                                                              <td className="sis-admission-drafts-table__name">
                                                                  <div className="sis-students-table__cell-scroll">{item.name}</div>
                                                              </td>
                                                              <td className="sis-admission-drafts-table__text">{c.kinds[item.kind]}</td>
                                                              <td className="sis-admission-drafts-table__text">{c.validityShort(item.validity_mode, item.validity_value)}</td>
                                                              <td className="sis-admission-drafts-table__text">{item.kind === 1 ? (item.renew_on_promotion ? c.category.yes : c.category.no) : '—'}</td>
                                                              <td className="sis-admission-drafts-table__num">{item.kind === 3 ? item.open_duties : item.active_codes}</td>
                                                              <td className={tableStatusCellClass(item.active ? 'transfer' : 'withdrawn')}>
                                                                  <StatusBadge icon={item.active ? BadgeCheck : Ban}>{item.active ? c.category.yes : c.category.no}</StatusBadge>
                                                              </td>
                                                          </tr>
                                                      );
                                                  })
                                                : displayHolders.map((holder, index) => {
                                                      const checked = checkedIds.includes(holder.id);
                                                      const rowSelected = selectedId === holder.id || checked;
                                                      const look = STATE_LOOK[holder.state] ?? STATE_LOOK.none;

                                                      return (
                                                          <tr
                                                              key={holder.id}
                                                              tabIndex={0}
                                                              className={rowSelected ? 'sis-admission-periods-table__row--selected' : undefined}
                                                              aria-selected={rowSelected}
                                                              onClick={() => selectRow(holder.id)}
                                                              onDoubleClick={() => openHistory(holder)}
                                                              onKeyDown={(event) => event.key === 'Enter' && openHistory(holder)}
                                                          >
                                                              {canManage ? (
                                                                  <td className="sis-admission-drafts-table__select">
                                                                      <input
                                                                          type="checkbox"
                                                                          checked={checked}
                                                                          disabled={saving}
                                                                          aria-label={`${c.selectRow}: ${holder.name}`}
                                                                          onClick={(event) => event.stopPropagation()}
                                                                          onChange={() => toggleChecked(holder.id)}
                                                                      />
                                                                  </td>
                                                              ) : null}
                                                              <td className="sis-admission-drafts-table__num">
                                                                  <span dir="ltr">{(page - 1) * perPage + index + 1}</span>
                                                              </td>
                                                              <td className="sis-admission-drafts-table__name">
                                                                  <div className="sis-students-table__cell-scroll">{holder.name || '—'}</div>
                                                              </td>
                                                              <td className="sis-admission-drafts-table__text">
                                                                  <div className="sis-students-table__cell-scroll">{holder.detail ?? '—'}</div>
                                                              </td>
                                                              {placed ? (
                                                                  <>
                                                                      {[holder.branch_name, holder.department_name, holder.class_name, holder.section_name].map((value, cell) => (
                                                                          <td key={cell} className="sis-admission-drafts-table__text">
                                                                              <div className="sis-students-table__cell-scroll">{value ?? '—'}</div>
                                                                          </td>
                                                                      ))}
                                                                  </>
                                                              ) : null}
                                                              <td className="sis-admission-drafts-table__text sis-students-table__nowrap">
                                                                  <bdi dir="ltr">{holder.code ?? '—'}</bdi>
                                                              </td>
                                                              <td className={tableStatusCellClass(look.tone)}>
                                                                  <div className="sis-students-table__cell-scroll">
                                                                      <StatusBadge icon={look.icon}>{c.states[holder.state] ?? '—'}</StatusBadge>
                                                                  </div>
                                                              </td>
                                                              <td className="sis-admission-drafts-table__text sis-students-table__nowrap">
                                                                  <bdi dir="ltr">{holder.state === 'current' || holder.state === 'expired' ? (holder.valid_until ?? c.open) : '—'}</bdi>
                                                              </td>
                                                              <td className="sis-admission-drafts-table__text sis-students-table__nowrap">
                                                                  <bdi dir="ltr">{holder.issued_at?.slice(0, 10) ?? '—'}</bdi>
                                                              </td>
                                                              {kind === 3 ? (
                                                                  <>
                                                                      <td className="sis-admission-drafts-table__text sis-students-table__nowrap">
                                                                          <bdi dir="ltr">{holder.effective_from ?? '—'}</bdi>
                                                                      </td>
                                                                      <td className="sis-admission-drafts-table__text sis-students-table__nowrap">
                                                                          {holder.effective_to === null ? c.duty.open : <bdi dir="ltr">{holder.effective_to}</bdi>}
                                                                      </td>
                                                                  </>
                                                              ) : null}
                                                          </tr>
                                                      );
                                                  })}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            {!isSettings && total > 0 ? <Pagination page={page} lastPage={lastPage} onPage={(p) => visit({ page: p })} label={c.pages} /> : null}
                        </section>
                    </PageSystemShell>
                </div>
            </div>

            <ConfirmDialog
                open={confirmIssue !== null}
                title={c.confirm.issueTitle}
                description={
                    confirmIssue === null
                        ? ''
                        : [
                              `${c.tabs[tab]} — ${c.actions[confirmIssue]}`,
                              c.actions[`${confirmIssue}Hint` as 'missingHint'],
                              issueCount !== null ? `${c.confirm.issueCount}: ${issueCount}` : null,
                              (issueCount ?? total) > inlineLimit ? c.confirm.queuedNote : null,
                          ]
                              .filter(Boolean)
                              .join('\n')
                }
                confirmLabel={c.confirm.issueTitle}
                tone={confirmIssue === 'all' ? 'danger' : 'default'}
                confirmPending={saving}
                onConfirm={() => confirmIssue !== null && issue(confirmIssue)}
                onOpenChange={(open) => {
                    if (!open && !saving) {
                        setConfirmIssue(null);
                    }
                }}
            />
            <ConfirmDialog
                open={confirmRevoke}
                title={c.confirm.revokeTitle}
                description={`${targets.map((holder) => holder.name).slice(0, 10).join('، ')}${targets.length > 10 ? '…' : ''} — ${c.actions.revokeHint}`}
                confirmLabel={c.actions.revoke}
                tone="danger"
                confirmPending={saving}
                onConfirm={revoke}
                onOpenChange={(open) => {
                    if (!open && !saving) {
                        setConfirmRevoke(false);
                    }
                }}
            />
            <ConfirmDialog
                open={confirmEndDuty !== null}
                title={c.confirm.endDutyTitle}
                description={`${confirmEndDuty?.name ?? ''} — ${confirmEndDuty?.detail ?? ''}. ${c.confirm.endDutyNote}`}
                confirmLabel={c.actions.endDuty}
                tone="danger"
                confirmPending={saving}
                onConfirm={() => confirmEndDuty !== null && endDuty(confirmEndDuty)}
                onOpenChange={(open) => {
                    if (!open && !saving) {
                        setConfirmEndDuty(null);
                    }
                }}
            />

            {categoryFor !== null ? (
                <CategoryDialog
                    category={categoryFor === 'new' ? null : categoryFor}
                    categories={categories}
                    letters={letters}
                    saving={saving}
                    send={send}
                    onClose={() => setCategoryFor(null)}
                />
            ) : null}
            {addingPosition ? (
                <CategoryDialog
                    category={null}
                    categories={categories}
                    letters={letters}
                    saving={saving}
                    send={send}
                    presetKind={3}
                    onSaved={(name) => {
                        setAddingPosition(false);
                        setPickPosition(name);
                        setAddingDuty(true);
                    }}
                    onClose={() => {
                        setAddingPosition(false);
                        setAddingDuty(true);
                    }}
                />
            ) : null}
            {addingDuty ? (
                <DutyDialog
                    categories={categories}
                    people={people}
                    saving={saving}
                    send={send}
                    draft={dutyDraft}
                    pickName={pickPosition}
                    onAddPosition={(draft) => {
                        setDutyDraft(draft);
                        setPickPosition(null);
                        setAddingDuty(false);
                        setAddingPosition(true);
                    }}
                    onClose={() => {
                        setAddingDuty(false);
                        setDutyDraft(null);
                        setPickPosition(null);
                    }}
                />
            ) : null}
            {historyFor !== null ? <HistoryDialog name={historyFor.name} rows={history ?? null} onClose={() => setHistoryFor(null)} /> : null}
        </>
    );
}
