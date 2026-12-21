<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <main
        class="flex min-h-svh flex-col items-center justify-center gap-6 bg-gradient-to-b from-primary/10 via-background to-background p-4 sm:p-6 md:p-10"
    >
        <div class="w-full max-w-sm">
            <div class="flex flex-col gap-6">
                <Link
                    href="/"
                    class="flex flex-col items-center gap-3 rounded-lg focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <span
                        class="flex size-14 items-center justify-center rounded-2xl bg-primary text-primary-foreground shadow-md"
                    >
                        <AppLogoIcon class="size-9 fill-current" />
                    </span>
                    <span class="text-lg font-semibold tracking-tight"
                        >Czirr Family</span
                    >
                </Link>

                <div class="rounded-2xl border bg-card p-6 shadow-sm">
                    <div class="mb-6 space-y-1.5 text-center">
                        <h1 class="text-xl font-semibold tracking-tight">
                            {{ title }}
                        </h1>
                        <p
                            v-if="description"
                            class="text-sm text-muted-foreground"
                        >
                            {{ description }}
                        </p>
                    </div>
                    <slot />
                </div>

                <p class="text-center text-xs text-muted-foreground">
                    Chores, meals, calendars and memories — all in one place.
                </p>
            </div>
        </div>
    </main>
</template>
