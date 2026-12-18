import {
    ArrowLeftRight,
    Award,
    BadgeCheck,
    Banknote,
    BookOpen,
    Briefcase,
    CalendarCheck,
    CalendarClock,
    CalendarDays,
    CalendarRange,
    ClipboardList,
    DoorOpen,
    FileBarChart,
    FileBadge,
    FolderOpen,
    GraduationCap,
    IdCard,
    HeartPulse,
    LayoutGrid,
    Link2,
    Library,
    ListChecks,
    MessagesSquare,
    Network,
    NotebookPen,
    School,
    ScrollText,
    UserPlus,
    UserRound,
    UserCog,
    Gavel,
    Inbox,
    Users,
    Workflow,
    Plane,
    type LucideIcon,
} from 'lucide-react';
import { t } from '@/i18n';
import { dashboard } from '@/routes';

export type SisModuleNavItem = {
    title: string;
    href: string;
    icon: LucideIcon;
    /** When true, shown in sidebar but not as a dashboard launcher tile. */
    sidebarOnly?: boolean;
    /** When true, excluded from sidebar sections (dashboard tile only). */
    dashboardOnly?: boolean;
    /** Name and icon only: the module's page was removed, so it is not a link (`href` is only its key). */
    disabled?: boolean;
    /** In the sidebar, not among the dashboard's module tiles. */
    noDashboardTile?: boolean;
};

export type SisNavSection = {
    id: string;
    titleAr: string;
    titleEn: string;
    items: SisModuleNavItem[];
};

type ModuleKey =
    | 'academicYears'
    | 'students'
    | 'guardians'
    | 'admission'
    | 'enrollments'
    | 'attendance'
    | 'holidays'
    | 'health'
    | 'teachers'
    | 'hr'
    | 'leave'
    | 'rooms'
    | 'timetable'
    | 'branches'
    | 'classesSections'
    | 'subjects'
    | 'curriculum'
    | 'exams'
    | 'grades'
    | 'results'
    | 'promotion'
    | 'transfers'
    | 'graduation'
    | 'certificates'
    | 'finance'
    | 'documents'
    | 'communication'
    | 'workflow'
    | 'reports'
    | 'users'
    | 'idCodes'
    | 'portals'
    | 'committee'
    | 'committeeInbox';

const MODULE_DEFS: Record<
    ModuleKey,
    { href: string; icon: LucideIcon; dashboardOnly?: boolean; noDashboardTile?: boolean; disabled?: boolean }
> = {
    // `disabled`: the page and its code were removed (owner's request, 2026-12-13) — name and icon only, no link.
    // «السنوات الدراسية» (owner's request, 2026-12-13): a sidebar button; the dashboard tiles stay as they are.
    academicYears: { href: '/organization/academic-years', icon: CalendarClock, noDashboardTile: true },
    students: { href: '/students/overview', icon: GraduationCap },
    guardians: { href: '/guardians', icon: UserRound, disabled: true },
    admission: { href: '/admission', icon: UserPlus },
    enrollments: { href: '/enrollments/overview', icon: ClipboardList },
    attendance: { href: '/attendance/overview', icon: CalendarCheck },
    holidays: { href: '/holidays', icon: CalendarDays },
    health: { href: '/health', icon: HeartPulse, disabled: true },
    teachers: { href: '/teachers/overview', icon: Users },
    hr: { href: '/hr', icon: Briefcase, disabled: true },
    leave: { href: '/leave/overview', icon: Plane },
    rooms: { href: '/organization/rooms/overview', icon: DoorOpen },
    timetable: { href: '/timetable', icon: CalendarRange },
    branches: { href: '/organization/branches', icon: Network },
    classesSections: { href: '/organization/classes-sections', icon: School },
    subjects: { href: '/curriculum', icon: Library },
    curriculum: { href: '/curriculum/curricula/overview', icon: BookOpen },
    exams: { href: '/exams', icon: NotebookPen },
    grades: { href: '/grades', icon: ListChecks, disabled: true },
    results: { href: '/results', icon: ScrollText },
    promotion: { href: '/promotion', icon: Award, disabled: true },
    transfers: { href: '/transfers', icon: ArrowLeftRight, disabled: true },
    graduation: { href: '/graduation', icon: BadgeCheck, disabled: true },
    certificates: { href: '/certificates', icon: FileBadge, disabled: true },
    finance: { href: '/finance', icon: Banknote, disabled: true },
    documents: { href: '/documents', icon: FolderOpen, disabled: true },
    communication: { href: '/communication', icon: MessagesSquare, disabled: true },
    workflow: { href: '/workflow', icon: Workflow, disabled: true },
    reports: { href: '/reports', icon: FileBarChart, disabled: true },
    users: { href: '/users', icon: UserCog },
    // «الأرقام التعريفية» (owner's request, 2026-12-13): a sidebar button; the dashboard tiles stay as they are.
    idCodes: { href: '/id-codes', icon: IdCard, noDashboardTile: true },
    // «البوابات الأكاديمية» (PD-038): the portal links of the students and teachers (no dashboard tile).
    portals: { href: '/portals', icon: Link2, noDashboardTile: true },
    committee: { href: '/committee', icon: Gavel },
    committeeInbox: { href: '/committee/inbox', icon: Inbox },
};

function moduleItem(key: ModuleKey): SisModuleNavItem {
    const i18n = t();
    const def = MODULE_DEFS[key];

    return {
        title: i18n.modules[key],
        href: def.href,
        icon: def.icon,
        dashboardOnly: def.dashboardOnly,
        noDashboardTile: def.noDashboardTile,
        disabled: def.disabled,
    };
}

/** Sidebar sections — SSOT for grouped navigation. */
export function getSisSidebarSections(): SisNavSection[] {
    return [
        {
            id: 'student-management',
            titleAr: 'إدارة الطلاب',
            titleEn: 'Student Management',
            items: [
                moduleItem('academicYears'),
                moduleItem('admission'),
                moduleItem('students'),
                moduleItem('enrollments'),
                moduleItem('branches'),
                moduleItem('classesSections'),
                moduleItem('subjects'),
                moduleItem('curriculum'),
                moduleItem('teachers'),
                moduleItem('rooms'),
                moduleItem('timetable'),
                moduleItem('attendance'),
                moduleItem('leave'),
            ],
        },
        {
            id: 'student-affairs',
            titleAr: 'شؤون الطلبة',
            titleEn: 'Student Affairs',
            items: [
                moduleItem('guardians'),
                moduleItem('health'),
                moduleItem('transfers'),
                moduleItem('communication'),
            ],
        },
        {
            id: 'examinations',
            titleAr: 'الامتحانات والتقييم',
            titleEn: 'Examinations',
            items: [
                moduleItem('exams'),
                moduleItem('grades'),
                moduleItem('results'),
                moduleItem('committee'),
                moduleItem('committeeInbox'),
            ],
        },
        {
            id: 'staff-faculty',
            titleAr: 'الكادر التدريسي',
            titleEn: 'Staff & Faculty',
            items: [
                moduleItem('hr'),
                moduleItem('promotion'),
                moduleItem('finance'),
            ],
        },
        {
            id: 'graduation',
            titleAr: 'التخرج والخريجون',
            titleEn: 'Graduation',
            items: [
                moduleItem('graduation'),
                moduleItem('certificates'),
            ],
        },
        {
            id: 'administration',
            titleAr: 'الشؤون الإدارية',
            titleEn: 'Administration',
            items: [
                moduleItem('documents'),
                moduleItem('reports'),
                moduleItem('workflow'),
                moduleItem('users'),
                moduleItem('idCodes'),
                moduleItem('portals'),
            ],
        },
    ];
}

/** Flat module map — preserves sidebar section order (SSOT). */
export function getSisModuleNavItems(): SisModuleNavItem[] {
    const i18n = t();
    const sectionItems = getSisSidebarSections().flatMap(
        (section) => section.items,
    );

    return [
        {
            title: i18n.modules.dashboard,
            href: dashboard.url(),
            icon: LayoutGrid,
            sidebarOnly: true,
        },
        ...sectionItems,
    ];
}
