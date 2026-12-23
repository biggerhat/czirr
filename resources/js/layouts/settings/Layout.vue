<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Bell,
    Home,
    Lock,
    Palette,
    Plug,
    ShieldCheck,
    User,
} from '@lucide/vue';
import { computed } from 'vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { usePermissions } from '@/composables/usePermissions';
import { toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editNotifications } from '@/routes/notifications';
import { edit as editProfile } from '@/routes/profile';
import { show } from '@/routes/two-factor';
import { edit as editPassword } from '@/routes/user-password';
import { type NavItem } from '@/types';

const { can } = usePermissions();

const allNavItems: (NavItem & { show?: boolean })[] = [
    {
        title: 'Profile',
        icon: User,
        href: editProfile(),
    },
    {
        title: 'Password',
        icon: Lock,
        href: editPassword(),
    },
    {
        title: 'Two-Factor Auth',
        icon: ShieldCheck,
        href: show(),
    },
    {
        title: 'Notifications',
        icon: Bell,
        href: editNotifications(),
    },
    {
        title: 'Integrations',
        icon: Plug,
        href: '/settings/integrations',
    },
    {
        title: 'Appearance',
        icon: Palette,
        href: editAppearance(),
    },
    {
        title: 'Household',
        icon: Home,
        href: '/settings/household',
        show: can('family.edit'),
    },
];
const sidebarNavItems = computed(() =>
    allNavItems.filter((i) => i.show !== false),
);

const { isCurrentUrl } = useCurrentUrl();
</script>

<template>
    <div class="mx-auto flex w-full max-w-4xl flex-col gap-5 p-4 sm:p-6">
        <div>
            <h2 class="text-2xl font-semibold tracking-tight">Settings</h2>
            <p class="text-sm text-muted-foreground">
                Manage your profile and account settings
            </p>
        </div>

        <div class="flex flex-col gap-6 lg:flex-row lg:gap-10">
            <!-- A scrollable tab strip on phones, a vertical list on desktop -->
            <nav
                aria-label="Settings"
                class="-mx-1 overflow-x-auto lg:mx-0 lg:w-52 lg:shrink-0 lg:overflow-visible"
                data-print-hide
            >
                <ul
                    class="flex w-max min-w-full gap-1 border-b px-1 lg:w-auto lg:min-w-0 lg:flex-col lg:border-b-0 lg:px-0"
                >
                    <li v-for="item in sidebarNavItems" :key="toUrl(item.href)">
                        <Link
                            :href="item.href"
                            class="-mb-px inline-flex min-h-10 items-center gap-2 border-b-2 px-3 py-2 text-sm font-medium whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring lg:mb-0 lg:w-full lg:rounded-md lg:border-b-0 lg:px-3"
                            :class="
                                isCurrentUrl(item.href)
                                    ? 'border-primary text-foreground lg:bg-accent'
                                    : 'border-transparent text-muted-foreground hover:text-foreground lg:hover:bg-accent/60'
                            "
                            :aria-current="
                                isCurrentUrl(item.href) ? 'page' : undefined
                            "
                        >
                            <component
                                :is="item.icon"
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            {{ item.title }}
                        </Link>
                    </li>
                </ul>
            </nav>

            <div class="min-w-0 flex-1">
                <section class="max-w-xl space-y-10">
                    <slot />
                </section>
            </div>
        </div>
    </div>
</template>
