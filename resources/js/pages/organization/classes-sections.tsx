import { Head, router, usePage } from '@inertiajs/react';
import {
    BookOpen,
    CalendarRange,
    CheckCircle2,
    ChevronUp,
    CircleSlash,
    Eye,
    Layers,
    LayoutGrid,
    Palette,
    Pencil,
    Plus,
    PlusCircle,
    Save,
    School,
    Trash2,
    UserRound,
    XCircle,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import {
    RegistryListField,
    RegistrySheetDialog,
    RegistryTextField,
    useRegistryRequest,
} from '@/components/organization/registry-sheet';
import { SheetSection } from '@/components/sis/admission-sheet';
import { AppearanceDialog } from '@/components/sis/appearance-fields';
import { ConfirmDialog } from '@/components/sis/confirm-dialog';
import {
    formatAcademicYearOptionLabel,
    type YearOption,
} from '@/components/sis/ops-year-filter';
import {
    useRegisterPageRibbon,
    type PageRibbonGroup,
} from '@/components/sis/page-ribbon-context';
import { useRegisterPageTitlebarSearch } from '@/components/sis/page-titlebar-search-context';
import { SisListSelect } from '@/components/sis/sis-list-select';
import { PageSystemShell } from '@/components/sis/page-system-shell';
import type { FilterSpec } from '@/components/sis/ribbon-filter';
import { Button } from '@/components/ui/button';
import { t } from '@/i18n';
import { initialSearchParam } from '@/lib/initial-search';
import {
    classSectionLabel,
    SIS_CLASS_OPTIONS,
    SIS_OTHER_OPTION,
    SIS_SECTION_OPTIONS,
} from '@/lib/sis-class-section-options';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type Section = {
    id: number;
    code: string;
    name: string;
    capacity: number | null;
    homeroom_teacher_id: number | null;
    status: number;
    enrolled: number;
    abbreviation?: string | null;
    color_hue?: number | null;
    max_capacity: number | null;
    description: string | null;
};

type SchoolClass = {
    id: number;
    code: string;
    name: string;
    grade_level_id: number;
    capacity: number | null;
    status: number;
    sections: Section[];
    abbreviation?: string | null;
    color_hue?: number | null;
    branch_id: number | null;
    department_id: number | null;
    description: string | null;
};

type Department = { id: number; code: string; name: string };
type Branch = { id: number; code: string; name: string; departments: Department[] };

type Props = {
    classes: SchoolClass[];
    branches: Branch[];
    gradeLevels: Array<{ id: number; name: string; level_order: number }>;
    teachers: Array<{ id: number; full_name: string; active: boolean }>;
    filters: { academic_year_id: number | null };
    authorization: { can_manage: boolean };
};

type ClassForm = {
    /** «الصف»: الأول / الثاني / الثالث (SIS_CLASS_OPTIONS) or «أخرى» (`other`, the name typed in `name`). */
    choice: string;
    name: string;
    grade_level_id: string;
    capacity: string;
    status: string;
    branch_id: string;
    department_id: string;
    description: string;
    code: string;
};
type SectionDraft = {
    id: number | null;
    /** «الشعبة»: A / B / C or «أخرى» (`other`, the name typed in `name`). */
    choice: string;
    name: string;
    capacity: string;
    max_capacity: string;
    homeroom_teacher_id: string;
    status: string;
    description: string;
    code: string;
    viewOnly?: boolean;
};

/** The pick-list value of a typed name: one of the options, or «أخرى». */
function choiceOf(name: string, options: ReadonlyArray<{ value: string; label: string }>): string {
    if (name.trim() === '') {
        return '';
    }

    return options.find((option) => option.label === name.trim())?.value ?? SIS_OTHER_OPTION;
}

function textOf(value: number | string | null | undefined): string {
    return value === null || value === undefined ? '' : String(value);
}

/** EnrollmentStructureStatus: 1 نشط · 2 معطّل. */
const ACTIVE = 1;
const RELOAD_PROPS = ['classes', 'teachers', 'flash'];

function classFormOf(item: SchoolClass | null, place: { branch_id: string; department_id: string } = { branch_id: '', department_id: '' }): ClassForm {
    return {
        choice: choiceOf(item?.name ?? '', SIS_CLASS_OPTIONS),
        name: item?.name ?? '',
        grade_level_id: item === null ? '' : String(item.grade_level_id),
        capacity:
            item?.capacity === null || item === null
                ? ''
                : String(item.capacity),
        status: String(item?.status ?? ACTIVE),
        branch_id: item === null ? place.branch_id : textOf(item.branch_id),
        department_id: item === null ? place.department_id : textOf(item.department_id),
        description: item?.description ?? '',
        code: item?.code ?? '',
    };
}

/** The class fields the details save sends (branch, department, description, typed code). */
function classDetailsPayload(form: ClassForm, originalCode: string | null) {
    const code = form.code.trim();

    return {
        with_details: true,
        branch_id: form.branch_id === '' ? null : Number(form.branch_id),
        department_id: form.department_id === '' ? null : Number(form.department_id),
        description: form.description.trim() === '' ? null : form.description.trim(),
        // Blank = generated (new) / unchanged (edit).
        code: code === '' || code === originalCode ? null : code,
    };
}

function capacityValue(value: string): number | null {
    const trimmed = value.trim();

    return trimmed === '' ? null : Number(trimmed);
}

function StatusPill({ status }: { status: number }) {
    const c = t().classStructure;

    return (
        <span
            className={`sis-branches-status${status === ACTIVE ? '' : ' sis-org-status--inactive'}`}
        >
            {status === ACTIVE ? c.statusActive : c.statusInactive}
        </span>
    );
}

function ClassTile({
    active,
    large = false,
}: {
    active: boolean;
    large?: boolean;
}) {
    return (
        <span
            className={`sis-branches-tile sis-branches-tile--${active ? 'scientific' : 'default'}${large ? ' sis-branches-tile--lg' : ''}`}
            aria-hidden="true"
        >
            <School />
        </span>
    );
}

export default function OrganizationClassesSections(props: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: t().classStructure.title,
            href: '/organization/classes-sections',
        },
    ];

    // Inner component: page error / flash contexts live inside AppLayout.
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <ClassesSectionsPage {...props} />
        </AppLayout>
    );
}

function ClassesSectionsPage({
    classes,
    branches,
    teachers,
    filters,
    authorization,
}: Props) {
    const i18n = t();
    const c = i18n.classStructure;
    const r = i18n.orgRibbon;
    const canManage = authorization.can_manage;
    const yearId = filters.academic_year_id;
    const request = useRegistryRequest(RELOAD_PROPS);
    const page = usePage().props as {
        schoolContext?: {
            schoolId: number | null;
            schools: Array<{ id: number; name: string }>;
        };
        academicYears?: YearOption[];
    };
    const schoolName =
        page.schoolContext?.schools.find(
            (school) => school.id === page.schoolContext?.schoolId,
        )?.name ?? null;
    const years = page.academicYears ?? [];
    const teacherName = useMemo(
        () =>
            new Map(teachers.map((teacher) => [teacher.id, teacher.full_name])),
        [teachers],
    );
    const homeroomOptions = [
        { value: '', label: c.noHomeroom },
        ...teachers
            .filter((teacher) => teacher.active)
            .map((teacher) => ({
                value: String(teacher.id),
                label: teacher.full_name,
            })),
    ];

    const [selectedId, setSelectedId] = useState<number | null>(
        classes[0]?.id ?? null,
    );
    /** A section row of the selected class; when set, the «تحرير» actions target it. */
    const [selectedSectionId, setSelectedSectionId] = useState<number | null>(
        null,
    );
    const [collapsed, setCollapsed] = useState(true);
    const [form, setForm] = useState<ClassForm>(classFormOf(null));
    const [saving, setSaving] = useState(false);
    const [addOpen, setAddOpen] = useState(false);
    const [newClass, setNewClass] = useState<ClassForm>(classFormOf(null));
    /** Sections created with the new class (A / B / C or other names); none = one section, shown without its letter. */
    const [newSections, setNewSections] = useState<string[]>([]);
    const [otherSection, setOtherSection] = useState('');
    /** The sections list of the add window: a letter adds at once; «أخرى» opens the name field. */
    const [sectionChoice, setSectionChoice] = useState('');
    const [sectionDraft, setSectionDraft] = useState<SectionDraft | null>(null);
    const [confirmDeactivate, setConfirmDeactivate] = useState<
        'class' | 'section' | null
    >(null);
    const [filterKey, setFilterKey] = useState<'all' | 'active' | 'inactive'>(
        'all',
    );
    const [query, setQuery] = useState(() => initialSearchParam('search'));
    /** «الفرع والاختصاص» the page works on: '' = all; department '0' = classes without one («بلا اختصاص»). */
    const [branchKey, setBranchKey] = useState('');
    const [departmentKey, setDepartmentKey] = useState('');
    const departmentsById = useMemo(
        () => new Map(branches.flatMap((branch) => branch.departments.map((department) => [department.id, { ...department, branch }] as const))),
        [branches],
    );
    const placeName = (item: SchoolClass): string => {
        const department = item.department_id === null ? undefined : departmentsById.get(item.department_id);

        return department === undefined ? c.noDepartment : `${department.branch.name} · ${department.name}`;
    };
    const pickedPlace = {
        branch_id: departmentKey !== '' && departmentKey !== '0' ? String(departmentsById.get(Number(departmentKey))?.branch.id ?? branchKey) : branchKey,
        department_id: departmentKey !== '0' ? departmentKey : '',
    };

    const [appearanceOpen, setAppearanceOpen] = useState(false);
    const nameInputRef = useRef<HTMLInputElement | null>(null);

    const selected = classes.find((item) => item.id === selectedId) ?? null;
    const selectedSection =
        selected?.sections.find(
            (section) => section.id === selectedSectionId,
        ) ?? null;
    const selectClass = (classId: number) => {
        setSelectedId(classId);
        setSelectedSectionId(null);
    };

    // Keep a valid selection after reloads (create / deactivate).
    useEffect(() => {
        if (
            selectedId === null ||
            !classes.some((item) => item.id === selectedId)
        ) {
            setSelectedId(classes[0]?.id ?? null);
        }
    }, [classes, selectedId]);

    useEffect(() => {
        setForm(classFormOf(selected));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [
        selected?.id,
        selected?.name,
        selected?.grade_level_id,
        selected?.capacity,
        selected?.status,
        selected?.branch_id,
        selected?.department_id,
        selected?.description,
        selected?.code,
    ]);

    const activeCount = classes.filter((item) => item.status === ACTIVE).length;
    const allSections = classes.flatMap((item) => item.sections);
    const withHomeroom = allSections.filter(
        (section) => section.homeroom_teacher_id !== null,
    ).length;
    const visibleClasses = useMemo(() => {
        const q = query.trim();

        return classes.filter((item) => {
            if (filterKey === 'active' && item.status !== ACTIVE) return false;
            if (filterKey === 'inactive' && item.status === ACTIVE)
                return false;
            if (branchKey !== '' && String(item.branch_id ?? '') !== branchKey) return false;
            if (departmentKey === '0' && item.department_id !== null) return false;
            if (departmentKey !== '' && departmentKey !== '0' && String(item.department_id ?? '') !== departmentKey) return false;

            return (
                q === '' ||
                item.name.includes(q) ||
                item.code.includes(q) ||
                item.sections.some((section) => section.name.includes(q))
            );
        });
    }, [classes, filterKey, query, branchKey, departmentKey]);

    const selectedForm = classFormOf(selected);
    const dirty =
        selected !== null &&
        (Object.keys(form) as Array<keyof ClassForm>).some(
            (key) => form[key].trim() !== selectedForm[key].trim(),
        );
    const formValid = form.name.trim() !== '' && (form.department_id === '' || form.branch_id !== '');
    const sectionEditable =
        sectionDraft !== null &&
        sectionDraft.viewOnly !== true &&
        sectionDraft.name.trim() !== '';

    const run = async (
        action: () => Promise<boolean>,
        after?: () => void,
    ): Promise<void> => {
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

    const saveClass = () =>
        selected &&
        run(() =>
            request('patch', `/organization/classes/${selected.id}`, {
                name: form.name.trim(),
                // «المرحلة» is not asked (2026-12-13): a renamed class takes the grade level named like it.
                grade_level_id: form.name.trim() === selected.name ? selected.grade_level_id : null,
                capacity: capacityValue(form.capacity),
                status: Number(form.status),
                ...classDetailsPayload(form, selected.code),
            }),
        );

    const createClass = () =>
        run(
            () =>
                request('post', '/organization/classes', {
                    academic_year_id: yearId,
                    name: newClass.name.trim(),
                    capacity: capacityValue(newClass.capacity),
                    status: Number(newClass.status),
                    ...classDetailsPayload(newClass, null),
                    // No section picked = one section (A), never shown as such (owner's request, 2026-12-13).
                    sections: newSections.length === 0 ? ['A'] : newSections,
                }),
            () => {
                setAddOpen(false);
                setNewClass(classFormOf(null, pickedPlace));
                setNewSections([]);
                setOtherSection('');
                setSectionChoice('');
            },
        );

    const saveSection = () => {
        if (sectionDraft === null || selected === null) {
            return;
        }
        const code = sectionDraft.code.trim();
        const original = selected.sections.find((section) => section.id === sectionDraft.id)?.code ?? null;
        const payload = {
            name: sectionDraft.name.trim(),
            capacity: capacityValue(sectionDraft.capacity),
            with_details: true,
            max_capacity: capacityValue(sectionDraft.max_capacity),
            description: sectionDraft.description.trim() === '' ? null : sectionDraft.description.trim(),
            code: code === '' || code === original ? null : code,
            homeroom_teacher_id:
                sectionDraft.homeroom_teacher_id === ''
                    ? null
                    : Number(sectionDraft.homeroom_teacher_id),
            status: Number(sectionDraft.status),
        };
        void run(
            () =>
                sectionDraft.id === null
                    ? request('post', '/organization/sections', {
                          ...payload,
                          class_id: selected.id,
                      })
                    : request(
                          'patch',
                          `/organization/sections/${sectionDraft.id}`,
                          payload,
                      ),
            () => setSectionDraft(null),
        );
    };


    const openAddSection = () =>
        setSectionDraft({
            id: null,
            choice: '',
            name: '',
            capacity: '',
            max_capacity: '',
            homeroom_teacher_id: '',
            status: String(ACTIVE),
            description: '',
            code: '',
        });
    const openSection = (section: Section, viewOnly = false) =>
        setSectionDraft({
            id: section.id,
            choice: choiceOf(section.name, SIS_SECTION_OPTIONS),
            name: section.name,
            capacity: section.capacity === null ? '' : String(section.capacity),
            max_capacity: textOf(section.max_capacity),
            description: section.description ?? '',
            code: section.code,
            homeroom_teacher_id:
                section.homeroom_teacher_id === null
                    ? ''
                    : String(section.homeroom_teacher_id),
            status: String(section.status),
            viewOnly,
        });

    // The «تحرير» filter tabs — one list: the ribbon's tabs and the «نظام الدرجات» rail (owner's request, 2026-12-12).
    const filterTabs = [
        {
            key: 'all' as const,
            label: c.all,
            icon: Layers,
            count: classes.length,
        },
        {
            key: 'active' as const,
            label: c.active,
            icon: CheckCircle2,
            count: activeCount,
        },
        {
            key: 'inactive' as const,
            label: c.inactive,
            icon: CircleSlash,
            count: classes.length - activeCount,
        },
    ];

    const openAddClass = () => {
        setNewClass(classFormOf(null, pickedPlace));
        setNewSections([]);
        setOtherSection('');
        setSectionChoice('');
        setAddOpen(true);
    };

    const changeYear = (next: string) => {
        if (next === '' || Number(next) === yearId) {
            return;
        }
        router.get(
            '/organization/classes-sections',
            { academic_year_id: Number(next) },
            { preserveScroll: true },
        );
    };

    // The side column: the year (the ribbon's own year field and handler), then the class the page works on — picked as
    // a row of the list is (the same handler).
    const pickDepartment = (next: string) => {
        setDepartmentKey(next);
        if (next !== '' && next !== '0') {
            setBranchKey(String(departmentsById.get(Number(next))?.branch.id ?? ''));
        }
    };
    const branchDepartments = branches.filter((branch) => branchKey === '' || String(branch.id) === branchKey);
    const departmentCount = (key: string): number =>
        classes.filter((item) => (key === '0' ? item.department_id === null : String(item.department_id ?? '') === key)).length;
    const classPanelSpecs: FilterSpec[] = [
        {
            key: 'year',
            type: 'single',
            label: c.academicYear,
            value: yearId === null ? '' : String(yearId),
            options: years.map((year) => ({ value: String(year.id), label: year.code || year.name })),
            onChange: changeYear,
        },
        {
            key: 'branch',
            type: 'single',
            label: c.branch,
            value: branchKey,
            options: [{ value: '', label: c.branch }, ...branches.map((branch) => ({ value: String(branch.id), label: branch.name }))],
            onChange: (next) => {
                setBranchKey(next);
                setDepartmentKey('');
            },
        },
        {
            key: 'department',
            type: 'single',
            label: c.department,
            value: departmentKey,
            options: [
                { value: '', label: c.department },
                ...branchDepartments.flatMap((branch) =>
                    branch.departments.map((department) => ({ value: String(department.id), label: branches.length > 1 ? `${branch.name} · ${department.name}` : department.name })),
                ),
                { value: '0', label: c.noDepartment },
            ],
            onChange: pickDepartment,
        },
        {
            key: 'status',
            type: 'single',
            label: c.status,
            value: filterKey === 'all' ? '' : filterKey,
            options: filterTabs.map((tab) => ({ value: tab.key === 'all' ? '' : tab.key, label: `${tab.label} (${tab.count})` })),
            onChange: (next) => setFilterKey(next === '' ? 'all' : (next as 'active' | 'inactive')),
        },
        {
            key: 'class',
            type: 'single',
            label: c.title,
            value: selectedId === null ? '' : String(selectedId),
            options: visibleClasses.map((item) => ({ value: String(item.id), label: item.name })),
            onChange: (next) => next !== '' && selectClass(Number(next)),
        },
    ];
    // The rail: «كل الاختصاصات», then each department of each branch (as on «الفروع والاختصاصات»), then the classes
    // without one when there are any.
    const railItems = [
        { key: '', label: c.allDepartments, icon: Layers, count: classes.length, onSelect: () => { setBranchKey(''); setDepartmentKey(''); } },
        ...branches.flatMap((branch) =>
            branch.departments.map((department) => ({
                key: String(department.id),
                label: branches.length > 1 ? `${branch.name} · ${department.name}` : department.name,
                icon: BookOpen,
                count: departmentCount(String(department.id)),
                onSelect: () => pickDepartment(String(department.id)),
            })),
        ),
        ...(departmentCount('0') > 0
            ? [{ key: '0', label: c.noDepartment, icon: CircleSlash, count: departmentCount('0'), onSelect: () => { setBranchKey(''); setDepartmentKey('0'); } }]
            : []),
    ];

    const homeroomPercent =
        allSections.length === 0
            ? 0
            : Math.round((withHomeroom / allSections.length) * 100);
    const editRibbonGroups = useMemo((): PageRibbonGroup[] => {
        const noSelection = selected === null;
        const groups: PageRibbonGroup[] = [
            {
                id: 'classes-actions',
                label: i18n.common.actions,
                commands: [
                    {
                        id: 'classes-view',
                        label: i18n.common.view,
                        icon: Eye,
                        title: noSelection
                            ? r.needsSelection
                            : i18n.common.view,
                        disabled: noSelection,
                        onSelect: () =>
                            selectedSection !== null
                                ? openSection(selectedSection, true)
                                : setCollapsed(false),
                    },
                    ...(canManage
                        ? [
                              {
                                  id: 'classes-edit',
                                  label: i18n.common.edit,
                                  icon: Pencil,
                                  tone: 'edit' as const,
                                  disabled: noSelection || saving,
                                  onSelect: () => {
                                      if (selectedSection !== null) {
                                          openSection(selectedSection);

                                          return;
                                      }
                                      setCollapsed(false);
                                      window.requestAnimationFrame(() =>
                                          nameInputRef.current?.focus(),
                                      );
                                  },
                              },
                              {
                                  id: 'classes-save',
                                  label: i18n.common.save,
                                  icon: Save,
                                  tone: 'save' as const,
                                  disabled:
                                      saving ||
                                      !(
                                          sectionEditable ||
                                          (dirty && formValid)
                                      ),
                                  onSelect: () =>
                                      sectionEditable
                                          ? saveSection()
                                          : void saveClass(),
                              },
                          ]
                        : []),
                    {
                        id: 'classes-cancel',
                        label: i18n.common.cancel,
                        icon: XCircle,
                        disabled: noSelection || saving,
                        onSelect: () => {
                            if (selectedSectionId !== null) {
                                setSelectedSectionId(null);

                                return;
                            }
                            setForm(classFormOf(selected));
                            setCollapsed(true);
                        },
                    },
                    // Fixed order: عرض · تحرير · حفظ · إلغاء · حذف. «حذف» is a safe (real) delete of the selected
                    // class or section; switching it off / on again is the «الحالة» field of its form.
                    ...(canManage
                        ? [
                              {
                                  id: 'classes-delete',
                                  label: i18n.common.delete,
                                  icon: Trash2,
                                  tone: 'delete' as const,
                                  title: noSelection
                                      ? r.needsSelection
                                      : selectedSection !== null
                                        ? c.deleteSection
                                        : c.deleteClass,
                                  disabled: noSelection || saving,
                                  onSelect: () =>
                                      setConfirmDeactivate(
                                          selectedSection !== null
                                              ? 'section'
                                              : 'class',
                                      ),
                              },
                          ]
                        : []),
                ],
            },
            {
                id: 'classes-filters',
                label: c.filters,
                commands: filterTabs.map((tab) => ({
                    id: `classes-filter-${tab.key}`,
                    label: tab.label,
                    title: `${tab.label} (${tab.count})`,
                    icon: tab.icon,
                    count: tab.count,
                    pressed: filterKey === tab.key,
                    onSelect: () =>
                        setFilterKey(
                            filterKey === tab.key && tab.key !== 'all'
                                ? 'all'
                                : tab.key,
                        ),
                })),
            },
            {
                id: 'classes-year',
                label: c.academicYear,
                commands: [],
                custom: (
                    <div
                        className="sis-ribbon__filters"
                        aria-label={c.academicYear}
                        dir="rtl"
                    >
                        <div className="sis-ribbon__filter-field" dir="rtl">
                            <CalendarRange
                                aria-hidden
                                className="sis-branches-table__icon"
                            />
                            <SisListSelect
                                value={yearId === null ? '' : String(yearId)}
                                options={years.map((year) => ({
                                    value: String(year.id),
                                    label: formatAcademicYearOptionLabel(
                                        year.name,
                                        year.code,
                                    ),
                                }))}
                                onChange={changeYear}
                                triggerClassName="sis-ops-hub__link px-2 py-1 min-h-0 min-w-0 sis-admission-year-control"
                                dir="rtl"
                                ariaLabel={c.academicYear}
                            />
                        </div>
                    </div>
                ),
            },
        ];
        if (canManage) {
            groups.push({
                id: 'classes-manage',
                label: r.manage,
                commands: [
                    {
                        id: 'classes-add',
                        label: c.addClass,
                        icon: PlusCircle,
                        // The branch and department picked in the side columns fill the form; without one, it is chosen there.
                        disabled: yearId === null,
                        onSelect: openAddClass,
                    },
                    {
                        id: 'sections-add',
                        label: c.addSection,
                        icon: LayoutGrid,
                        disabled: noSelection || selected?.status !== ACTIVE,
                        onSelect: openAddSection,
                    },
                    {
                        id: 'classes-appearance',
                        label: i18n.appearance.title,
                        icon: Palette,
                        title: noSelection
                            ? r.needsSelection
                            : i18n.appearance.edit,
                        disabled: noSelection,
                        onSelect: () => setAppearanceOpen(true),
                    },
                ],
            });
        }
        groups.push({
            id: 'classes-progress',
            label: r.progress,
            commands: [],
            custom: (
                <div
                    className="sis-ribbon__progress-track"
                    role="progressbar"
                    aria-label={c.progress}
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-valuenow={homeroomPercent}
                    data-contrast={homeroomPercent >= 45 ? 'light' : 'dark'}
                    dir="rtl"
                    title={`${c.progress}: ${homeroomPercent}%`}
                >
                    <span
                        className="sis-ribbon__progress-fill"
                        style={{ width: `${homeroomPercent}%` }}
                    />
                    <span className="sis-ribbon__progress-value" dir="ltr">
                        {homeroomPercent}%
                    </span>
                </div>
            ),
        });

        return groups;
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [
        activeCount,
        canManage,
        classes,
        dirty,
        filterKey,
        formValid,
        homeroomPercent,
        i18n,
        saving,
        sectionDraft,
        sectionEditable,
        selected,
        selectedSection,
        selectedSectionId,
        years,
        yearId,
        departmentKey,
        branchKey,
    ]);
    useRegisterPageRibbon('edit', editRibbonGroups);

    const titlebarSearch = useMemo(
        () => ({
            committedQuery: query,
            label: c.search,
            placeholder: c.search,
            onDraftChange: setQuery,
            onCommit: setQuery,
        }),
        [query, c.search],
    );
    useRegisterPageTitlebarSearch(titlebarSearch);

    const statusOptions = [
        { value: String(ACTIVE), label: r.statusActive },
        { value: '2', label: r.statusInactive },
    ];
    const classChoiceOptions = [
        ...SIS_CLASS_OPTIONS.map((option) => ({ value: option.value as string, label: option.label as string })),
        { value: SIS_OTHER_OPTION, label: c.other },
    ];
    const branchOptions = branches.map((branch) => ({ value: String(branch.id), label: branch.name }));
    const departmentOptions = (branchId: string) =>
        (branches.find((branch) => String(branch.id) === branchId)?.departments ?? []).map((department) => ({ value: String(department.id), label: department.name }));
    const classFields = (
        value: ClassForm,
        onChange: (next: ClassForm) => void,
        editing: boolean,
    ) => (
        <>
            {/* «الفرع والاختصاص» — from «الفروع والاختصاصات». */}
            <RegistryListField
                label={c.branch}
                editing={editing}
                value={value.branch_id}
                display={branches.find((branch) => String(branch.id) === value.branch_id)?.name ?? c.noDepartment}
                options={branchOptions}
                onChange={(branch_id) => onChange({ ...value, branch_id, department_id: '' })}
            />
            <RegistryListField
                label={c.department}
                editing={editing}
                value={value.department_id}
                display={value.department_id === '' ? c.noDepartment : (departmentsById.get(Number(value.department_id))?.name ?? '—')}
                options={departmentOptions(value.branch_id)}
                onChange={(department_id) => onChange({ ...value, department_id })}
            />
            {/* «الصف»: الأول / الثاني / الثالث, or «أخرى» with the name typed. */}
            <RegistryListField
                label={c.class}
                editing={editing}
                required
                value={value.choice}
                display={value.name === '' ? '—' : value.name}
                options={classChoiceOptions}
                onChange={(choice) => {
                    const label = SIS_CLASS_OPTIONS.find((option) => option.value === choice)?.label as string | undefined;
                    onChange({ ...value, choice, name: label ?? '' });
                }}
            />
            {value.choice === SIS_OTHER_OPTION ? (
                <RegistryTextField
                    label={c.otherName}
                    editing={editing}
                    required
                    value={value.name}
                    onChange={(name) => onChange({ ...value, name })}
                />
            ) : null}
            <RegistryTextField
                label={`${c.code} (${c.codeHint})`}
                editing={editing}
                dir="ltr"
                value={value.code}
                onChange={(code) => onChange({ ...value, code })}
            />
            <RegistryTextField
                label={`${c.capacity} (${c.capacityHint})`}
                editing={editing}
                type="number"
                dir="ltr"
                value={value.capacity}
                onChange={(capacity) => onChange({ ...value, capacity })}
            />
            <RegistryListField
                label={r.statusLabel}
                editing={editing}
                required
                value={value.status}
                display={
                    statusOptions.find(
                        (option) => option.value === value.status,
                    )?.label ?? '—'
                }
                options={statusOptions}
                onChange={(status) => onChange({ ...value, status })}
            />
            <RegistryTextField
                label={c.description}
                editing={editing}
                value={value.description}
                onChange={(description) => onChange({ ...value, description })}
                fieldClassName="sis-branches-field--wide"
            />
        </>
    );

    const confirmTarget =
        confirmDeactivate === 'section' ? selectedSection : selected;

    return (
        <>
            <Head title={c.title} />
            <div
                className="sis-ops-hub sis-branches-page sis-org-page"
                dir="rtl"
                lang="ar"
            >
                <PageSystemShell
                    railLabel={c.title}
                    rail={railItems}
                    current={departmentKey}
                    filters={classPanelSpecs}
                    years={years}
                >
                <header className="sis-branches-page__head">
                    <div className="sis-branches-page__heading sis-branches-page__heading--centered">
                        <h1 className="sis-branches-page__title">
                            {c.heading}
                            {schoolName !== null ? (
                                <>
                                    <span
                                        className="sis-branches-page__title-sep"
                                        aria-hidden="true"
                                    >
                                        {' · '}
                                    </span>
                                    <span className="sis-branches-page__title-school">
                                        {c.school}: {schoolName}
                                    </span>
                                </>
                            ) : null}
                        </h1>
                    </div>
                </header>
                {canManage ? null : (
                    <p className="sis-branches-page__notice">{c.readOnly}</p>
                )}
                {yearId === null ? (
                    <p className="sis-branches-page__notice">{c.noYear}</p>
                ) : null}
                {branches.length === 0 ? (
                    <p className="sis-branches-page__notice">{c.noBranches}</p>
                ) : null}

                <div className="sis-branches-page__grid">
                    {/* Classes list */}
                    <section
                        className="sis-branches-card sis-branches-list"
                        aria-label={c.classesTitle}
                    >
                        <div className="sis-branches-card__head">
                            <h2 className="sis-branches-card__title">
                                {c.classesTitle}
                            </h2>
                            <span className="sis-branches-count" dir="ltr">
                                {classes.length}
                            </span>
                        </div>
                        <div
                            className="sis-branches-table sis-branches-table--branches"
                            role="table"
                            aria-label={c.classesTitle}
                        >
                            <div
                                className="sis-branches-table__row sis-branches-table__row--head"
                                role="row"
                            >
                                <span role="columnheader">{c.class}</span>
                            </div>
                            {visibleClasses.length === 0 ? (
                                <div
                                    className="sis-branches-table__row"
                                    role="row"
                                >
                                    <span
                                        role="cell"
                                        className="sis-branches-empty"
                                    >
                                        {classes.length === 0
                                            ? c.noClasses
                                            : c.noSearchResult}
                                    </span>
                                </div>
                            ) : (
                                visibleClasses.map((item) => (
                                    <div
                                        key={item.id}
                                        className={`sis-branches-table__row sis-branches-table__row--branch${
                                            item.id === selectedId
                                                ? ' is-selected'
                                                : ''
                                        }${item.status === ACTIVE ? '' : ' sis-org-item--inactive'}`}
                                        role="row"
                                        tabIndex={0}
                                        aria-selected={item.id === selectedId}
                                        onClick={() => selectClass(item.id)}
                                        onKeyDown={(event) => {
                                            if (
                                                event.key === 'Enter' ||
                                                event.key === ' '
                                            ) {
                                                event.preventDefault();
                                                selectClass(item.id);
                                            }
                                        }}
                                    >
                                        <span
                                            role="cell"
                                            className="sis-branches-table__name"
                                        >
                                            <ClassTile
                                                active={item.status === ACTIVE}
                                            />
                                            <span className="sis-branches-item__text">
                                                <span className="sis-branches-item__name">
                                                    {item.name}
                                                    {item.status ===
                                                    ACTIVE ? null : (
                                                        <StatusPill
                                                            status={item.status}
                                                        />
                                                    )}
                                                </span>
                                                <span className="sis-branches-item__meta">
                                                    {item.sections.length === 0
                                                        ? c.classOnly
                                                        : item.sections.length === 1
                                                          ? c.singleSection
                                                          : `${item.sections.length} ${c.sectionsCount}`}
                                                    {departmentKey === '' ? ` · ${placeName(item)}` : ''}
                                                </span>
                                            </span>
                                        </span>
                                    </div>
                                ))
                            )}
                        </div>
                        {canManage && yearId !== null ? (
                            <button
                                type="button"
                                className="sis-branches-add-row"
                                onClick={openAddClass}
                            >
                                <Plus aria-hidden />
                                {c.addClass}
                            </button>
                        ) : null}
                    </section>

                    {/* Selected class */}
                    <section
                        className="sis-branches-card sis-branches-detail"
                        aria-label={selected?.name ?? c.classesTitle}
                    >
                        {selected === null ? (
                            <p className="sis-branches-empty">
                                {c.selectClass}
                            </p>
                        ) : (
                            <>
                                <div className="sis-branches-card__head sis-branches-detail__head">
                                    <ClassTile
                                        active={selected.status === ACTIVE}
                                        large
                                    />
                                    <h2 className="sis-branches-card__title">
                                        {c.class} {selected.name}
                                    </h2>
                                    <StatusPill status={selected.status} />
                                    <button
                                        type="button"
                                        className="sis-branches-icon-btn sis-branches-icon-btn--plain sis-branches-detail__toggle"
                                        aria-expanded={!collapsed}
                                        title={
                                            collapsed ? c.expand : c.collapse
                                        }
                                        aria-label={
                                            collapsed ? c.expand : c.collapse
                                        }
                                        onClick={() =>
                                            setCollapsed((value) => !value)
                                        }
                                    >
                                        <ChevronUp
                                            aria-hidden
                                            className={
                                                collapsed
                                                    ? 'is-collapsed'
                                                    : undefined
                                            }
                                        />
                                    </button>
                                </div>

                                {collapsed ? null : (
                                    <div className="sis-branches-detail__form sis-detail-form--boxed">
                                        {classFields(form, setForm, canManage)}
                                        {canManage ? (
                                            <div className="sis-branches-detail__buttons">
                                                <Button
                                                    type="button"
                                                    disabled={
                                                        !dirty ||
                                                        !formValid ||
                                                        saving
                                                    }
                                                    onClick={() =>
                                                        void saveClass()
                                                    }
                                                >
                                                    {saving
                                                        ? i18n.common.saving
                                                        : c.saveChanges}
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    disabled={!dirty || saving}
                                                    onClick={() =>
                                                        setForm(
                                                            classFormOf(
                                                                selected,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    {c.cancel}
                                                </Button>
                                            </div>
                                        ) : null}
                                    </div>
                                )}

                                <div
                                    className="sis-branches-table"
                                    role="table"
                                    aria-label={c.sectionsTitle}
                                >
                                    <div
                                        className="sis-branches-table__row sis-branches-table__row--head"
                                        role="row"
                                    >
                                        <span
                                            role="columnheader"
                                            className="sis-branches-table__heading"
                                        >
                                            {c.sectionsTitle}
                                            <span
                                                className="sis-branches-count"
                                                dir="ltr"
                                            >
                                                {selected.sections.length}
                                            </span>
                                        </span>
                                    </div>
                                    {selected.sections.length === 0 ? (
                                        <div
                                            className="sis-branches-table__row"
                                            role="row"
                                        >
                                            <span
                                                role="cell"
                                                className="sis-branches-empty"
                                            >
                                                {c.noSections}
                                            </span>
                                        </div>
                                    ) : (
                                        selected.sections.map((section) => (
                                            <div
                                                key={section.id}
                                                className={`sis-branches-table__row sis-branches-table__row--selectable${
                                                    section.id ===
                                                    selectedSectionId
                                                        ? ' is-selected'
                                                        : ''
                                                }${section.status === ACTIVE ? '' : ' sis-org-item--inactive'}`}
                                                role="row"
                                                tabIndex={0}
                                                aria-selected={
                                                    section.id ===
                                                    selectedSectionId
                                                }
                                                onClick={() =>
                                                    setSelectedSectionId(
                                                        section.id,
                                                    )
                                                }
                                                onDoubleClick={() =>
                                                    openSection(
                                                        section,
                                                        !canManage,
                                                    )
                                                }
                                                onKeyDown={(event) => {
                                                    if (
                                                        event.key === 'Enter' ||
                                                        event.key === ' '
                                                    ) {
                                                        event.preventDefault();
                                                        setSelectedSectionId(
                                                            section.id,
                                                        );
                                                    }
                                                }}
                                            >
                                                <span
                                                    role="cell"
                                                    className="sis-branches-table__name"
                                                >
                                                    <LayoutGrid
                                                        aria-hidden
                                                        className="sis-branches-table__icon"
                                                    />
                                                    <span className="sis-branches-item__text">
                                                        <span className="sis-branches-item__name">
                                                            {/* A class with one section: no letter (owner's rule, 2026-12-13). */}
                                                            {selected.sections.length === 1 ? c.singleSection : section.name}
                                                            {section.status ===
                                                            ACTIVE ? null : (
                                                                <StatusPill
                                                                    status={
                                                                        section.status
                                                                    }
                                                                />
                                                            )}
                                                        </span>
                                                        <span className="sis-branches-item__meta">
                                                            {c.enrolled}:{' '}
                                                            <span dir="ltr">
                                                                {
                                                                    section.enrolled
                                                                }{' '}
                                                                /{' '}
                                                                {section.capacity ??
                                                                    c.unlimited}
                                                                {section.max_capacity !== null ? ` (${c.maxCapacity} ${section.max_capacity})` : ''}
                                                            </span>
                                                            {' · '}
                                                            <UserRound
                                                                aria-hidden
                                                                className="sis-branches-table__icon"
                                                            />{' '}
                                                            {c.homeroom}:{' '}
                                                            {section.homeroom_teacher_id ===
                                                            null
                                                                ? c.noHomeroom
                                                                : (teacherName.get(
                                                                      section.homeroom_teacher_id,
                                                                  ) ??
                                                                  `#${section.homeroom_teacher_id}`)}
                                                        </span>
                                                    </span>
                                                </span>
                                            </div>
                                        ))
                                    )}
                                </div>
                                {canManage && selected.status === ACTIVE ? (
                                    <button
                                        type="button"
                                        className="sis-branches-add-row"
                                        onClick={openAddSection}
                                    >
                                        <Plus aria-hidden />
                                        {c.addSectionToClass}
                                    </button>
                                ) : null}
                            </>
                        )}
                    </section>
                </div>
                </PageSystemShell>
            </div>

            {/* 1) Add class */}
            {addOpen ? (
                <RegistrySheetDialog
                    title={c.addClass}
                    className="sis-branches-sheet sis-rooms-form sis-rooms-three sis-class-form-two"
                    onClose={() => {
                        setAddOpen(false);
                        setNewSections([]);
                    }}
                >
                    <SheetSection id="classes-add" title={c.addClass}>
                        <div className="sis-admission-sheet__row sis-admission-sheet__row--full sis-branches-sheet__row">
                            {/* «الصف»: الأول / الثاني / الثالث. */}
                            {classFields(newClass, setNewClass, true)}
                            {/* Sections of the new class: picked from A / B / C, or typed («أخرى»); none = one section. */}
                            <RegistryListField
                                label={c.sectionsPick}
                                editing
                                value={sectionChoice}
                                display={sectionChoice === '' ? '—' : sectionChoice}
                                options={[
                                    ...SIS_SECTION_OPTIONS.filter((option) => !newSections.includes(option.value)).map((option) => ({ value: option.value as string, label: option.label as string })),
                                    { value: SIS_OTHER_OPTION, label: c.other },
                                ]}
                                onChange={(choice) => {
                                    if (choice === SIS_OTHER_OPTION) {
                                        setSectionChoice(choice);

                                        return;
                                    }
                                    setNewSections((current) => (current.includes(choice) ? current : [...current, choice]));
                                    setSectionChoice('');
                                }}
                            />
                            {sectionChoice === SIS_OTHER_OPTION ? (
                                <div className="sis-admission-sheet__field">
                                    <RegistryTextField label={c.otherName} editing value={otherSection} onChange={setOtherSection} />
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        disabled={otherSection.trim() === '' || newSections.includes(otherSection.trim())}
                                        onClick={() => {
                                            setNewSections((current) => [...current, otherSection.trim()]);
                                            setOtherSection('');
                                            setSectionChoice('');
                                        }}
                                    >
                                        <Plus aria-hidden />
                                        {c.add}
                                    </Button>
                                </div>
                            ) : null}
                            {/* The sections picked: press one to take it off. */}
                            <div className="sis-admission-sheet__field sis-branches-field--wide">
                                <div className="flex flex-wrap items-center gap-2" role="group" aria-label={c.sectionsPick} dir="ltr">
                                    {newSections.map((name) => (
                                        <Button
                                            key={name}
                                            type="button"
                                            size="sm"
                                            variant="default"
                                            aria-label={`${c.removeSection}: ${name}`}
                                            title={c.removeSection}
                                            onClick={() => setNewSections((current) => current.filter((item) => item !== name))}
                                        >
                                            {name}
                                            <XCircle aria-hidden />
                                        </Button>
                                    ))}
                                </div>
                                <span className="sis-branches-item__meta">
                                    {newSections.length === 0
                                        ? c.singleSectionHint
                                        : newSections.length === 1
                                          ? c.singleSection
                                          : `${newSections.length} ${c.sectionsCount}`}
                                </span>
                            </div>
                        </div>
                    </SheetSection>
                    <div className="sis-admission-sheet__actions">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={saving}
                            onClick={() => setAddOpen(false)}
                        >
                            {c.cancel}
                        </Button>
                        <Button
                            type="button"
                            disabled={
                                saving ||
                                newClass.name.trim() === '' ||
                                newClass.branch_id === '' ||
                                newClass.department_id === ''
                            }
                            onClick={() => void createClass()}
                        >
                            {saving ? i18n.common.saving : c.add}
                        </Button>
                    </div>
                </RegistrySheetDialog>
            ) : null}

            {/* 2) Add / view / edit section (+ homeroom teacher) */}
            {sectionDraft !== null && selected !== null ? (
                <RegistrySheetDialog
                    title={
                        sectionDraft.id === null
                            ? c.addSectionToClass
                            : sectionDraft.viewOnly
                              ? c.viewSection
                              : c.editSection
                    }
                    className="sis-branches-sheet"
                    onClose={() => setSectionDraft(null)}
                >
                    <SheetSection
                        id="classes-section"
                        title={`${c.class} ${selected.name}`}
                    >
                        <div className="sis-admission-sheet__row sis-admission-sheet__row--full sis-branches-sheet__row">
                            {/* «الشعبة»: A / B / C, or «أخرى» with the name typed. */}
                            <RegistryListField
                                label={c.sectionName}
                                editing={sectionDraft.viewOnly !== true}
                                required
                                value={sectionDraft.choice}
                                display={
                                    sectionDraft.name === ''
                                        ? '—'
                                        : sectionDraft.name
                                }
                                options={[
                                    ...SIS_SECTION_OPTIONS.map((option) => ({ value: option.value as string, label: option.label as string })),
                                    { value: SIS_OTHER_OPTION, label: c.other },
                                ]}
                                onChange={(choice) =>
                                    setSectionDraft((current) =>
                                        current === null
                                            ? current
                                            : { ...current, choice, name: choice === SIS_OTHER_OPTION ? '' : choice },
                                    )
                                }
                                fieldClassName="sis-branches-field--wide"
                            />
                            {sectionDraft.choice === SIS_OTHER_OPTION ? (
                                <RegistryTextField
                                    label={c.otherName}
                                    editing={sectionDraft.viewOnly !== true}
                                    required
                                    value={sectionDraft.name}
                                    onChange={(name) =>
                                        setSectionDraft((current) => (current === null ? current : { ...current, name }))
                                    }
                                    fieldClassName="sis-branches-field--wide"
                                />
                            ) : null}
                            <RegistryTextField
                                label={`${c.code} (${c.codeHint})`}
                                editing={sectionDraft.viewOnly !== true}
                                dir="ltr"
                                value={sectionDraft.code}
                                onChange={(code) =>
                                    setSectionDraft((current) => (current === null ? current : { ...current, code }))
                                }
                                fieldClassName="sis-branches-field--wide"
                            />
                            <RegistryTextField
                                label={`${c.maxCapacity} (${c.maxCapacityHint})`}
                                editing={sectionDraft.viewOnly !== true}
                                type="number"
                                dir="ltr"
                                value={sectionDraft.max_capacity}
                                onChange={(max_capacity) =>
                                    setSectionDraft((current) => (current === null ? current : { ...current, max_capacity }))
                                }
                                fieldClassName="sis-branches-field--wide"
                            />
                            <RegistryTextField
                                label={c.description}
                                editing={sectionDraft.viewOnly !== true}
                                value={sectionDraft.description}
                                onChange={(description) =>
                                    setSectionDraft((current) => (current === null ? current : { ...current, description }))
                                }
                                fieldClassName="sis-branches-field--wide"
                            />
                            <RegistryTextField
                                label={`${c.allowedCapacity} (${c.capacityHint})`}
                                editing={sectionDraft.viewOnly !== true}
                                type="number"
                                dir="ltr"
                                value={sectionDraft.capacity}
                                onChange={(capacity) =>
                                    setSectionDraft((current) =>
                                        current === null
                                            ? current
                                            : { ...current, capacity },
                                    )
                                }
                                fieldClassName="sis-branches-field--wide"
                            />
                            <RegistryListField
                                label={c.homeroom}
                                editing={sectionDraft.viewOnly !== true}
                                value={sectionDraft.homeroom_teacher_id}
                                display={
                                    sectionDraft.homeroom_teacher_id === ''
                                        ? c.noHomeroom
                                        : (teacherName.get(
                                              Number(
                                                  sectionDraft.homeroom_teacher_id,
                                              ),
                                          ) ?? '—')
                                }
                                options={homeroomOptions}
                                onChange={(homeroom_teacher_id) =>
                                    setSectionDraft((current) =>
                                        current === null
                                            ? current
                                            : {
                                                  ...current,
                                                  homeroom_teacher_id,
                                              },
                                    )
                                }
                                fieldClassName="sis-branches-field--wide"
                            />
                            <RegistryListField
                                label={r.statusLabel}
                                editing={sectionDraft.viewOnly !== true}
                                required
                                value={sectionDraft.status}
                                display={
                                    statusOptions.find(
                                        (option) =>
                                            option.value ===
                                            sectionDraft.status,
                                    )?.label ?? '—'
                                }
                                options={statusOptions}
                                onChange={(status) =>
                                    setSectionDraft((current) =>
                                        current === null
                                            ? current
                                            : { ...current, status },
                                    )
                                }
                                fieldClassName="sis-branches-field--wide"
                            />
                        </div>
                    </SheetSection>
                    <div className="sis-admission-sheet__actions">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={saving}
                            onClick={() => setSectionDraft(null)}
                        >
                            {c.cancel}
                        </Button>
                        {sectionDraft.viewOnly ? (
                            canManage ? (
                                <Button
                                    type="button"
                                    onClick={() =>
                                        setSectionDraft((current) =>
                                            current === null
                                                ? current
                                                : {
                                                      ...current,
                                                      viewOnly: false,
                                                  },
                                        )
                                    }
                                >
                                    {i18n.common.edit}
                                </Button>
                            ) : null
                        ) : (
                            <Button
                                type="button"
                                disabled={
                                    saving || sectionDraft.name.trim() === ''
                                }
                                onClick={saveSection}
                            >
                                {saving
                                    ? i18n.common.saving
                                    : sectionDraft.id === null
                                      ? c.add
                                      : c.saveChanges}
                            </Button>
                        )}
                    </div>
                </RegistrySheetDialog>
            ) : null}

            {appearanceOpen && (selectedSection ?? selected) !== null ? (
                <AppearanceDialog
                    title={i18n.appearance.edit}
                    entityName={
                        selectedSection !== null && selected !== null
                            ? classSectionLabel(selected.name, selectedSection.name, selected.sections.length)
                            : (selected?.name ?? '')
                    }
                    initial={{
                        abbreviation:
                            (selectedSection ?? selected)?.abbreviation ?? '',
                        color_hue:
                            (selectedSection ?? selected)?.color_hue ?? null,
                    }}
                    suggested={(selectedSection ?? selected)?.name ?? null}
                    url="/organization/classes-sections/appearance"
                    payload={{
                        target: selectedSection !== null ? 'section' : 'class',
                        id: (selectedSection ?? selected)?.id ?? 0,
                    }}
                    reloadProps={RELOAD_PROPS}
                    canEdit={canManage}
                    onClose={() => setAppearanceOpen(false)}
                />
            ) : null}
            <ConfirmDialog
                open={confirmDeactivate !== null && confirmTarget !== null}
                title={
                    confirmDeactivate === 'section'
                        ? c.deleteSection
                        : c.deleteClass
                }
                description={
                    confirmDeactivate === 'section'
                        ? c.deleteSectionConfirm
                        : c.deleteClassConfirm
                }
                confirmLabel={i18n.common.delete}
                tone="danger"
                confirmPending={saving}
                onConfirm={() => {
                    // «حذف آمن»: refused (with the reason) while enrolments, timetable… use it.
                    const url =
                        confirmDeactivate === 'section' && selectedSection !== null
                            ? `/organization/sections/${selectedSection.id}/delete`
                            : confirmDeactivate === 'class' && selected !== null
                              ? `/organization/classes/${selected.id}/delete`
                              : null;
                    if (url === null) {
                        return;
                    }
                    void run(
                        () => request('post', url),
                        () => setSelectedSectionId(null),
                    ).finally(() => setConfirmDeactivate(null));
                }}
                onOpenChange={(open) => {
                    if (!open && !saving) {
                        setConfirmDeactivate(null);
                    }
                }}
            />
        </>
    );
}
