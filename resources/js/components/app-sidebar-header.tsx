import { router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';
import { TitleBarControls } from '@/components/title-bar-controls';
import { TitleBarMenu } from '@/components/title-bar-menu';
import {
    TitleBarRibbon,
    type RibbonActionId,
    type RibbonTab,
} from '@/components/title-bar-ribbon';
import { SisSearchField } from '@/components/sis/sis-search-field';
import { usePageSearchHighlight } from '@/hooks/use-page-search-highlight';
import {
    usePageTitlebarSearch,
    type PageTitlebarSearchConfig,
} from '@/components/sis/page-titlebar-search-context';
import {
    useActivePageRibbonTab,
    usePageRibbonPinned,
    useSetActivePageRibbonTab,
} from '@/components/sis/page-ribbon-context';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { applyPageAlignment } from '@/hooks/use-page-alignment';
import {
    pageClipboardCopy,
    pageClipboardCut,
    pageClipboardPaste,
} from '@/hooks/use-page-clipboard';
import { togglePageTextStyle } from '@/hooks/use-page-text-style';
import {
    dispatchSisRibbonLayout,
    SIS_CHROME_BOTTOM_VAR,
    sisRibbonLayoutSettleMs,
} from '@/lib/sis-ribbon-layout';
import { direction, t } from '@/i18n';
import {
    dispatchOpenCreateCurriculum,
    dispatchOpenCreateSubject,
    isCurriculaWorkspacePath,
    isSubjectsWorkspacePath,
} from '@/lib/curriculum-create-subject-event';
import { isGradingLayoutPath } from '@/components/sis/titlebar-ssot';
import appearance from '@/routes/appearance';
import { edit as profileEdit } from '@/routes/profile';
import { dashboard } from '@/routes';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

/**
 * The titlebar search of the page. A page that registers its own search keeps it; any other page gets a working
 * default — the word is highlighted in yellow and the table rows without it are hidden (client side).
 * The typed word (draft) is highlighted immediately on every page.
 */
function useTitlebarSearchSlot(): PageTitlebarSearchConfig {
    const i18n = t();
    const registered = usePageTitlebarSearch();
    const path = usePage().url.split('?')[0];
    const [idleQuery, setIdleQuery] = useState('');
    const [draft, setDraft] = useState('');

    // A new page starts with an empty search.
    useEffect(() => {
        setIdleQuery('');
        setDraft('');
    }, [path]);

    usePageSearchHighlight(
        draft.trim() !== ''
            ? draft
            : (registered?.committedQuery ?? idleQuery),
        registered === null,
    );

    if (registered) {
        return {
            ...registered,
            onDraftChange: (query: string) => {
                setDraft(query);
                registered.onDraftChange?.(query);
            },
        };
    }

    return {
        committedQuery: idleQuery,
        label: i18n.chrome.searchAria,
        placeholder: i18n.chrome.searchPage,
        onCommit: setIdleQuery,
        onDraftChange: setDraft,
    };
}

function findAndReplace(): void {
    const findText = window.prompt('بحث عن:');
    if (!findText) {
        return;
    }

    const replaceText = window.prompt('استبدال بـ:', '');
    if (replaceText === null) {
        return;
    }

    const selection = window.getSelection();
    const active = document.activeElement;

    if (
        active instanceof HTMLInputElement ||
        active instanceof HTMLTextAreaElement
    ) {
        const { value, selectionStart, selectionEnd } = active;
        const start = selectionStart ?? 0;
        const end = selectionEnd ?? value.length;
        const scope = value.slice(start, end) || value;
        const nextScope = scope.split(findText).join(replaceText);

        if (scope === value) {
            active.value = nextScope;
        } else {
            active.value =
                value.slice(0, start) + nextScope + value.slice(end);
        }

        active.dispatchEvent(new Event('input', { bubbles: true }));
        return;
    }

    if (selection && !selection.isCollapsed) {
        const range = selection.getRangeAt(0);
        const text = range.toString().split(findText).join(replaceText);
        range.deleteContents();
        range.insertNode(document.createTextNode(text));
    }
}

const ADD_ROUTES: Partial<Record<RibbonActionId, string>> = {
    addTeacher: '/teachers',
    addHoliday: '/leave/holidays',
    addGrades: '/grades',
    addDocument: '/documents',
    addAttendance: '/attendance/create',
    addGuardian: '/guardians',
    addExam: '/exams',
    addTimetable: '/timetable',
    directoratesSchools: '/organization/directorates-schools',
    branchesDepartments: '/organization/branches',
    classesSections: '/organization/classes-sections',
    roomsCatalogue: '/organization/rooms',
    importCenter: '/imports',
};

const SETTINGS_ROUTES: Partial<Record<RibbonActionId, string>> = {
    settingsAppearance: appearance.edit.url(),
    settingsTimetable: '/timetable',
    settingsAccount: profileEdit.url(),
    settingsNotes: '/documents',
    settingsDefinitions: '/curriculum',
    settingsPractical: '/curriculum',
    settingsLabs: '/organization/rooms',
    settingsReports: '/reports',
    settingsScheduling: '/timetable',
    settingsDocuments: '/documents',
    settingsTasks: '/workflow',
    settingsStats: '/reports',
};

const LISTS_ROUTES: Partial<Record<RibbonActionId, string>> = {
    listStudents: '/students',
    listCommunications: '/communication',
    listSchools: '/admission',
    listDepartments: '/curriculum',
    listSections: '/organization/classes-sections',
    listWorkshops: '/hr',
    listEmployees: '/hr',
    listTeachers: '/teachers',
    listEquipment: '/documents',
    listGuardians: '/guardians',
};

const TOOLS_ROUTES: Partial<Record<RibbonActionId, string>> = {
    toolsCertificates: '/certificates',
    toolsDbMaintenance: '/reports',
    toolsMobileSync: '/communication',
    toolsEvaluations: '/grades',
    toolsInstallWizard: '/admission',
    toolsStudentRequirements: '/students',
    toolsTeacherRequirements: '/teachers',
};

const REPORTS_ROUTES: Partial<Record<RibbonActionId, string>> = {
    reportsStandard: '/reports',
    reportsCharts: '/reports',
};

const HELP_ROUTES: Partial<Record<RibbonActionId, string>> = {
    helpLiveSupport: '/communication',
    helpDocsSupport: '/documents',
    helpUpdate: '/dashboard',
};

export function AppSidebarHeader({
    breadcrumbs: _breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const activeRibbon = useActivePageRibbonTab();
    const setActiveRibbon = useSetActivePageRibbonTab();
    const ribbonPinned = usePageRibbonPinned();
    const page = usePage();
    const [renderedRibbonTab, setRenderedRibbonTab] = useState<RibbonTab | null>(activeRibbon);
    const [ribbonExpanded, setRibbonExpanded] = useState(Boolean(activeRibbon));
    const ribbonWasOpenRef = useRef(Boolean(activeRibbon));
    const ribbonSettleTimerRef = useRef(0);
    const ribbonOpenRafRef = useRef(0);

    useLayoutEffect(() => {
        window.clearTimeout(ribbonSettleTimerRef.current);
        cancelAnimationFrame(ribbonOpenRafRef.current);

        if (activeRibbon !== null) {
            const opening = !ribbonWasOpenRef.current;
            setRenderedRibbonTab(activeRibbon);

            if (opening) {
                dispatchSisRibbonLayout({ phase: 'start', open: true });
                setRibbonExpanded(false);
                ribbonOpenRafRef.current = requestAnimationFrame(() => {
                    setRibbonExpanded(true);
                });
                ribbonSettleTimerRef.current = window.setTimeout(() => {
                    dispatchSisRibbonLayout({ phase: 'settled', open: true });
                }, sisRibbonLayoutSettleMs());
                ribbonWasOpenRef.current = true;

                return () => {
                    cancelAnimationFrame(ribbonOpenRafRef.current);
                    window.clearTimeout(ribbonSettleTimerRef.current);
                };
            }

            ribbonWasOpenRef.current = true;

            return;
        }

        if (ribbonWasOpenRef.current) {
            dispatchSisRibbonLayout({ phase: 'start', open: false });
            setRibbonExpanded(false);
            ribbonSettleTimerRef.current = window.setTimeout(() => {
                setRenderedRibbonTab(null);
                dispatchSisRibbonLayout({ phase: 'settled', open: false });
                ribbonWasOpenRef.current = false;
            }, sisRibbonLayoutSettleMs());
        }

        return () => {
            window.clearTimeout(ribbonSettleTimerRef.current);
            cancelAnimationFrame(ribbonOpenRafRef.current);
        };
    }, [activeRibbon]);

    const closeRibbon = useCallback(() => {
        setActiveRibbon(null, { force: true });
    }, [setActiveRibbon]);
    // Leaving for another page: a pinned ribbon stays open (only folding it by hand closes it).
    const dismissRibbon = useCallback(() => {
        setActiveRibbon(null);
    }, [setActiveRibbon]);

    const onRibbonAction = useCallback((id: RibbonActionId) => {
        if (id === 'addStudent') {
            dismissRibbon();
            router.visit('/admission/converted?create_student=1');

            return;
        }

        if (id === 'addSubject') {
            const currentUrl = page.url.split('?')[0] ?? page.url;
            if (isSubjectsWorkspacePath(currentUrl)) {
                dispatchOpenCreateSubject();

                return;
            }

            router.visit('/curriculum?create_subject=1');

            return;
        }

        if (id === 'addCurriculum') {
            const currentUrl = page.url.split('?')[0] ?? page.url;
            if (isCurriculaWorkspacePath(currentUrl)) {
                dispatchOpenCreateCurriculum();

                return;
            }

            router.visit('/curriculum/curricula?create_curriculum=1');

            return;
        }

        const addHref = ADD_ROUTES[id];
        if (addHref) {
            dismissRibbon();
            router.visit(addHref);
            return;
        }

        const settingsHref = SETTINGS_ROUTES[id];
        if (settingsHref) {
            dismissRibbon();
            router.visit(settingsHref);
            return;
        }

        const listsHref = LISTS_ROUTES[id];
        if (listsHref) {
            dismissRibbon();
            router.visit(listsHref);
            return;
        }

        const toolsHref = TOOLS_ROUTES[id];
        if (toolsHref) {
            dismissRibbon();
            router.visit(toolsHref);
            return;
        }

        const reportsHref = REPORTS_ROUTES[id];
        if (reportsHref) {
            dismissRibbon();
            router.visit(reportsHref);
            return;
        }

        const helpHref = HELP_ROUTES[id];
        if (helpHref) {
            dismissRibbon();
            router.visit(helpHref);
            return;
        }

        switch (id) {
            case 'print':
                window.print();
                break;
            case 'account':
                dismissRibbon();
                router.visit(profileEdit.url());
                break;
            case 'options':
                dismissRibbon();
                router.visit(appearance.edit.url());
                break;
            case 'close':
                dismissRibbon();
                router.visit(dashboard());
                break;
            case 'copy':
                void pageClipboardCopy();
                break;
            case 'cut':
                void pageClipboardCut();
                break;
            case 'paste':
                void pageClipboardPaste();
                break;
            case 'alignStart':
                applyPageAlignment('start');
                break;
            case 'alignCenter':
                applyPageAlignment('center');
                break;
            case 'alignEnd':
                applyPageAlignment('end');
                break;
            case 'bold':
                togglePageTextStyle('bold');
                break;
            case 'italic':
                togglePageTextStyle('italic');
                break;
            case 'underline':
                togglePageTextStyle('underline');
                break;
            case 'findReplace':
                findAndReplace();
                break;
            default:
                break;
        }
    }, [dismissRibbon, page.url]);

    const titlebarSearch = useTitlebarSearchSlot();

    const currentPath = (page.url.split('?')[0] ?? page.url);
    const isCurriculumPage =
        currentPath === '/curriculum' || currentPath.startsWith('/curriculum/');
    // «النتائج» (2026-11-28): the same Word tabs as «المناهج» (owner's request).
    const hasWordTabs =
        isGradingLayoutPath(currentPath) ||
        ['/curriculum', '/students', '/admission', '/enrollments', '/organization', '/teachers', '/timetable', '/attendance', '/leave', '/results'].some(
            (base) => currentPath === base || currentPath.startsWith(`${base}/`),
        );

    // القبول / الطلاب / التسجيل / المناهج / المعلمون / الغرف الدراسية / الجدول المدرسي / الحضور:
    // windows open centred and fully visible in the viewport; maximized they cover the title bar + ribbon.
    const sheetsAboveChrome = [
        '/admission',
        '/students',
        '/enrollments',
        '/curriculum',
        '/organization/rooms',
        '/timetable',
        '/teachers',
        '/attendance',
        // «النتائج» (owner's request, 2026-11-30): every window centred and fully visible, as on «الحضور».
        '/results',
    ].some(
        (base) => currentPath === base || currentPath.startsWith(`${base}/`),
    ) || isGradingLayoutPath(currentPath); // «نظام الدرجات» and the modules laid out as it: the same centred windows.

    const chromeClassName = [
        'sis-chrome',
        'shrink-0',
        ribbonExpanded ? 'sis-chrome--ribbon-open' : '',
        renderedRibbonTab ? 'sis-chrome--ribbon-present' : '',
        isCurriculumPage ? 'sis-chrome--curriculum' : '',
        hasWordTabs ? 'sis-chrome--word-tabs' : '',
        sheetsAboveChrome ? 'sis-chrome--sheets-above' : '',
    ]
        .filter(Boolean)
        .join(' ');

    // Word-tab pages keep the title bar + ribbon visible above open sheets:
    // publish the chrome's bottom edge so sheets lay out (and drag) below it.
    const chromeRef = useRef<HTMLDivElement | null>(null);

    useEffect(() => {
        const node = chromeRef.current;
        const root = document.documentElement;

        if (!hasWordTabs || sheetsAboveChrome || node === null) {
            root.style.removeProperty(SIS_CHROME_BOTTOM_VAR);

            return;
        }

        const publish = () => {
            root.style.setProperty(
                SIS_CHROME_BOTTOM_VAR,
                `${Math.round(node.getBoundingClientRect().bottom)}px`,
            );
        };

        publish();
        const observer = new ResizeObserver(publish);
        observer.observe(node);
        window.addEventListener('resize', publish);

        return () => {
            observer.disconnect();
            window.removeEventListener('resize', publish);
            root.style.removeProperty(SIS_CHROME_BOTTOM_VAR);
        };
    }, [hasWordTabs, sheetsAboveChrome]);

    return (
        <div ref={chromeRef} className={chromeClassName}>
            <header
                className="sis-titlebar sis-titlebar--with-search min-h-10 shrink-0 items-center px-3 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:min-h-10 md:px-3"
                dir={direction()}
            >
                <div className="sis-titlebar__start">
                    <SidebarTrigger className="sis-titlebar__trigger size-7 shrink-0" />
                    <TitleBarMenu
                        activeRibbon={activeRibbon}
                        onRibbonChange={setActiveRibbon}
                        ribbonPinned={ribbonPinned}
                    />
                </div>
                <div className="sis-titlebar__search-slot">
                    <div className="sis-titlebar__search">
                        <SisSearchField
                            committedQuery={titlebarSearch.committedQuery}
                            label={titlebarSearch.label}
                            placeholder={titlebarSearch.placeholder}
                            onDraftChange={titlebarSearch.onDraftChange}
                            onCommit={titlebarSearch.onCommit}
                        />
                    </div>
                </div>
                <div className="sis-titlebar__leading flex shrink-0 items-center gap-1" dir="ltr">
                    <TitleBarControls />
                </div>
            </header>
            {renderedRibbonTab ? (
                <div className="sis-ribbon-slot" role="presentation">
                    <div className="sis-ribbon-slot__panel">
                        <TitleBarRibbon
                            tab={renderedRibbonTab}
                            onAction={onRibbonAction}
                            onCollapse={closeRibbon}
                        />
                    </div>
                </div>
            ) : null}
        </div>
    );
}
