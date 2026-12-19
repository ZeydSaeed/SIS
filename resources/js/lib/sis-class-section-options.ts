/** Shared class / section pick-lists for enrollment + academic→vocational transfer. */
import { usePage } from '@inertiajs/react';
import { useMemo } from 'react';
export const SIS_CLASS_OPTIONS = [
    { value: '1', label: 'الأول' },
    { value: '2', label: 'الثاني' },
    { value: '3', label: 'الثالث' },
] as const;

export const SIS_SECTION_OPTIONS = [
    { value: 'A', label: 'A' },
    { value: 'B', label: 'B' },
    { value: 'C', label: 'C' },
] as const;

/** UI code → Arabic / localized aliases used in seeded section names & codes. */
const SECTION_ALIASES: Record<string, readonly string[]> = {
    A: ['A', 'أ', 'ا', 'شعبة أ', 'شعبة ا'],
    B: ['B', 'ب', 'شعبة ب'],
    C: ['C', 'ج', 'شعبة ج'],
};

export type SisClassOption = (typeof SIS_CLASS_OPTIONS)[number];
export type SisSectionOption = (typeof SIS_SECTION_OPTIONS)[number];

export type SisClassRef = {
    id: number;
    code: string;
    name: string;
    grade_level_id?: number;
};

export type SisSectionRef = {
    id: number;
    class_id: number;
    code: string;
    name: string;
};

/** The «أخرى» choice of the class / section pick-lists: the name is typed instead (owner's request, 2026-12-13). */
export const SIS_OTHER_OPTION = 'other';

/**
 * One rule for showing a class with its section everywhere (owner's request, 2026-12-13): a class with a single
 * section shows as the class alone — no «A». `sectionsInClass` = the class's active sections.
 */
export function classSectionLabel(className: string, sectionName: string | null | undefined, sectionsInClass: number): string {
    const section = (sectionName ?? '').trim();

    return sectionsInClass <= 1 || section === '' ? className : `${className} ${section}`;
}

/** The shared `soleSections` prop: the school's single-section classes of the year (PD-029). */
export type SoleSection = { id: number; class_id: number; class_name: string; name: string; name_unique: boolean };

export type ClassSectionText = (
    className: string | null | undefined,
    sectionName: string | null | undefined,
    options?: { sectionId?: number | null; separator?: string; empty?: string },
) => string;

/**
 * Prints a class with its section, every page alike (PD-029): a class with a single section shows alone. Known by the
 * section's id when the row has it; otherwise by the class and section names, only when no other class of the year
 * has that name (in doubt the letter stays).
 */
export function classSectionTextFor(sole: SoleSection[]): ClassSectionText {
    const ids = new Set(sole.map((item) => item.id));
    const names = new Set(sole.filter((item) => item.name_unique).map((item) => `${item.class_name}|${item.name}`));

    return (className, sectionName, options = {}) => {
        const empty = options.empty ?? '';
        const cls = (className ?? '').trim();
        const section = (sectionName ?? '').trim();
        if (section === '') {
            return cls === '' ? empty : cls;
        }
        if (cls === '') {
            return section;
        }
        const sole = options.sectionId !== undefined && options.sectionId !== null ? ids.has(options.sectionId) : names.has(`${cls}|${section}`);

        return sole ? cls : `${cls}${options.separator ?? ' '}${section}`;
    };
}

/** `classSectionTextFor` over the page's shared `soleSections`. */
export function useClassSectionText(): ClassSectionText {
    const sole = (usePage().props as { soleSections?: SoleSection[] }).soleSections;

    return useMemo(() => classSectionTextFor(sole ?? []), [sole]);
}

export function sisClassLabel(value: string): string {
    return SIS_CLASS_OPTIONS.find((item) => item.value === value)?.label ?? '';
}

export function sisClassSelectOptions(): Array<{ value: string; label: string }> {
    return SIS_CLASS_OPTIONS.map((item) => ({ value: item.value, label: item.label }));
}

export function sisSectionSelectOptions(): Array<{ value: string; label: string }> {
    return SIS_SECTION_OPTIONS.map((item) => ({ value: item.value, label: item.label }));
}

export function resolveSisClassId(classKey: string, classes: SisClassRef[]): number | null {
    const label = sisClassLabel(classKey);
    if (label === '') {
        return null;
    }

    // The class's name decides first («الثالث»), then a name containing it; codes only when no name matches. One pass
    // over name OR code picked a class whose *code* happened to be `CLS-3` — with a class per specialization, codes
    // follow the classes, not the grades (CLS-3 was «الأول» of الكهرباء), so «الثالث» turned back into «الأول».
    const byName =
        classes.find((item) => item.name.trim() === label)
        ?? classes.find((item) => item.name.includes(label))
        ?? classes.find(
            (item) =>
                item.code.trim() === classKey
                || item.code.trim().toUpperCase() === `G${classKey}`
                || item.code.trim().toUpperCase() === `CLS-${classKey}`,
        );
    if (byName !== undefined) {
        return byName.id;
    }

    const sorted = [...classes].sort((left, right) => {
        const leftGrade = left.grade_level_id ?? left.id;
        const rightGrade = right.grade_level_id ?? right.id;
        if (leftGrade !== rightGrade) {
            return leftGrade - rightGrade;
        }

        return left.id - right.id;
    });
    const index = Number(classKey) - 1;
    if (!Number.isFinite(index) || index < 0 || index >= SIS_CLASS_OPTIONS.length) {
        return null;
    }

    return sorted[index]?.id ?? null;
}

/**
 * For filters: every class of the year with the key's grade, across all branches and departments (2026-12-17 —
 * the school now has one «الثاني» per department; the server intersects these with the chosen branch/department).
 */
export function resolveSisClassIds(classKey: string, classes: SisClassRef[]): number[] {
    const label = sisClassLabel(classKey);
    if (label === '') {
        return [];
    }
    const ids = classes.filter((item) => item.name.trim() === label || item.name.includes(label)).map((item) => item.id);
    if (ids.length > 0) {
        return ids;
    }
    const single = resolveSisClassId(classKey, classes);

    return single === null ? [] : [single];
}

/**
 * For placing students: the one class of the key's grade in a department (each department has its own «الثاني»).
 * Without a department, or for classes the server sent without one, it falls back to `resolveSisClassId`.
 */
export function resolveSisClassIdInDepartment(
    classKey: string,
    classes: Array<SisClassRef & { department_id?: number | null }>,
    departmentId: number | null,
): number | null {
    if (departmentId === null) {
        return resolveSisClassId(classKey, classes);
    }
    const ids = resolveSisClassIds(classKey, classes);

    return classes.find((item) => ids.includes(item.id) && item.department_id === departmentId)?.id ?? null;
}

/** The filter key (1 / 2 / 3) of any class id — the reverse of `resolveSisClassIds`. */
export function sisClassFilterKey(classId: number, classes: SisClassRef[]): string {
    return SIS_CLASS_OPTIONS.find((option) => resolveSisClassIds(option.value, classes).includes(classId))?.value ?? '';
}

/** Map a persisted class row back to the shared UI key (1 / 2 / 3). */
export function resolveSisClassKey(
    classId: number | null | undefined,
    classes: SisClassRef[],
): string {
    if (classId === null || classId === undefined || classId <= 0) {
        return '';
    }

    // A class names its grade («الثالث»): its key comes from its own name, whatever other classes share it.
    const name = classes.find((item) => item.id === classId)?.name.trim();
    if (name) {
        const byLabel = SIS_CLASS_OPTIONS.find((option) => name === option.label) ?? SIS_CLASS_OPTIONS.find((option) => name.includes(option.label));
        if (byLabel !== undefined) {
            return byLabel.value;
        }
    }

    for (const option of SIS_CLASS_OPTIONS) {
        if (resolveSisClassId(option.value, classes) === classId) {
            return option.value;
        }
    }

    return '';
}

function sectionAliasMatch(section: SisSectionRef, uiCode: string): boolean {
    const code = uiCode.trim().toUpperCase();
    const aliases = SECTION_ALIASES[code] ?? [code];
    const sectionCode = section.code.trim().toUpperCase();
    const sectionName = section.name.trim();

    // Prefer explicit Latin markers in section codes: A, SEC-A, 2A, SEC-2A.
    if (
        sectionCode === code
        || sectionCode.endsWith(`-${code}`)
        || /(?:^|[^A-Z0-9])/.test(sectionCode.slice(0, -1)) && sectionCode.endsWith(code)
    ) {
        const latinTail = sectionCode.match(/[A-Z]$/)?.[0];
        if (latinTail === code) {
            return true;
        }
    }

    return aliases.some((alias) => {
        const normalized = alias.trim();
        if (normalized === '') {
            return false;
        }

        // Exact name/code only for short Arabic letters to avoid false positives.
        if (normalized.length <= 1) {
            return sectionName === normalized || sectionName === `شعبة ${normalized}`;
        }

        return sectionName === normalized || sectionCode === normalized.toUpperCase();
    });
}

export function resolveSisSectionId(
    sectionCode: string,
    classId: number,
    sections: SisSectionRef[],
): number | null {
    const code = sectionCode.trim().toUpperCase();
    if (code === '') {
        return null;
    }

    const forClass = sections.filter((section) => section.class_id === classId);
    const match = forClass.find((section) => sectionAliasMatch(section, code));

    return match?.id ?? null;
}

/** Map a persisted section row back to the shared UI code (A / B / C). */
export function resolveSisSectionCode(
    sectionId: number | null | undefined,
    sections: SisSectionRef[],
): string {
    if (sectionId === null || sectionId === undefined || sectionId <= 0) {
        return '';
    }

    const section = sections.find((item) => item.id === sectionId);
    if (section === undefined) {
        return '';
    }

    for (const option of SIS_SECTION_OPTIONS) {
        if (sectionAliasMatch(section, option.value)) {
            return option.value;
        }
    }

    return '';
}
