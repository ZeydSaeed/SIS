import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

/**
 * A page that opens on its last settings (owner's request, 2026-12-08: «سجل الدرجات», «النتائج النهائية للطلاب»,
 * «الإعفاءات»): every visit keeps the page's query (its filters, sheet, periods …) in the browser; opening the page
 * again with no settings of its own (only the year, or nothing) returns to the kept ones. Only on opening the page —
 * a change made on the page («إلغاء التصفية للكل» included) is kept as it is. Another year does not take the kept
 * settings (their places belong to their year). One-off keys (a window, a preview, an opened student …) are not kept.
 */
export function useRememberedSettings(key: string, path: string, oneOff: string[] = []): void {
    const { url } = usePage();
    const storeKey = `grading-last-settings.${key}`;
    const opened = useRef(false);

    useEffect(() => {
        if (typeof window === 'undefined') {
            return;
        }
        const params = new URLSearchParams(window.location.search);
        if (!opened.current) {
            opened.current = true;
            const own = [...params.keys()].filter((k) => k !== 'academic_year_id');
            const kept = window.localStorage.getItem(storeKey);
            if (own.length === 0 && kept) {
                const saved = new URLSearchParams(kept);
                const year = params.get('academic_year_id');
                if (year === null || saved.get('academic_year_id') === year) {
                    if (saved.toString() !== params.toString()) {
                        router.visit(`${path}?${saved.toString()}`, { replace: true });

                        return;
                    }
                }
            }
        }
        oneOff.forEach((k) => params.delete(k));
        window.localStorage.setItem(storeKey, params.toString());
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [url]);
}
