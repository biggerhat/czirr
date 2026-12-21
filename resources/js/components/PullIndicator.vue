<script setup lang="ts">
import { RefreshCw } from 'lucide-vue-next';
import { usePullToRefresh } from '@/composables/usePullToRefresh';

const { pull, refreshing, TRIGGER } = usePullToRefresh();
</script>

<template>
    <div
        v-if="pull > 4 || refreshing"
        class="pointer-events-none fixed inset-x-0 top-2 z-[65] flex justify-center md:hidden"
        :style="{ transform: `translateY(${Math.min(pull, TRIGGER) - 8}px)` }"
        role="status"
    >
        <span
            class="flex size-10 items-center justify-center rounded-full border bg-popover shadow-md"
        >
            <RefreshCw
                class="size-5 text-primary"
                :class="refreshing ? 'animate-spin' : ''"
                :style="
                    refreshing
                        ? {}
                        : {
                              transform: `rotate(${pull * 4}deg)`,
                              opacity: Math.min(1, pull / TRIGGER),
                          }
                "
                aria-hidden="true"
            />
            <span class="sr-only">{{
                refreshing ? 'Refreshing' : 'Pull to refresh'
            }}</span>
        </span>
    </div>
</template>
