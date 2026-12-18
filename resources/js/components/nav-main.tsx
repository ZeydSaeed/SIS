import { Link, usePage } from '@inertiajs/react';
import {
    SidebarGroup,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { OVERVIEW_SUFFIX } from '@/components/sis/module-overview';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useNavOrder } from '@/hooks/use-nav-order';
import { getSidebarSelection, setSidebarSelection } from '@/hooks/use-sidebar-selection';
import type { NavItem } from '@/types';

const itemKey = (item: NavItem): string => item.href.toString();

export function NavMain({ items = [] }: { items: NavItem[] }) {
    // The user's own order: drop one item on another to swap them (kept in this browser).
    const { ordered, itemProps } = useNavOrder('sidebar', items, itemKey);
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const currentQuery = new URLSearchParams(usePage().url.split('?')[1] ?? '');

    /** An item whose link carries a query (e.g. «المناهج» = /curriculum?view=curricula) needs those params too. */
    const matchesQuery = (href: string): boolean => {
        const query = href.split('?')[1];
        if (query === undefined) {
            return true;
        }
        for (const [key, value] of new URLSearchParams(query)) {
            if (currentQuery.get(key) !== value) {
                return false;
            }
        }

        return true;
    };
    const pathOf = (href: string): string => (href.split('?')[0] ?? href).replace(OVERVIEW_SUFFIX, '');
    const isActive = (href: string): boolean => {
        if (!isCurrentOrParentUrl(pathOf(href)) || !matchesQuery(href)) {
            return false;
        }
        // A link yields to a sibling that matches the page more closely: a deeper path (/curriculum →
        // /curriculum/curricula) or, on the same path, one whose query matches too (/curriculum?view=…).
        const path = pathOf(href);

        return !items.some((other) => {
            const otherHref = other.href.toString();
            const otherPath = pathOf(otherHref);
            if (otherHref === href || !isCurrentOrParentUrl(otherPath) || !matchesQuery(otherHref)) {
                return false;
            }

            return otherPath.length > path.length || (otherPath === path && otherHref.includes('?') && !href.includes('?'));
        });
    };

    // The icon last pressed stays selected (owner's request, 2026-12-18) while the page still belongs to it or to no
    // other item (e.g. settings, or a page another module opens); a page that belongs to another item selects that one.
    const fromUrl = items.filter((item) => !item.disabled && isActive(item.href.toString())).map(itemKey);
    const stored = getSidebarSelection();
    const selected =
        stored !== null && items.some((item) => itemKey(item) === stored) && (fromUrl.length === 0 || fromUrl.includes(stored))
            ? stored
            : (fromUrl[0] ?? null);
    if (selected !== null && selected !== stored) {
        setSidebarSelection(selected);
    }

    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarMenu>
                {ordered.map((item, index) => {
                    const orderProps = itemProps(item.href.toString(), {
                        previous: ordered[index - 1]?.href.toString(),
                        next: ordered[index + 1]?.href.toString(),
                    });

                    return (
                        <SidebarMenuItem key={item.href.toString()}>
                            <SidebarMenuButton
                                asChild
                                isActive={!item.disabled && itemKey(item) === selected}
                                tooltip={{ children: item.title }}
                            >
                                {item.disabled ? (
                                    // Name and icon only: the module has no page, so nothing to open.
                                    <span aria-disabled="true" {...orderProps}>
                                        {item.icon ? <item.icon /> : null}
                                        <span>{item.title}</span>
                                    </span>
                                ) : (
                                    <Link href={item.href} prefetch {...orderProps} onClick={() => setSidebarSelection(itemKey(item))}>
                                        {item.icon ? <item.icon /> : null}
                                        <span>{item.title}</span>
                                    </Link>
                                )}
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    );
                })}
            </SidebarMenu>
        </SidebarGroup>
    );
}
