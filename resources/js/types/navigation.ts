import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';

export type BreadcrumbItem = {
    title: string;
    href?: string;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon;
    isActive?: boolean;
    /** Custom "is this entry active for the current path?" (hub entries covering several pages). */
    active?: (path: string) => boolean;
    /** Show a small "new" dot next to the title while this returns true. */
    dot?: () => boolean;
    /** A hub entry (Chores, Game night, Family): its pages fold out beneath it in the sidebar. */
    hub?: 'chores' | 'games' | 'family';
};
