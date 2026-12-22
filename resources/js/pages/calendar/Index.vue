<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import CalendarAgendaView from '@/components/calendar/CalendarAgendaView.vue';
import CalendarDayView from '@/components/calendar/CalendarDayView.vue';
import CalendarEventDetail from '@/components/calendar/CalendarEventDetail.vue';
import CalendarEventModal from '@/components/calendar/CalendarEventModal.vue';
import type { EntryType } from '@/components/calendar/CalendarEventModal.vue';
import CalendarMonthView from '@/components/calendar/CalendarMonthView.vue';
import CalendarToolbar from '@/components/calendar/CalendarToolbar.vue';
import CalendarWeekView from '@/components/calendar/CalendarWeekView.vue';
import FindTimeDialog from '@/components/calendar/FindTimeDialog.vue';
import FlyerScanDialog from '@/components/calendar/FlyerScanDialog.vue';
import HolidaysDialog from '@/components/calendar/HolidaysDialog.vue';
import { Skeleton } from '@/components/ui/skeleton';
import { useCalendar } from '@/composables/useCalendar';
import { useSwipe } from '@/composables/useSwipe';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import { toLocalDateString } from '@/lib/calendar';
import type { BreadcrumbItem } from '@/types';
import type { BudgetCategory } from '@/types/budgeting';
import type {
    FamilyMember,
    CalendarEvent,
    EditMode,
    EventType,
} from '@/types/calendar';

defineProps<{
    holidays: { country: string | null; countries: string[]; canEdit: boolean };
    familyMembers: FamilyMember[];
    budgetCategories: BudgetCategory[];
    eventTypes: EventType[];
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Calendar' }];
const firstLoadDone = ref(false);
const showFlyerScan = ref(false);
const showHolidays = ref(false);

const {
    view,
    currentDate,
    timezone,
    calendarTitle,
    eventsByDate,
    isLoading,
    showEventModal,
    showEventDetail,
    editingEvent,
    selectedEvent,
    defaultDate,
    editMode,
    occurrenceStart,
    goToday,
    goPrev,
    goNext,
    openCreateModal,
    openEditModal,
    openEventDetail,
    loadEvents,
    onEventSaved,
    refresh,
    onEventDeleted,
    hiddenSources,
    toggleSource,
    hiddenEventTypes,
    toggleEventType,
} = useCalendar();

watch(isLoading, (loading) => {
    if (!loading) firstLoadDone.value = true;
});

const { onTouchStart: swipeStart, onTouchEnd: swipeEnd } = useSwipe(
    goNext,
    goPrev,
);

function onHolidaysSaved() {
    router.reload({ only: ['holidays'] });
    refresh();
}

const defaultEntryType = ref<EntryType>('event');
const showFindTime = ref(false);
const prefill = ref<{
    start: string;
    end: string;
    memberIds: number[];
} | null>(null);

function handlePickTime(slot: {
    date: string;
    start: string;
    end: string;
    memberIds: number[];
}) {
    prefill.value = {
        start: slot.start,
        end: slot.end,
        memberIds: slot.memberIds,
    };
    defaultEntryType.value = 'event';
    defaultDate.value = slot.date;
    editingEvent.value = null;
    setTimeout(() => (showEventModal.value = true), 250);
}

function handleSelectDate(date: string) {
    defaultEntryType.value = 'event';
    openCreateModal(date);
}

function handleNewEvent() {
    defaultEntryType.value = 'event';
    openCreateModal();
}

function handleEditFromDetail(
    event: CalendarEvent,
    mode: EditMode | null,
    occStart: string | null,
) {
    showEventDetail.value = false;
    setTimeout(() => {
        defaultEntryType.value = 'event';
        openEditModal(event, mode ?? undefined, occStart ?? undefined);
    }, 350);
}

function handleLogExpense(event: CalendarEvent) {
    showEventDetail.value = false;
    const eventDate = toLocalDateString(new Date(event.starts_at), timezone);
    setTimeout(() => {
        defaultEntryType.value = 'expense';
        defaultDate.value = eventDate;
        editingEvent.value = null;
        showEventModal.value = true;
    }, 350);
}

function handleAddIncome() {
    showEventDetail.value = false;
    setTimeout(() => {
        defaultEntryType.value = 'income';
        defaultDate.value = null;
        editingEvent.value = null;
        showEventModal.value = true;
    }, 350);
}

// Drag an event onto another day (month view).
async function handleMoveEvent(id: number, date: string) {
    const res = await api('PATCH', `/events/${id}/move`, { date, timezone });
    if (res.ok) loadEvents();
}

function handleBudgetSaved() {
    // Reload calendar events since bills/incomes create linked events
    loadEvents();
}
</script>

<template>
    <Head title="Calendar" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-4 p-2 sm:p-4">
            <h1 class="sr-only">Calendar</h1>
            <CalendarToolbar
                :title="calendarTitle"
                :view="view"
                :hidden-sources="hiddenSources"
                :event-types="eventTypes"
                :hidden-event-types="hiddenEventTypes"
                @prev="goPrev"
                @next="goNext"
                @today="goToday"
                @update:view="view = $event"
                @new-event="handleNewEvent"
                @scan-flyer="showFlyerScan = true"
<<<<<<< HEAD
                @find-time="showFindTime = true"
=======
                @edit-holidays="showHolidays = true"
>>>>>>> 2d9e0d5 (feat: public holidays on the calendar, automatically)
                @toggle-source="toggleSource"
                @toggle-event-type="toggleEventType"
            />

            <!-- First load shows a grid-shaped placeholder; later reloads (drag, save) keep the calendar on screen. -->
            <div
                v-if="isLoading && !firstLoadDone"
                class="space-y-2"
                aria-busy="true"
                aria-label="Loading calendar"
            >
                <Skeleton class="h-8 w-full" />
                <div class="grid grid-cols-7 gap-1">
                    <Skeleton v-for="n in 35" :key="n" class="h-20 sm:h-28" />
                </div>
            </div>

            <div
                v-else
                :class="{ 'opacity-60 transition-opacity': isLoading }"
                @touchstart.passive="swipeStart"
                @touchend="swipeEnd"
            >
                <CalendarMonthView
                    v-if="view === 'month'"
                    :current-date="currentDate"
                    :events-by-date="eventsByDate"
                    :timezone="timezone"
                    @select-event="openEventDetail"
                    @select-date="handleSelectDate"
                    @move-event="handleMoveEvent"
                />

                <CalendarWeekView
                    v-if="view === 'week'"
                    :current-date="currentDate"
                    :events-by-date="eventsByDate"
                    :timezone="timezone"
                    @select-event="openEventDetail"
                    @select-date="handleSelectDate"
                />

                <CalendarDayView
                    v-if="view === 'day'"
                    :current-date="currentDate"
                    :events-by-date="eventsByDate"
                    :timezone="timezone"
                    @select-event="openEventDetail"
                    @select-date="handleSelectDate"
                />

                <CalendarAgendaView
                    v-if="view === 'agenda'"
                    :current-date="currentDate"
                    :events-by-date="eventsByDate"
                    :timezone="timezone"
                    @select-event="openEventDetail"
                />
            </div>

            <CalendarEventModal
                :event="editingEvent"
                :open="showEventModal"
                :timezone="timezone"
                :family-members="familyMembers"
                :categories="budgetCategories"
                :event-types="eventTypes"
                :default-date="defaultDate"
                :default-entry-type="defaultEntryType"
                :edit-mode="editMode"
                :occurrence-start="occurrenceStart"
                :prefill="prefill"
                @update:open="
                    showEventModal = $event;
                    if (!$event) prefill = null;
                "
                @saved="onEventSaved"
                @budget-saved="handleBudgetSaved"
            />

<<<<<<< HEAD
            <FindTimeDialog
                :open="showFindTime"
                :timezone="timezone"
                :family-members="familyMembers"
                @update:open="showFindTime = $event"
                @pick="handlePickTime"
            />

=======
            <HolidaysDialog
                :open="showHolidays"
                :country="holidays.country"
                :countries="holidays.countries"
                @update:open="showHolidays = $event"
                @saved="onHolidaysSaved"
            />
>>>>>>> 2d9e0d5 (feat: public holidays on the calendar, automatically)
            <FlyerScanDialog
                :open="showFlyerScan"
                :timezone="timezone"
                @update:open="showFlyerScan = $event"
                @saved="refresh"
            />

            <CalendarEventDetail
                :event="selectedEvent"
                :open="showEventDetail"
                :timezone="timezone"
                @update:open="showEventDetail = $event"
                @edit="handleEditFromDetail"
                @delete="onEventDeleted"
                @log-expense="handleLogExpense"
                @add-income="handleAddIncome"
            />
        </div>
    </AppLayout>
</template>
