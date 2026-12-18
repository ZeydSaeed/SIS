import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { PageHeadingProvider, PageHeadingSlot } from '@/components/sis/page-heading/page-heading';
import { PageRibbonProvider } from '@/components/sis/page-ribbon-context';
import { PageTitlebarHomeProvider } from '@/components/sis/page-titlebar-home-context';
import { PageTitlebarToggleProvider } from '@/components/sis/page-titlebar-toggle-context';
import { PageTitlebarSearchProvider } from '@/components/sis/page-titlebar-search-context';
import { WorkflowFlashHost } from '@/components/sis/workflow-flash-host';
import { restorePageAlignments } from '@/hooks/use-page-alignment';
import { restorePageTextStyle } from '@/hooks/use-page-text-style';
import { printShortcut } from '@/lib/print-page-data';
import { cn } from '@/lib/utils';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    breadcrumbs = [],
    children,
}: AppLayoutProps) {
    const { component, url } = usePage();
    const isDashboard = component === 'dashboard';
    const isOpsListPage =
        component === 'admission/index' ||
        component.startsWith('admission/') ||
        component === 'students/index' ||
        component.startsWith('students/') ||
        component === 'enrollments/index' ||
        component.startsWith('enrollments/') ||
        component === 'curriculum/index' ||
        component.startsWith('curriculum/');
    const lockPageScroll = isDashboard || isOpsListPage;

    // Ctrl+P prints the page's data with its heading, as «ملف» › «طباعة البيانات» (owner's request, 2026-12-18).
    useEffect(() => {
        window.addEventListener('keydown', printShortcut, true);

        return () => window.removeEventListener('keydown', printShortcut, true);
    }, []);

    useEffect(() => {
        restorePageAlignments();
        restorePageTextStyle();
    }, [component, url]);

    return (
        <AppShell variant="sidebar">
            <PageRibbonProvider>
            <PageTitlebarHomeProvider>
            <PageTitlebarSearchProvider>
            <PageTitlebarToggleProvider>
            <PageHeadingProvider>
            <AppSidebar />
            <AppContent
                variant="sidebar"
                className="flex min-h-0 min-w-0 flex-1 flex-col overflow-hidden"
            >
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                <div
                    className={cn(
                        'sis-page-surface min-h-0 flex-1 overscroll-x-none',
                        // «ترويسة الصفحات»: a full-height page shrinks under the heading instead of being cut off.
                        lockPageScroll && 'sis-page-surface--locked',
                        lockPageScroll
                            ? 'overflow-hidden overscroll-none'
                            : 'sis-scroll-hidden overflow-x-hidden overflow-y-auto',
                    )}
                >
                    <PageHeadingSlot />
                    <WorkflowFlashHost />
                    {children}
                </div>
            </AppContent>
            </PageHeadingProvider>
            </PageTitlebarToggleProvider>
            </PageTitlebarSearchProvider>
            </PageTitlebarHomeProvider>
            </PageRibbonProvider>
        </AppShell>
    );
}
