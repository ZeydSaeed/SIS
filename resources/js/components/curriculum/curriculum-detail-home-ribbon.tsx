import { router, usePage } from '@inertiajs/react';
import { Filter, FilterX } from 'lucide-react';
import { useMemo } from 'react';
import { ALL_CURRICULA_PATH, type CurriculumFilterOptions, type CurriculumRow } from '@/components/curriculum/curriculum-workspace';
import { formatAcademicYearOptionLabel, type YearOption } from '@/components/sis/ops-year-filter';
import { usePageError } from '@/components/sis/page-error-context';
import type { PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import { RibbonFilterField, type FilterSpec } from '@/components/sis/ribbon-filter';
import { t } from '@/i18n';
import { sisClassLabel, sisClassSelectOptions } from '@/lib/sis-class-section-options';

/** Every curriculum's place (all years) — the filters pick the curriculum this page shows. */
export type CurriculumPlace = Pick<
    CurriculumRow,
    'id' | 'name' | 'academic_year_id' | 'branch_name' | 'department_name' | 'specialization_name' | 'grade_level_id' | 'grade_level_name' | 'class_id' | 'status'
>;

type Dimension = 'year' | 'branch' | 'specialization' | 'class';

const DIMENSIONS: Dimension[] = ['year', 'branch', 'specialization', 'class'];

/** A place's value on each filter: السنة · الفرع · الاختصاص · الصف (by the class name, the same in every year). */
function valueOf(place: CurriculumPlace, dimension: Dimension): string {
    switch (dimension) {
        case 'year':
            return String(place.academic_year_id);
        case 'branch':
            return place.branch_name ?? '';
        case 'specialization':
            return place.department_name ?? place.specialization_name ?? '';
        case 'class':
            return place.grade_level_name ?? '';
    }
}

/**
 * The curriculum the filters lead to: one whose changed filter matches, and that keeps as much of the shown curriculum's
 * place as it can (the shown curriculum itself first). Null when no curriculum has that filter.
 */
export function curriculumForFilter(
    places: CurriculumPlace[],
    shown: CurriculumPlace,
    dimension: Dimension,
    values: string[],
): CurriculumPlace | null {
    const candidates = places.filter((place) => values.length === 0 || values.includes(valueOf(place, dimension)));
    const score = (place: CurriculumPlace): number =>
        DIMENSIONS.filter((other) => other !== dimension && valueOf(place, other) === valueOf(shown, other)).length * 2 +
        (place.status === 1 ? 1 : 0);
    let best: CurriculumPlace | null = null;
    for (const place of candidates) {
        if (best === null || score(place) > score(best) || (score(place) === score(best) && place.id === shown.id)) {
            best = place;
        }
    }

    return best;
}

/**
 * «الصفحة الرئيسية» of the curriculum page and its side column: السنة · الفرع · الاختصاص · الصف · الشعبة, from the
 * school's own branches, specializations and sections (owner, 2026-12-19). Each shows this curriculum's place; choosing
 * a value opens the curriculum of that place on this same page, and «الشعبة» shows only that section's table.
 */
export function useCurriculumDetailFilterSpecs(
    curriculum: CurriculumRow,
    places: CurriculumPlace[],
    filterOptions: CurriculumFilterOptions,
    sectionId: number,
): FilterSpec[] {
    const c = t().curriculum;
    const { academicYears } = usePage().props as { academicYears?: YearOption[] };
    const { showWarning } = usePageError();

    return useMemo((): FilterSpec[] => {
        const shown: CurriculumPlace = places.find((place) => place.id === curriculum.id) ?? curriculum;
        const choose = (dimension: Dimension, value: string): void => {
            if (value === '' || value === valueOf(shown, dimension)) {
                return;
            }
            const next = curriculumForFilter(places, shown, dimension, [value]);
            if (next === null) {
                showWarning(c.noCurriculumForFilter);

                return;
            }
            if (next.id !== shown.id) {
                router.get(`/curriculum/curricula/${next.id}`);
            }
        };
        const unique = (names: string[]): string[] => names.filter((name, index, all) => name !== '' && all.indexOf(name) === index);
        const branch = valueOf(shown, 'branch');
        const branchId = filterOptions.branches.find((item) => item.name === branch)?.id ?? curriculum.branch_id ?? null;
        const specialization = valueOf(shown, 'specialization');
        const shownClassKey = sisClassSelectOptions().find((option) => option.label === shown.grade_level_name)?.value ?? '';
        const sections = (filterOptions.sections ?? [])
            .filter((section) => section.class_id === curriculum.class_id)
            .sort((a, b) => a.name.localeCompare(b.name, 'ar'));
        const named = (names: string[]) => names.map((name) => ({ value: name, label: name }));

        return [
            {
                key: 'year',
                type: 'single',
                label: c.academicYear,
                value: String(shown.academic_year_id),
                options: (academicYears ?? []).map((item) => ({
                    value: String(item.id),
                    label: formatAcademicYearOptionLabel(item.name, item.code),
                })),
                onChange: (year) => choose('year', year),
            },
            {
                key: 'branch',
                type: 'single',
                label: c.branch,
                value: branch,
                options: named(unique([...filterOptions.branches.map((item) => item.name), ...places.map((place) => valueOf(place, 'branch'))])),
                onChange: (value) => choose('branch', value),
            },
            {
                key: 'specialization',
                type: 'single',
                label: c.specialization,
                value: specialization,
                options: named(
                    unique([
                        ...filterOptions.departments
                            .filter((item) => branchId === null || item.branch_id === branchId)
                            .map((item) => item.name),
                        ...places.filter((place) => valueOf(place, 'branch') === branch).map((place) => valueOf(place, 'specialization')),
                    ]),
                ),
                onChange: (value) => choose('specialization', value),
            },
            {
                key: 'class',
                type: 'single',
                label: c.gradeLevel,
                value: shownClassKey,
                options: sisClassSelectOptions(),
                onChange: (key) => choose('class', sisClassLabel(key) ?? ''),
            },
            {
                key: 'section',
                type: 'single',
                label: c.section,
                value: sections.some((section) => section.id === sectionId) ? String(sectionId) : '',
                options: [
                    { value: '', label: c.allSections },
                    ...sections.map((section) => ({ value: String(section.id), label: section.name })),
                ],
                onChange: (value) => {
                    // The open view (المواد / الطلاب) stays; the students list starts again at page 1.
                    const params: Record<string, string> = Object.fromEntries(new URLSearchParams(window.location.search));
                    delete params.enrollment_page;
                    delete params.enrollment_id;
                    if (value === '') {
                        delete params.section;
                    } else {
                        params.section = value;
                    }
                    router.get(`/curriculum/curricula/${curriculum.id}`, params, { preserveState: true, preserveScroll: true });
                },
            },
        ];
    }, [academicYears, c, curriculum, filterOptions, places, sectionId, showWarning]);
}

/**
 * «الصفحة الرئيسية» of the curriculum page: the filters above (the side column shows the same list), «إلغاء الفلترة»
 * and «كل المناهج».
 */
export function useCurriculumDetailHomeRibbon(
    curriculum: CurriculumRow,
    places: CurriculumPlace[],
    filterOptions: CurriculumFilterOptions,
    sectionId: number,
): PageRibbonGroup[] {
    const c = t().curriculum;
    const specs = useCurriculumDetailFilterSpecs(curriculum, places, filterOptions, sectionId);

    return useMemo((): PageRibbonGroup[] => {
        return [
            {
                id: 'curriculum-filters',
                label: c.ribbonFilters,
                commands: [],
                custom: (
                    <div className="sis-ribbon__filters" aria-label={c.filtersTitle} dir="rtl">
                        <div className="sis-ribbon__filters-stack sis-ribbon__filters-stack--curriculum">
                            {specs.map((spec) => (
                                <RibbonFilterField key={spec.key} spec={spec} />
                            ))}
                        </div>
                        <button
                            type="button"
                            className="sis-ribbon__item sis-ribbon__item--filter-clear"
                            aria-label={c.clearFiltersAria}
                            title={c.clearFiltersAria}
                            // The filters show this curriculum's own place: clearing keeps this page as it is.
                            onClick={() => router.reload()}
                        >
                            <FilterX className="sis-ribbon__icon" aria-hidden />
                            <span className="sis-ribbon__label">{c.clearFilters}</span>
                        </button>
                        <button
                            type="button"
                            className="sis-ribbon__item sis-ribbon__item--filter-clear"
                            aria-label={c.showAllCurriculaAria}
                            title={c.showAllCurriculaAria}
                            onClick={() => router.get(ALL_CURRICULA_PATH)}
                        >
                            <Filter className="sis-ribbon__icon" aria-hidden />
                            <span className="sis-ribbon__label">{c.showAllCurricula}</span>
                        </button>
                    </div>
                ),
            },
        ];
    }, [c, specs]);
}
