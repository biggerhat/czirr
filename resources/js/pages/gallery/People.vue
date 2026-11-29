<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Images, User } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

type Card = {
    kind: 'member' | 'guest';
    id: number;
    name: string;
    color: string | null;
    count: number;
    cover: string | null;
    href: string;
};

defineProps<{ people: Card[] }>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Gallery', href: '/gallery' },
    { title: 'People' },
];
</script>

<template>
    <Head title="People in photos" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-5 p-3 sm:p-6">
            <div>
                <h1 class="text-2xl font-semibold">People</h1>
                <p class="text-sm text-muted-foreground">
                    Everyone tagged in your photos and videos. Tap a face to see
                    all of theirs.
                </p>
            </div>

            <p v-if="people.length === 0" class="text-sm text-muted-foreground">
                Nobody is tagged yet. Open a photo and use “Who's in it”.
            </p>

            <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                <li v-for="p in people" :key="`${p.kind}-${p.id}`">
                    <Link
                        :href="p.href"
                        class="group block overflow-hidden rounded-lg border transition-colors hover:border-primary focus-visible:ring-2 focus-visible:ring-ring"
                        :class="p.count === 0 ? 'opacity-60' : ''"
                    >
                        <div class="relative aspect-square bg-muted">
                            <img
                                v-if="p.cover"
                                :src="p.cover"
                                alt=""
                                loading="lazy"
                                class="h-full w-full object-cover transition-transform group-hover:scale-105"
                            />
                            <div
                                v-else
                                class="flex h-full w-full items-center justify-center text-muted-foreground"
                            >
                                <User class="size-10" aria-hidden="true" />
                            </div>
                        </div>
                        <div class="p-2.5">
                            <div class="truncate font-medium">{{ p.name }}</div>
                            <div
                                class="flex items-center gap-1 text-xs text-muted-foreground"
                            >
                                <Images class="size-3" aria-hidden="true" />
                                {{ p.count }}
                                {{ p.count === 1 ? 'item' : 'items' }}
                                <span v-if="p.kind === 'guest'" class="ml-1"
                                    >· friend / family</span
                                >
                            </div>
                        </div>
                    </Link>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
