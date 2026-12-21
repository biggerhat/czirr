<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { type NavItem } from '@/types';

defineProps<{
    items: NavItem[];
    label?: string;
}>();

const { currentUrl } = useCurrentUrl();

// Active on the page itself and on anything beneath it (/recipes/12 keeps Recipes lit).
function isActive(item: NavItem): boolean {
    const path = currentUrl.value;
    if (item.active) return item.active(path);
    const href = typeof item.href === 'string' ? item.href : item.href.url;

    return path === href || path.startsWith(`${href}/`);
}
</script>

<template>
    <SidebarGroup class="px-2 py-1">
        <SidebarGroupLabel>{{ label ?? 'Platform' }}</SidebarGroupLabel>
        <nav :aria-label="label ?? 'Main'">
            <SidebarMenu>
                <SidebarMenuItem v-for="item in items" :key="item.title">
                    <SidebarMenuButton
                        as-child
                        :is-active="isActive(item)"
                        :tooltip="item.title"
                    >
                        <Link :href="item.href" prefetch cache-for="30s">
                            <component :is="item.icon" />
                            <span>{{ item.title }}</span>
                            <span
                                v-if="item.dot?.()"
                                class="ml-auto size-2 rounded-full bg-primary"
                                role="img"
                                aria-label="New"
                            />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </nav>
    </SidebarGroup>
</template>
