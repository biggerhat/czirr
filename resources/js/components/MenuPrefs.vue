<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Checkbox } from '@/components/ui/checkbox';
import { usePermissions } from '@/composables/usePermissions';
import { api } from '@/lib/api';
import { MAX_TABS, TAB_CHOICES } from '@/lib/navCatalog';

/** Settings → Appearance: a simpler sidebar, and which four places sit in the phone's bottom bar. */
const page = usePage();
const { can } = usePermissions();
const saved = computed(
    () =>
        (page.props as { navPrefs?: { simple: boolean; tabs: string[] } })
            .navPrefs ?? { simple: false, tabs: [] },
);

const simple = ref(saved.value.simple);
const tabs = ref<string[]>([...saved.value.tabs]);
const busy = ref(false);

const choices = computed(() =>
    TAB_CHOICES.filter((t) => !t.permission || can(t.permission)),
);

async function save() {
    busy.value = true;
    const res = await api(
        'PUT',
        '/settings/navigation',
        { simple: simple.value, tabs: tabs.value },
        { toast: 'Menu saved' },
    );
    busy.value = false;
    if (res.ok) router.reload({ only: ['navPrefs'] });
}

function toggleTab(href: string, on: boolean) {
    if (on && tabs.value.length >= MAX_TABS) return;
    tabs.value = on
        ? [...tabs.value, href]
        : tabs.value.filter((h) => h !== href);
    save();
}

function setSimple(on: boolean) {
    simple.value = on;
    save();
}
</script>

<template>
    <fieldset class="space-y-4" :disabled="busy">
        <legend class="text-sm font-medium">Menu</legend>

        <label class="flex items-start gap-3 text-sm">
            <Checkbox
                :model-value="simple"
                class="mt-0.5"
                @update:model-value="setSimple(Boolean($event))"
            />
            <span>
                <span class="font-medium">Simple menu</span>
                <span class="block text-muted-foreground">
                    Only show Home, Calendar, My Day, Lists, Photos, Recipes and
                    Meals in the sidebar. Everything is still there if you
                    search (Ctrl+K) or open it from a link.
                </span>
            </span>
        </label>

        <div class="space-y-2">
            <p class="text-sm font-medium">Phone bottom bar</p>
            <p class="text-sm text-muted-foreground">
                Choose up to {{ MAX_TABS }}. Leave all unticked for the default
                (Home, Calendar, My Day, Lists).
            </p>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                <label
                    v-for="t in choices"
                    :key="t.href"
                    class="flex items-center gap-2 rounded-xl border bg-card px-3 py-2 text-sm"
                    :class="
                        !tabs.includes(t.href) && tabs.length >= MAX_TABS
                            ? 'opacity-50'
                            : ''
                    "
                >
                    <Checkbox
                        :model-value="tabs.includes(t.href)"
                        :disabled="
                            !tabs.includes(t.href) && tabs.length >= MAX_TABS
                        "
                        @update:model-value="toggleTab(t.href, Boolean($event))"
                    />
                    <component
                        :is="t.icon"
                        class="size-4 text-muted-foreground"
                    />
                    {{ t.title }}
                </label>
            </div>
        </div>
    </fieldset>
</template>
