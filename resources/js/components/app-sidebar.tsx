import { Link, usePage } from '@inertiajs/react';
import { LayoutGrid, ScrollText } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { setSidebarSelection, useSidebarScroll } from '@/hooks/use-sidebar-selection';
import { getSisModuleNavItems } from '@/nav/sis-module-nav';
import { t } from '@/i18n';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const i18n = t();
    const { isCurrentUrl } = useCurrentUrl();
    // The list keeps its scroll position from page to page (owner's request, 2026-12-18).
    const listRef = useSidebarScroll<HTMLDivElement>();
    const onDashboard = isCurrentUrl(dashboard.url());
    if (onDashboard) {
        // The dashboard is the start: no module icon stays selected there.
        setSidebarSelection(null);
    }
    // EXAMIS U-02: computed on the server (gate viewPortalOfficial); the page re-checks.
    const portalNav = usePage<{ portalNav?: { results: boolean; portalOnly?: boolean } }>().props.portalNav;
    // R-09: a portal-only account (student / guardian) gets no staff modules.
    const mainNavItems: NavItem[] = getSisModuleNavItems()
        .filter((item) => !item.sidebarOnly && portalNav?.portalOnly !== true)
        .map((item) => ({
            title: item.title,
            href: item.href,
            icon: item.icon,
            disabled: item.disabled,
        }));
    if (portalNav?.results === true) {
        // «نتائجي»: its page was removed (owner's request, 2026-12-13) — name and icon only, no link.
        mainNavItems.push({
            title: i18n.portalResults.title,
            href: '/portal/results',
            icon: ScrollText,
            disabled: true,
        });
    }

    return (
        <Sidebar collapsible="icon" variant="inset" side="right">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem className="sis-sidebar-logo-item">
                        <SidebarMenuButton
                            size="lg"
                            asChild
                            className="sis-sidebar-logo-button hover:bg-transparent hover:text-sidebar-foreground active:bg-transparent data-[active=true]:bg-transparent data-[state=open]:hover:bg-transparent"
                        >
                            <Link href={dashboard()} prefetch className="sis-sidebar-logo-link pointer-events-auto">
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            asChild
                            isActive={onDashboard}
                            tooltip={{ children: i18n.modules.dashboard }}
                        >
                            <Link href={dashboard()} prefetch>
                                <LayoutGrid />
                                <span>{i18n.modules.dashboard}</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent ref={listRef} className="sis-scroll-hidden min-h-0 flex-1 overflow-x-hidden overflow-y-auto overscroll-x-none overscroll-contain group-data-[collapsible=icon]:overflow-x-hidden group-data-[collapsible=icon]:overflow-y-auto">
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
