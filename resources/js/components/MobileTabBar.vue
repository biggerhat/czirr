<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    CalendarDays,
    Gamepad2,
    Gift,
    Images,
    LayoutGrid,
    ListChecks,
    Menu,
    Sun,
} from '@lucide/vue';
import { computed } from 'vue';
import { useSidebar } from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useHiddenNav } from '@/composables/useHiddenNav';
import { usePermissions } from '@/composables/usePermissions';
import { TAB_CHOICES } from '@/lib/navCatalog';

/** Thumb-reach navigation on phones: the four most-used places, and "More" for everything else. */
const { toggleSidebar } = useSidebar();
const { currentUrl } = useCurrentUrl();
const { can } = usePermissions();
const { isHidden } = useHiddenNav();

const page = usePage();
const kidMode = computed(
    () => (page.props as { kidMode?: boolean }).kidMode === true,
);

const kidTabs = [
    { title: 'My Day', href: '/my-day', icon: Sun, permission: 'chores.view' },
    {
        title: 'Rewards',
        href: '/rewards',
        icon: Gift,
        permission: 'chores.view',
    },
    {
        title: 'Games',
        href: '/games',
        icon: Gamepad2,
        permission: 'lists.view',
    },
    {
        title: 'Photos',
        href: '/gallery',
        icon: Images,
        permission: 'gallery.view',
    },
];

const picked = computed(
    () =>
        (page.props as { navPrefs?: { tabs: string[] } }).navPrefs?.tabs ?? [],
);

const tabs = computed(() =>
    (kidMode.value
        ? kidTabs
        : picked.value.length
          ? picked.value
                .map((h) => TAB_CHOICES.find((t) => t.href === h))
                .filter((t): t is NonNullable<typeof t> => !!t)
          : [
                { title: 'Home', href: '/dashboard', icon: LayoutGrid },
                { title: 'Calendar', href: '/calendar', icon: CalendarDays },
                {
                    title: 'My Day',
                    href: '/my-day',
                    icon: Sun,
                    permission: 'chores.view',
                },
                { title: 'Lists', href: '/lists', icon: ListChecks },
            ]
    ).filter((t) => (!t.permission || can(t.permission)) && !isHidden(t.href)),
);

const isActive = (href: string) =>
    currentUrl.value === href || currentUrl.value.startsWith(`${href}/`);
</script>

<template>
    <nav
        aria-label="Quick navigation"
        class="fixed inset-x-0 bottom-0 z-30 border-t bg-background/95 pb-[env(safe-area-inset-bottom)] backdrop-blur md:hidden print:hidden"
    >
        <ul class="mx-auto flex max-w-lg items-stretch justify-around">
            <li v-for="t in tabs" :key="t.href" class="flex-1">
                <Link
                    :href="t.href"
                    :prefetch="['hover', 'click']"
                    cache-for="30s"
                    class="flex min-h-14 flex-col items-center justify-center gap-0.5 px-2 text-[11px] font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring"
                    :class="
                        isActive(t.href)
                            ? 'text-primary'
                            : 'text-muted-foreground'
                    "
                    :aria-current="isActive(t.href) ? 'page' : undefined"
                >
                    <component :is="t.icon" class="size-5" aria-hidden="true" />
                    {{ t.title }}
                </Link>
            </li>
            <li class="flex-1">
                <button
                    type="button"
                    class="flex min-h-14 w-full flex-col items-center justify-center gap-0.5 px-2 text-[11px] font-medium text-muted-foreground transition-colors focus-visible:ring-2 focus-visible:ring-ring"
                    @click="toggleSidebar"
                >
                    <Menu class="size-5" aria-hidden="true" />
                    More
                </button>
            </li>
        </ul>
    </nav>
</template>
