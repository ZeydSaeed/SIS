import { usePage } from '@inertiajs/react';
import {
    Fragment,
    useEffect,
    useId,
    useLayoutEffect,
    useRef,
    useState,
    type ReactNode,
} from 'react';
import { createPortal } from 'react-dom';
import {
    ChevronDown,
    AlignCenter,
    AlignLeft,
    AlignRight,
    BarChart3,
    Bold,
    BookMarked,
    BookOpen,
    Briefcase,
    Building2,
    GitBranch,
    Landmark,
    LayoutGrid,
    Filter,
    CalendarCheck,
    CalendarDays,
    CalendarRange,
    ClipboardList,
    ClipboardPaste,
    Copy,
    Database,
    DoorOpen,
    FileBadge,
    FileBarChart,
    FileDown,
    FilePlus,
    FileText,
    FlaskConical,
    FolderOpen,
    GraduationCap,
    Hammer,
    Headphones,
    Info,
    Italic,
    Layers,
    LifeBuoy,
    ListChecks,
    ListTodo,
    MessagesSquare,
    NotebookPen,
    Package,
    Palette,
    PieChart,
    Pin,
    PinOff,
    Printer,
    RefreshCw,
    Replace,
    Save,
    Scissors,
    Settings,
    Smartphone,
    StickyNote,
    Underline,
    UserPlus,
    UserRound,
    Users,
    Wand2,
    Wrench,
    X,
    type LucideIcon,
} from 'lucide-react';
import {
    usePageRibbonGroups,
    usePageRibbonPinned,
    useSetPageRibbonPinned,
} from '@/components/sis/page-ribbon-context';
import { isGradingLayoutPath, isTitlebarOpsAccentPath } from '@/components/sis/titlebar-ssot';
import {
    usePageAlignment,
    type PageAlignment,
} from '@/hooks/use-page-alignment';
import { preservePageClipboardSelection } from '@/hooks/use-page-clipboard';
import {
    usePageTextStyle,
    type PageTextStyleFlag,
} from '@/hooks/use-page-text-style';
import {
    APPROVED_PAGE_FONTS,
    PAGE_FONT_SIZES,
    PAGE_TYPOGRAPHY_DEFAULT,
    usePageTypography,
} from '@/hooks/use-page-typography';
import type { RibbonTab } from '@/components/sis/chrome-tabs';
import { t } from '@/i18n';

export type { RibbonTab };

export type FileRibbonActionId =
    | 'new'
    | 'open'
    | 'save'
    | 'saveAs'
    | 'savePdf'
    | 'info'
    | 'print'
    | 'close'
    | 'account'
    | 'options';

export type HomeRibbonActionId =
    | 'copy'
    | 'cut'
    | 'paste'
    | 'alignStart'
    | 'alignCenter'
    | 'alignEnd'
    | 'bold'
    | 'italic'
    | 'underline'
    | 'findReplace';

export type AddRibbonActionId =
    | 'directoratesSchools'
    | 'academicYears'
    | 'addStudent'
    | 'addTeacher'
    | 'addHoliday'
    | 'addCurriculum'
    | 'addGrades'
    | 'addDocument'
    | 'addAttendance'
    | 'addGuardian'
    | 'addExam'
    | 'addTimetable'
    | 'branchesDepartments'
    | 'classesSections'
    | 'roomsCatalogue'
    | 'importCenter'
    | 'addSubject';

export type SettingsRibbonActionId =
    | 'settingsAppearance'
    | 'settingsTimetable'
    | 'settingsAccount'
    | 'settingsNotes'
    | 'settingsDefinitions'
    | 'settingsPractical'
    | 'settingsLabs'
    | 'settingsReports'
    | 'settingsScheduling'
    | 'settingsDocuments'
    | 'settingsTasks'
    | 'settingsStats';

export type ListsRibbonActionId =
    | 'listStudents'
    | 'listCommunications'
    | 'listSchools'
    | 'listDepartments'
    | 'listSections'
    | 'listWorkshops'
    | 'listEmployees'
    | 'listTeachers'
    | 'listEquipment'
    | 'listGuardians';

export type ToolsRibbonActionId =
    | 'toolsCertificates'
    | 'toolsDbMaintenance'
    | 'toolsMobileSync'
    | 'toolsEvaluations'
    | 'toolsInstallWizard'
    | 'toolsStudentRequirements'
    | 'toolsTeacherRequirements';

export type ReportsRibbonActionId = 'reportsStandard' | 'reportsCharts';

export type HelpRibbonActionId =
    | 'helpLiveSupport'
    | 'helpDocsSupport'
    | 'helpUpdate';

export type RibbonActionId =
    | FileRibbonActionId
    | HomeRibbonActionId
    | AddRibbonActionId
    | SettingsRibbonActionId
    | ListsRibbonActionId
    | ToolsRibbonActionId
    | ReportsRibbonActionId
    | HelpRibbonActionId;

type RibbonItem = {
    id: string;
    label: string;
    icon: LucideIcon;
    disabled?: boolean;
    pressed?: boolean;
    title?: string;
    count?: number;
    tone?: 'edit' | 'save' | 'delete';
    /**
     * Outline colour by meaning: authority (المديرية), education (المدرسة), growth (الفروع والاختصاصات);
     * by state (page commands): ok, warning, danger, active (working — spins).
     */
    iconTone?:
        | 'authority'
        | 'education'
        | 'growth'
        | 'ok'
        | 'warning'
        | 'danger'
        | 'active'
        | 'sky'
        | 'amber'
        | 'rose'
        | 'forest'
        | 'steel';
    onSelect?: () => void;
};

/** Outline colours for commands that do not name one (governed palette tones, stable per command id). */
const AUTO_ICON_TONES = [
    'authority',
    'education',
    'growth',
    'sky',
    'amber',
    'rose',
    'forest',
    'steel',
] as const;

export function autoIconTone(id: string): (typeof AUTO_ICON_TONES)[number] {
    let hash = 0;
    for (let i = 0; i < id.length; i++) {
        hash = (hash * 31 + id.charCodeAt(i)) >>> 0;
    }

    return AUTO_ICON_TONES[hash % AUTO_ICON_TONES.length];
}

type RibbonGroup = {
    id: string;
    label: string;
    items?: RibbonItem[];
    custom?: ReactNode;
    folded?: boolean;
    center?: boolean;
};

const FILE_RIBBON_GROUPS: RibbonGroup[] = [
    // «طباعة البيانات» first, as on «النتائج» (owner's request, 2026-12-15): the page's data as shown, on every page.
    {
        id: 'print',
        label: 'طباعة',
        items: [
            {
                id: 'print',
                label: 'طباعة البيانات',
                icon: Printer,
                iconTone: 'steel',
                title: 'تطبع بيانات الصفحة كما هي معروضة: الأعمدة الظاهرة فقط، كل الصفوف بالترتيب المعروض، تحت العنوان والتصفية المختارة.',
            },
        ],
    },
    {
        id: 'create',
        label: 'إنشاء',
        items: [
            { id: 'new', label: 'جديد', icon: FilePlus },
            { id: 'open', label: 'فتح', icon: FolderOpen },
        ],
    },
    {
        id: 'persist',
        label: 'حفظ',
        items: [
            { id: 'save', label: 'حفظ', icon: Save },
            { id: 'saveAs', label: 'حفظ باسم', icon: Save },
            { id: 'savePdf', label: 'حفظ كـ PDF', icon: FileDown },
        ],
    },
    {
        id: 'info',
        label: 'معلومات',
        items: [{ id: 'info', label: 'معلومات', icon: Info }],
    },
    {
        id: 'account',
        label: 'الحساب',
        items: [
            { id: 'account', label: 'الحساب', icon: UserRound },
            { id: 'options', label: 'خيارات', icon: Settings },
        ],
    },
    {
        id: 'close',
        label: 'إغلاق',
        items: [{ id: 'close', label: 'اغلاق', icon: X }],
    },
];

const ADD_RIBBON_GROUPS: RibbonGroup[] = [
    {
        id: 'people',
        label: 'أشخاص',
        items: [
            { id: 'addStudent', label: 'طالب', icon: GraduationCap },
            { id: 'addTeacher', label: 'مدرس', icon: Users },
            { id: 'addGuardian', label: 'ولي امر طالب', icon: UserPlus },
        ],
    },
    // Max three commands per group so each stays on one row (a group wraps past 20rem).
    // Order follows the school hierarchy: المديرية ← المدرسة ← الفرع/الاختصاص ← الصف/الشعبة.
    {
        id: 'school',
        label: 'الهيكل التنظيمي',
        items: [
            {
                id: 'directoratesSchools',
                label: 'المديريات والمدارس',
                icon: Landmark,
                iconTone: 'authority',
            },
            {
                id: 'branchesDepartments',
                label: 'الفروع والاختصاصات',
                icon: GitBranch,
                iconTone: 'growth',
            },
            {
                id: 'classesSections',
                label: 'الصف والشعب',
                icon: LayoutGrid,
                iconTone: 'education',
            },
        ],
    },
    {
        id: 'school-data',
        label: 'المرافق والبيانات',
        items: [
            {
                id: 'academicYears',
                label: 'السنوات الدراسية',
                icon: CalendarDays,
                iconTone: 'authority',
            },
            {
                id: 'roomsCatalogue',
                label: 'الغرف الدراسية',
                icon: DoorOpen,
                iconTone: 'steel',
            },
            {
                id: 'importCenter',
                label: 'استيراد Excel',
                icon: FileDown,
                iconTone: 'forest',
            },
        ],
    },
    {
        id: 'academic',
        label: 'أكاديمي',
        items: [
            { id: 'addSubject', label: 'مادة دراسية', icon: BookMarked },
            { id: 'addCurriculum', label: 'منهج', icon: BookOpen },
            { id: 'addTimetable', label: 'جدول دراسي', icon: CalendarRange },
            { id: 'addExam', label: 'امتحان', icon: NotebookPen },
            { id: 'addGrades', label: 'درجات', icon: ListChecks },
        ],
    },
    {
        id: 'ops',
        label: 'تشغيل',
        items: [
            { id: 'addAttendance', label: 'حضور', icon: CalendarCheck },
            { id: 'addHoliday', label: 'اجازة', icon: CalendarDays },
            { id: 'addDocument', label: 'مستند', icon: FolderOpen },
        ],
    },
];

const SETTINGS_RIBBON_GROUPS: RibbonGroup[] = [
    {
        id: 'profile',
        label: 'الحساب',
        items: [
            { id: 'settingsAppearance', label: 'المظهر', icon: Palette },
            { id: 'settingsAccount', label: 'الحساب', icon: UserRound },
        ],
    },
    {
        id: 'schedule',
        label: 'الجدولة',
        items: [
            {
                id: 'settingsTimetable',
                label: 'الجدول الدراسي',
                icon: CalendarRange,
            },
            { id: 'settingsScheduling', label: 'الجدولة', icon: ClipboardList },
        ],
    },
    {
        id: 'content',
        label: 'المحتوى',
        items: [
            { id: 'settingsNotes', label: 'الملاحظات', icon: StickyNote },
            { id: 'settingsDefinitions', label: 'التعريفات', icon: BookOpen },
            { id: 'settingsDocuments', label: 'المستندات', icon: FolderOpen },
        ],
    },
    {
        id: 'operations',
        label: 'العملي',
        items: [
            { id: 'settingsPractical', label: 'العملي', icon: Wrench },
            { id: 'settingsLabs', label: 'المختبرات', icon: FlaskConical },
            { id: 'settingsTasks', label: 'المهام', icon: ListTodo },
        ],
    },
    {
        id: 'analytics',
        label: 'التقارير',
        items: [
            { id: 'settingsReports', label: 'التقارير', icon: FileBarChart },
            { id: 'settingsStats', label: 'الاحصائيات', icon: BarChart3 },
        ],
    },
];

const LISTS_RIBBON_GROUPS: RibbonGroup[] = [
    {
        id: 'people',
        label: 'الأشخاص',
        items: [
            { id: 'listStudents', label: 'الطلاب', icon: GraduationCap },
            { id: 'listTeachers', label: 'المعلمون', icon: Users },
            { id: 'listEmployees', label: 'الموظفون', icon: Briefcase },
            { id: 'listGuardians', label: 'اولياء الامور', icon: UserRound },
        ],
    },
    {
        id: 'org',
        label: 'الهيكل',
        items: [
            { id: 'listSchools', label: 'المدارس', icon: Building2 },
            { id: 'listDepartments', label: 'الاقسام', icon: Layers },
            { id: 'listSections', label: 'الشعب', icon: ClipboardList },
        ],
    },
    {
        id: 'facilities',
        label: 'المرافق',
        items: [
            { id: 'listWorkshops', label: 'الورش', icon: Hammer },
            { id: 'listEquipment', label: 'التجهيزات', icon: Package },
            {
                id: 'listCommunications',
                label: 'الاتصالات',
                icon: MessagesSquare,
            },
        ],
    },
];

const TOOLS_RIBBON_GROUPS: RibbonGroup[] = [
    {
        id: 'documents',
        label: 'الشهادات',
        items: [
            { id: 'toolsCertificates', label: 'الشهادات', icon: FileBadge },
        ],
    },
    {
        id: 'system',
        label: 'النظام',
        items: [
            {
                id: 'toolsDbMaintenance',
                label: 'صيانة قاعدة البيانات',
                icon: Database,
            },
            {
                id: 'toolsMobileSync',
                label: 'تزامن الموبايل',
                icon: Smartphone,
            },
            { id: 'toolsInstallWizard', label: 'معالج التنصيب', icon: Wand2 },
        ],
    },
    {
        id: 'requirements',
        label: 'المتطلبات',
        items: [
            { id: 'toolsEvaluations', label: 'التقييمات', icon: ListChecks },
            {
                id: 'toolsStudentRequirements',
                label: 'متطلبات الطلاب',
                icon: GraduationCap,
            },
            {
                id: 'toolsTeacherRequirements',
                label: 'متطلبات المعلمون',
                icon: Users,
            },
        ],
    },
];

const REPORTS_RIBBON_GROUPS: RibbonGroup[] = [
    {
        id: 'reports',
        label: 'التقارير',
        items: [
            { id: 'reportsStandard', label: 'القياسي', icon: FileText },
            { id: 'reportsCharts', label: 'الرسومات', icon: PieChart },
        ],
    },
];

const HELP_RIBBON_GROUPS: RibbonGroup[] = [
    {
        id: 'support',
        label: 'الدعم',
        items: [
            { id: 'helpLiveSupport', label: 'الدعم المباشر', icon: Headphones },
            { id: 'helpDocsSupport', label: 'دعم المستندات', icon: LifeBuoy },
            { id: 'helpUpdate', label: 'تحديث', icon: RefreshCw },
        ],
    },
];

function FontControls() {
    const fontId = useId();
    const sizeId = useId();
    const defaultLabel = t().common.fontDefault;
    const {
        fontFamily,
        fontSize,
        setFontFamily,
        setFontSize,
        resetTypography,
    } = usePageTypography();

    return (
        <div className="sis-ribbon__font-controls">
            <label className="sis-ribbon__field" htmlFor={fontId}>
                <span className="sis-ribbon__field-label">نوع الخط</span>
                <select
                    id={fontId}
                    className="sis-ribbon__select"
                    value={fontFamily}
                    onChange={(event) => {
                        const value = event.target.value;
                        event.currentTarget.blur();

                        if (value === PAGE_TYPOGRAPHY_DEFAULT) {
                            resetTypography();
                            return;
                        }

                        setFontFamily(
                            value as (typeof APPROVED_PAGE_FONTS)[number],
                        );
                    }}
                >
                    {APPROVED_PAGE_FONTS.map((name) => (
                        <option
                            key={name}
                            value={name}
                            style={{ fontFamily: name }}
                        >
                            {name}
                        </option>
                    ))}
                    <option value={PAGE_TYPOGRAPHY_DEFAULT}>
                        {defaultLabel}
                    </option>
                </select>
            </label>
            <label className="sis-ribbon__field" htmlFor={sizeId}>
                <span className="sis-ribbon__field-label">حجم الخط</span>
                <select
                    id={sizeId}
                    className="sis-ribbon__select sis-ribbon__select--size"
                    value={fontSize}
                    onChange={(event) => {
                        const value = event.target.value;
                        event.currentTarget.blur();

                        if (value === PAGE_TYPOGRAPHY_DEFAULT) {
                            setFontSize(PAGE_TYPOGRAPHY_DEFAULT);
                            return;
                        }

                        setFontSize(value as (typeof PAGE_FONT_SIZES)[number]);
                    }}
                >
                    {PAGE_FONT_SIZES.map((value) => (
                        <option key={value} value={value}>
                            {value}
                        </option>
                    ))}
                    <option value={PAGE_TYPOGRAPHY_DEFAULT}>
                        {defaultLabel}
                    </option>
                </select>
            </label>
        </div>
    );
}

const ALIGN_ACTIONS: {
    id: PageAlignment;
    action: 'alignStart' | 'alignCenter' | 'alignEnd';
    label: string;
    icon: LucideIcon;
}[] = [
    { id: 'start', action: 'alignStart', label: 'بداية', icon: AlignRight },
    { id: 'center', action: 'alignCenter', label: 'توسيط', icon: AlignCenter },
    { id: 'end', action: 'alignEnd', label: 'نهاية', icon: AlignLeft },
];

function AlignControls() {
    const { alignment, applyAlignment } = usePageAlignment();

    return (
        <>
            {ALIGN_ACTIONS.map((item) => {
                const Icon = item.icon;
                const pressed = alignment === item.id;

                return (
                    <button
                        key={item.action}
                        type="button"
                        data-item-id={item.action}
                        className="sis-ribbon__item"
                        aria-label={item.label}
                        aria-pressed={pressed}
                        onMouseDown={(event) => {
                            event.preventDefault();
                        }}
                        onClick={() => {
                            applyAlignment(item.id);
                        }}
                    >
                        <Icon className="sis-ribbon__icon" aria-hidden />
                        <span className="sis-ribbon__label">{item.label}</span>
                    </button>
                );
            })}
        </>
    );
}

const STYLE_ACTIONS: {
    id: PageTextStyleFlag;
    label: string;
    icon: LucideIcon;
}[] = [
    { id: 'bold', label: 'بولد', icon: Bold },
    { id: 'italic', label: 'ايتالك', icon: Italic },
    { id: 'underline', label: 'اندر لاين', icon: Underline },
];

function StyleControls() {
    const { bold, italic, underline, toggleStyle } = usePageTextStyle();
    const pressed: Record<PageTextStyleFlag, boolean> = {
        bold,
        italic,
        underline,
    };

    return (
        <>
            {STYLE_ACTIONS.map((item) => {
                const Icon = item.icon;

                return (
                    <button
                        key={item.id}
                        type="button"
                        data-item-id={item.id}
                        className="sis-ribbon__item"
                        aria-label={item.label}
                        aria-pressed={pressed[item.id]}
                        onMouseDown={(event) => {
                            event.preventDefault();
                        }}
                        onClick={() => {
                            toggleStyle(item.id);
                        }}
                    >
                        <Icon className="sis-ribbon__icon" aria-hidden />
                        <span className="sis-ribbon__label">{item.label}</span>
                    </button>
                );
            })}
        </>
    );
}

function buildHomeGroups(): RibbonGroup[] {
    return [
        {
            id: 'clipboard',
            label: 'الحافظة',
            items: [
                { id: 'paste', label: 'لصق', icon: ClipboardPaste },
                { id: 'cut', label: 'قص', icon: Scissors },
                { id: 'copy', label: 'نسخ', icon: Copy },
            ],
        },
        {
            id: 'font',
            label: 'الخط',
            custom: <FontControls />,
        },
        {
            id: 'align',
            label: 'المحاذاة',
            custom: <AlignControls />,
        },
        {
            id: 'style',
            label: 'النمط',
            custom: <StyleControls />,
        },
    ];
}

const EDIT_RIBBON_GROUPS: RibbonGroup[] = [];

type TitleBarRibbonProps = {
    tab: RibbonTab;
    onAction?: (id: RibbonActionId) => void;
    onCollapse?: () => void;
};

export function TitleBarRibbon({
    tab,
    onAction,
    onCollapse,
}: TitleBarRibbonProps) {
    const tabGroups = usePageRibbonGroups(tab);
    const pinned = usePageRibbonPinned();
    const setPinned = useSetPageRibbonPinned();
    const { url } = usePage();
    const path = url.split('?')[0] ?? url;
    const isOpsAccentPage = isTitlebarOpsAccentPath(path);
    // «الجدول الدراسي»: no «النمط» group, so the home strip fits without a horizontal scroll.
    const isTimetablePage =
        path === '/timetable' || path.startsWith('/timetable/');
    // «الغرف الدراسية»: the same coloured command icons as the timetable page.
    const isRoomsPage = path === '/organization/rooms';
    // «الحضور»: the same coloured command icons and ribbon look as «الغرف الدراسية».
    const isAttendancePage =
        path === '/attendance' || path.startsWith('/attendance/');
    // «نظام الدرجات» (/exams, owner's request 2026-12-04): the «المعلمين» ribbon look — separators between groups.
    const isTeachersPage =
        path === '/teachers' || path.startsWith('/teachers/') || isGradingLayoutPath(path);
    // «النتائج» pages take the «المناهج» ribbon surface (owner's request, 2026-11-28): styling only.
    const isResultsPage = path === '/results' || path.startsWith('/results/');
    // «السنوات الدراسية» (owner's request, 2026-12-13): every group of the «تحرير» tab on one line, as «النتائج».
    const isAcademicYearsPage = path === '/organization/academic-years' || path.startsWith('/organization/academic-years/');
    // Pages may own any chrome tab via registration (SSOT). home/edit/add merge with
    // static chrome; lists/tools/reports are replaced when the page registers them.
    const pageOwnsContentTab =
        tabGroups.length > 0 &&
        (tab === 'lists' || tab === 'tools' || tab === 'reports');
    // «الملف» takes a page's own groups too (e.g. «نتيجة الطالب»: طباعة النتيجة، تحميل النتيجة), before the static ones.
    const pageGroups =
        tab === 'home' || tab === 'edit' || tab === 'add' || tab === 'file' || pageOwnsContentTab
            ? tabGroups
            : [];
    const staticGroups = pageOwnsContentTab
        ? []
        : tab === 'file'
          ? // A page with its own «الملف» commands prints its own way (e.g. «طباعة النتيجة»): no generic «طباعة» box.
            pageGroups.length > 0
              ? FILE_RIBBON_GROUPS.filter((group) => group.id !== 'print')
              : FILE_RIBBON_GROUPS
          : tab === 'edit'
            ? EDIT_RIBBON_GROUPS
            : tab === 'add'
              ? ADD_RIBBON_GROUPS
              : tab === 'settings'
                ? SETTINGS_RIBBON_GROUPS
                : tab === 'lists'
                  ? LISTS_RIBBON_GROUPS
                  : tab === 'tools'
                    ? TOOLS_RIBBON_GROUPS
                    : tab === 'reports'
                      ? REPORTS_RIBBON_GROUPS
                      : tab === 'help'
                        ? HELP_RIBBON_GROUPS
                        : buildHomeGroups().filter(
                              (group) =>
                                  !(isTimetablePage && group.id === 'style'),
                          );
    const listed: RibbonGroup[] = [
        ...pageGroups.map((group): RibbonGroup => ({
            id: group.id,
            label: group.label,
            custom: group.custom,
            folded: group.folded,
            center: group.center,
            items: group.custom
                ? undefined
                : group.commands.map((command) => ({
                      id: command.id,
                      label: command.label,
                      icon: command.icon,
                      disabled: command.disabled,
                      pressed: command.pressed,
                      title: command.title,
                      count: command.count,
                      tone: command.tone,
                      iconTone: command.iconTone,
                      onSelect: command.onSelect,
                  })),
        })),
        ...staticGroups,
    ];
    // A group marked `center` sits in the middle of the tab's groups (owner's request, 2026-12-18: «الترويسة»).
    const centered = listed.filter((group) => group.center);
    const others = listed.filter((group) => !group.center);
    const middle = Math.ceil(others.length / 2);
    const groups: RibbonGroup[] = centered.length === 0 ? listed : [...others.slice(0, middle), ...centered, ...others.slice(middle)];
    const isEnrollmentsRibbon = groups.some((group) =>
        group.id.startsWith('enrollment-'),
    );
    // Organization pages (المديريات والمدارس / الفروع والاختصاصات) and «متابعة طلبات التقديم» share the students
    // edit ribbon look.
    const isStudentsRibbon = groups.some(
        (group) =>
            group.id.startsWith('student-') ||
            group.id.startsWith('follow-up-') ||
            group.id.startsWith('org-') ||
            group.id.startsWith('rooms-') ||
            group.id.startsWith('attendance-'),
    );
    const isCurriculumRibbon = groups.some((group) =>
        group.id.startsWith('curriculum-'),
    );
    const isCurriculumPage =
        path === '/curriculum' || path.startsWith('/curriculum/');
    const isEnrollmentsPage =
        path === '/enrollments' || path.startsWith('/enrollments/');
    const isFollowUpPage =
        path === '/admission/follow-up' ||
        path.startsWith('/admission/follow-up/');
    const isStudentsPage =
        path === '/students' ||
        path.startsWith('/students/') ||
        path.startsWith('/organization/') ||
        isFollowUpPage;
    const isAdmissionPage =
        (path === '/admission' || path.startsWith('/admission/')) &&
        !isFollowUpPage;
    const isAdmissionRibbon = groups.some(
        (group) =>
            group.id.startsWith('admission-') || group.id === 'page-actions',
    );

    const i18n = t();
    const ariaLabel = `شريط ${i18n.chrome.tabs[tab]}`;

    // «الجدول الدراسي» and «الحضور»: a group that does not fit the window folds into one button that opens its
    // commands (طي / إظهار); the other pages keep every group in the strip and scroll it sideways.
    // «النتائج» too (owner's request, 2026-11-28): every icon shows; a group that does not fit folds (طي / إظهار).
    const accordion = isTimetablePage || isAttendancePage || isResultsPage || isAcademicYearsPage;
    const bodyRef = useRef<HTMLDivElement | null>(null);
    const [collapsedCount, setCollapsedCount] = useState(0);
    // Groups stay unfolded: a strip wider than the window first tightens its spacing (before it ever scrolls).
    const [tight, setTight] = useState(false);
    const [flyout, setFlyout] = useState<{
        id: string;
        top: number;
        center: number;
    } | null>(null);
    const flyoutRef = useRef<HTMLDivElement | null>(null);
    const groupsKey = `${tab}|${groups.map((group) => `${group.id}:${group.items?.length ?? 'c'}`).join('|')}`;

    useLayoutEffect(() => {
        setCollapsedCount(0);
        setTight(false);
        setFlyout(null);
    }, [groupsKey]);

    useLayoutEffect(() => {
        const body = bodyRef.current;
        if (
            !tight &&
            body !== null &&
            body.scrollWidth > body.clientWidth + 1
        ) {
            setTight(true);
        }
    });

    // Fold one more group while anything still overflows (the strip, or a group squeezed below its content).
    useLayoutEffect(() => {
        const body = bodyRef.current;
        if (!accordion || body === null || collapsedCount >= groups.length) {
            return;
        }
        const clipped =
            body.scrollWidth > body.clientWidth + 1 ||
            Array.from(
                // A folded group's own button never counts: folding more would not help it.
                body.querySelectorAll<HTMLElement>(
                    '.sis-ribbon__group:not(.sis-ribbon__group--collapsed) .sis-ribbon__items',
                ),
            ).some((items) => items.scrollWidth > items.clientWidth + 1);
        if (clipped) {
            setCollapsedCount((count) => count + 1);
        }
    });

    // A wider window may fit folded groups again: start over on every width change.
    useEffect(() => {
        const body = bodyRef.current;
        if (body === null || typeof ResizeObserver === 'undefined') {
            return;
        }
        let width = body.clientWidth;
        const observer = new ResizeObserver(() => {
            if (Math.abs(body.clientWidth - width) > 1) {
                width = body.clientWidth;
                setCollapsedCount(0);
                setTight(false);
                setFlyout(null);
            }
        });
        observer.observe(body);

        return () => observer.disconnect();
    }, []);

    // The flyout is centred under its accordion button and kept fully inside the window (never cut at an edge).
    useLayoutEffect(() => {
        const panel = flyoutRef.current;
        if (flyout === null || panel === null) {
            return;
        }
        const width = panel.getBoundingClientRect().width;
        const left = Math.min(
            Math.max(8, flyout.center - width / 2),
            Math.max(8, window.innerWidth - width - 8),
        );
        panel.style.left = `${Math.round(left)}px`;
        panel.style.visibility = 'visible';
    }, [flyout]);

    useEffect(() => {
        if (flyout === null) {
            return;
        }
        const close = (event: PointerEvent) => {
            const target = event.target as Element | null;
            if (
                target !== null &&
                (flyoutRef.current?.contains(target) ||
                    target.closest(`[data-ribbon-accordion="${flyout.id}"]`) ||
                    target.closest(
                        '[data-sis-list-select-portal], [data-radix-popper-content-wrapper]',
                    ))
            ) {
                return;
            }
            setFlyout(null);
        };
        const escape = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setFlyout(null);
            }
        };
        document.addEventListener('pointerdown', close, true);
        document.addEventListener('keydown', escape);

        return () => {
            document.removeEventListener('pointerdown', close, true);
            document.removeEventListener('keydown', escape);
        };
    }, [flyout]);

    const firstCollapsed = accordion
        ? groups.length - collapsedCount
        : groups.length;
    const groupClassName = (group: RibbonGroup): string =>
        group.id.includes('filter')
            ? 'sis-ribbon__group sis-ribbon__group--filters'
            : group.id.includes('progress')
              ? 'sis-ribbon__group sis-ribbon__group--progress'
              : 'sis-ribbon__group sis-ribbon__group--commands';
    const ribbonModifiers = [
        isEnrollmentsRibbon ? 'sis-ribbon--enrollments-edit' : '',
        isStudentsRibbon ? 'sis-ribbon--students-edit' : '',
        isCurriculumRibbon ? 'sis-ribbon--curriculum-edit' : '',
        isCurriculumPage || isResultsPage ? 'sis-ribbon--curriculum-page' : '',
        isResultsPage ? 'sis-ribbon--results-page' : '',
        isAcademicYearsPage ? 'sis-ribbon--one-line' : '',
        isEnrollmentsPage ? 'sis-ribbon--enrollments-page' : '',
        isStudentsPage ? 'sis-ribbon--students-page' : '',
        isAdmissionPage ? 'sis-ribbon--admission-page' : '',
        isOpsAccentPage ? 'sis-ribbon--ops-accent' : '',
        isTimetablePage ? 'sis-ribbon--timetable-page' : '',
        tab === 'add' ? 'sis-ribbon--tab-add' : '',
        isTeachersPage ? 'sis-ribbon--teachers-page' : '',
        isRoomsPage || isAttendancePage
            ? 'sis-ribbon--coloured-icons'
            : '',
    ].filter(Boolean);

    const renderItem = (
        item: RibbonItem,
        afterSelect?: () => void,
    ): ReactNode => {
        const Icon = item.icon;
        const iconTone = item.iconTone ?? autoIconTone(item.id);
        const isClipboard =
            item.id === 'copy' || item.id === 'cut' || item.id === 'paste';
        const isSelectionCancel =
            item.id === 'cancel-admission-selection' ||
            item.id === 'cancel-student-selection' ||
            item.id === 'cancel-enrollment-selection';

        return (
            <button
                key={item.id}
                type="button"
                data-item-id={item.id}
                className={
                    item.tone
                        ? `sis-ribbon__item sis-ribbon__item--${item.tone}`
                        : 'sis-ribbon__item'
                }
                disabled={item.disabled}
                aria-label={item.title ?? item.label}
                title={item.title ?? item.label}
                aria-pressed={
                    item.pressed === undefined ? undefined : item.pressed
                }
                onMouseDown={(event) => {
                    if (isClipboard || isSelectionCancel) {
                        event.preventDefault();
                        if (isClipboard) {
                            preservePageClipboardSelection();
                        }
                    }
                }}
                onPointerDown={(event) => {
                    if (isClipboard) {
                        event.preventDefault();
                        preservePageClipboardSelection();
                    }
                }}
                onClick={() => {
                    afterSelect?.();
                    if (item.onSelect) {
                        item.onSelect();

                        return;
                    }

                    onAction?.(item.id as RibbonActionId);
                }}
            >
                {item.count !== undefined ? (
                    <span className="sis-ribbon__count" dir="ltr">
                        {item.count}
                    </span>
                ) : null}
                <Icon
                    className={`sis-ribbon__icon sis-ribbon__icon--tone-${iconTone}`}
                    aria-hidden
                />
                <span className="sis-ribbon__label">{item.label}</span>
            </button>
        );
    };

    const renderItems = (
        group: RibbonGroup,
        afterSelect?: () => void,
    ): ReactNode =>
        group.custom
            ? group.custom
            : group.items?.map((item) => renderItem(item, afterSelect));

    const flyoutGroup =
        flyout === null
            ? null
            : (groups.find((group) => group.id === flyout.id) ?? null);

    return (
        <div
            className={[
                'sis-ribbon',
                'sis-ribbon--fit',
                tight ? 'sis-ribbon--tight' : '',
                isEnrollmentsRibbon ? 'sis-ribbon--enrollments-edit' : '',
                isStudentsRibbon ? 'sis-ribbon--students-edit' : '',
                isCurriculumRibbon ? 'sis-ribbon--curriculum-edit' : '',
                isCurriculumPage || isResultsPage ? 'sis-ribbon--curriculum-page' : '',
                isResultsPage ? 'sis-ribbon--results-page' : '',
        isAcademicYearsPage ? 'sis-ribbon--one-line' : '',
                isEnrollmentsPage ? 'sis-ribbon--enrollments-page' : '',
                isStudentsPage ? 'sis-ribbon--students-page' : '',
                isAdmissionPage ? 'sis-ribbon--admission-page' : '',
                isAdmissionRibbon ? 'sis-ribbon--admission' : '',
                isOpsAccentPage ? 'sis-ribbon--ops-accent' : '',
                isTimetablePage ? 'sis-ribbon--timetable-page' : '',
                tab === 'add' ? 'sis-ribbon--tab-add' : '',
                isTeachersPage ? 'sis-ribbon--teachers-page' : '',
                isRoomsPage || isAttendancePage
                    ? 'sis-ribbon--coloured-icons'
                    : '',
            ]
                .filter(Boolean)
                .join(' ')}
            role="region"
            aria-label={ariaLabel}
            dir="rtl"
        >
            <div className="sis-ribbon__body" ref={bodyRef}>
                {groups.map((group, index) => (
                    <Fragment key={group.id}>
                        {index > 0 ? (
                            <div
                                className="sis-ribbon__separator"
                                aria-hidden
                            />
                        ) : null}
                        {index >= firstCollapsed || group.folded ? (
                            <div
                                className="sis-ribbon__group sis-ribbon__group--collapsed"
                                data-group-id={group.id}
                            >
                                <div className="sis-ribbon__items">
                                    <button
                                        type="button"
                                        className="sis-ribbon__item sis-ribbon__accordion"
                                        data-ribbon-accordion={group.id}
                                        aria-expanded={flyout?.id === group.id}
                                        aria-haspopup="true"
                                        title={group.label}
                                        onClick={(event) => {
                                            if (flyout?.id === group.id) {
                                                setFlyout(null);

                                                return;
                                            }
                                            const rect =
                                                event.currentTarget.getBoundingClientRect();
                                            setFlyout({
                                                id: group.id,
                                                top: rect.bottom + 4,
                                                center:
                                                    rect.left + rect.width / 2,
                                            });
                                        }}
                                    >
                                        {(() => {
                                            const Icon =
                                                group.items?.[0]?.icon ??
                                                (group.custom
                                                    ? Filter
                                                    : LayoutGrid);

                                            return (
                                                <Icon
                                                    className="sis-ribbon__icon"
                                                    aria-hidden
                                                />
                                            );
                                        })()}
                                        <span className="sis-ribbon__label">
                                            {group.label}
                                            <ChevronDown
                                                className="sis-ribbon__accordion-chevron"
                                                aria-hidden
                                            />
                                        </span>
                                    </button>
                                </div>
                                <span className="sis-ribbon__group-label">
                                    {group.label}
                                </span>
                            </div>
                        ) : (
                            <div
                                className={groupClassName(group)}
                                data-group-id={group.id}
                            >
                                <div className="sis-ribbon__items">
                                    {renderItems(group)}
                                </div>
                                <span className="sis-ribbon__group-label">
                                    {group.label}
                                </span>
                            </div>
                        )}
                    </Fragment>
                ))}
            </div>
            {flyoutGroup !== null &&
            flyout !== null &&
            typeof document !== 'undefined'
                ? createPortal(
                      <div
                          ref={flyoutRef}
                          className={[
                              'sis-ribbon',
                              'sis-ribbon-flyout',
                              ...ribbonModifiers,
                          ].join(' ')}
                          role="group"
                          aria-label={flyoutGroup.label}
                          dir="rtl"
                          style={{
                              top: flyout.top,
                              left: 8,
                              visibility: 'hidden',
                          }}
                      >
                          <div
                              className={groupClassName(flyoutGroup)}
                              data-group-id={flyoutGroup.id}
                          >
                              <div className="sis-ribbon__items">
                                  {renderItems(
                                      flyoutGroup,
                                      flyoutGroup.custom
                                          ? undefined
                                          : () => setFlyout(null),
                                  )}
                              </div>
                              <span className="sis-ribbon__group-label">
                                  {flyoutGroup.label}
                              </span>
                          </div>
                      </div>,
                      document.fullscreenElement ?? document.body,
                  )
                : null}
            <div className="sis-ribbon__chrome-actions">
                <button
                    type="button"
                    className={
                        pinned
                            ? 'sis-ribbon__pin sis-ribbon__pin--active'
                            : 'sis-ribbon__pin'
                    }
                    aria-label={pinned ? 'إلغاء تثبيت الشريط' : 'تثبيت الشريط'}
                    aria-pressed={pinned}
                    title={pinned ? 'إلغاء التثبيت' : 'تثبيت'}
                    onClick={() => {
                        setPinned(!pinned);
                    }}
                >
                    {pinned ? (
                        <PinOff className="sis-ribbon__pin-icon" aria-hidden />
                    ) : (
                        <Pin className="sis-ribbon__pin-icon" aria-hidden />
                    )}
                </button>
                <button
                    type="button"
                    className="sis-ribbon__collapse"
                    aria-label="طي الشريط"
                    disabled={pinned}
                    title={pinned ? 'ألغِ التثبيت أولاً لطي الشريط' : 'طي الشريط'}
                    onClick={onCollapse}
                >
                    <span aria-hidden>⌃</span>
                </button>
            </div>
        </div>
    );
}
