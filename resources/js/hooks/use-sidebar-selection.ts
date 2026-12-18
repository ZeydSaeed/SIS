import { useLayoutEffect, useRef, type RefObject } from 'react';

/**
 * The right sidebar keeps the user's choice (owner's request, 2026-12-18): the icon last pressed stays selected, and the
 * sidebar keeps its scroll position, until another icon is pressed. Every page mounts its own layout, so both are kept
 * for the tab (sessionStorage) and read back when the sidebar mounts again.
 */
const SELECTED_KEY = 'sis.sidebar.selected';
const SCROLL_KEY = 'sis.sidebar.scroll';

function read(key: string): string | null {
    try {
        return typeof window === 'undefined' ? null : window.sessionStorage.getItem(key);
    } catch {
        return null;
    }
}

function write(key: string, value: string | null): void {
    try {
        if (value === null) {
            window.sessionStorage.removeItem(key);
        } else {
            window.sessionStorage.setItem(key, value);
        }
    } catch {
        // Storage unavailable (private mode): the choice simply follows the page.
    }
}

/** The sidebar item (its href) the user pressed last, or null. */
export function getSidebarSelection(): string | null {
    return read(SELECTED_KEY);
}

/** Remember a pressed sidebar item; null forgets it (e.g. the dashboard). */
export function setSidebarSelection(href: string | null): void {
    write(SELECTED_KEY, href);
}

/** Keeps the scroll position of the sidebar's list across page visits; returns the ref for the scrolling element. */
export function useSidebarScroll<T extends HTMLElement>(): RefObject<T | null> {
    const ref = useRef<T | null>(null);

    useLayoutEffect(() => {
        const element = ref.current;
        if (element === null) {
            return;
        }
        const saved = Number(read(SCROLL_KEY));
        if (Number.isFinite(saved) && saved > 0) {
            element.scrollTop = saved;
        }
        const onScroll = () => write(SCROLL_KEY, String(element.scrollTop));
        element.addEventListener('scroll', onScroll, { passive: true });

        return () => element.removeEventListener('scroll', onScroll);
    }, []);

    return ref;
}
