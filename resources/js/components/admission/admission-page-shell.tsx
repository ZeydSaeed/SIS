import { useCallback, useEffect, useMemo, useRef, useState, lazy, Suspense, type MutableRefObject, type ReactNode } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { CalendarRange } from 'lucide-react';
import AppLayout from '@/layouts/app-layout';
import { AdmissionPeriodFilter } from '@/components/admission/admission-period-filter';
import {
    ADMISSION_PERIOD_FILTER_ALL,
    ADMISSION_STAGE_PATHS,
    ADMISSION_STATUS_ACCEPTED,
    ADMISSION_STATUS_DRAFT,
    ADMISSION_STATUS_REQUEST,
    admissionWorkspaceQuery,
    type AdmissionPageAuthorization,
    type AdmissionWorkspace,
} from '@/components/admission/admission-workspace';
import { AdmissionSearchProvider } from '@/components/admission/admission-search-context';
import {
    admissionDisplaySteps,
    admissionStageVisual,
    AdmissionWorkflowProgress,
} from '@/components/admission/admission-workflow-progress';
import type { YearRow } from '@/components/grading/grading-chrome';
import { PageSystemShell } from '@/components/sis/page-system-shell';
import type { FilterSpec } from '@/components/sis/ribbon-filter';
import {
    useRegisterPageRibbon,
    type PageRibbonGroup,
} from '@/components/sis/page-ribbon-context';
import { useRegisterPageTitlebarHome } from '@/components/sis/page-titlebar-home-context';
import { useRegisterPageTitlebarSearch } from '@/components/sis/page-titlebar-search-context';
import { OpsYearFilter } from '@/components/sis/ops-year-filter';
import { sisListPageClass } from '@/components/sis/page-theme';
import { SchoolEditRibbon } from '@/components/organization/school-edit-ribbon';
import { t } from '@/i18n';
import type { BreadcrumbItem } from '@/types';

const AdmissionApplicationDraftDialog = lazy(async () => {
    const mod = await import('@/components/admission/admission-application-draft-dialog');

    return { default: mod.AdmissionApplicationDraftDialog };
});

const AdmissionRequestTypeDialog = lazy(async () => {
    const mod = await import('@/components/admission/admission-request-type-dialog');

    return { default: mod.AdmissionRequestTypeDialog };
});

type DraftDialogMode = 'draft' | 'createStudent' | 'academicTransfer';

type Props = {
    title: string;
    breadcrumbs: BreadcrumbItem[];
    workspace: AdmissionWorkspace;
    academicYearId: number | null;
    yearFilterAction: string;
    authorization: AdmissionPageAuthorization;
    activeStatus: number | null;
    onOtherStageSelect?: (status: number) => void;
    homeHref?: string | null;
    /** Opts the page into the shared list-table theme (`sis-table-theme`). */
    themed?: boolean;
    children: ReactNode;
};

type InnerProps = Omit<Props, 'breadcrumbs'>;

function searchFromPageFilters(filters: unknown): string {
    if (filters && typeof filters === 'object' && 'q' in filters) {
        const value = (filters as { q?: string | null }).q;

        return typeof value === 'string' ? value : '';
    }

    return '';
}

function AdmissionHomeFiltersRibbon({
    workspace,
    academicYearId,
    yearFilterAction,
    selectedPeriodId,
    periodQueryId,
    onPeriodSelect,
    searchDraftRef,
    perPage,
}: {
    workspace: AdmissionWorkspace;
    academicYearId: number | null;
    yearFilterAction: string;
    selectedPeriodId: number | null;
    periodQueryId: number;
    onPeriodSelect: (periodId: number) => void;
    searchDraftRef: MutableRefObject<string>;
    perPage: number | null;
}) {
    const i18n = t();
    const homeRibbonGroups = useMemo((): PageRibbonGroup[] => {
        return [
            {
                id: 'admission-filters',
                label: i18n.admission.ribbonFilters,
                commands: [],
                custom: (
                    <div className="sis-ribbon__filters" aria-label={i18n.admission.ribbonFilters}>
                        <div className="sis-admission-filters sis-admission-filters--ribbon">
                            <OpsYearFilter
                                action={yearFilterAction}
                                academicYearId={academicYearId}
                                extraParams={{
                                    get q() {
                                        const value = searchDraftRef.current.trim();

                                        return value === '' ? undefined : value;
                                    },
                                    application_period_id:
                                        periodQueryId === ADMISSION_PERIOD_FILTER_ALL
                                            ? ADMISSION_PERIOD_FILTER_ALL
                                            : periodQueryId > 0
                                                ? periodQueryId
                                                : undefined,
                                    per_page: perPage ?? undefined,
                                }}
                                label={i18n.enrollments.academicYear}
                                showLabel
                                inlineLabel
                                compact
                                showCurrentBadge={false}
                                controlClassName="sis-admission-year-control"
                            />
                            <AdmissionPeriodFilter
                                periods={workspace.active_periods ?? []}
                                selectedPeriodId={selectedPeriodId}
                                onPeriodSelect={onPeriodSelect}
                            />
                        </div>
                    </div>
                ),
            },
        ];
    }, [
        academicYearId,
        i18n.admission.ribbonFilters,
        i18n.enrollments.academicYear,
        onPeriodSelect,
        perPage,
        periodQueryId,
        searchDraftRef,
        selectedPeriodId,
        workspace.active_periods,
        yearFilterAction,
    ]);

    useRegisterPageRibbon('home', homeRibbonGroups);

    return null;
}

/**
 * Must render inside AppLayout so titlebar search/home context providers are ancestors
 * (same pattern as StudentList / EnrollmentList).
 */
function AdmissionPageShellInner({
    title,
    workspace,
    academicYearId,
    yearFilterAction,
    authorization,
    activeStatus,
    onOtherStageSelect,
    homeHref = null,
    themed = false,
    children,
}: InnerProps) {
    const i18n = t();
    const page = usePage();
    const [draftOpen, setDraftOpen] = useState(false);
    const [requestTypeOpen, setRequestTypeOpen] = useState(false);
    const [draftMode, setDraftMode] = useState<DraftDialogMode>('draft');
    const filtersQ = searchFromPageFilters(page.props.filters);
    const searchDraftRef = useRef(filtersQ);
    const academicYearIdRef = useRef(academicYearId);
    const periodQueryIdRef = useRef(0);
    const yearFilterActionRef = useRef(yearFilterAction);

    const selectedPeriodId = workspace.selected_period_id ?? null;
    const periodQueryId = selectedPeriodId ?? ADMISSION_PERIOD_FILTER_ALL;
    const listPerPage = workspace.pagination?.per_page ?? null;
    const listPerPageRef = useRef(listPerPage);

    academicYearIdRef.current = academicYearId;
    periodQueryIdRef.current = periodQueryId;
    yearFilterActionRef.current = yearFilterAction;
    listPerPageRef.current = listPerPage;

    useEffect(() => {
        const [path, query = ''] = page.url.split('?');
        const params = new URLSearchParams(query);
        if (params.get('create_student') !== '1' || !authorization.can_manage) {
            return;
        }

        setDraftMode('createStudent');
        setDraftOpen(true);
        params.delete('create_student');
        const next = params.toString();
        router.visit(next === '' ? path : `${path}?${next}`, {
            replace: true,
            preserveState: true,
            preserveScroll: true,
            showProgress: false,
        });
    }, [authorization.can_manage, page.url]);

    const openDraftDialog = (mode: DraftDialogMode = 'draft') => {
        if (!authorization.can_manage) {
            return;
        }

        setDraftMode(mode);
        setDraftOpen(true);
    };

    const openRequestTypeDialog = () => {
        if (!authorization.can_manage) {
            return;
        }

        setRequestTypeOpen(true);
    };

    const handleDraftOpenChange = (open: boolean) => {
        setDraftOpen(open);
        if (!open) {
            setDraftMode('draft');
        }
    };

    const handleSelectVocationalRequest = () => {
        setRequestTypeOpen(false);
        openDraftDialog('draft');
    };

    const handleSelectAcademicTransfer = () => {
        setRequestTypeOpen(false);
        openDraftDialog('academicTransfer');
    };

    const titlebarHome = useMemo(
        () => ({
            href:
                homeHref ??
                `/admission${admissionWorkspaceQuery(
                    academicYearId,
                    periodQueryId,
                    null,
                    filtersQ,
                    null,
                    listPerPage,
                )}`,
            ariaLabel: i18n.admission.backToAdmission,
        }),
        [
            academicYearId,
            filtersQ,
            homeHref,
            i18n.admission.backToAdmission,
            listPerPage,
            periodQueryId,
        ],
    );

    useRegisterPageTitlebarHome(titlebarHome);

    const commitSearch = useCallback((query: string) => {
        searchDraftRef.current = query;
        router.visit(
            `${yearFilterActionRef.current}${admissionWorkspaceQuery(
                academicYearIdRef.current,
                periodQueryIdRef.current,
                1,
                query,
                null,
                listPerPageRef.current,
            )}`,
            {
                preserveState: true,
                preserveScroll: true,
                async: true,
                replace: true,
                only: ['workspace', 'filters'],
                showProgress: false,
            },
        );
    }, []);

    const titlebarSearch = useMemo(
        () => ({
            committedQuery: filtersQ,
            label: i18n.admission.searchStudents,
            placeholder: i18n.admission.searchStudents,
            onDraftChange: (query: string) => {
                searchDraftRef.current = query;
            },
            onCommit: commitSearch,
        }),
        [commitSearch, filtersQ, i18n.admission.searchStudents],
    );

    useRegisterPageTitlebarSearch(titlebarSearch);

    const handlePeriodSelect = useCallback((periodId: number) => {
        const next = periodId > 0 ? periodId : ADMISSION_PERIOD_FILTER_ALL;
        if (next === periodQueryId) {
            return;
        }

        router.visit(
            `${yearFilterAction}${admissionWorkspaceQuery(
                academicYearId,
                next,
                1,
                searchDraftRef.current,
                null,
                listPerPage,
            )}`,
            {
                preserveState: true,
                preserveScroll: true,
                only: ['workspace', 'filters', 'authorization', 'enrollmentFilterOptions'],
            },
        );
    }, [academicYearId, listPerPage, periodQueryId, yearFilterAction]);

    const handleStageSelect = (status: number) => {
        if (status === ADMISSION_STATUS_REQUEST) {
            openRequestTypeDialog();

            return;
        }

        // «متابعة طلبات التقديم» is a page of its own (its own ribbon); X brings the user back here.
        if (status === ADMISSION_STATUS_ACCEPTED) {
            router.visit(
                academicYearId === null
                    ? '/admission/follow-up'
                    : `/admission/follow-up?academic_year_id=${academicYearId}`,
            );

            return;
        }

        const stagePath = ADMISSION_STAGE_PATHS[status];
        const liveQuery = admissionWorkspaceQuery(
            academicYearId,
            periodQueryId,
            null,
            searchDraftRef.current,
            null,
            listPerPage,
        );

        if (stagePath) {
            if (activeStatus !== status) {
                router.visit(`${stagePath}${liveQuery}`);
            }

            return;
        }

        if (onOtherStageSelect) {
            onOtherStageSelect(status);
            return;
        }

        router.visit(`/admission${liveQuery}`);
    };

    const ribbonActiveStatus = draftOpen || requestTypeOpen
        ? ADMISSION_STATUS_REQUEST
        : activeStatus;

    // The «نظام الدرجات» columns (owner's request, 2026-12-12). The rail: the module's own views — the periods home,
    // the drafts and the workflow bar's stages (the same labels, icons and counts, opened by the bar's own handler).
    // «طلب قبول» is an action (a dialog), not a view, so it stays on the bar only.
    const liveQuery = (): string =>
        admissionWorkspaceQuery(academicYearId, periodQueryId, null, searchDraftRef.current, null, listPerPage);
    const railItems = [
        {
            key: 'periods',
            label: i18n.admission.periodsTitle,
            icon: CalendarRange,
            count: workspace.periods.length,
            onSelect: () => {
                if (activeStatus !== null) {
                    router.visit(`/admission${liveQuery()}`);
                }
            },
        },
        ...[ADMISSION_STATUS_DRAFT, ...admissionDisplaySteps(workspace.workflow_steps).map((step) => step.status)]
            .filter((status) => status !== ADMISSION_STATUS_REQUEST)
            .map((status) => {
                const stage = admissionStageVisual(status, workspace.workflow_progress);

                return {
                    key: String(status),
                    label: stage.label,
                    icon: stage.icon,
                    count: stage.count,
                    onSelect: () => {
                        if (status !== ADMISSION_STATUS_DRAFT) {
                            handleStageSelect(status);
                        } else if (activeStatus !== status) {
                            router.visit(`/admission/drafts${liveQuery()}`);
                        }
                    },
                };
            }),
    ];
    const { academicYears } = page.props as { academicYears?: YearRow[] };
    const panelFilterSpecs: FilterSpec[] = [
        {
            key: 'year',
            type: 'single',
            label: i18n.enrollments.academicYear,
            value: academicYearId === null ? '' : String(academicYearId),
            options: (academicYears ?? []).map((year) => ({ value: String(year.id), label: year.code || year.name })),
            onChange: (next) => {
                if (next === '' || Number(next) === academicYearId) {
                    return;
                }
                // As the ribbon's year field: the same list, the period and search kept, back to page 1.
                router.visit(
                    `${yearFilterAction}${admissionWorkspaceQuery(Number(next), periodQueryId, 1, searchDraftRef.current, null, listPerPage)}`,
                    { preserveState: true, preserveScroll: true },
                );
            },
        },
        {
            key: 'period',
            type: 'single',
            label: i18n.admission.periodNameAbbr,
            value: selectedPeriodId !== null && selectedPeriodId > 0 ? String(selectedPeriodId) : String(ADMISSION_PERIOD_FILTER_ALL),
            options: [
                { value: String(ADMISSION_PERIOD_FILTER_ALL), label: i18n.admission.allPeriods },
                ...(workspace.active_periods ?? []).map((period) => ({ value: String(period.id), label: period.name })),
            ],
            onChange: (next) => handlePeriodSelect(Number(next)),
        },
    ];

    return (
        <>
            <Head title={title} />
            <AdmissionHomeFiltersRibbon
                workspace={workspace}
                academicYearId={academicYearId}
                yearFilterAction={yearFilterAction}
                selectedPeriodId={selectedPeriodId}
                periodQueryId={periodQueryId}
                onPeriodSelect={handlePeriodSelect}
                searchDraftRef={searchDraftRef}
                perPage={listPerPage}
            />
            <div className={
                    themed
                        // The 1rem gutter is the page body's (app.css), as on «نظام الدرجات»: the body clips, and the rail
                        // reaches the page's edge only if the gutter is inside it.
                        ? sisListPageClass({ extra: 'sis-admission-themed', hiddenScroll: true, flush: true })
                        : 'sis-ops-hub sis-admission-page flex h-full min-h-0 flex-col overflow-hidden'
                } dir="rtl" lang="ar">

                {requestTypeOpen ? (
                    <Suspense fallback={null}>
                        <AdmissionRequestTypeDialog
                            open={requestTypeOpen}
                            onOpenChange={setRequestTypeOpen}
                            onSelectVocational={handleSelectVocationalRequest}
                            onSelectAcademicTransfer={handleSelectAcademicTransfer}
                        />
                    </Suspense>
                ) : null}

                {draftOpen ? (
                    <Suspense fallback={null}>
                        <AdmissionApplicationDraftDialog
                            open={draftOpen}
                            onOpenChange={handleDraftOpenChange}
                            periods={workspace.periods}
                            schools={workspace.school_options ?? []}
                            defaultSchoolId={
                                (page.props.schoolContext as { schoolId?: number | null } | undefined)?.schoolId ?? null
                            }
                            gradeLevels={workspace.grade_levels}
                            branches={workspace.branches ?? []}
                            departments={workspace.departments}
                            specializations={workspace.specializations}
                            canManage={authorization.can_manage}
                            academicYearId={academicYearId}
                            mode={draftMode}
                        />
                    </Suspense>
                ) : null}

                <SchoolEditRibbon canManageSchools={authorization.can_manage_schools === true} />
                <div className="sis-admission-page-body">
                    <PageSystemShell
                        railLabel={i18n.admission.title}
                        rail={railItems}
                        current={activeStatus === null ? 'periods' : String(activeStatus)}
                        filters={panelFilterSpecs}
                        years={academicYears ?? []}
                    >
                        <AdmissionWorkflowProgress
                            steps={workspace.workflow_steps}
                            progress={workspace.workflow_progress}
                            activeStatus={ribbonActiveStatus}
                            onStageSelect={handleStageSelect}
                        />
                        <AdmissionSearchProvider value={filtersQ}>{children}</AdmissionSearchProvider>
                    </PageSystemShell>
                </div>
            </div>
        </>
    );
}

export function AdmissionPageShell({
    title,
    breadcrumbs,
    workspace,
    academicYearId,
    yearFilterAction,
    authorization,
    activeStatus,
    onOtherStageSelect,
    homeHref = null,
    themed = false,
    children,
}: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <AdmissionPageShellInner
                title={title}
                workspace={workspace}
                academicYearId={academicYearId}
                yearFilterAction={yearFilterAction}
                authorization={authorization}
                activeStatus={activeStatus}
                onOtherStageSelect={onOtherStageSelect}
                homeHref={homeHref}
                themed={themed}
            >
                {children}
            </AdmissionPageShellInner>
        </AppLayout>
    );
}
