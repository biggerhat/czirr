<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, Filter, Plus } from 'lucide-vue-next';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { CalendarView, EventType } from '@/types/calendar';

const props = defineProps<{
    title: string;
    view: CalendarView;
    hiddenSources: Set<string>;
    eventTypes: EventType[];
    hiddenEventTypes: Set<number>;
}>();

const page = usePage<{ scanEnabled?: boolean }>();

const emit = defineEmits<{
    'scan-flyer': [];
<<<<<<< HEAD
    'find-time': [];
=======
    'edit-holidays': [];
>>>>>>> 2d9e0d5 (feat: public holidays on the calendar, automatically)
    prev: [];
    next: [];
    today: [];
    'update:view': [view: CalendarView];
    'new-event': [];
    'toggle-source': [source: string];
    'toggle-event-type': [id: number];
}>();

const hasActiveFilter = computed(
    () => props.hiddenSources.size > 0 || props.hiddenEventTypes.size > 0,
);

const views: { label: string; value: CalendarView }[] = [
    { label: 'Month', value: 'month' },
    { label: 'Week', value: 'week' },
    { label: 'Day', value: 'day' },
    { label: 'Agenda', value: 'agenda' },
];
</script>

<template>
    <div class="space-y-2 pb-4">
        <!-- Top row: nav + title + desktop actions -->
        <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-2">
                <Button
                    aria-label="Previous"
                    variant="outline"
                    size="icon"
                    @click="$emit('prev')"
                >
                    <ChevronLeft class="h-4 w-4" />
                </Button>
                <Button
                    aria-label="Next"
                    variant="outline"
                    size="icon"
                    @click="$emit('next')"
                >
                    <ChevronRight class="h-4 w-4" />
                </Button>
                <Button variant="outline" size="sm" @click="$emit('today')">
                    Today
                </Button>
                <h2 class="ml-2 hidden text-lg font-semibold sm:block">
                    {{ title }}
                </h2>
            </div>

            <div class="flex items-center gap-2">
                <div
                    class="hidden overflow-hidden rounded-lg border border-border sm:flex"
                >
                    <button
                        v-for="v in views"
                        :key="v.value"
                        :class="[
                            'px-3 py-1.5 text-sm font-medium transition-colors',
                            view === v.value
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:bg-muted',
                        ]"
                        @click="$emit('update:view', v.value)"
                    >
                        {{ v.label }}
                    </button>
                </div>
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button
                            variant="outline"
                            size="icon"
                            class="relative"
                            aria-label="Filter calendars"
                        >
                            <Filter class="h-4 w-4" />
                            <span
                                v-if="hasActiveFilter"
                                class="absolute -top-0.5 -right-0.5 h-2 w-2 rounded-full bg-primary"
                            />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-48">
                        <DropdownMenuLabel>Show on calendar</DropdownMenuLabel>
                        <DropdownMenuCheckboxItem
                            :model-value="!hiddenSources.has('bill')"
                            @update:model-value="emit('toggle-source', 'bill')"
                        >
                            Bills
                        </DropdownMenuCheckboxItem>
                        <DropdownMenuCheckboxItem
                            :model-value="!hiddenSources.has('income')"
                            @update:model-value="
                                emit('toggle-source', 'income')
                            "
                        >
                            Income
                        </DropdownMenuCheckboxItem>
                        <DropdownMenuCheckboxItem
                            :model-value="!hiddenSources.has('subscription')"
                            @update:model-value="
                                emit('toggle-source', 'subscription')
                            "
                        >
                            Subscribed calendars
                        </DropdownMenuCheckboxItem>
                        <DropdownMenuCheckboxItem
                            :model-value="!hiddenSources.has('holiday')"
                            @update:model-value="
                                emit('toggle-source', 'holiday')
                            "
                        >
                            Holidays
                        </DropdownMenuCheckboxItem>
                        <template v-if="eventTypes.length > 0">
                            <DropdownMenuSeparator />
                            <DropdownMenuLabel>Event types</DropdownMenuLabel>
                            <DropdownMenuCheckboxItem
                                v-for="et in eventTypes"
                                :key="et.id"
                                :model-value="!hiddenEventTypes.has(et.id)"
                                @update:model-value="
                                    emit('toggle-event-type', et.id)
                                "
                            >
                                {{ et.name }}
                            </DropdownMenuCheckboxItem>
                        </template>
                        <DropdownMenuSeparator />
                        <Link
                            href="/calendar/subscriptions"
                            class="block rounded-sm px-2 py-1.5 text-sm hover:bg-accent"
                        >
                            Subscribe to a calendar…
                        </Link>
<<<<<<< HEAD
                        <DropdownMenuItem @select="emit('find-time')">
                            Find a time…
=======
                        <DropdownMenuItem @select="emit('edit-holidays')">
                            Holidays…
>>>>>>> 2d9e0d5 (feat: public holidays on the calendar, automatically)
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            v-if="page.props.scanEnabled"
                            @select="emit('scan-flyer')"
                        >
                            Scan a flyer…
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
                <Button
                    size="sm"
                    aria-label="New event"
                    @click="$emit('new-event')"
                >
                    <Plus class="h-4 w-4 sm:mr-1" />
                    <span class="hidden sm:inline">New Event</span>
                </Button>
            </div>
        </div>

        <!-- Mobile second row: title + view toggle -->
        <div class="flex flex-col gap-2 sm:hidden">
            <h2 class="text-sm font-semibold">{{ title }}</h2>
            <div
                class="grid grid-cols-4 overflow-hidden rounded-lg border border-border"
                role="group"
                aria-label="Calendar view"
            >
                <button
                    v-for="v in views"
                    :key="v.value"
                    :class="[
                        'min-h-10 px-2 py-2 text-sm font-medium transition-colors',
                        view === v.value
                            ? 'bg-primary text-primary-foreground'
                            : 'text-muted-foreground hover:bg-muted',
                    ]"
                    :aria-pressed="view === v.value"
                    @click="$emit('update:view', v.value)"
                >
                    {{ v.label }}
                </button>
            </div>
        </div>
    </div>
</template>
