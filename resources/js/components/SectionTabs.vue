<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useHiddenNav } from '@/composables/useHiddenNav';
import { usePermissions } from '@/composables/usePermissions';
import { SECTIONS, type SectionKey } from '@/lib/sections';

const props = defineProps<{ section: SectionKey }>();

const { currentUrl } = useCurrentUrl();
const { can } = usePermissions();
const { isHidden } = useHiddenNav();

const tabs = computed(() =>
    SECTIONS[props.section].tabs.filter(
        (t) => (!t.permission || can(t.permission)) && !isHidden(t.href),
    ),
);
</script>

<template>
    <!-- Only worth showing when there is somewhere else to go. -->
    <nav
        v-if="tabs.length > 1"
        :aria-label="`${SECTIONS[section].label} sections`"
        data-print-hide
        class="-mx-1 overflow-x-auto"
    >
        <ul class="flex w-max min-w-full gap-1 border-b px-1">
            <li v-for="t in tabs" :key="t.href">
                <Link
                    :href="t.href"
                    :prefetch="['hover', 'click']"
                    cache-for="30s"
                    class="-mb-px inline-flex min-h-10 items-center border-b-2 px-3 py-2 text-sm font-medium whitespace-nowrap transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring"
                    :class="
                        t.match.test(currentUrl)
                            ? 'border-primary text-foreground'
                            : 'border-transparent text-muted-foreground'
                    "
                    :aria-current="
                        t.match.test(currentUrl) ? 'page' : undefined
                    "
                >
                    {{ t.title }}
                </Link>
            </li>
        </ul>
    </nav>
</template>
