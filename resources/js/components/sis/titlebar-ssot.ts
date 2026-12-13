/**
 * Titlebar SSOT — one chrome for every authenticated ops page.
 *
 * Chrome (always present in AppSidebarHeader):
 *   tabs · search · home · utilities · ribbon slot
 *
 * Page adapters (register from a child of AppLayout):
 *   useRegisterPageTitlebarSearch — filters / query for this page
 *   useRegisterPageRibbon         — tab command groups for this page
 *   useRegisterPageTitlebarHome   — module home href for detail views
 *
 * When a page does not register search, the titlebar still shows the field
 * with idle defaults (no commit side effects) so layout stays consistent.
 */

export const TITLEBAR_OPS_ACCENT_PREFIXES = [
    '/admission',
    '/students',
    '/enrollments',
    '/curriculum',
    '/organization',
    '/teachers',
    '/timetable',
    '/attendance',
    // «نظام الدرجات» (2026-12-04): the same coloured outline ribbon icons as «المعلمين».
    '/exams',
    // «المستخدمون والصلاحيات» و«اللجنة الامتحانية» (2026-12-09): laid out as «نظام الدرجات».
    '/users',
    '/committee',
    // «الأرقام التعريفية» (2026-12-13): the same ribbon icons as «السنوات الدراسية».
    '/id-codes',
] as const;

/**
 * The modules laid out as «نظام الدرجات» (2026-12-09): its ribbon look (groups apart), Word tabs and centred windows.
 */
export const GRADING_LAYOUT_PREFIXES = ['/exams', '/users', '/committee'] as const;

export function isGradingLayoutPath(path: string): boolean {
    const normalized = path.split('?')[0] ?? path;

    return GRADING_LAYOUT_PREFIXES.some((prefix) => normalized === prefix || normalized.startsWith(`${prefix}/`));
}

/** Colored outline ribbon icons (ops accent) for student-management surfaces. */
export function isTitlebarOpsAccentPath(path: string): boolean {
    const normalized = path.split('?')[0] ?? path;

    return TITLEBAR_OPS_ACCENT_PREFIXES.some(
        (prefix) => normalized === prefix || normalized.startsWith(`${prefix}/`),
    );
}
