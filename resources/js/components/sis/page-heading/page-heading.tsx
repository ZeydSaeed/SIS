import { router, usePage } from '@inertiajs/react';
import { Eye, EyeOff, PanelTop } from 'lucide-react';
import {
    createContext,
    lazy,
    Suspense,
    useCallback,
    useContext,
    useEffect,
    useId,
    useLayoutEffect,
    useMemo,
    useState,
    useSyncExternalStore,
    type ReactNode,
} from 'react';
import { newIdempotencyKey } from '@/components/organization/registry-sheet';
import { useRegisterPageRibbon, type PageRibbonGroup } from '@/components/sis/page-ribbon-context';
import { t } from '@/i18n';
import { update as pageHeadingUpdate } from '@/routes/organization/page-heading';
import { boxStyle, fillTokens, sheetStyle, templateOf, type HeadingTemplate, type PageHeadingProp } from './template';

/**
 * «ترويسة الصفحات» (owner's request, 2026-12-18): ONE heading for every page of the school (single source:
 * organization.page_settings, shared prop `pageHeading`, sent once per version). The layout draws it above the page;
 * a page only hands in the values of the fields it knows ({الصف}, {المادة} …) with `usePageHeadingValues`.
 * Hidden by default and absent from the overview pages (NO_HEADING_PATHS).
 * «الترويسة» in the «تحرير» tab: show / hide it on this page (per user, per page, this browser) and, with
 * `organization.heading.manage`, edit it for the whole school. The editor is a separate chunk (loaded on first edit).
 */

const PageHeadingEditor = lazy(() => import('./page-heading-editor'));

// ── Where it may appear, and where it is shown ────────────────────────────────────────────────────────────────────
/**
 * Pages that never show the heading, nor its «الترويسة» group (owner's request, 2026-12-18): the overview and
 * dashboard pages. Matched on the path without the query (`/admission/follow-up?academic_year_id=1` → listed).
 */
const NO_HEADING_PATHS = new Set([
    '/dashboard',
    '/admission',
    '/admission/follow-up',
    '/students/overview',
    '/enrollments/overview',
    '/organization/branches',
    '/organization/classes-sections',
    '/curriculum/curricula/overview',
    '/teachers/overview',
    '/exams',
    '/results',
    '/organization/rooms/overview',
    '/timetable',
    '/attendance/overview',
    '/leave/overview',
    '/committee',
    '/committee/inbox',
    '/users',
]);

export function headingAllowedOn(url: string): boolean {
    const path = (url.split(/[?#]/)[0] ?? '').replace(/\/+$/, '') || '/';

    return !NO_HEADING_PATHS.has(path);
}

/**
 * Hidden by default (owner's request, 2026-12-18): a user shows it on a page from «الترويسة» › «إظهار الترويسة»,
 * and that page (Inertia component) keeps it shown for them in this browser.
 */
const SHOWN_KEY = 'sis.page-heading.shown';
const listeners = new Set<() => void>();
let shownCache: string[] | null = null;

function readShown(): string[] {
    if (shownCache !== null) {
        return shownCache;
    }
    try {
        const parsed: unknown = JSON.parse(window.localStorage.getItem(SHOWN_KEY) ?? '[]');
        shownCache = Array.isArray(parsed) ? parsed.filter((v): v is string => typeof v === 'string') : [];
    } catch {
        shownCache = [];
    }

    return shownCache;
}

function setShown(page: string, shown: boolean): void {
    const next = readShown().filter((p) => p !== page);
    if (shown) {
        next.push(page);
    }
    shownCache = next;
    try {
        window.localStorage.setItem(SHOWN_KEY, JSON.stringify(next));
        // The first version kept the opposite list (hidden pages); it means nothing now.
        window.localStorage.removeItem('sis.page-heading.hidden');
    } catch {
        // Storage may be unavailable: the choice holds for this visit only.
    }
    listeners.forEach((listener) => listener());
}

const subscribeShown = (listener: () => void) => {
    listeners.add(listener);

    return () => listeners.delete(listener);
};

function useShownOnPage(page: string): boolean {
    return useSyncExternalStore(
        subscribeShown,
        () => readShown().includes(page),
        () => false,
    );
}

// ── The page's field values ─────────────────────────────────────────────────────────────────────────────────────
type Ctx = {
    values: Record<string, string>;
    setValues: (owner: string, values: Record<string, string> | null) => void;
    editing: boolean;
    setEditing: (editing: boolean) => void;
};

const PageHeadingContext = createContext<Ctx | null>(null);

/**
 * A page's own field values ({الصف}, {الشعبة}, {المادة} …), shown while the page is mounted. The school, the year and
 * the page's name are filled for every page; a page may give its own (more precise) ones.
 */
export function usePageHeadingValues(values: Record<string, string> | null): void {
    const owner = useId();
    const setValues = useContext(PageHeadingContext)?.setValues;
    const signature = values === null ? '' : JSON.stringify(values);
    useLayoutEffect(() => {
        if (!setValues) {
            return;
        }
        setValues(owner, signature === '' ? null : (JSON.parse(signature) as Record<string, string>));

        return () => setValues(owner, null);
    }, [owner, setValues, signature]);
}

export function PageHeadingProvider({ children }: { children: ReactNode }) {
    const [byOwner, setByOwner] = useState<Record<string, Record<string, string>>>({});
    const [editing, setEditing] = useState(false);
    const { component } = usePage();
    const setValues = useCallback((owner: string, values: Record<string, string> | null) => {
        setByOwner((current) => {
            if (values === null) {
                if (!(owner in current)) {
                    return current;
                }
                const next = { ...current };
                delete next[owner];

                return next;
            }

            return { ...current, [owner]: values };
        });
    }, []);
    // Leaving the page ends an edit (nothing is saved without «حفظ»).
    useEffect(() => setEditing(false), [component]);
    const values = useMemo(() => Object.assign({}, ...Object.values(byOwner)) as Record<string, string>, [byOwner]);
    const ctx = useMemo<Ctx>(() => ({ values, setValues, editing, setEditing }), [values, setValues, editing]);

    return (
        <PageHeadingContext.Provider value={ctx}>
            <PageHeadingRibbon />
            {children}
        </PageHeadingContext.Provider>
    );
}

// ── Shared props ────────────────────────────────────────────────────────────────────────────────────────────────
type SharedProps = {
    pageHeading?: PageHeadingProp;
    pageHeadingCanEdit?: boolean;
    schoolContext?: { schoolId: number | null; schools: Array<{ id: number; name: string }> };
    academicYears?: Array<{ id: number; name: string }>;
    academicYearId?: number | null;
};

/** The page's name: the window title without the system's suffix (every page sets it with <Head title>). */
function usePageTitle(): string {
    const read = () => (typeof document === 'undefined' ? '' : document.title.replace(/\s+—\s+Student Information System$/, '').trim());
    const [title, setTitle] = useState(read);
    useEffect(() => {
        const head = document.querySelector('head');
        if (!head) {
            return;
        }
        const observer = new MutationObserver(() => setTitle(read()));
        observer.observe(head, { childList: true, subtree: true, characterData: true });
        setTitle(read());

        return () => observer.disconnect();
    }, []);

    return title === 'Student Information System' ? '' : title;
}

function useBaseValues(): Record<string, string> {
    const props = usePage().props as SharedProps;
    const page = usePageTitle();
    const schoolId = props.schoolContext?.schoolId ?? null;
    const school = props.schoolContext?.schools?.find((s) => s.id === schoolId)?.name ?? '';
    const year = props.academicYears?.find((y) => y.id === props.academicYearId)?.name ?? '';

    return useMemo(
        () => ({
            المدرسة: school,
            // Kept left-to-right inside the Arabic line (2026-2027, not 2027-2026).
            السنة: year ? `⁦${year.replace(/^السنة الدراسية\s*/, '')}⁩` : '',
            الصفحة: page,
        }),
        [school, year, page],
    );
}

// ── The ribbon group «الترويسة» (tab «تحرير», every page) ───────────────────────────────────────────────────────
function PageHeadingRibbon() {
    const { component, props, url } = usePage();
    const allowed = headingAllowedOn(url);
    const canEdit = (props as SharedProps).pageHeadingCanEdit === true;
    const ctx = useContext(PageHeadingContext);
    const hidden = !useShownOnPage(component);
    const editing = ctx?.editing ?? false;
    const setEditing = ctx?.setEditing;
    const h = t().pageHeading;
    const groups = useMemo((): PageRibbonGroup[] => {
        if (!allowed) {
            return [];
        }
        const shown = !hidden || editing;

        return [
            {
                id: 'page-heading',
                label: h.group,
                // In the middle of «تحرير» (owner's request, 2026-12-18).
                center: true,
                commands: [
                    { id: 'page-heading-toggle', label: shown ? h.hide : h.show, title: h.toggleHelp, icon: shown ? EyeOff : Eye, iconTone: 'steel', pressed: shown, onSelect: () => setShown(component, !shown) },
                    ...(canEdit
                        ? [
                              {
                                  id: 'page-heading-edit',
                                  label: h.edit,
                                  title: h.editHelp,
                                  icon: PanelTop,
                                  iconTone: 'education' as const,
                                  pressed: editing,
                                  onSelect: () => {
                                      setShown(component, true);
                                      setEditing?.(!editing);
                                  },
                              },
                          ]
                        : []),
                ],
            },
        ];
    }, [allowed, hidden, editing, canEdit, component, setEditing, h]);
    useRegisterPageRibbon('edit', groups);

    return null;
}

// ── The heading itself ──────────────────────────────────────────────────────────────────────────────────────────
function HeadingView({ template, values }: { template: HeadingTemplate; values: Record<string, string> }) {
    return (
        <div className="sis-reg-head-wrap">
            <div className={`sis-reg-head${template.border ? ' has-border' : ''}`} style={sheetStyle(template)}>
                <div className="sis-reg-head__area">
                    {template.boxes.map((b) => {
                        const text = fillTokens(b.text, values);

                        return text === null ? null : (
                            <div key={b.id} className="sis-reg-head__box" style={boxStyle(b)} dir="rtl">
                                {text}
                            </div>
                        );
                    })}
                </div>
            </div>
        </div>
    );
}

/** Where the layout draws the heading (above the page's content); nothing when hidden on this page or no school. */
export function PageHeadingSlot() {
    const { component, props, url } = usePage();
    const shared = props as SharedProps;
    const ctx = useContext(PageHeadingContext);
    const hidden = !useShownOnPage(component);
    const base = useBaseValues();
    const [saving, setSaving] = useState(false);
    const prop = shared.pageHeading;
    const template = useMemo(() => templateOf(prop ?? null), [prop]);
    const values = useMemo(() => ({ ...base, ...(ctx?.values ?? {}) }), [base, ctx?.values]);
    const editing = (ctx?.editing ?? false) && shared.pageHeadingCanEdit === true;

    if (prop === undefined || (shared.schoolContext?.schoolId ?? null) === null || !headingAllowedOn(url)) {
        return null;
    }
    if (editing) {
        const save = (next: HeadingTemplate) => {
            setSaving(true);
            router.put(pageHeadingUpdate.url(), { template: next } as never, {
                preserveScroll: true,
                preserveState: true,
                headers: { 'X-Idempotency-Key': newIdempotencyKey('page-heading') },
                onSuccess: (page) => {
                    const flash = (page.props as { flash?: { error?: string | null } }).flash;
                    if (!(typeof flash?.error === 'string' && flash.error.trim() !== '')) {
                        ctx?.setEditing(false);
                    }
                },
                onFinish: () => setSaving(false),
            });
        };

        return (
            <div className="sis-page-heading">
                <Suspense fallback={<HeadingView template={template} values={values} />}>
                    <PageHeadingEditor template={template} saving={saving} onSave={save} onCancel={() => ctx?.setEditing(false)} />
                </Suspense>
            </div>
        );
    }
    if (hidden) {
        return null;
    }

    return (
        // `data-page-heading`: «طباعة» puts it above the printed data (it sits above a module page's data column).
        <div className="sis-page-heading" data-page-heading>
            <HeadingView template={template} values={values} />
        </div>
    );
}
