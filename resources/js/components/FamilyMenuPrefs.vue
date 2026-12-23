<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { Checkbox } from '@/components/ui/checkbox';
import { useHiddenNav } from '@/composables/useHiddenNav';
import { toast } from '@/composables/useToast';
import { api } from '@/lib/api';
import { buildNavItems } from '@/lib/navItems';
import { SECTIONS } from '@/lib/sections';

// Family admins choose which pages the whole household sees in the menus. Unticked = hidden for everyone.
// Presentation only: permissions are unchanged, and a hidden page still opens from a link or Ctrl+K.
const { hidden } = useHiddenNav();
const busy = ref(false);

// Pages that can't be hidden (the places everything else hangs off). Must match App\Support\FamilyMenu.
const KEEP = new Set([
    '/dashboard',
    '/calendar',
    '/family',
    '/chores',
    '/games',
    '/admin/health',
]);

const sidebarItems = buildNavItems(ref(false)).filter(
    (i) => !KEEP.has(String(i.href)),
);
const hubTabs = Object.values(SECTIONS).map((s) => ({
    label: s.label,
    tabs: s.tabs.filter((t) => !KEEP.has(t.href)),
}));

const groups = computed(() => [
    {
        label: 'Menu',
        items: sidebarItems.map((i) => ({
            title: i.title,
            href: String(i.href),
        })),
    },
    ...hubTabs
        .filter((h) => h.tabs.length)
        .map((h) => ({
            label: `${h.label} tabs`,
            items: h.tabs.map((t) => ({ title: t.title, href: t.href })),
        })),
]);

const hiddenSet = ref(new Set<string>(hidden.value));
watch(hidden, (h) => (hiddenSet.value = new Set(h)));

async function toggle(href: string, show: boolean) {
    const next = new Set(hiddenSet.value);
    if (show) next.delete(href);
    else next.add(href);
    busy.value = true;
    const res = await api('PUT', '/family-menu', { hidden: [...next] });
    busy.value = false;
    if (res.ok) {
        hiddenSet.value = next;
        router.reload({ only: ['hiddenNav'] });
    } else {
        toast.error('Could not save that. Please try again.');
    }
}
</script>

<template>
    <fieldset class="space-y-4" :disabled="busy">
        <legend class="text-sm font-medium">Family menu</legend>
        <p class="text-sm text-muted-foreground">
            Untick anything your family doesn't use to slim the menu down for
            everyone. Nothing is deleted: pages still open from links and search
            (Ctrl+K), and you can tick them back on any time.
        </p>
        <div v-for="g in groups" :key="g.label" class="space-y-2">
            <p
                class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
            >
                {{ g.label }}
            </p>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                <label
                    v-for="i in g.items"
                    :key="i.href"
                    class="flex items-center gap-2 rounded-xl border bg-card px-3 py-2 text-sm"
                >
                    <Checkbox
                        :model-value="!hiddenSet.has(i.href)"
                        @update:model-value="toggle(i.href, Boolean($event))"
                    />
                    {{ i.title }}
                </label>
            </div>
        </div>
    </fieldset>
</template>
