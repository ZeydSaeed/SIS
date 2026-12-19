import { router, usePage } from '@inertiajs/react';
import { orderSubjectTypes, typeHourTotals } from '@/lib/subject-type-order';
import { specializationIcon } from '@/lib/specialization-icon';
import { TypeHourTotalsBar } from '@/components/curriculum/type-hour-totals';
import {
    CheckCircle2,
    ScrollText,
    CircleSlash,
    Eye,
    Filter,
    FilterX,
    Palette,
    Pencil,
    Trash2,
    XCircle,
} from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import type { JSX } from 'react';
import {
    StatusBadge,
    tableStatusCellClass,
} from '@/components/sis/table-status-badge';
import {
    catalogBranches,
    catalogDepartmentsForBranch,
    catalogSubjectsFor,
} from '@/components/curriculum/curriculum-subject-catalog';
import { CurriculumCreateSheetDialog } from '@/components/curriculum/curriculum-create-sheet';
import { CurriculumPlanSheetDialog } from '@/components/curriculum/curriculum-plan-sheet';
import { CurriculumSubjectSheetDialog } from '@/components/curriculum/curriculum-subject-sheet';
import {
    CURRICULUM_DISTRIBUTION_ACTIONS,
    CURRICULUM_STATUS_TABS,
    CURRICULUM_SUPERSEDED_ICON,
    editFilterEquals,
    matchesCurriculumEditFilter,
    type CurriculumEditFilter,
} from '@/components/curriculum/curriculum-edit-controls';
import { ConfirmDialog } from '@/components/sis/confirm-dialog';
import { sisListPageClass } from '@/components/sis/page-theme';
import {
    ModuleOverview,
    useIsOverview,
    useOverviewHome,
    type OverviewCard,
} from '@/components/sis/module-overview';
import { ariaSort, SortButton, sortRows, useSortState, type SortValue } from '@/components/sis/table-sort';
import { OpsFormField, OpsTextInput } from '@/components/sis/ops-form-field';
import {
    formatAcademicYearOptionLabel,
    type YearOption,
} from '@/components/sis/ops-year-filter';
import { usePageError } from '@/components/sis/page-error-context';
import {
    useRegisterPageRibbon,
    type PageRibbonCommand,
    type PageRibbonGroup,
} from '@/components/sis/page-ribbon-context';
import { useRegisterPageTitlebarSearch } from '@/components/sis/page-titlebar-search-context';
import { SisListSelect } from '@/components/sis/sis-list-select';
import { RibbonFilterField, type FilterSpec } from '@/components/sis/ribbon-filter';
import { PageSystemShell } from '@/components/sis/page-system-shell';
import { encodeIds, joinSelection, sameIds, splitSelection } from '@/lib/filter-values';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useFitTablePageSize } from '@/hooks/use-fit-table-page-size';
import { useAutoFitTableColumns } from '@/hooks/use-auto-fit-table-columns';
import { useSmoothVerticalScroll } from '@/hooks/use-smooth-vertical-scroll';
import { t } from '@/i18n';
import {
    SIS_OPEN_CREATE_CURRICULUM_EVENT,
    SIS_OPEN_CREATE_SUBJECT_EVENT,
} from '@/lib/curriculum-create-subject-event';
import {
    readStoredListPage,
    writeStoredListPage,
} from '@/lib/sis-list-page-storage';
import {
    resolveSisClassIds,
    sisClassFilterKey,
    sisClassLabel,
    sisClassSelectOptions,
} from '@/lib/sis-class-section-options';

type CurriculumListView = 'subjects' | 'curricula';

export type CurriculumNestedSubject = {
    name: string;
    subject_type: number;
    credit_hours: number | null;
    max_grade: number | null;
};

export type CurriculumRow = {
    id: number;
    name: string;
    grade_level_id: number;
    grade_level_name: string | null;
    specialization_id: number | null;
    specialization_name: string | null;
    department_id: number | null;
    department_name: string | null;
    branch_id: number | null;
    branch_name: string | null;
    /** الصف (enrollment.classes) and الشعبة the curriculum belongs to — null on curricula made before 2026-11-27. */
    class_id?: number | null;
    class_name?: string | null;
    section_id?: number | null;
    section_name?: string | null;
    status: number;
    academic_year_id: number;
    school_id?: number;
    subjects?: CurriculumNestedSubject[];
    /** Active subject lines, their total weekly hours, and how many have their main teacher. */
    subject_count?: number;
    total_hours?: number;
    staffed_count?: number;
    /** «مكتمل»: it has its stated number of subjects and every one of them has its main teachers. */
    is_complete?: boolean;
    /** «عدد المواد» it should have (null = not stated) and the share reached (0–100). */
    planned_subject_count?: number | null;
    subjects_percent?: number | null;
};

/** A teacher of a subject in a curriculum: role 1 = مدرس المادة (الرئيسي), 2 = مدرس مساعد. */
export type CurriculumLineTeacher = {
    assignment_id: number;
    teacher_id: number;
    name: string;
    employee_code: string;
    role: 1 | 2;
    /** The part taught (one of the subject's types); null = the whole subject. */
    subject_type?: number | null;
    /** The section taught; null = all sections. */
    section_id?: number | null;
    section_name?: string | null;
};

export type TeacherOption = { id: number; name: string; employee_code: string };


/** A curriculum's completion: 100 when complete; else its subjects' share of «عدد المواد» (below 100). */
function curriculumCompletion(row: CurriculumRow): number {
    if (row.is_complete) {
        return 100;
    }

    return Math.min(99, Math.max(0, Math.round(row.subjects_percent ?? 0)));
}

/** The overview bar: how complete the curricula are together (12% complete → 12% of the bar). */
/** The overview's order (by specialization, then class) and each curriculum's colour — the same on its card and its bar part. */
const CURRICULUM_TONES = ['submitted', 'interview', 'waitlisted', 'transfer', 'under-review', 'vocational', 'rejected'];

type CurriculumColorKey = Pick<CurriculumRow, 'id' | 'status'> &
    Partial<Pick<CurriculumRow, 'department_id' | 'specialization_id' | 'branch_id'>>;

/**
 * The colour key of a curriculum: its specialization (owner, 2026-12-19 — every curriculum of one specialization has one
 * colour; its classes and sections differ only in their text), else its branch, else its own id.
 */
function curriculumColorKey(row: CurriculumColorKey): number {
    return row.department_id ?? row.specialization_id ?? (row.branch_id != null ? 1000 + row.branch_id : 2000 + row.id);
}

/** Twelve clearly different hues, neighbours far apart (consecutive specializations never look alike). */
const CURRICULUM_HUES = [205, 275, 140, 25, 330, 85, 180, 0, 245, 50, 300, 160];

/**
 * A curriculum's colour, the same on every page (its card, its bar part, its sheet on «كل المناهج») and shared by its
 * specialization: one of `CURRICULUM_HUES` by the specialization; an inactive curriculum is grey.
 */
export function curriculumColor(row: CurriculumColorKey): string {
    return row.status === 1 ? `hsl(${CURRICULUM_HUES[curriculumColorKey(row) % CURRICULUM_HUES.length]} 70% 45%)` : '#79716b';
}

/** A curriculum's tone class (a `sis-follow-up-tone--*` name): fixed by its specialization; an inactive one is greyed. */
export function curriculumTone(row: CurriculumColorKey): string {
    return row.status === 1 ? (CURRICULUM_TONES[curriculumColorKey(row) % CURRICULUM_TONES.length] ?? 'submitted') : 'withdrawn';
}

/** Each specialization's curricula side by side (الأول، الثاني، الثالث), specializations by branch then name. */
function orderedCurricula(rows: CurriculumRow[]): Array<{ row: CurriculumRow; tone: string }> {
    const text = (value: string | null | undefined): string => value ?? '';

    return [...rows]
        .sort(
            (a, b) =>
                text(a.branch_name).localeCompare(text(b.branch_name), 'ar') ||
                text(a.department_name ?? a.specialization_name).localeCompare(text(b.department_name ?? b.specialization_name), 'ar') ||
                a.grade_level_id - b.grade_level_id ||
                a.name.localeCompare(b.name, 'ar'),
        )
        .map((row) => ({ row, tone: curriculumTone(row) }));
}

/** The overview bar: a part per curriculum, as long as it is complete; the legend gives each curriculum's completion. */
function curriculaCompletionSegments(
    rows: CurriculumRow[],
): Array<{ key: string; label: string; count: number; tone: string; share: number; color: string }> {
    return orderedCurricula(rows).map(({ row, tone }) => ({
        key: `curriculum-${row.id}`,
        // Short (الاختصاص — الصف) so the legend leaves the cards their width.
        label: [row.department_name ?? row.specialization_name ?? row.branch_name, row.grade_level_name].filter(Boolean).join(' — ') || row.name,
        count: curriculumCompletion(row),
        tone,
        color: curriculumColor(row),
        share: curriculumCompletion(row) / 100,
    }));
}

/** «تحرير ← حالة» on the cards: a curriculum is نشط / غير نشط by its own status, and of a type when a subject of it is. */
export function curriculumFilterRow(
    row: CurriculumRow,
    subjectOf: (name: string) => SubjectRow | undefined,
): { status: number; subject_type: number; subject_types: number[] } {
    const types = [
        ...new Set(
            (row.subjects ?? []).flatMap((subject) => subjectOf(subject.name)?.subject_types ?? [subject.subject_type]),
        ),
    ];

    return { status: row.status, subject_type: types[0] ?? 0, subject_types: types };
}

/** The class and section lines of an overview card: one text colour per class (الأول, الثاني, …) so they tell apart. */
const GRADE_LINE_COLORS = ['#1d4ed8', '#b45309', '#047857', '#be123c', '#6d28d9', '#0e7490'];

function curriculaOverviewCards(rows: CurriculumRow[]): OverviewCard[] {
    const gradeRank = new Map([...new Set(rows.map((row) => row.grade_level_id))].sort((a, b) => a - b).map((id, i) => [id, i]));

    return orderedCurricula(rows).map(({ row, tone }) => {
            const c = t().curriculum;
            const gradeColor = GRADE_LINE_COLORS[(gradeRank.get(row.grade_level_id) ?? 0) % GRADE_LINE_COLORS.length];
            // «مكتمل» once it has its subjects and every subject has its main teacher.
            const completeness = `${row.is_complete ? c.planComplete : c.planIncomplete} (${curriculumCompletion(row)}%)`;

            return {
                key: `curriculum-${row.id}`,
                label: `${row.name} · ${completeness}`,
                // الفرع · الاختصاص · الصف · الشعبة · الاكتمال — one per line.
                lines: [
                    row.branch_name ?? '—',
                    row.department_name ?? row.specialization_name ?? '—',
                    row.grade_level_name ?? '—',
                    row.section_name ?? c.allSections,
                    completeness,
                ],
                lineColors: [undefined, undefined, gradeColor, gradeColor, undefined],
                icon: specializationIcon(row.department_name ?? row.specialization_name),
                bareIcon: true,
                tone,
                color: curriculumColor(row),
                href: `/curriculum/curricula/${row.id}`,
            };
        });
}

export type SubjectRow = {
    id: number;
    code: string;
    name: string;
    name_en?: string | null;
    subject_type: number;
    /** «نوع المادة» — every type (one or several); subject_type is the first. */
    subject_types?: number[];
    /** Weekly hours of each type (type → hours), e.g. { "3": 2, "4": 3 }. */
    subject_type_hours?: Record<string, number | null>;
    credit_hours: number | null;
    max_grade: number;
    pass_grade: number;
    status: number;
    prerequisites?: string;
    /** «الاختصار واللون» (shown on the timetable). */
    abbreviation?: string | null;
    color_hue?: number | null;
    /** This school's curricula that use the subject (the «حذف» warning names them). */
    curricula?: string[];
};

export type LinkedSubjectRow = {
    id: number;
    curriculum_id: number;
    subject_id: number;
    subject_code: string | null;
    subject_name: string | null;
    weekly_hours: number | null;
    /** «نظري» / «عملي» split; null when only the total is known. */
    theory_hours?: number | null;
    practical_hours?: number | null;
    is_required: boolean;
    subject_order: number;
    status: number;
    /** «المدرسون» of the subject in this curriculum (main teacher first) — on the curriculum page. */
    teachers?: CurriculumLineTeacher[];
    /** The subject's types — the parts a teacher may take (نظري، عملي …). */
    subject_types?: number[];
    /** The subject's own data for the curriculum page's table (absent on the list page). */
    subject_name_en?: string | null;
    /** The subject's own status (1 نشط / 2 غير نشط) — the line may stay active while its subject is not. */
    subject_status?: number | null;
    subject_type?: number | null;
    subject_type_hours?: Record<string, number | null>;
    credit_hours?: number | null;
    max_grade?: number | null;
    pass_grade?: number | null;
};

export type CurriculumPagination = {
    page: number;
    per_page: number;
    total: number;
    last_page: number;
};

export type CurriculumFilterOptions = {
    classes: Array<{
        id: number;
        code: string;
        name: string;
        grade_level_id: number;
        /** The class's own branch / specialization (each specialization has its own الأول / الثاني …); null = shared. */
        branch_id?: number | null;
        department_id?: number | null;
    }>;
    /** Sections (A / B / C) of the year's classes. */
    sections?: Array<{ id: number; class_id: number; code: string; name: string }>;
    branches: Array<{ id: number; code: string; name: string }>;
    departments: Array<{ id: number; branch_id: number | null; code: string; name: string }>;
    specializations: Array<{
        id: number;
        department_id: number | null;
        code: string;
        name: string;
    }>;
};

export type CurriculumPageFilters = {
    academic_year_id: number | null;
    /** When true, curricula list spans every academic year (overview mode). */
    all_curricula: boolean;
    curriculum_id: number | null;
    q: string;
    status: number | null;
    /** The ribbon filters take several choices: ids of the chosen classes / grade levels / … */
    class_id: number[];
    grade_level_id: number[];
    specialization_id: number[];
    branch_id: number[];
    /** Vocational catalog branch names (SSOT); several chosen are joined by `|`. */
    branch: string;
    /** Vocational catalog specialization / department names (SSOT); several chosen are joined by `|`. */
    specialization: string;
    page: number;
    per_page: number;
    subject_q: string;
    subject_status: number | null;
    subject_type: number | null;
    subject_page: number;
    subject_per_page: number;
};

export type CurriculumPageProps = {
    curricula: { data: CurriculumRow[]; pagination: CurriculumPagination };
    subjects: { data: SubjectRow[]; pagination: CurriculumPagination };
    linkedSubjects: LinkedSubjectRow[];
    filters: CurriculumPageFilters;
    filterOptions: CurriculumFilterOptions;
    /** «المناهج»: the year's teachers for «إنشاء منهج دراسي». */
    teacherOptions?: TeacherOption[];
    authorization: {
        canView: boolean;
        canManage: boolean;
    };
};

type ConfirmState =
    | { kind: 'plan-deactivate'; id: number }
    | { kind: 'plan-reactivate'; id: number }
    | { kind: 'subject-deactivate'; id: number }
    | { kind: 'subject-reactivate'; id: number }
    | { kind: 'link-deactivate'; id: number }
    | { kind: 'link-reactivate'; id: number }
    | {
          kind: 'subjects-delete';
          ids: number[];
          count: number;
          /** Subjects linked to a curriculum: the warning names them and offers «تعديل المادة» instead. */
          linked: Array<{ name: string; curricula: string[] }>;
      }
    | {
          kind: 'curricula-remove';
          pairs: Array<{ curriculumId: number; subjectId: number }>;
          count: number;
          plans: number;
      }
    | null;

export function newIdempotencyKey(prefix: string): string {
    if (typeof crypto !== 'undefined' && 'randomUUID' in crypto) {
        return `${prefix}-${crypto.randomUUID()}`;
    }

    return `${prefix}-${Date.now()}-${Math.random().toString(16).slice(2)}`;
}

export function postWithIdempotency(
    url: string,
    data: Record<string, string | number | boolean | null | undefined> = {},
): void {
    router.post(url, data, {
        preserveScroll: true,
        headers: { 'X-Idempotency-Key': newIdempotencyKey('curriculum') },
    });
}

export function patchWithIdempotency(
    url: string,
    data: Record<string, string | number | boolean | null | undefined>,
): void {
    router.patch(url, data, {
        preserveScroll: true,
        headers: { 'X-Idempotency-Key': newIdempotencyKey('curriculum') },
    });
}

export function statusLabel(
    status: number | string | null | undefined,
    active: string,
    inactive: string,
): string {
    return Number(status) === 1 ? active : inactive;
}

export function subjectTypeLabel(
    type: number,
    i18n: ReturnType<typeof t>['curriculum'],
): string {
    if (type === 2) {
        return i18n.subjectTypeSpecialization;
    }
    if (type === 3) {
        return i18n.subjectTypePractical;
    }
    if (type === 4) {
        return i18n.subjectTypeTheory;
    }

    return i18n.subjectTypeCore;
}

type SubjectTypesRow = { subject_type: number; subject_types?: number[]; subject_type_hours?: Record<string, number | null> };

export { orderSubjectTypes, SUBJECT_TYPE_ORDER } from '@/lib/subject-type-order';

function typesOfRow(row: SubjectTypesRow): number[] {
    return orderSubjectTypes(row.subject_types && row.subject_types.length > 0 ? row.subject_types : [row.subject_type]);
}

/** «نوع المادة» column: the type names only, in display order («نظري + عملي»); rows without a set show their one type. */
export function subjectTypesLabel(row: SubjectTypesRow, i18n: ReturnType<typeof t>['curriculum']): string {
    return typesOfRow(row)
        .map((type) => subjectTypeLabel(Number(type), i18n))
        .join(' + ');
}

/**
 * «نوع المادة» on the subjects page: each type with its hours, in display order — «نظري (2 ساعة) + عملي (4 ساعة)».
 * Without hours on the types, the subject's own hours follow the names («نظري + عملي (1 ساعة)»).
 */
export function subjectTypesWithHoursLabel(
    row: SubjectTypesRow & { credit_hours?: number | null },
    i18n: ReturnType<typeof t>['curriculum'],
): string {
    const types = typesOfRow(row);
    const perType = types.map((type) => row.subject_type_hours?.[String(type)]);
    const hoursText = (hours: number): string => i18n.hoursSuffix.replace(':n', String(hours));
    if (perType.some((hours) => hours !== null && hours !== undefined)) {
        return types
            .map((type, i) => {
                const hours = perType[i];

                return hours === null || hours === undefined
                    ? subjectTypeLabel(Number(type), i18n)
                    : `${subjectTypeLabel(Number(type), i18n)} (${hoursText(hours)})`;
            })
            .join(' + ');
    }
    const names = types.map((type) => subjectTypeLabel(Number(type), i18n)).join(' + ');

    return row.credit_hours === null || row.credit_hours === undefined ? names : `${names} (${hoursText(row.credit_hours)})`;
}

/**
 * «الساعات» column: each type's hours in the order of the types («2 + 2»; one type → «2»); without hours on the
 * types, the subject's hours.
 */
export function subjectHoursLabel(row: SubjectTypesRow & { credit_hours?: number | null }): string {
    const perType = typesOfRow(row).map((type) => row.subject_type_hours?.[String(type)]);
    if (perType.some((hours) => hours !== null && hours !== undefined)) {
        return perType.map((hours) => (hours === null || hours === undefined ? '—' : String(hours))).join(' + ');
    }

    return row.credit_hours === null || row.credit_hours === undefined ? '—' : String(row.credit_hours);
}

const CURRICULUM_FILTERS_STORAGE_KEY = 'sis.curriculum.pageFilters.v1';

type CurriculumStoredFilters = {
    year: string;
    branch: string;
    specialization: string;
    classKey: string;
};

function readCurriculumStoredFilters(): CurriculumStoredFilters | null {
    if (typeof window === 'undefined') {
        return null;
    }

    try {
        const raw = window.sessionStorage.getItem(CURRICULUM_FILTERS_STORAGE_KEY);
        if (!raw) {
            return null;
        }

        const parsed = JSON.parse(raw) as Partial<CurriculumStoredFilters>;

        return {
            year: typeof parsed.year === 'string' ? parsed.year : '',
            branch: typeof parsed.branch === 'string' ? parsed.branch : '',
            specialization:
                typeof parsed.specialization === 'string' ? parsed.specialization : '',
            classKey: typeof parsed.classKey === 'string' ? parsed.classKey : '',
        };
    } catch {
        return null;
    }
}

function writeCurriculumStoredFilters(next: CurriculumStoredFilters): void {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        window.sessionStorage.setItem(CURRICULUM_FILTERS_STORAGE_KEY, JSON.stringify(next));
    } catch {
        // Ignore quota / private-mode failures — UI still works in-memory.
    }
}

function clearCurriculumStoredFilters(): void {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        window.sessionStorage.removeItem(CURRICULUM_FILTERS_STORAGE_KEY);
    } catch {
        // Ignore storage failures.
    }
}

/** Opens «المناهج» filtered: the list reads these filters back exactly as if they were chosen on it. */
/** «المناهج» overview: a card per curriculum. */
const CURRICULA_OVERVIEW_PATH = '/curriculum/curricula/overview';
/** «كل المناهج»: every curriculum as on its own page. */
export const ALL_CURRICULA_PATH = '/curriculum/curricula/all';

function omitEmpty(
    params: Record<string, string | number | null | undefined>,
): Record<string, string | number> {
    const out: Record<string, string | number> = {};
    for (const [key, value] of Object.entries(params)) {
        if (value === null || value === undefined || value === '') {
            continue;
        }
        out[key] = value;
    }

    return out;
}

/** Rows that fill the table card — same density as students/enrollments. */
const CURRICULUM_PER_PAGE = 17;

const emptyPagination = (): CurriculumPagination => ({
    page: 1,
    per_page: CURRICULUM_PER_PAGE,
    total: 0,
    last_page: 1,
});

function visiblePages(current: number, totalPages: number): number[] {
    const windowSize = 5;
    if (totalPages <= windowSize) {
        return Array.from({ length: totalPages }, (_, index) => index + 1);
    }

    const half = Math.floor(windowSize / 2);
    let start = Math.max(1, current - half);
    let end = start + windowSize - 1;
    if (end > totalPages) {
        end = totalPages;
        start = Math.max(1, end - windowSize + 1);
    }

    return Array.from({ length: end - start + 1 }, (_, index) => start + index);
}

type CurriculumTableFilterContextLabels = {
    academicYear: string;
    branch: string;
    specialization: string;
    gradeLevel: string;
};

function CurriculumTableFilterContext({
    ariaLabel,
    labels,
    context,
}: {
    ariaLabel: string;
    labels: CurriculumTableFilterContextLabels;
    context: {
        year: string;
        branch: string;
        specialization: string;
        className: string;
    };
}): JSX.Element {
    return (
        <div className="sis-curriculum-table-context" dir="rtl" aria-label={ariaLabel}>
            <span className="sis-curriculum-table-context__item">
                <span className="sis-curriculum-table-context__label">{labels.academicYear}</span>
                <span className="sis-curriculum-table-context__value">{context.year}</span>
            </span>
            <span className="sis-curriculum-table-context__item">
                <span className="sis-curriculum-table-context__label">{labels.branch}</span>
                <span className="sis-curriculum-table-context__value">{context.branch}</span>
            </span>
            <span className="sis-curriculum-table-context__item">
                <span className="sis-curriculum-table-context__label">
                    {labels.specialization}
                </span>
                <span className="sis-curriculum-table-context__value">
                    {context.specialization}
                </span>
            </span>
            <span className="sis-curriculum-table-context__item">
                <span className="sis-curriculum-table-context__label">{labels.gradeLevel}</span>
                <span className="sis-curriculum-table-context__value">{context.className}</span>
            </span>
        </div>
    );
}

/** Accepts {data,pagination} or a legacy bare array so a stale build never blank-screens. */
function normalizePagedRows<T>(
    value: { data: T[]; pagination: CurriculumPagination } | T[] | null | undefined,
): { data: T[]; pagination: CurriculumPagination } {
    if (Array.isArray(value)) {
        return { data: value, pagination: emptyPagination() };
    }
    if (value && Array.isArray(value.data)) {
        return {
            data: value.data,
            pagination: value.pagination ?? emptyPagination(),
        };
    }

    return { data: [], pagination: emptyPagination() };
}

/** The list opens on the status the overview card named (`?filter=status-active`…). */
function initialEditFilter(): CurriculumEditFilter {
    if (typeof window === 'undefined') {
        return { kind: 'all' };
    }
    const id = new URLSearchParams(window.location.search).get('filter');

    return CURRICULUM_STATUS_TABS.find((tab) => tab.id === id)?.filter ?? { kind: 'all' };
}

export function CurriculumWorkspace(props: CurriculumPageProps & { view: CurriculumListView }) {
    const isOverviewPage = useIsOverview();
    const pageUrl = usePage().url;
    // Two pages, one workspace: «المواد» = /curriculum, «المناهج» = /curriculum/curricula (each with its own overview).
    const activeView = props.view;
    const isCurriculaOverview = isOverviewPage && activeView === 'curricula';
    // «المناهج» overview: its filters stay on the cards (the overview), not the list.
    const basePath =
        activeView === 'curricula' ? (isCurriculaOverview ? CURRICULA_OVERVIEW_PATH : '/curriculum/curricula') : '/curriculum';
    useOverviewHome(basePath, !isOverviewPage);
    const curricula = useMemo(
        () => normalizePagedRows<CurriculumRow>(props.curricula),
        [props.curricula],
    );
    const subjects = useMemo(
        () => normalizePagedRows<SubjectRow>(props.subjects),
        [props.subjects],
    );
    const linkedSubjects = Array.isArray(props.linkedSubjects) ? props.linkedSubjects : [];
    const filters = useMemo<CurriculumPageFilters>(
        () => ({
            academic_year_id: props.filters?.academic_year_id ?? null,
            all_curricula: Boolean(props.filters?.all_curricula),
            curriculum_id: props.filters?.curriculum_id ?? null,
            q: props.filters?.q ?? '',
            status: props.filters?.status ?? null,
            class_id: props.filters?.class_id ?? [],
            grade_level_id: props.filters?.grade_level_id ?? [],
            specialization_id: props.filters?.specialization_id ?? [],
            branch_id: props.filters?.branch_id ?? [],
            branch: props.filters?.branch ?? '',
            specialization: props.filters?.specialization ?? '',
            page: props.filters?.page ?? 1,
            per_page: props.filters?.per_page ?? CURRICULUM_PER_PAGE,
            subject_q: props.filters?.subject_q ?? '',
            subject_status: props.filters?.subject_status ?? null,
            subject_type: props.filters?.subject_type ?? null,
            subject_page: props.filters?.subject_page ?? 1,
            subject_per_page: props.filters?.subject_per_page ?? CURRICULUM_PER_PAGE,
        }),
        [props.filters],
    );
    const filterOptions = useMemo<CurriculumFilterOptions>(
        () => ({
            classes: props.filterOptions?.classes ?? [],
            sections: props.filterOptions?.sections ?? [],
            branches: props.filterOptions?.branches ?? [],
            departments: props.filterOptions?.departments ?? [],
            specializations: props.filterOptions?.specializations ?? [],
        }),
        [props.filterOptions],
    );
    const i18n = t();
    const c = i18n.curriculum;
    const { showWarning } = usePageError();
    const [planCreateOpen, setPlanCreateOpen] = useState(false);
    const [planSheetPlan, setPlanSheetPlan] = useState<CurriculumRow | null>(null);
    const [planSheetEditing, setPlanSheetEditing] = useState(false);
    const [subjectCreateOpen, setSubjectCreateOpen] = useState(false);
    const [subjectSheetSubjects, setSubjectSheetSubjects] = useState<SubjectRow[]>([]);
    const [subjectSheetEditing, setSubjectSheetEditing] = useState(false);
    const [subjectSheetFocusAppearance, setSubjectSheetFocusAppearance] = useState(false);
    const [linkDialogOpen, setLinkDialogOpen] = useState(false);
    const [confirm, setConfirm] = useState<ConfirmState>(null);
    const [confirmPending, setConfirmPending] = useState(false);
    const [editFilter, setEditFilter] = useState<CurriculumEditFilter>(initialEditFilter);
    const [selectedNames, setSelectedNames] = useState<string[]>([]);
    const [listPage, setListPage] = useState(() => readStoredListPage('curriculum', 1));
    const scrollerRef = useRef<HTMLDivElement>(null);
    const canManage = props.authorization?.canManage === true;
    useEffect(() => {
        if (!canManage) {
            return;
        }

        const onOpenCreateSubject = (): void => {
            setSubjectCreateOpen(true);
        };

        const onOpenCreateCurriculum = (): void => {
            setPlanSheetPlan(null);
            setPlanSheetEditing(false);
            setPlanCreateOpen(true);
        };

        window.addEventListener(SIS_OPEN_CREATE_SUBJECT_EVENT, onOpenCreateSubject);
        window.addEventListener(SIS_OPEN_CREATE_CURRICULUM_EVENT, onOpenCreateCurriculum);

        return () => {
            window.removeEventListener(SIS_OPEN_CREATE_SUBJECT_EVENT, onOpenCreateSubject);
            window.removeEventListener(SIS_OPEN_CREATE_CURRICULUM_EVENT, onOpenCreateCurriculum);
        };
    }, [canManage]);

    useEffect(() => {
        const [path, query = ''] = pageUrl.split('?');
        const params = new URLSearchParams(query);
        const createSubject = params.get('create_subject') === '1';
        const createCurriculum = params.get('create_curriculum') === '1';
        if ((!createSubject && !createCurriculum) || !canManage) {
            return;
        }

        if (createSubject) {
            setSubjectCreateOpen(true);
            params.delete('create_subject');
        }
        if (createCurriculum) {
            setPlanCreateOpen(true);
            params.delete('create_curriculum');
        }
        const next = params.toString();
        router.visit(next === '' ? path : `${path}?${next}`, {
            replace: true,
            preserveState: true,
            preserveScroll: true,
            showProgress: false,
        });
    }, [canManage, pageUrl]);

    const fitPageSize = useFitTablePageSize(scrollerRef, {
        fallbackRows: CURRICULUM_PER_PAGE,
        enabled: true,
        remountKey: activeView,
    });

    const { academicYears } = usePage().props as { academicYears?: YearOption[] };
    const yearCatalog = academicYears ?? [];

    // Filters persist in session until the user changes or clears them.
    // The «المناهج» overview opens on every curriculum: stored filters do not narrow it.
    const readStoredFilters = () => (isOverviewPage && filters.all_curricula ? null : readCurriculumStoredFilters());
    const [selectedYear, setSelectedYear] = useState(() => readStoredFilters()?.year ?? '');
    const [selectedBranch, setSelectedBranch] = useState(
        () => readStoredFilters()?.branch ?? filters.branch,
    );
    const [selectedSpec, setSelectedSpec] = useState(
        () => readStoredFilters()?.specialization ?? filters.specialization,
    );
    const [selectedClass, setSelectedClass] = useState(() => {
        const stored = readStoredFilters();
        if (stored?.classKey) {
            return stored.classKey;
        }

        return joinSelection(
            [...new Set(filters.class_id.map((id) => sisClassFilterKey(id, filterOptions.classes)).filter((key) => key !== ''))],
        );
    });
    const branchSel = splitSelection(selectedBranch);
    const specSel = splitSelection(selectedSpec);
    const classSel = splitSelection(selectedClass);
    const filtersHydratedRef = useRef(false);

    const selectedPlan = useMemo(
        () => curricula.data.find((row) => row.id === filters.curriculum_id) ?? null,
        [curricula.data, filters.curriculum_id],
    );

    const catalogBranchOptions = useMemo(() => catalogBranches(), []);
    const catalogSpecOptions = useMemo(
        () =>
            (splitSelection(selectedBranch).length === 0 ? catalogBranchOptions : splitSelection(selectedBranch))
                .flatMap((branch) =>
                    catalogDepartmentsForBranch(branch).map((name) => ({
                        branch,
                        name,
                    })),
                )
                .filter((item, index, all) => all.findIndex((other) => other.name === item.name) === index),
        [catalogBranchOptions, selectedBranch],
    );
    const classSelectOptions = useMemo(() => sisClassSelectOptions(), []);

    const currentYearId = useMemo(
        () => yearCatalog.find((year) => year.is_current)?.id ?? filters.academic_year_id,
        [filters.academic_year_id, yearCatalog],
    );

    const visitIndex = (
        overrides: Partial<CurriculumPageFilters> = {},
        only?: string[],
    ): void => {
        const next: CurriculumPageFilters = { ...filters, ...overrides };
        const showAll =
            Object.prototype.hasOwnProperty.call(overrides, 'all_curricula')
                ? Boolean(overrides.all_curricula)
                : next.all_curricula;
        // Explicit academic_year_id in overrides always wins — setState is async, so
        // reading selectedYear here would re-send the previous year on every change.
        const yearForRequest = showAll
            ? null
            : Object.prototype.hasOwnProperty.call(overrides, 'academic_year_id')
              ? (overrides.academic_year_id ?? currentYearId)
              : selectedYear !== ''
                ? Number(selectedYear)
                : (currentYearId ?? filters.academic_year_id);

        router.get(
            basePath,
            {
                ...omitEmpty({
                    academic_year_id: yearForRequest ?? undefined,
                    all_curricula: showAll ? 1 : undefined,
                    curriculum_id: next.curriculum_id,
                    q: next.q,
                    status: next.status,
                    page: next.page,
                    per_page: showAll ? 100 : next.per_page,
                    subject_q: next.subject_q,
                    subject_status: next.subject_status,
                    subject_type: next.subject_type,
                    subject_page: next.subject_page,
                    subject_per_page: next.subject_per_page,
                }),
                branch: showAll ? '' : next.branch,
                specialization: showAll ? '' : next.specialization,
                class_id: showAll ? '' : (encodeIds(next.class_id) ?? ''),
            },
            {
                preserveState: true,
                preserveScroll: true,
                ...(only ? { only } : {}),
            },
        );
    };

    // Persist UI filters so they stay until the user changes or clears them.
    useEffect(() => {
        writeCurriculumStoredFilters({
            year: selectedYear,
            branch: selectedBranch,
            specialization: selectedSpec,
            classKey: selectedClass,
        });
    }, [selectedBranch, selectedClass, selectedSpec, selectedYear]);

    // On first mount, re-apply stored filters to the request if the URL lagged behind.
    useEffect(() => {
        // The overview shows every curriculum: the list's stored filters must not carry it off to the list.
        if (filtersHydratedRef.current || isOverviewPage) {
            return;
        }
        filtersHydratedRef.current = true;

        const stored = readCurriculumStoredFilters();
        if (!stored) {
            return;
        }

        const hasStored =
            stored.year !== '' ||
            stored.branch !== '' ||
            stored.specialization !== '' ||
            stored.classKey !== '';
        if (!hasStored) {
            return;
        }

        const classIds = splitSelection(stored.classKey)
            .flatMap((key) => resolveSisClassIds(key, filterOptions.classes));
        const yearId =
            stored.year !== ''
                ? Number(stored.year)
                : (currentYearId ?? filters.academic_year_id);

        const urlMatches =
            (stored.branch === (filters.branch ?? '')) &&
            (stored.specialization === (filters.specialization ?? '')) &&
            sameIds(classIds, filters.class_id) &&
            (stored.year === '' || Number(stored.year) === filters.academic_year_id);

        if (urlMatches) {
            return;
        }

        visitIndex({
            academic_year_id: yearId,
            branch: stored.branch,
            specialization: stored.specialization,
            class_id: classIds,
            grade_level_id: [],
        });
        // One-shot hydration only.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    // Sticky empty years (e.g. 2025-2026) hide students/enrollments/admission — pin back to current.
    useEffect(() => {
        if (filters.all_curricula || isOverviewPage) {
            return;
        }

        if (selectedYear !== '') {
            return;
        }

        if (currentYearId === null || currentYearId === undefined) {
            return;
        }

        if (filters.academic_year_id === currentYearId) {
            return;
        }

        visitIndex({ academic_year_id: currentYearId, all_curricula: false });
        // Mount / year-catalog sync only — visitIndex closes over latest filters.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [currentYearId, filters.academic_year_id, filters.all_curricula, selectedYear]);

    const titlebarSearch = useMemo(
        () => ({
            committedQuery: filters.q,
            label: c.searchAria,
            placeholder: c.search,
            onCommit: (query: string) => {
                visitIndex({ q: query });
            },
        }),
        // visitIndex reads latest filters via closure when commit fires
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [c.search, c.searchAria, filters.q],
    );

    useRegisterPageTitlebarSearch(titlebarSearch);

    const yearFilterLabel = useMemo(() => {
        if (selectedYear === '') {
            return c.academicYear;
        }
        const match = yearCatalog.find((item) => item.id.toString() === selectedYear);

        return match
            ? formatAcademicYearOptionLabel(match.name, match.code)
            : c.academicYear;
    }, [c.academicYear, selectedYear, yearCatalog]);

    const tableFilterContext = useMemo(() => {
        const yearLabel =
            selectedYear === ''
                ? c.filterDefault
                : (() => {
                      const match = yearCatalog.find((item) => item.id.toString() === selectedYear);
                      return match
                          ? formatAcademicYearOptionLabel(match.name, match.code)
                          : c.filterDefault;
                  })();
        const branchLabel = selectedBranch === '' ? c.filterDefault : splitSelection(selectedBranch).join('، ');
        const specLabel = selectedSpec === '' ? c.filterDefault : splitSelection(selectedSpec).join('، ');
        const classLabel =
            selectedClass === ''
                ? c.filterDefault
                : splitSelection(selectedClass)
                      .map((key) => classSelectOptions.find((item) => item.value === key)?.label ?? key)
                      .join('، ');

        return {
            year: yearLabel,
            branch: branchLabel,
            specialization: specLabel,
            className: classLabel,
        };
    }, [
        c.filterDefault,
        classSelectOptions,
        selectedBranch,
        selectedClass,
        selectedSpec,
        selectedYear,
        yearCatalog,
    ]);

    const clearPageFilters = useCallback((): void => {
        setSelectedYear('');
        setSelectedBranch('');
        setSelectedSpec('');
        setSelectedClass('');
        clearCurriculumStoredFilters();
        visitIndex({
            academic_year_id: currentYearId ?? filters.academic_year_id,
            all_curricula: false,
            branch: '',
            specialization: '',
            class_id: [],
            grade_level_id: [],
        });
        // visitIndex closes over latest filters/state when invoked
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [currentYearId, filters.academic_year_id]);

    const showAllCurricula = useCallback((): void => {
        setSelectedYear('');
        setSelectedBranch('');
        setSelectedSpec('');
        setSelectedClass('');
        clearCurriculumStoredFilters();
        visitIndex({
            academic_year_id: null,
            all_curricula: true,
            branch: '',
            specialization: '',
            class_id: [],
            grade_level_id: [],
            specialization_id: [],
            branch_id: [],
            per_page: 100,
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const changeYear = (next: string): void => {
        setSelectedYear(next);
        const yearId = next !== '' ? Number(next) : currentYearId;
        if (yearId === null || yearId === undefined) {
            return;
        }
        visitIndex({
            academic_year_id: yearId,
            all_curricula: false,
        });
    };

    /**
     * The catalog filters, one source (owner's request, 2026-12-12): the home ribbon draws them and the side column of
     * the «نظام الدرجات» shell shows them as cards — the same specs, the same handlers.
     */
    const catalogFilterSpecs = useMemo(
        (): FilterSpec[] => [
            {
                key: 'class',
                type: 'multi',
                label: c.gradeLevel,
                allLabel: c.gradeLevel,
                values: classSel,
                options: classSelectOptions,
                onChange: (values) => {
                    setSelectedClass(joinSelection(values));
                    visitIndex({
                        class_id: values
                            .flatMap((key) => resolveSisClassIds(key, filterOptions.classes)),
                        grade_level_id: [],
                        all_curricula: false,
                    });
                },
            },
            {
                key: 'branch',
                type: 'multi',
                label: c.branch,
                allLabel: c.branch,
                values: branchSel,
                options: catalogBranchOptions.map((name) => ({ value: name, label: name })),
                onChange: (values) => {
                    setSelectedBranch(joinSelection(values));
                    setSelectedSpec('');
                    visitIndex({
                        branch: joinSelection(values),
                        specialization: '',
                        all_curricula: false,
                    });
                },
            },
            {
                key: 'specialization',
                type: 'multi',
                label: c.specialization,
                allLabel: c.specialization,
                values: specSel,
                options: catalogSpecOptions.map((item) => ({ value: item.name, label: item.name })),
                onChange: (values) => {
                    setSelectedSpec(joinSelection(values));
                    visitIndex({
                        specialization: joinSelection(values),
                        all_curricula: false,
                    });
                },
            },
        ],
        // visitIndex / setters close over latest values when commands fire
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [c, catalogBranchOptions, catalogSpecOptions, classSelectOptions, filterOptions.classes, selectedBranch, selectedClass, selectedSpec],
    );

    const homeRibbonGroups = useMemo((): PageRibbonGroup[] => {
        return [
            {
                id: 'curriculum-filters',
                label: c.ribbonFilters,
                commands: [],
                custom: (
                    <div className="sis-ribbon__filters" aria-label={c.filtersTitle} dir="rtl">
                        <div className="sis-ribbon__filters-stack sis-ribbon__filters-stack--curriculum">
                            <div className="sis-ribbon__filter-field" dir="rtl">
                                <span className="sis-admission-select-fit">
                                    <span className="sis-admission-select-fit__mirror" aria-hidden="true">
                                        {yearFilterLabel}
                                    </span>
                                    <SisListSelect
                                        value={selectedYear}
                                        options={[
                                            { value: '', label: c.academicYear },
                                            ...yearCatalog.map((item) => ({
                                                value: item.id.toString(),
                                                label: formatAcademicYearOptionLabel(
                                                    item.name,
                                                    item.code,
                                                ),
                                            })),
                                        ]}
                                        onChange={changeYear}
                                        triggerClassName="sis-ops-hub__link px-2 py-1 min-h-0 min-w-0 sis-admission-year-control"
                                        dir="rtl"
                                        ariaLabel={c.academicYear}
                                    />
                                </span>
                            </div>
                            {catalogFilterSpecs.map((spec) => (
                                <RibbonFilterField key={spec.key} spec={spec} />
                            ))}
                        </div>
                        <button
                            type="button"
                            className="sis-ribbon__item sis-ribbon__item--filter-clear"
                            aria-label={c.clearFiltersAria}
                            title={c.clearFiltersAria}
                            onClick={clearPageFilters}
                        >
                            <FilterX className="sis-ribbon__icon" aria-hidden />
                            <span className="sis-ribbon__label">{c.clearFilters}</span>
                        </button>
                        <button
                            type="button"
                            className={
                                filters.all_curricula
                                    ? 'sis-ribbon__item sis-ribbon__item--filter-clear is-active'
                                    : 'sis-ribbon__item sis-ribbon__item--filter-clear'
                            }
                            aria-label={c.showAllCurriculaAria}
                            title={c.showAllCurriculaAria}
                            aria-pressed={filters.all_curricula}
                            onClick={showAllCurricula}
                        >
                            <Filter className="sis-ribbon__icon" aria-hidden />
                            <span className="sis-ribbon__label">{c.showAllCurricula}</span>
                        </button>
                    </div>
                ),
            },
        ];
        // visitIndex / setters close over latest values when commands fire
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [
        c,
        catalogFilterSpecs,
        clearPageFilters,
        currentYearId,
        filterOptions.classes,
        filters.all_curricula,
        selectedBranch,
        selectedClass,
        selectedSpec,
        selectedYear,
        showAllCurricula,
        yearCatalog,
        yearFilterLabel,
    ]);

    useRegisterPageRibbon('home', homeRibbonGroups);

    const subjectsByName = useMemo(() => {
        const map = new Map<string, SubjectRow>();
        for (const row of subjects.data) {
            if (!map.has(row.name)) {
                map.set(row.name, row);
            }
        }

        return map;
    }, [subjects.data]);

    const catalogSubjectRows = useMemo(() => {
        const query = filters.q.trim().toLowerCase();
        // Database subjects only: the fixed catalog is a reference, never listed as data.
        const rows: Array<{
            id: number | null;
            name: string;
            name_en: string;
            subject_type: number;
            subject_types?: number[];
            subject_type_hours?: Record<string, number | null>;
            credit_hours: number | null;
            max_grade: number;
            pass_grade: number;
            status: number;
            prerequisites: string;
        }> = [];

        for (const fromDb of subjects.data) {
            rows.push({
                id: fromDb.id,
                name: fromDb.name,
                name_en: fromDb.name_en?.trim() || '',
                subject_type: fromDb.subject_type,
                subject_types: fromDb.subject_types,
                subject_type_hours: fromDb.subject_type_hours,
                credit_hours: fromDb.credit_hours,
                max_grade: fromDb.max_grade,
                pass_grade: fromDb.pass_grade,
                status: fromDb.status,
                prerequisites: fromDb.prerequisites?.trim() || '',
            });
        }

        return rows.filter((row) => {
            if (query === '') {
                return true;
            }

            return (
                row.name.toLowerCase().includes(query) ||
                row.name_en.toLowerCase().includes(query)
            );
        });
    }, [filters.q, subjects.data]);

    // Header click sorts the whole list (both views share the columns and the chosen sort).
    const subjectSort = useSortState();
    const subjectSortValue = (
        row: {
            name: string;
            name_en: string;
            subject_type: unknown;
            credit_hours?: number | string | null;
            max_grade?: number | string | null;
            pass_grade?: number | string | null;
            prerequisites?: string;
            status: unknown;
        },
        key: string,
    ): SortValue => {
        switch (key) {
            case 'name':
                return row.name;
            case 'nameEn':
                return row.name_en.trim();
            case 'type':
                return subjectTypesLabel(
                    {
                        subject_type: Number(row.subject_type),
                        subject_types: (row as { subject_types?: number[] }).subject_types,
                    },
                    c,
                );
            case 'hours':
                return row.credit_hours === null || row.credit_hours === undefined ? null : Number(row.credit_hours);
            case 'max':
                return row.max_grade === null || row.max_grade === undefined ? null : Number(row.max_grade);
            case 'pass':
                return row.pass_grade === null || row.pass_grade === undefined ? null : Number(row.pass_grade);
            case 'prereq':
                return row.prerequisites?.trim();
            case 'status':
                return Number(row.status) === 1 ? 1 : 2;
            default:
                return null;
        }
    };

    const visibleSubjectRows = useMemo(() => {
        const rows = catalogSubjectRows.filter((row) => matchesCurriculumEditFilter(row, editFilter));
        const key = subjectSort.key;

        return key === null ? rows : sortRows(rows, (row) => subjectSortValue(row, key), subjectSort.direction);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [catalogSubjectRows, editFilter, subjectSort.key, subjectSort.direction]);

    /** «المناهج» overview cards: the year's curricula that match الفرع · الاختصاص · الصف (all of them with «كل المناهج»). */
    const placeFilteredCurricula = useMemo(() => {
        if (filters.all_curricula) {
            return curricula.data;
        }
        const classLabels = splitSelection(selectedClass).map((key) => sisClassLabel(key));
        const classKeys = splitSelection(selectedClass);
        const branchNames = splitSelection(selectedBranch);
        const specNames = splitSelection(selectedSpec);

        return curricula.data.filter(
            (row) =>
                (branchNames.length === 0 || branchNames.includes(row.branch_name ?? '')) &&
                (specNames.length === 0 || specNames.includes(row.department_name ?? row.specialization_name ?? '')) &&
                (classLabels.length === 0 ||
                    classLabels.includes(row.grade_level_name ?? '') ||
                    filterOptions.classes.some(
                        (item) =>
                            item.grade_level_id === row.grade_level_id &&
                            (classLabels.includes(item.name) || classKeys.includes(String(item.id))),
                    )),
        );
    }, [curricula.data, filterOptions.classes, filters.all_curricula, selectedBranch, selectedClass, selectedSpec]);
    /** Each card's «حالة» row (status + its subjects' types) — the «تحرير» filters and counts on the overview. */
    const overviewFilterRows = useMemo(
        () => placeFilteredCurricula.map((row) => curriculumFilterRow(row, (name) => subjectsByName.get(name))),
        [placeFilteredCurricula, subjectsByName],
    );
    const overviewCurricula = useMemo(
        () => placeFilteredCurricula.filter((_, index) => matchesCurriculumEditFilter(overviewFilterRows[index]!, editFilter)),
        [editFilter, overviewFilterRows, placeFilteredCurricula],
    );
    const catalogCurriculumRows = useMemo(() => {
        const classLabels = splitSelection(selectedClass).map((key) => sisClassLabel(key));
        const classKeys = splitSelection(selectedClass);
        const branchNames = splitSelection(selectedBranch);
        const specNames = splitSelection(selectedSpec);

        // Database curricula only: the fixed catalog is a reference, never listed as data.
        // Overview: every curriculum across years.
        if (filters.all_curricula) {
            return curricula.data.map((row) => ({
                key: `db-${row.id}`,
                branch_name: row.branch_name ?? '',
                specialization_name: row.department_name ?? row.specialization_name ?? '',
                class_name: row.grade_level_name ?? '',
                subjects: (row.subjects ?? []).map((subject) => ({
                    name: subject.name,
                    subject_type: subject.subject_type,
                    credit_hours: subject.credit_hours ?? 0,
                    max_grade: subject.max_grade ?? 0,
                })),
            }));
        }

        const yearId =
            selectedYear !== ''
                ? Number(selectedYear)
                : (filters.academic_year_id ?? null);

        // Prefer DB curricula for the active academic year so the year filter is visible.
        const dbMatches = curricula.data.filter((row) => {
            if (yearId !== null && row.academic_year_id !== yearId) {
                return false;
            }
            if (branchNames.length > 0 && !branchNames.includes(row.branch_name ?? '')) {
                return false;
            }
            if (specNames.length > 0 && !specNames.includes(row.department_name ?? row.specialization_name ?? '')) {
                return false;
            }
            if (classLabels.length > 0) {
                const classOk =
                    classLabels.includes(row.grade_level_name ?? '')
                    || filterOptions.classes.some(
                        (item) =>
                            item.grade_level_id === row.grade_level_id
                            && (classLabels.includes(item.name) || classKeys.includes(String(item.id))),
                    );
                if (!classOk) {
                    return false;
                }
            }

            return true;
        });

        return dbMatches.map((row) => ({
            key: `db-${row.id}`,
            branch_name: row.branch_name ?? '',
            specialization_name: row.department_name ?? row.specialization_name ?? '',
            class_name: row.grade_level_name ?? (classLabels[0] ?? ''),
            subjects: (row.subjects ?? []).map((subject) => ({
                name: subject.name,
                subject_type: subject.subject_type,
                credit_hours: subject.credit_hours ?? 0,
                max_grade: subject.max_grade ?? 0,
            })),
        }));
    }, [
        curricula.data,
        filterOptions.classes,
        filters.academic_year_id,
        filters.all_curricula,
        selectedBranch,
        selectedClass,
        selectedSpec,
        selectedYear,
    ]);

    /** Curricula tab: subjects of filtered plans (all plans when no filters). */
    const curriculumPlanSubjectRows = useMemo(() => {
        const source = catalogCurriculumRows;
        const seen = new Set<string>();
        const out: Array<{
            id: number | null;
            name: string;
            name_en: string;
            subject_type: number;
            subject_types?: number[];
            subject_type_hours?: Record<string, number | null>;
            credit_hours: number;
            max_grade: number;
            status: number;
        }> = [];

        for (const row of source) {
            for (const subject of row.subjects) {
                if (seen.has(subject.name)) {
                    continue;
                }
                seen.add(subject.name);
                const fromDb = subjectsByName.get(subject.name);
                out.push({
                    ...subject,
                    id: fromDb?.id ?? null,
                    name_en: fromDb?.name_en?.trim() || '',
                    status: fromDb?.status ?? 1,
                    subject_types: fromDb?.subject_types,
                    subject_type_hours: fromDb?.subject_type_hours,
                });
            }
        }

        return out;
    }, [catalogCurriculumRows, subjectsByName]);

    const visiblePlanSubjectRows = useMemo(() => {
        const rows = curriculumPlanSubjectRows.filter((row) => matchesCurriculumEditFilter(row, editFilter));
        const key = subjectSort.key;

        return key === null ? rows : sortRows(rows, (row) => subjectSortValue(row, key), subjectSort.direction);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [curriculumPlanSubjectRows, editFilter, subjectSort.key, subjectSort.direction]);

    const subjectLastPage = Math.max(
        1,
        Math.ceil(visibleSubjectRows.length / fitPageSize),
    );
    const planLastPage = Math.max(
        1,
        Math.ceil(visiblePlanSubjectRows.length / fitPageSize),
    );
    const subjectPage = Math.min(listPage, subjectLastPage);
    const planPage = Math.min(listPage, planLastPage);
    const subjectRowOffset = (subjectPage - 1) * fitPageSize;
    const planRowOffset = (planPage - 1) * fitPageSize;

    const pagedSubjectRows = useMemo(
        () =>
            visibleSubjectRows.slice(
                subjectRowOffset,
                subjectRowOffset + fitPageSize,
            ),
        [fitPageSize, subjectRowOffset, visibleSubjectRows],
    );
    const pagedPlanSubjectRows = useMemo(
        () =>
            visiblePlanSubjectRows.slice(
                planRowOffset,
                planRowOffset + fitPageSize,
            ),
        [fitPageSize, planRowOffset, visiblePlanSubjectRows],
    );

    const hasSubjectSearch = filters.q.trim() !== '';

    const selectedSet = useMemo(() => new Set(selectedNames), [selectedNames]);
    const hasSelection = selectedNames.length > 0;

    const toggleSelectedName = useCallback((name: string): void => {
        setSelectedNames((prev) =>
            prev.includes(name) ? prev.filter((item) => item !== name) : [...prev, name],
        );
    }, []);

    const clearSelection = useCallback((): void => {
        setSelectedNames([]);
    }, []);

    const selectAllVisible = useCallback((): void => {
        const rows = activeView === 'subjects' ? pagedSubjectRows : pagedPlanSubjectRows;
        setSelectedNames(rows.map((row) => row.name));
    }, [activeView, pagedPlanSubjectRows, pagedSubjectRows]);

    const goListPage = useCallback(
        (page: number, lastPage: number): void => {
            if (page < 1 || page > lastPage || page === listPage) {
                return;
            }
            writeStoredListPage('curriculum', page);
            setListPage(page);
        },
        [listPage],
    );

    const applyDistribution = useCallback(
        (apply: { kind: 'status'; value: 1 | 2 } | { kind: 'type'; value: 1 | 2 | 3 | 4 }): void => {
            if (!canManage || !hasSelection) {
                return;
            }

            const targets = selectedNames
                .map((name) => subjectsByName.get(name))
                .filter((row): row is SubjectRow => row !== undefined);

            if (targets.length === 0) {
                return;
            }

            for (const target of targets) {
                if (apply.kind === 'status') {
                    if (apply.value === 1 && target.status !== 1) {
                        postWithIdempotency(`/curriculum/subjects/${target.id}/reactivate`);
                    } else if (apply.value === 2 && target.status === 1) {
                        postWithIdempotency(`/curriculum/subjects/${target.id}/deactivate`);
                    }
                } else if (
                    // «نوع المادة» from the ribbon sets that one type (a mixed subject becomes just it).
                    (target.subject_types ?? [target.subject_type]).join(',') !== String(apply.value)
                ) {
                    patchWithIdempotency(`/curriculum/subjects/${target.id}`, {
                        name: target.name,
                        subject_type: apply.value,
                        credit_hours: target.credit_hours,
                        max_grade: target.max_grade,
                        pass_grade: target.pass_grade,
                    });
                }
            }

            clearSelection();
        },
        [canManage, clearSelection, hasSelection, selectedNames, subjectsByName],
    );

    const openSelectedSubjectsSheet = useCallback(
        (startEditing: boolean, focusAppearance = false): void => {
            const rows = selectedNames
                .map((name) => subjectsByName.get(name))
                .filter((row): row is SubjectRow => row !== undefined);

            if (rows.length === 0) {
                showWarning(c.subjectNotInDatabase);

                return;
            }

            setSubjectSheetSubjects(rows);
            setSubjectSheetEditing(startEditing);
            setSubjectSheetFocusAppearance(focusAppearance);
        },
        [c.subjectNotInDatabase, selectedNames, showWarning, subjectsByName],
    );

    const requestDeleteSelected = useCallback((): void => {
        if (!canManage || !hasSelection) {
            return;
        }

        // «حذف آمن» — any selected subject that exists in the database (active or not).
        const targets = selectedNames
            .map((name) => subjectsByName.get(name))
            .filter((row): row is SubjectRow => row !== undefined);

        if (targets.length === 0) {
            showWarning(c.subjectNotInDatabase);

            return;
        }

        if (activeView === 'curricula') {
            // Curricula table: remove the selected subjects from the curricula shown (the subjects themselves stay).
            const pairs: Array<{ curriculumId: number; subjectId: number }> = [];
            const plans = new Set<number>();
            for (const plan of catalogCurriculumRows) {
                const curriculumId = Number(String(plan.key).replace(/^db-/, ''));
                if (!String(plan.key).startsWith('db-') || !Number.isFinite(curriculumId)) {
                    continue;
                }
                for (const subject of targets) {
                    if (plan.subjects.some((s) => s.name === subject.name)) {
                        pairs.push({ curriculumId, subjectId: subject.id });
                        plans.add(curriculumId);
                    }
                }
            }
            if (pairs.length === 0) {
                showWarning(c.subjectNotInDatabase);

                return;
            }
            setConfirm({ kind: 'curricula-remove', pairs, count: targets.length, plans: plans.size });

            return;
        }

        setConfirm({
            kind: 'subjects-delete',
            ids: targets.map((row) => row.id),
            count: targets.length,
            linked: targets
                .filter((row) => (row.curricula ?? []).length > 0)
                .map((row) => ({ name: row.name, curricula: row.curricula ?? [] })),
        });
    }, [
        activeView,
        c.subjectNotInDatabase,
        canManage,
        catalogCurriculumRows,
        hasSelection,
        selectedNames,
        showWarning,
        subjectsByName,
    ]);

    const editRibbonGroups = useMemo((): PageRibbonGroup[] => {
        const actionCommands: PageRibbonCommand[] = [
            {
                id: 'subject-appearance',
                label: i18n.appearance.title,
                icon: Palette,
                disabled: !canManage || selectedNames.length !== 1 || !subjectsByName.has(selectedNames[0] ?? ''),
                title: i18n.appearance.edit,
                // «الاختصار واللون» live in the subject form itself — open it ready to edit, scrolled to that section.
                onSelect: () => openSelectedSubjectsSheet(true, true),
            },
            {
                id: 'view-subjects',
                label: c.view,
                icon: Eye,
                disabled: !hasSelection,
                title: c.viewSubjectTitle,
                onSelect: () => openSelectedSubjectsSheet(false),
            },
            {
                id: 'edit-selected-subject',
                label: i18n.common.edit,
                icon: Pencil,
                tone: 'edit',
                disabled: !canManage || !hasSelection,
                title: i18n.common.edit,
                onSelect: () => openSelectedSubjectsSheet(true),
            },
            {
                id: 'clear-selection',
                label: c.clearSelection,
                icon: XCircle,
                disabled: !hasSelection,
                onSelect: clearSelection,
            },
            {
                id: 'delete-subject',
                label: i18n.common.delete,
                icon: Trash2,
                tone: 'delete',
                disabled: !canManage || !hasSelection,
                title: i18n.common.delete,
                onSelect: requestDeleteSelected,
            },
        ];

        // The «المناهج» cards count curricula; the lists count subjects.
        const statusCountSource = isCurriculaOverview
            ? overviewFilterRows
            : activeView === 'subjects'
              ? catalogSubjectRows
              : curriculumPlanSubjectRows;

        const statusCommands: PageRibbonCommand[] = CURRICULUM_STATUS_TABS.map((tab) => {
            const label = c[tab.labelKey];
            const count = statusCountSource.filter((row) =>
                matchesCurriculumEditFilter(row, tab.filter),
            ).length;

            return {
                id: tab.id,
                label,
                title: `${label} (${count})`,
                icon: tab.icon,
                count,
                pressed: editFilterEquals(editFilter, tab.filter),
                onSelect: () => {
                    setEditFilter(tab.filter);
                },
            };
        });

        const distributionCommands: PageRibbonCommand[] = CURRICULUM_DISTRIBUTION_ACTIONS.map(
            (action) => {
                const label = c[action.labelKey];

                return {
                    id: action.id,
                    label,
                    title: label,
                    icon: action.icon,
                    disabled: !canManage,
                    onSelect: () => applyDistribution(action.apply),
                };
            },
        );

        const supersededLabel = c.ribbonSuperseded;
        const supersededCount = statusCountSource.filter((row) =>
            matchesCurriculumEditFilter(row, { kind: 'superseded' }),
        ).length;
        const supersededCommand: PageRibbonCommand = {
            id: 'curriculum-superseded-action',
            label: supersededLabel,
            title: `${supersededLabel} (${supersededCount})`,
            icon: CURRICULUM_SUPERSEDED_ICON,
            count: supersededCount,
            pressed: editFilter.kind === 'superseded',
            onSelect: () => {
                setEditFilter({ kind: 'superseded' });
            },
        };

        return [
            {
                id: 'curriculum-actions',
                label: c.ribbonActions,
                commands: actionCommands,
            },
            {
                id: 'curriculum-status-tabs',
                label: c.ribbonStatus,
                commands: statusCommands,
            },
            {
                id: 'curriculum-distribution',
                label: c.ribbonDistribution,
                commands: distributionCommands,
            },
            {
                id: 'curriculum-superseded',
                label: c.ribbonSuperseded,
                commands: [supersededCommand],
            },
        ];
    }, [
        activeView,
        applyDistribution,
        c,
        canManage,
        catalogSubjectRows,
        clearSelection,
        curriculumPlanSubjectRows,
        editFilter,
        hasSelection,
        i18n.common.delete,
        i18n.common.edit,
        isCurriculaOverview,
        overviewFilterRows,
        openSelectedSubjectsSheet,
        requestDeleteSelected,
        selectedNames,
        subjectsByName,
        i18n.appearance,
    ]);

    // «تحرير» stays the curricula page's own; on the cards its «حالة» / «توزيع سابق» filter the cards.
    useRegisterPageRibbon('edit', editRibbonGroups);

    const tableRef = useRef<HTMLTableElement>(null);
    const tableRowCount =
        activeView === 'subjects'
            ? pagedSubjectRows.length
            : pagedPlanSubjectRows.length;

    useAutoFitTableColumns(tableRef, scrollerRef, {
        storageKey: activeView === 'subjects' ? 'curriculum.subjects.v5' : 'curriculum.plans.v5',
        columnSignature:
            activeView === 'subjects'
                ? 'select:seq:name:name_en:type:hours:max:pass:prereq:status:v4'
                : 'select:seq:name:name_en:type:hours:max:status:v4',
        enabled: tableRowCount > 0,
        rowsKey: `${activeView}:${JSON.stringify(activeView === 'subjects' ? pagedSubjectRows : pagedPlanSubjectRows).length}`,
    });
    useSmoothVerticalScroll(scrollerRef, tableRowCount > 0);

    const runConfirm = (): void => {
        if (!confirm) {
            return;
        }

        setConfirmPending(true);
        const done = (): void => {
            setConfirmPending(false);
            setConfirm(null);
        };

        const headers = { 'X-Idempotency-Key': newIdempotencyKey('curriculum') };

        switch (confirm.kind) {
            case 'plan-deactivate':
                router.post(`/curriculum/curricula/${confirm.id}/deactivate`, {}, { preserveScroll: true, headers, onFinish: done });
                break;
            case 'plan-reactivate':
                router.post(`/curriculum/curricula/${confirm.id}/reactivate`, {}, { preserveScroll: true, headers, onFinish: done });
                break;
            case 'subject-deactivate':
                router.post(`/curriculum/subjects/${confirm.id}/deactivate`, {}, { preserveScroll: true, headers, onFinish: done });
                break;
            case 'subject-reactivate':
                router.post(`/curriculum/subjects/${confirm.id}/reactivate`, {}, { preserveScroll: true, headers, onFinish: done });
                break;
            case 'link-deactivate':
                router.post(`/curriculum/curriculum-subjects/${confirm.id}/deactivate`, {}, { preserveScroll: true, headers, onFinish: done });
                break;
            case 'link-reactivate':
                router.post(`/curriculum/curriculum-subjects/${confirm.id}/reactivate`, {}, { preserveScroll: true, headers, onFinish: done });
                break;
            case 'subjects-delete':
            case 'curricula-remove': {
                // One request after another: a new Inertia visit would cancel the one still running.
                const urls =
                    confirm.kind === 'subjects-delete'
                        ? confirm.ids.map((id) => `/curriculum/subjects/${id}/delete`)
                        : confirm.pairs.map(
                              (pair) => `/curriculum/curricula/${pair.curriculumId}/subjects/${pair.subjectId}/delete`,
                          );
                // After the «مربوطة بمنهج» warning the owner chose to remove the subjects from the curricula too.
                const body = confirm.kind === 'subjects-delete' && confirm.linked.length > 0 ? { detach_curricula: 1 } : {};
                const runNext = (index: number): void => {
                    if (index >= urls.length) {
                        clearSelection();
                        done();

                        return;
                    }
                    router.post(urls[index], body, { preserveScroll: true, onFinish: () => runNext(index + 1) });
                };
                runNext(0);
                break;
            }
        }
    };

    const confirmCopy = useMemo(() => {
        if (!confirm) {
            return { title: '', description: '', confirmLabel: undefined as string | undefined };
        }
        switch (confirm.kind) {
            case 'plan-deactivate':
                return { title: c.deactivate, description: c.confirmDeactivatePlan, confirmLabel: undefined };
            case 'plan-reactivate':
                return { title: c.reactivate, description: c.confirmReactivatePlan, confirmLabel: undefined };
            case 'subject-deactivate':
                return { title: c.deactivate, description: c.confirmDeactivateSubject, confirmLabel: undefined };
            case 'subject-reactivate':
                return { title: c.reactivate, description: c.confirmReactivateSubject, confirmLabel: undefined };
            case 'link-deactivate':
                return { title: c.deactivate, description: c.confirmDeactivateLink, confirmLabel: undefined };
            case 'link-reactivate':
                return { title: c.reactivate, description: c.confirmReactivateLink, confirmLabel: undefined };
            case 'subjects-delete':
                if (confirm.linked.length > 0) {
                    return {
                        title: c.deleteLinkedTitle,
                        description: c.deleteLinkedConfirm.replace(
                            ':list',
                            confirm.linked.map((row) => `«${row.name}»: ${row.curricula.join('، ')}`).join(' · '),
                        ),
                        confirmLabel: c.deleteLinkedAction,
                    };
                }

                return {
                    title: confirm.count > 1 ? c.deleteTitleMany : c.deleteTitle,
                    description:
                        confirm.count > 1
                            ? c.deleteConfirmMany.replace(':count', String(confirm.count))
                            : c.deleteConfirm,
                    confirmLabel: i18n.common.delete,
                };
            case 'curricula-remove':
                return {
                    title: c.removeFromCurriculaTitle,
                    description: c.removeFromCurriculaConfirm
                        .replace(':count', String(confirm.count))
                        .replace(':plans', String(confirm.plans)),
                    confirmLabel: i18n.common.delete,
                };
        }
    }, [c, confirm, i18n.common.delete]);

    const overviewTones = ['interview', 'transfer', 'withdrawn', 'submitted', 'waitlisted', 'under-review'];
    if (isOverviewPage && activeView === 'curricula') {
        const overviewText = t().overview;

        return (
            <ModuleOverview
                // Five cards to a row and a very smooth scroll up and down (owner, 2026-12-19).
                launch
                smoothScroll
                title={overviewText.curriculaTitle}
                listPath="/curriculum/curricula"
                allLabel={overviewText.allCurricula}
                openLabel={overviewText.openCurriculum}
                segments={curriculaCompletionSegments(overviewCurricula)}
                cards={[
                    {
                        // «كل المناهج»: a page with every curriculum as on its own page, in order.
                        key: 'all',
                        label: overviewText.allCurricula,
                        icon: ScrollText,
                        count: overviewCurricula.length,
                        tone: 'submitted',
                        href: ALL_CURRICULA_PATH,
                    },
                    ...curriculaOverviewCards(overviewCurricula),
                ]}
            />
        );
    }
    if (isOverviewPage) {
        return (
            <ModuleOverview
                title={c.title}
                listPath="/curriculum"
                allLabel={t().overview.allSubjects}
                cards={CURRICULUM_STATUS_TABS.map((tab, index): OverviewCard => ({
                    key: tab.id === 'status-all' ? 'all' : tab.id,
                    label: c[tab.labelKey],
                    icon: tab.icon,
                    count: catalogSubjectRows.filter((row) => matchesCurriculumEditFilter(row, tab.filter)).length,
                    tone: overviewTones[index % overviewTones.length],
                    href: tab.id === 'status-all' ? '/curriculum' : `/curriculum?filter=${tab.id}`,
                }))}
            />
        );
    }

    // The rail: the list's own status views (the ribbon's «الحالة» tabs and «توزيع سابق»), the same counts and the
    // same handler as the ribbon.
    const railCountSource = activeView === 'subjects' ? catalogSubjectRows : curriculumPlanSubjectRows;
    const railItems = [
        ...CURRICULUM_STATUS_TABS.map((tab) => ({
            key: tab.id,
            label: c[tab.labelKey],
            icon: tab.icon,
            count: railCountSource.filter((row) => matchesCurriculumEditFilter(row, tab.filter)).length,
            onSelect: () => setEditFilter(tab.filter),
        })),
        {
            key: 'superseded',
            label: c.ribbonSuperseded,
            icon: CURRICULUM_SUPERSEDED_ICON,
            count: railCountSource.filter((row) => matchesCurriculumEditFilter(row, { kind: 'superseded' })).length,
            onSelect: () => setEditFilter({ kind: 'superseded' }),
        },
    ];
    const railCurrent =
        editFilter.kind === 'superseded'
            ? 'superseded'
            : (CURRICULUM_STATUS_TABS.find((tab) => editFilterEquals(editFilter, tab.filter))?.id ?? '');
    const panelFilterSpecs: FilterSpec[] = [
        {
            key: 'year',
            type: 'single',
            label: c.academicYear,
            // The ribbon's blank choice means «the current year»; the card marks the year the list actually shows.
            value: selectedYear !== '' ? selectedYear : String(filters.academic_year_id ?? currentYearId ?? ''),
            options: yearCatalog.map((item) => ({ value: item.id.toString(), label: item.code || item.name })),
            onChange: changeYear,
        },
        ...catalogFilterSpecs,
    ];

    return (
        <div
            className={sisListPageClass({ extra: 'sis-curriculum-page', enrollments: false, hiddenScroll: true, flush: true })}
            dir="rtl"
            lang="ar"
        >
            <div className="sis-admission-page-body">
                <PageSystemShell
                    railLabel={activeView === 'subjects' ? c.subjectsCaption : c.plansCaption}
                    rail={railItems}
                    current={railCurrent}
                    filters={panelFilterSpecs}
                    years={yearCatalog}
                >
                <section
                    aria-label={
                        activeView === 'subjects' ? c.subjectsCaption : c.plansCaption
                    }
                    className="sis-curriculum-table-stage"
                >
                    {activeView === 'subjects' ? (
                        <>
                            {catalogSubjectRows.length === 0 ? (
                            <p className="text-sm px-1 py-2">
                                {hasSubjectSearch ? c.emptySearch : c.subjectsEmptyDesc}
                            </p>
                        ) : visibleSubjectRows.length === 0 ? (
                            <p className="text-sm px-1 py-2">{c.editErrorEmpty}</p>
                        ) : (
                            <>
                            <div className="sis-admission-periods-table sis-admission-drafts-table">
                                <div
                                    className="sis-admission-drafts-table__scroller"
                                    ref={scrollerRef}
                                >
                                    <table ref={tableRef}>
                                        <thead>
                                            <tr>
                                                <th className="sis-admission-drafts-table__select">
                                                    <input
                                                        type="checkbox"
                                                        checked={
                                                            pagedSubjectRows.length > 0 &&
                                                            pagedSubjectRows.every((row) =>
                                                                selectedSet.has(row.name),
                                                            )
                                                        }
                                                        onChange={() => {
                                                            if (
                                                                pagedSubjectRows.every((row) =>
                                                                    selectedSet.has(row.name),
                                                                )
                                                            ) {
                                                                clearSelection();
                                                            } else {
                                                                selectAllVisible();
                                                            }
                                                        }}
                                                        aria-label={c.selectAllVisible}
                                                    />
                                                </th>
                                                <th className="sis-admission-drafts-table__num">
                                                    {c.seq}
                                                </th>
                                                <th className="sis-admission-drafts-table__name-head" aria-sort={ariaSort(subjectSort, 'name')}>
                                                    <SortButton sort={subjectSort} column="name">
                                                        {c.subjectName}
                                                    </SortButton>
                                                </th>
                                                <th className="sis-admission-drafts-table__name-head sis-curriculum-name-en-col" aria-sort={ariaSort(subjectSort, 'nameEn')}>
                                                    <SortButton sort={subjectSort} column="nameEn">
                                                        {c.subjectNameEn}
                                                    </SortButton>
                                                </th>
                                                <th className="sis-curriculum-type-col" aria-sort={ariaSort(subjectSort, 'type')}><SortButton sort={subjectSort} column="type">{c.subjectType}</SortButton></th>
                                                <th aria-sort={ariaSort(subjectSort, 'max')}><SortButton sort={subjectSort} column="max">{c.maxGrade}</SortButton></th>
                                                <th aria-sort={ariaSort(subjectSort, 'pass')}><SortButton sort={subjectSort} column="pass">{c.passGrade}</SortButton></th>
                                                <th className="sis-curriculum-prereq-col" aria-sort={ariaSort(subjectSort, 'prereq')}><SortButton sort={subjectSort} column="prereq">{c.prerequisitesColumn}</SortButton></th>
                                                <th className="sis-curriculum-subject-status" aria-sort={ariaSort(subjectSort, 'status')}>
                                                    <SortButton sort={subjectSort} column="status">
                                                        {c.subjectStatus}
                                                    </SortButton>
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {pagedSubjectRows.map((row, index) => (
                                                <tr
                                                    key={`${row.name}-${subjectRowOffset + index}`}
                                                    className={
                                                        selectedSet.has(row.name)
                                                            ? 'sis-admission-periods-table__row--selected'
                                                            : undefined
                                                    }
                                                >
                                                    <td className="sis-admission-drafts-table__select">
                                                        <input
                                                            type="checkbox"
                                                            checked={selectedSet.has(row.name)}
                                                            onChange={() =>
                                                                toggleSelectedName(row.name)
                                                            }
                                                            aria-label={row.name}
                                                        />
                                                    </td>
                                                    <td className="sis-admission-drafts-table__num">
                                                        {subjectRowOffset + index + 1}
                                                    </td>
                                                    <td className="sis-admission-drafts-table__name sis-students-table__nowrap">
                                                        <div className="sis-students-table__cell-scroll">
                                                            {row.name}
                                                        </div>
                                                    </td>
                                                    <td className="sis-admission-drafts-table__name sis-students-table__nowrap sis-curriculum-name-en-col">
                                                        <div className="sis-students-table__cell-scroll" dir="ltr">
                                                            {row.name_en.trim() !== ''
                                                                ? row.name_en
                                                                : '—'}
                                                        </div>
                                                    </td>
                                                    <td className="sis-admission-drafts-table__text sis-curriculum-type-col" style={{ whiteSpace: 'nowrap' }}>
                                                        {subjectTypesWithHoursLabel(row, c)}
                                                    </td>
                                                    <td className="sis-admission-drafts-table__text" dir="ltr">
                                                        {row.max_grade}
                                                    </td>
                                                    <td className="sis-admission-drafts-table__text" dir="ltr">
                                                        {row.pass_grade}
                                                    </td>
                                                    <td className="sis-admission-drafts-table__text sis-curriculum-prereq-col">
                                                        {row.prerequisites.trim() !== ''
                                                            ? row.prerequisites
                                                            : c.nonePrerequisites}
                                                    </td>
                                                    <td
                                                        className={`sis-curriculum-subject-status ${tableStatusCellClass(Number(row.status) === 1 ? 'transfer' : 'withdrawn')}`}
                                                    >
                                                        <div className="sis-students-table__cell-scroll">
                                                            <StatusBadge icon={Number(row.status) === 1 ? CheckCircle2 : CircleSlash}>
                                                                {Number(row.status) === 1
                                                                    ? i18n.status.active
                                                                    : i18n.status.inactive}
                                                            </StatusBadge>
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            {visibleSubjectRows.length > 0 ? (
                                <nav
                                    className="sis-admission-drafts-pagination"
                                    aria-label={i18n.common.page}
                                >
                                    <ul className="sis-admission-pagination" dir="ltr">
                                        <li className="sis-admission-pagination__item">
                                            <button
                                                type="button"
                                                className="sis-admission-pagination__link"
                                                aria-label={i18n.common.previous}
                                                disabled={subjectPage <= 1}
                                                onClick={() =>
                                                    goListPage(subjectPage - 1, subjectLastPage)
                                                }
                                            >
                                                <span aria-hidden="true">&laquo;</span>
                                            </button>
                                        </li>
                                        {visiblePages(subjectPage, subjectLastPage).map(
                                            (pageNum) => (
                                                <li
                                                    key={pageNum}
                                                    className="sis-admission-pagination__item"
                                                >
                                                    <button
                                                        type="button"
                                                        className={
                                                            pageNum === subjectPage
                                                                ? 'sis-admission-pagination__link sis-admission-pagination__link--active'
                                                                : 'sis-admission-pagination__link'
                                                        }
                                                        aria-label={`${i18n.common.page} ${pageNum}`}
                                                        aria-current={
                                                            pageNum === subjectPage
                                                                ? 'page'
                                                                : undefined
                                                        }
                                                        onClick={() =>
                                                            goListPage(pageNum, subjectLastPage)
                                                        }
                                                    >
                                                        {pageNum}
                                                    </button>
                                                </li>
                                            ),
                                        )}
                                        <li className="sis-admission-pagination__item">
                                            <button
                                                type="button"
                                                className="sis-admission-pagination__link"
                                                aria-label={i18n.common.next}
                                                disabled={subjectPage >= subjectLastPage}
                                                onClick={() =>
                                                    goListPage(subjectPage + 1, subjectLastPage)
                                                }
                                            >
                                                <span aria-hidden="true">&raquo;</span>
                                            </button>
                                        </li>
                                    </ul>
                                </nav>
                            ) : null}
                            </>
                        )}
                        </>
                    ) : (
                        <>
                            <CurriculumTableFilterContext
                                ariaLabel={c.tableContextAria}
                                labels={{
                                    academicYear: c.academicYear,
                                    branch: c.branch,
                                    specialization: c.specialization,
                                    gradeLevel: c.gradeLevel,
                                }}
                                context={tableFilterContext}
                            />
                        {curriculumPlanSubjectRows.length === 0 ? (
                        <p className="text-sm px-1 py-2">
                            {hasSubjectSearch ? c.emptySearch : c.plansEmptyDesc}
                        </p>
                    ) : visiblePlanSubjectRows.length === 0 ? (
                        <p className="text-sm px-1 py-2">{c.editErrorEmpty}</p>
                    ) : (
                        <>
                        <div className="sis-admission-periods-table sis-admission-drafts-table">
                            <div
                                className="sis-admission-drafts-table__scroller"
                                ref={scrollerRef}
                            >
                                <table ref={tableRef}>
                                    <thead>
                                        <tr>
                                            <th className="sis-admission-drafts-table__select">
                                                <input
                                                    type="checkbox"
                                                    checked={
                                                        pagedPlanSubjectRows.length > 0 &&
                                                        pagedPlanSubjectRows.every((row) =>
                                                            selectedSet.has(row.name),
                                                        )
                                                    }
                                                    onChange={() => {
                                                        if (
                                                            pagedPlanSubjectRows.every((row) =>
                                                                selectedSet.has(row.name),
                                                            )
                                                        ) {
                                                            clearSelection();
                                                        } else {
                                                            selectAllVisible();
                                                        }
                                                    }}
                                                    aria-label={c.selectAllVisible}
                                                />
                                            </th>
                                            <th className="sis-admission-drafts-table__num">
                                                {c.seq}
                                            </th>
                                            <th className="sis-admission-drafts-table__name-head" aria-sort={ariaSort(subjectSort, 'name')}>
                                                <SortButton sort={subjectSort} column="name">
                                                    {c.subjectName}
                                                </SortButton>
                                            </th>
                                            <th className="sis-admission-drafts-table__name-head sis-curriculum-name-en-col" aria-sort={ariaSort(subjectSort, 'nameEn')}>
                                                <SortButton sort={subjectSort} column="nameEn">
                                                    {c.subjectNameEn}
                                                </SortButton>
                                            </th>
                                            <th className="sis-curriculum-type-col" aria-sort={ariaSort(subjectSort, 'type')}><SortButton sort={subjectSort} column="type">{c.subjectType}</SortButton></th>
                                            <th className="sis-curriculum-hours-col" aria-sort={ariaSort(subjectSort, 'hours')}><SortButton sort={subjectSort} column="hours">{c.creditHours}</SortButton></th>
                                            <th aria-sort={ariaSort(subjectSort, 'max')}><SortButton sort={subjectSort} column="max">{c.maxGrade}</SortButton></th>
                                            <th className="sis-curriculum-subject-status" aria-sort={ariaSort(subjectSort, 'status')}>
                                                <SortButton sort={subjectSort} column="status">
                                                    {c.subjectStatus}
                                                </SortButton>
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {pagedPlanSubjectRows.map((subject, index) => (
                                            <tr
                                                key={`${subject.name}-${planRowOffset + index}`}
                                                className={
                                                    selectedSet.has(subject.name)
                                                        ? 'sis-admission-periods-table__row--selected'
                                                        : undefined
                                                }
                                            >
                                                <td className="sis-admission-drafts-table__select">
                                                    <input
                                                        type="checkbox"
                                                        checked={selectedSet.has(subject.name)}
                                                        onChange={() =>
                                                            toggleSelectedName(subject.name)
                                                        }
                                                        aria-label={subject.name}
                                                    />
                                                </td>
                                                <td className="sis-admission-drafts-table__num">
                                                    {planRowOffset + index + 1}
                                                </td>
                                                <td className="sis-admission-drafts-table__name sis-students-table__nowrap">
                                                    <div className="sis-students-table__cell-scroll">
                                                        {subject.name}
                                                    </div>
                                                </td>
                                                <td className="sis-admission-drafts-table__name sis-students-table__nowrap sis-curriculum-name-en-col">
                                                    <div className="sis-students-table__cell-scroll" dir="ltr">
                                                        {subject.name_en.trim() !== ''
                                                            ? subject.name_en
                                                            : '—'}
                                                    </div>
                                                </td>
                                                <td className="sis-admission-drafts-table__text sis-curriculum-type-col">
                                                    {subjectTypesLabel(subject, c)}
                                                </td>
                                                <td className="sis-admission-drafts-table__text sis-curriculum-hours-col" dir="ltr">
                                                    <span dir="ltr" style={{ direction: 'ltr', unicodeBidi: 'isolate' }}>{subjectHoursLabel(subject)}</span>
                                                </td>
                                                <td className="sis-admission-drafts-table__text" dir="ltr">
                                                    {subject.max_grade}
                                                </td>
                                                <td
                                                    className={`sis-curriculum-subject-status ${tableStatusCellClass(subject.status === 1 ? 'transfer' : 'withdrawn')}`}
                                                >
                                                    <div className="sis-students-table__cell-scroll">
                                                        <StatusBadge icon={subject.status === 1 ? CheckCircle2 : CircleSlash}>
                                                            {statusLabel(
                                                                subject.status,
                                                                i18n.status.active,
                                                                i18n.status.inactive,
                                                            )}
                                                        </StatusBadge>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        {visiblePlanSubjectRows.length > 0 ? (
                            // «مجموع الساعات» of the curricula shown: أساسي، اختصاص، نظري، عملي، الكلي.
                            <TypeHourTotalsBar totals={typeHourTotals(visiblePlanSubjectRows)} className="mt-2" />
                        ) : null}
                        {visiblePlanSubjectRows.length > 0 ? (
                            <nav
                                className="sis-admission-drafts-pagination"
                                aria-label={i18n.common.page}
                            >
                                <ul className="sis-admission-pagination" dir="ltr">
                                    <li className="sis-admission-pagination__item">
                                        <button
                                            type="button"
                                            className="sis-admission-pagination__link"
                                            aria-label={i18n.common.previous}
                                            disabled={planPage <= 1}
                                            onClick={() => goListPage(planPage - 1, planLastPage)}
                                        >
                                            <span aria-hidden="true">&laquo;</span>
                                        </button>
                                    </li>
                                    {visiblePages(planPage, planLastPage).map((pageNum) => (
                                        <li
                                            key={pageNum}
                                            className="sis-admission-pagination__item"
                                        >
                                            <button
                                                type="button"
                                                className={
                                                    pageNum === planPage
                                                        ? 'sis-admission-pagination__link sis-admission-pagination__link--active'
                                                        : 'sis-admission-pagination__link'
                                                }
                                                aria-label={`${i18n.common.page} ${pageNum}`}
                                                aria-current={
                                                    pageNum === planPage ? 'page' : undefined
                                                }
                                                onClick={() => goListPage(pageNum, planLastPage)}
                                            >
                                                {pageNum}
                                            </button>
                                        </li>
                                    ))}
                                    <li className="sis-admission-pagination__item">
                                        <button
                                            type="button"
                                            className="sis-admission-pagination__link"
                                            aria-label={i18n.common.next}
                                            disabled={planPage >= planLastPage}
                                            onClick={() => goListPage(planPage + 1, planLastPage)}
                                        >
                                            <span aria-hidden="true">&raquo;</span>
                                        </button>
                                    </li>
                                </ul>
                            </nav>
                        ) : null}
                        </>
                    )}
                        </>
                    )}
                </section>
                </PageSystemShell>
            </div>

            {planCreateOpen ? (
                <CurriculumCreateSheetDialog
                    canManage={canManage}
                    filterOptions={filterOptions}
                    defaultAcademicYearId={filters.academic_year_id}
                    subjects={subjects.data}
                    teacherOptions={props.teacherOptions ?? []}
                    onClose={() => setPlanCreateOpen(false)}
                />
            ) : null}

            {planSheetPlan !== null ? (
                <CurriculumPlanSheetDialog
                    mode="edit"
                    plan={planSheetPlan}
                    canManage={canManage}
                    initialEditing={planSheetEditing}
                    filterOptions={filterOptions}
                    defaultAcademicYearId={filters.academic_year_id}
                    onClose={() => {
                        setPlanSheetPlan(null);
                        setPlanSheetEditing(false);
                    }}
                />
            ) : null}

            {subjectCreateOpen ? (
                <CurriculumSubjectSheetDialog
                    mode="create"
                    canManage={canManage}
                    onClose={() => setSubjectCreateOpen(false)}
                />
            ) : null}

            {subjectSheetSubjects.length > 0 ? (
                <CurriculumSubjectSheetDialog
                    subjects={subjectSheetSubjects}
                    canManage={canManage}
                    initialEditing={subjectSheetEditing}
                    focusAppearance={subjectSheetFocusAppearance}
                    onClose={() => {
                        setSubjectSheetSubjects([]);
                        setSubjectSheetEditing(false);
                        setSubjectSheetFocusAppearance(false);
                    }}
                />
            ) : null}

            {selectedPlan ? (
                <LinkSubjectDialog
                    open={linkDialogOpen}
                    onOpenChange={setLinkDialogOpen}
                    curriculum={selectedPlan}
                    subjects={subjects.data.filter((s) => s.status === 1)}
                    existingSubjectIds={new Set(linkedSubjects.map((l) => l.subject_id))}
                />
            ) : null}

            <ConfirmDialog
                open={confirm !== null}
                title={confirmCopy.title}
                description={confirmCopy.description}
                confirmLabel={confirmCopy.confirmLabel}
                confirmPending={confirmPending}
                tone={
                    confirm?.kind === 'plan-deactivate' ||
                    confirm?.kind === 'subject-deactivate' ||
                    confirm?.kind === 'link-deactivate' ||
                    confirm?.kind === 'subjects-delete'
                        ? 'danger'
                        : 'default'
                }
                onConfirm={runConfirm}
                extraAction={
                    confirm?.kind === 'subjects-delete' && confirm.linked.length > 0
                        ? {
                              label: c.editSubjectAction,
                              onClick: () => {
                                  // «تعديل المادة» instead of deleting it: the subjects sheet, in edit mode.
                                  const rows = subjects.data.filter((row) => confirm.ids.includes(row.id));
                                  setConfirm(null);
                                  setSubjectSheetSubjects(rows);
                                  setSubjectSheetEditing(true);
                                  setSubjectSheetFocusAppearance(false);
                              },
                          }
                        : undefined
                }
                onOpenChange={(open) => {
                    if (!open) {
                        setConfirm(null);
                    }
                }}
            />
        </div>
    );
}

export function LinkSubjectDialog({
    open,
    onOpenChange,
    curriculum,
    subjects,
    existingSubjectIds,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    curriculum: CurriculumRow;
    subjects: SubjectRow[];
    existingSubjectIds: Set<number>;
}) {
    const i18n = t();
    const c = i18n.curriculum;
    const [subjectId, setSubjectId] = useState('');
    const [theoryHours, setTheoryHours] = useState('2');
    const [practicalHours, setPracticalHours] = useState('0');
    const [isRequired, setIsRequired] = useState('1');
    const [subjectOrder, setSubjectOrder] = useState('0');

    const availableSubjects = subjects.filter((s) => !existingSubjectIds.has(s.id));

    const applyCatalog = (): void => {
        const branchName = curriculum.branch_name;
        const deptName = curriculum.department_name ?? curriculum.specialization_name;
        if (!branchName || !deptName) {
            return;
        }
        const catalog = catalogSubjectsFor(branchName, deptName);
        const byName = new Map(subjects.map((s) => [s.name, s]));
        const queue: Array<{ subject_id: number; weekly_hours: number; subject_order: number }> = [];
        let order = Number(subjectOrder) || 0;
        for (const item of catalog) {
            const match = byName.get(item.name);
            if (!match || existingSubjectIds.has(match.id)) {
                continue;
            }
            queue.push({
                subject_id: match.id,
                weekly_hours: item.credit_hours,
                subject_order: order,
            });
            order += 1;
        }

        const runNext = (index: number): void => {
            if (index >= queue.length) {
                onOpenChange(false);
                return;
            }
            const item = queue[index];
            router.post(
                `/curriculum/curricula/${curriculum.id}/subjects`,
                {
                    subject_id: item.subject_id,
                    weekly_hours: item.weekly_hours,
                    is_required: true,
                    subject_order: item.subject_order,
                },
                {
                    preserveScroll: true,
                    headers: { 'X-Idempotency-Key': newIdempotencyKey('curriculum-catalog') },
                    onFinish: () => runNext(index + 1),
                },
            );
        };

        if (queue.length === 0) {
            onOpenChange(false);
            return;
        }

        runNext(0);
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sis-ops-hub max-h-[90vh] overflow-y-auto sm:max-w-lg" dir="rtl" lang="ar">
                <DialogHeader>
                    <DialogTitle>{c.addLinkedSubject}</DialogTitle>
                    <DialogDescription>{curriculum.name}</DialogDescription>
                </DialogHeader>
                <div className="flex flex-col gap-3">
                    {curriculum.branch_name &&
                    (curriculum.department_name || curriculum.specialization_name) ? (
                        <Button type="button" variant="outline" onClick={applyCatalog}>
                            {c.suggestFromCatalog}
                        </Button>
                    ) : null}
                    <form
                        className="flex flex-col gap-3"
                        onSubmit={(event) => {
                            event.preventDefault();
                            if (subjectId === '') {
                                return;
                            }
                            postWithIdempotency(`/curriculum/curricula/${curriculum.id}/subjects`, {
                                subject_id: Number(subjectId),
                                theory_hours: theoryHours === '' ? null : Number(theoryHours),
                                practical_hours: practicalHours === '' ? null : Number(practicalHours),
                                is_required: isRequired === '1',
                                subject_order: Number(subjectOrder) || 0,
                            });
                            onOpenChange(false);
                        }}
                    >
                        <OpsFormField label={c.subjectName} name="subject_id">
                            <SisListSelect
                                name="subject_id"
                                ariaLabel={c.subjectName}
                                value={subjectId}
                                required
                                onChange={(value) => {
                                    setSubjectId(value);
                                    const subject = availableSubjects.find((s) => String(s.id) === value);
                                    const practicalOfType = subject?.subject_type_hours?.['3'];
                                    if (subject?.credit_hours != null && practicalOfType != null) {
                                        // The subject's own «عملي» hours; the rest of its hours are «نظري».
                                        setPracticalHours(String(practicalOfType));
                                        setTheoryHours(String(Math.max(0, subject.credit_hours - practicalOfType)));
                                    } else if (subject?.credit_hours != null) {
                                        // A practical subject's default hours go to «عملي», the rest to «نظري».
                                        if (subject.subject_type === 3) {
                                            setTheoryHours('0');
                                            setPracticalHours(String(subject.credit_hours));
                                        } else {
                                            setTheoryHours(String(subject.credit_hours));
                                            setPracticalHours('0');
                                        }
                                    }
                                }}
                                options={availableSubjects.map((s) => ({
                                    value: String(s.id),
                                    label: `${s.name} (${s.code})`,
                                }))}
                            />
                        </OpsFormField>
                        <div className="grid grid-cols-3 items-end gap-3">
                            <OpsFormField label={c.theoryHours} name="theory_hours">
                                <OpsTextInput
                                    name="theory_hours"
                                    type="number"
                                    min={0}
                                    max={40}
                                    dir="ltr"
                                    value={theoryHours}
                                    onChange={(e) => setTheoryHours(e.target.value)}
                                />
                            </OpsFormField>
                            <OpsFormField label={c.practicalHours} name="practical_hours">
                                <OpsTextInput
                                    name="practical_hours"
                                    type="number"
                                    min={0}
                                    max={40}
                                    dir="ltr"
                                    value={practicalHours}
                                    onChange={(e) => setPracticalHours(e.target.value)}
                                />
                            </OpsFormField>
                            <OpsFormField label={c.totalHours} name="total_hours">
                                <OpsTextInput
                                    name="total_hours"
                                    type="number"
                                    dir="ltr"
                                    readOnly
                                    value={(Number(theoryHours) || 0) + (Number(practicalHours) || 0)}
                                />
                            </OpsFormField>
                        </div>
                        <OpsFormField label={c.isRequired} name="is_required">
                            <SisListSelect
                                name="is_required"
                                ariaLabel={c.isRequired}
                                value={isRequired}
                                onChange={setIsRequired}
                                options={[
                                    { value: '1', label: c.requiredYes },
                                    { value: '0', label: c.requiredNo },
                                ]}
                            />
                        </OpsFormField>
                        <OpsFormField label={c.subjectOrder} name="subject_order">
                            <OpsTextInput
                                name="subject_order"
                                type="number"
                                min={0}
                                dir="ltr"
                                defaultValue={0}
                                onChange={(e) => setSubjectOrder(e.target.value)}
                            />
                        </OpsFormField>
                        <div className="flex justify-end gap-2 pt-2">
                            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                                {c.cancel}
                            </Button>
                            <Button type="submit" disabled={subjectId === ''}>
                                {c.save}
                            </Button>
                        </div>
                    </form>
                </div>
            </DialogContent>
        </Dialog>
    );
}
