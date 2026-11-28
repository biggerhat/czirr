<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Repeat } from 'lucide-vue-next';
import { computed } from 'vue';
import { EVENT_COLORS, getEventColor, formatEventTime } from '@/lib/calendar';
import type { CalendarEvent } from '@/types/calendar';

const props = defineProps<{
    event: CalendarEvent;
    timezone: string;
    compact?: boolean;
}>();

defineEmits<{
    click: [event: CalendarEvent];
}>();

const colors = computed(
    () => EVENT_COLORS[getEventColor(props.event)] ?? EVENT_COLORS.blue,
);
const isRecurring = computed(
    () => !!props.event.rrule || !!props.event.is_occurrence,
);

// One-off, real events can be dragged to another day (bills, income and repeating events open their editor instead).
const page = usePage();
const draggable = computed(
    () =>
        typeof props.event.id === 'number' &&
        !isRecurring.value &&
        !props.event.source &&
        ((page.props.permissions as string[] | undefined) ?? []).includes(
            'events.edit',
        ),
);
function onDragStart(e: DragEvent) {
    e.dataTransfer?.setData(
        'application/x-czirr-event',
        String(props.event.id),
    );
    if (e.dataTransfer) e.dataTransfer.effectAllowed = 'move';
}
</script>

<template>
    <button
        :class="[
            'w-full cursor-pointer truncate rounded-md border text-left font-medium transition-opacity hover:opacity-80',
            compact
                ? 'px-1 py-px text-[10px] leading-tight sm:px-1.5 sm:py-0.5 sm:text-xs sm:leading-normal'
                : 'px-1.5 py-0.5 text-xs',
            colors.bg,
            colors.text,
            colors.border,
        ]"
        :draggable="draggable"
        @dragstart="draggable && onDragStart($event)"
        @click.stop="$emit('click', event)"
    >
        <span
            v-if="!event.is_all_day"
            :class="compact ? 'mr-1 hidden sm:inline' : 'mr-1'"
        >
            {{ formatEventTime(event.starts_at, timezone) }}
        </span>
        <Repeat
            v-if="isRecurring"
            :class="
                compact
                    ? 'mr-0.5 hidden h-3 w-3 align-text-bottom sm:inline-block'
                    : 'mr-0.5 inline-block h-3 w-3 align-text-bottom'
            "
        />
        <span>{{ event.title }}</span>
    </button>
</template>
