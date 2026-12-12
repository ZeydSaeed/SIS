import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon | null;
    isActive?: boolean;
    /** When set, sidebar opens a free window instead of full-page navigation. */
    windowId?: string;
    /** Name and icon only: the module has no page, so the item is not a link (`href` is only its key). */
    disabled?: boolean;
};
