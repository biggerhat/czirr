<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { onMounted } from 'vue';
import PageShell from '@/components/PageShell.vue';
import { useWhatsNew } from '@/composables/useWhatsNew';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

type Release = {
    id: string;
    date: string;
    title: string;
    summary: string | null;
    items: { type: 'new' | 'better' | 'fixed'; text: string }[];
    behind: string[];
};

defineProps<{ releases: Release[] }>();

const breadcrumbs: BreadcrumbItem[] = [{ title: "What's new" }];

const { markSeen } = useWhatsNew();
onMounted(markSeen);

const TYPES = {
    new: { label: 'New', classes: 'bg-primary/10 text-primary' },
    better: { label: 'Improved', classes: 'bg-muted text-foreground' },
    fixed: { label: 'Fixed', classes: 'bg-success/10 text-success' },
} as const;

function formatDate(iso: string): string {
    return new Date(`${iso}T00:00:00`).toLocaleDateString(undefined, {
        month: 'long',
        day: 'numeric',
        year: 'numeric',
    });
}
</script>

<template>
    <Head title="What's new" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="md">
            <h1 class="text-2xl font-semibold tracking-tight">What's new</h1>
            <p class="text-sm text-muted-foreground">
                The latest changes to the family app, newest first.
            </p>

            <ol class="mt-6 space-y-8">
                <li
                    v-for="(r, index) in releases"
                    :key="r.id"
                    class="rounded-xl border bg-card p-4 sm:p-5"
                >
                    <header>
                        <p class="text-xs text-muted-foreground">
                            {{ formatDate(r.date) }}
                            <span
                                v-if="index === 0"
                                class="ml-2 rounded-full bg-primary/10 px-2 py-0.5 font-medium text-primary"
                                >Latest</span
                            >
                        </p>
                        <h2 class="mt-0.5 text-lg font-semibold">
                            {{ r.title }}
                        </h2>
                        <p
                            v-if="r.summary"
                            class="text-sm text-muted-foreground"
                        >
                            {{ r.summary }}
                        </p>
                    </header>

                    <ul class="mt-3 space-y-2">
                        <li
                            v-for="(item, i) in r.items"
                            :key="i"
                            class="flex items-start gap-2 text-sm"
                        >
                            <span
                                class="mt-0.5 w-[4.5rem] shrink-0 rounded-md px-1.5 py-0.5 text-center text-xs font-medium"
                                :class="TYPES[item.type].classes"
                                >{{ TYPES[item.type].label }}</span
                            >
                            <span class="min-w-0 break-words">{{
                                item.text
                            }}</span>
                        </li>
                    </ul>

                    <details v-if="r.behind.length" class="mt-3 text-sm">
                        <summary
                            class="cursor-pointer text-muted-foreground hover:text-foreground"
                        >
                            Behind the scenes
                        </summary>
                        <ul
                            class="mt-2 list-disc space-y-1 pl-5 text-muted-foreground"
                        >
                            <li v-for="(line, i) in r.behind" :key="i">
                                {{ line }}
                            </li>
                        </ul>
                    </details>
                </li>
            </ol>
        </PageShell>
    </AppLayout>
</template>
