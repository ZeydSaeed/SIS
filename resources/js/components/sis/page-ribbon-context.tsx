import {
    createContext,
    useCallback,
    useContext,
    useId,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
    type ReactNode,
} from 'react';
import type { LucideIcon } from 'lucide-react';
import { CHROME_TAB_IDS, type ChromeTabId } from '@/components/sis/chrome-tabs';

export type PageRibbonTab = ChromeTabId;

export type PageRibbonCommand = {
    id: string;
    label: string;
    icon: LucideIcon;
    disabled?: boolean;
    pressed?: boolean;
    title?: string;
    /** Optional count shown above the icon (e.g. status tallies). */
    count?: number;
    tone?: 'edit' | 'save' | 'delete';
    /**
     * Icon outline colour: by state (ok / warning / danger / active = working, spins) or by meaning
     * (authority = the system chrome colour, education, growth).
     */
    iconTone?: 'ok' | 'warning' | 'danger' | 'active' | 'authority' | 'education' | 'growth' | 'sky' | 'amber' | 'rose' | 'forest' | 'steel';
    onSelect: () => void;
};

export type PageRibbonGroup = {
    id: string;
    label: string;
    commands: PageRibbonCommand[];
    custom?: ReactNode;
    /** Always shown folded: one button (icon, label, arrow) that opens the group's commands under it. */
    folded?: boolean;
    /** Placed in the middle of its tab's groups, whatever the page adds around it (e.g. «الترويسة» in «تحرير»). */
    center?: boolean;
};

export type PageRibbonRegistration = {
    tab: PageRibbonTab;
    groups: PageRibbonGroup[];
};

export type SetPageRibbonTabOptions = {
    /** Close even when the ribbon is pinned (also clears pin). */
    force?: boolean;
};

type PageRibbonOwners = Record<string, PageRibbonRegistration>;

type PageRibbonApi = {
    groupsByTab: Partial<Record<PageRibbonTab, PageRibbonGroup[]>>;
    activeTab: PageRibbonTab | null;
    pinned: boolean;
    setActiveTab: (tab: PageRibbonTab | null, options?: SetPageRibbonTabOptions) => void;
    setPinned: (pinned: boolean) => void;
    setOwner: (ownerId: string, next: PageRibbonRegistration | null) => void;
};

const COMMAND_PRIORITY = ['view', 'edit', 'save', 'cancel', 'delete'] as const;
/** Lower = earlier in RTL ribbon (right / start). Actions first, then status/distribution/filters. */
const GROUP_PRIORITY = ['actions', 'status', 'distribution', 'filter'] as const;
const RIBBON_PIN_STORAGE_KEY = 'sis.ribbon.pinned';
/** The open tab of a pinned ribbon: pages mount their own layout, so it must survive page changes. */
const RIBBON_PINNED_TAB_STORAGE_KEY = 'sis.ribbon.pinnedTab';

const PageRibbonContext = createContext<PageRibbonApi | null>(null);

function readPinnedPreference(): boolean {
    try {
        return window.sessionStorage.getItem(RIBBON_PIN_STORAGE_KEY) === '1';
    } catch {
        return false;
    }
}

function writePinnedPreference(pinned: boolean): void {
    try {
        if (pinned) {
            window.sessionStorage.setItem(RIBBON_PIN_STORAGE_KEY, '1');
        } else {
            window.sessionStorage.removeItem(RIBBON_PIN_STORAGE_KEY);
        }
    } catch {
        // Ignore storage failures (private mode / quota).
    }
}

function readPinnedTab(): PageRibbonTab | null {
    try {
        const tab = window.sessionStorage.getItem(RIBBON_PINNED_TAB_STORAGE_KEY);

        return tab !== null && (CHROME_TAB_IDS as readonly string[]).includes(tab)
            ? (tab as PageRibbonTab)
            : null;
    } catch {
        return null;
    }
}

function writePinnedTab(tab: PageRibbonTab | null): void {
    try {
        if (tab !== null) {
            window.sessionStorage.setItem(RIBBON_PINNED_TAB_STORAGE_KEY, tab);
        } else {
            window.sessionStorage.removeItem(RIBBON_PINNED_TAB_STORAGE_KEY);
        }
    } catch {
        // Ignore storage failures (private mode / quota).
    }
}

function commandPriority(id: string): number {
    const index = COMMAND_PRIORITY.findIndex((token) => id.includes(token));

    return index === -1 ? COMMAND_PRIORITY.length : index;
}

function groupPriority(group: PageRibbonGroup): number {
    const haystack = `${group.id} ${group.label}`.toLocaleLowerCase('ar');
    const index = GROUP_PRIORITY.findIndex((token) => haystack.includes(token));

    return index === -1 ? GROUP_PRIORITY.length : index;
}

function mergeGroups(groups: PageRibbonGroup[]): PageRibbonGroup[] {
    const merged: PageRibbonGroup[] = [];
    const indexByLabel = new Map<string, number>();

    for (const group of groups) {
        const existingIndex = indexByLabel.get(group.label);

        if (existingIndex === undefined) {
            indexByLabel.set(group.label, merged.length);
            merged.push({
                ...group,
                commands: [...group.commands],
                custom: group.custom,
            });
            continue;
        }

        const existing = merged[existingIndex];
        const commands = [...existing.commands];

        for (const command of group.commands) {
            const commandIndex = commands.findIndex((item) => item.id === command.id);

            if (commandIndex >= 0) {
                commands[commandIndex] = command;
            } else {
                commands.push(command);
            }
        }

        commands.sort(
            (left, right) => commandPriority(left.id) - commandPriority(right.id),
        );
        merged[existingIndex] = {
            ...existing,
            commands,
            custom: group.custom ?? existing.custom,
        };
    }

    return merged.sort((left, right) => groupPriority(left) - groupPriority(right));
}

function groupsByTabFromOwners(
    owners: PageRibbonOwners,
): Partial<Record<PageRibbonTab, PageRibbonGroup[]>> {
    const grouped: Partial<Record<PageRibbonTab, PageRibbonGroup[]>> = {};

    for (const registration of Object.values(owners)) {
        const current = grouped[registration.tab] ?? [];
        grouped[registration.tab] = current.concat(registration.groups);
    }

    const result: Partial<Record<PageRibbonTab, PageRibbonGroup[]>> = {};

    for (const [tab, groups] of Object.entries(grouped) as Array<
        [PageRibbonTab, PageRibbonGroup[]]
    >) {
        result[tab] = mergeGroups(groups);
    }

    return result;
}

export function PageRibbonProvider({ children }: { children: ReactNode }) {
    const [owners, setOwners] = useState<PageRibbonOwners>({});
    const [pinned, setPinnedState] = useState<boolean>(() =>
        typeof window === 'undefined' ? false : readPinnedPreference(),
    );
    // A pinned ribbon reopens on the next page (each page mounts its own layout) — it stays until folded by hand.
    const [activeTab, setActiveTabState] = useState<PageRibbonTab | null>(() =>
        typeof window !== 'undefined' && readPinnedPreference() ? (readPinnedTab() ?? 'home') : null,
    );
    const activeTabRef = useRef(activeTab);
    useLayoutEffect(() => {
        activeTabRef.current = activeTab;
    }, [activeTab]);
    const groupsByTab = useMemo(() => groupsByTabFromOwners(owners), [owners]);
    const setOwner = useCallback((ownerId: string, next: PageRibbonRegistration | null) => {
        setOwners((current) => {
            if (next === null) {
                if (!(ownerId in current)) {
                    return current;
                }

                const { [ownerId]: _removed, ...rest } = current;

                return rest;
            }

            return { ...current, [ownerId]: next };
        });
    }, []);
    const setPinned = useCallback((next: boolean) => {
        setPinnedState(next);
        writePinnedPreference(next);
        writePinnedTab(next ? activeTabRef.current : null);
    }, []);
    const setActiveTab = useCallback(
        (tab: PageRibbonTab | null, options?: SetPageRibbonTabOptions) => {
            if (tab === null) {
                if (pinned && !options?.force) {
                    return;
                }

                if (pinned) {
                    setPinned(false);
                }
            }

            setActiveTabState(tab);
            if (pinned && tab !== null) {
                writePinnedTab(tab);
            }
        },
        [pinned, setPinned],
    );
    const value = useMemo(
        (): PageRibbonApi => ({
            groupsByTab,
            activeTab,
            pinned,
            setActiveTab,
            setPinned,
            setOwner,
        }),
        [groupsByTab, activeTab, pinned, setActiveTab, setPinned, setOwner],
    );

    return <PageRibbonContext.Provider value={value}>{children}</PageRibbonContext.Provider>;
}

/** Active title-bar ribbon tab (null when ribbon collapsed). */
export function useActivePageRibbonTab(): PageRibbonTab | null {
    return useContext(PageRibbonContext)?.activeTab ?? null;
}

export function usePageRibbonPinned(): boolean {
    return useContext(PageRibbonContext)?.pinned ?? false;
}

export function useSetPageRibbonPinned(): (pinned: boolean) => void {
    const setPinned = useContext(PageRibbonContext)?.setPinned;

    return useCallback(
        (next: boolean) => {
            setPinned?.(next);
        },
        [setPinned],
    );
}

export function useSetActivePageRibbonTab(): (
    tab: PageRibbonTab | null,
    options?: SetPageRibbonTabOptions,
) => void {
    const setActiveTab = useContext(PageRibbonContext)?.setActiveTab;

    return useCallback(
        (tab: PageRibbonTab | null, options?: SetPageRibbonTabOptions) => {
            setActiveTab?.(tab, options);
        },
        [setActiveTab],
    );
}

export function usePageRibbonGroups(tab: PageRibbonTab): PageRibbonGroup[] {
    return useContext(PageRibbonContext)?.groupsByTab[tab] ?? [];
}

export function usePageRibbonRegistration(): PageRibbonRegistration | null {
    const groupsByTab = useContext(PageRibbonContext)?.groupsByTab;

    if (!groupsByTab) {
        return null;
    }

    const home = groupsByTab.home;

    if (home && home.length > 0) {
        return { tab: 'home', groups: home };
    }

    for (const [tab, groups] of Object.entries(groupsByTab) as Array<
        [PageRibbonTab, PageRibbonGroup[]]
    >) {
        if (groups.length > 0) {
            return { tab, groups };
        }
    }

    return null;
}

export function useRegisterPageRibbon(tab: PageRibbonTab, groups: PageRibbonGroup[]): void {
    const ownerId = useId();
    const setOwner = useContext(PageRibbonContext)?.setOwner;

    // Updated in place (the owner keeps its place in the strip, so a group no longer jumps when one of its buttons
    // changes, 2026-12-18); removed only when the registering component goes away.
    useLayoutEffect(() => {
        setOwner?.(ownerId, groups.length === 0 ? null : { tab, groups });
    }, [tab, groups, ownerId, setOwner]);
    useLayoutEffect(() => () => setOwner?.(ownerId, null), [ownerId, setOwner]);
}
