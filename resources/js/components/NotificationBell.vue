<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Bell } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { api } from '@/lib/api';

type Item = {
    id: string;
    title: string;
    body: string;
    url: string;
    read: boolean;
    at: string | null;
};

const open = ref(false);
const unread = ref(0);
const items = ref<Item[]>([]);

async function load() {
    try {
        const res = await fetch('/notifications', {
            headers: { Accept: 'application/json' },
        });
        if (!res.ok) return;
        const data = (await res.json()) as { unread: number; items: Item[] };
        unread.value = data.unread;
        items.value = data.items;
    } catch {
        // offline: keep what we have
    }
}

async function go(item: Item) {
    open.value = false;
    if (!item.read) {
        item.read = true;
        unread.value = Math.max(0, unread.value - 1);
        void api('POST', `/notifications/${item.id}/read`);
    }
    router.visit(item.url);
}

async function readAll() {
    await api('POST', '/notifications/read');
    items.value.forEach((i) => (i.read = true));
    unread.value = 0;
}

function ago(iso: string | null): string {
    if (!iso) return '';
    const mins = Math.round((Date.now() - new Date(iso).getTime()) / 60000);
    if (mins < 1) return 'just now';
    if (mins < 60) return `${mins}m ago`;
    if (mins < 1440) return `${Math.round(mins / 60)}h ago`;
    return `${Math.round(mins / 1440)}d ago`;
}

const refresh = () => {
    if (document.visibilityState === 'visible') void load();
};
onMounted(() => {
    void load();
    document.addEventListener('visibilitychange', refresh);
});
onBeforeUnmount(() =>
    document.removeEventListener('visibilitychange', refresh),
);
</script>

<template>
    <Popover v-model:open="open" @update:open="open && load()">
        <PopoverTrigger as-child>
            <Button
                variant="outline"
                size="icon"
                class="relative"
                :aria-label="
                    unread
                        ? `Notifications (${unread} unread)`
                        : 'Notifications'
                "
            >
                <Bell class="size-4" />
                <span
                    v-if="unread"
                    class="absolute -top-1 -right-1 flex min-w-4 items-center justify-center rounded-full bg-red-700 px-1 text-[10px] leading-4 font-semibold text-white"
                    aria-hidden="true"
                    >{{ unread > 9 ? '9+' : unread }}</span
                >
            </Button>
        </PopoverTrigger>
        <PopoverContent align="end" class="w-80 p-0">
            <div class="flex items-center justify-between border-b px-3 py-2">
                <p class="text-sm font-medium">Notifications</p>
                <button
                    v-if="unread"
                    type="button"
                    class="text-xs text-muted-foreground underline"
                    @click="readAll"
                >
                    Mark all read
                </button>
            </div>
            <p
                v-if="!items.length"
                class="px-3 py-8 text-center text-sm text-muted-foreground"
            >
                You're all caught up.
            </p>
            <ul v-else class="max-h-96 divide-y overflow-y-auto">
                <li v-for="n in items" :key="n.id">
                    <button
                        type="button"
                        class="flex w-full gap-2 px-3 py-2 text-left hover:bg-accent"
                        @click="go(n)"
                    >
                        <span
                            class="mt-1.5 size-2 shrink-0 rounded-full"
                            :class="
                                n.read ? 'bg-transparent' : 'bg-destructive'
                            "
                            aria-hidden="true"
                        />
                        <span class="min-w-0 flex-1">
                            <span
                                class="block truncate text-sm"
                                :class="n.read ? '' : 'font-medium'"
                                >{{ n.title }}</span
                            >
                            <span
                                class="block truncate text-xs text-muted-foreground"
                                >{{ n.body }}</span
                            >
                            <span class="text-xs text-muted-foreground">{{
                                ago(n.at)
                            }}</span>
                        </span>
                    </button>
                </li>
            </ul>
        </PopoverContent>
    </Popover>
</template>
