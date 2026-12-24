<script setup lang="ts">
import { MapPin, Moon, Search, Sunrise, Sunset, Waves, X } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { api } from '@/lib/api';
import {
    dayName,
    weatherIcon,
    type Forecast,
    type WeatherDay,
} from '@/lib/weather';

const props = defineProps<{
    forecast: Forecast | null | undefined;
    configured: boolean;
    canSet: boolean;
}>();

const emit = defineEmits<{ changed: [] }>();

const open = ref(false);
const query = ref('');
const unit = ref<'f' | 'c'>(props.forecast?.unit ?? 'f');
const results = ref<{ name: string; lat: number; lon: number }[]>([]);
const searching = ref(false);
const searched = ref(false);

async function search() {
    if (query.value.trim().length < 2) return;
    searching.value = true;
    try {
        const res = await fetch(
            `/weather/search?q=${encodeURIComponent(query.value.trim())}`,
            { headers: { Accept: 'application/json' } },
        );
        results.value = res.ok ? (await res.json()).results : [];
        searched.value = true;
    } finally {
        searching.value = false;
    }
}

async function pick(r: { name: string; lat: number; lon: number }) {
    const res = await api(
        'PUT',
        '/weather',
        { location: r.name, lat: r.lat, lon: r.lon, unit: unit.value },
        { toast: 'Weather location saved' },
    );
    if (res.ok) {
        open.value = false;
        emit('changed');
    }
}

async function clear() {
    const res = await api('DELETE', '/weather', undefined, {
        toast: 'Weather removed',
    });
    if (res.ok) {
        open.value = false;
        emit('changed');
    }
}

function rainLabel(d: WeatherDay): string {
    return d.rain >= 30 ? `${d.rain}%` : '';
}
</script>

<template>
    <div v-if="configured || canSet" class="rounded-xl border bg-card p-3">
        <div class="mb-2 flex items-center justify-between gap-2">
            <h3 class="font-display text-base font-semibold">Weather</h3>
            <button
                v-if="canSet && configured"
                type="button"
                class="flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                @click="open = true"
            >
                <MapPin class="size-3" />
                {{ forecast?.location ?? 'Change' }}
            </button>
        </div>

        <div v-if="!configured" class="text-sm text-muted-foreground">
            <p>Add your town to see the forecast here.</p>
            <Button size="sm" class="mt-2" @click="open = true">
                <MapPin class="mr-1 size-4" /> Choose location
            </Button>
        </div>

        <p
            v-else-if="forecast === undefined"
            class="text-sm text-muted-foreground"
        >
            Loading…
        </p>
        <p v-else-if="forecast === null" class="text-sm text-muted-foreground">
            Forecast unavailable right now.
        </p>

        <template v-else>
            <div class="flex items-center gap-3">
                <component
                    :is="weatherIcon(forecast.current.icon)"
                    class="size-9 text-primary"
                    aria-hidden="true"
                />
                <div>
                    <p class="text-2xl leading-none font-semibold">
                        {{ forecast.current.temp }}°
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ forecast.current.label }} · high
                        {{ forecast.days[0]?.high }}° / low
                        {{ forecast.days[0]?.low }}°
                    </p>
                </div>
            </div>
            <ul class="mt-3 grid grid-cols-5 gap-1 text-center text-xs">
                <li
                    v-for="(d, i) in forecast.days.slice(1, 6)"
                    :key="d.date"
                    class="rounded-md bg-muted/50 px-1 py-1.5"
                    :title="`${d.label}${d.rain >= 30 ? `, ${d.rain}% chance of rain` : ''}`"
                >
                    <p class="text-muted-foreground">
                        {{ dayName(d.date, i + 1) }}
                    </p>
                    <component
                        :is="weatherIcon(d.icon)"
                        class="mx-auto my-1 size-5"
                        aria-hidden="true"
                    />
                    <p class="font-medium">{{ d.high }}°</p>
                    <p class="text-muted-foreground">{{ d.low }}°</p>
                    <p class="h-4 text-primary">{{ rainLabel(d) }}</p>
                    <span class="sr-only">{{ d.label }}</span>
                </li>
            </ul>

            <div
                v-if="forecast.sky"
                class="mt-3 space-y-1 border-t pt-2 text-xs text-muted-foreground"
                aria-label="Sun, moon and tides"
            >
                <p v-if="forecast.sky.sun?.rise" class="flex flex-wrap gap-x-3">
                    <span class="flex items-center gap-1"
                        ><Sunrise class="size-3.5" aria-hidden="true" />
                        {{ forecast.sky.sun.rise }}</span
                    >
                    <span class="flex items-center gap-1"
                        ><Sunset class="size-3.5" aria-hidden="true" />
                        {{ forecast.sky.sun.set }}</span
                    >
                    <span>{{ forecast.sky.sun.day }} of daylight</span>
                </p>
                <p v-else-if="forecast.sky.sun?.note">
                    {{ forecast.sky.sun.note }}
                </p>
                <p class="flex items-center gap-1">
                    <Moon class="size-3.5" aria-hidden="true" />
                    {{ forecast.sky.moon.name }}
                    ({{ forecast.sky.moon.illumination }}%)<template
                        v-if="forecast.sky.moon.name !== 'Full moon'"
                    >
                        · full {{ forecast.sky.moon.next_full }}</template
                    >
                </p>
                <p v-if="forecast.sky.tides" class="flex items-start gap-1">
                    <Waves
                        class="mt-0.5 size-3.5 shrink-0"
                        aria-hidden="true"
                    />
                    <span
                        >{{
                            forecast.sky.tides.events
                                .map((e) => `${e.type} ${e.time}`)
                                .join(' · ')
                        }}
                        <span class="opacity-80"
                            >({{ forecast.sky.tides.station }})</span
                        ></span
                    >
                </p>
            </div>
        </template>

        <Dialog v-model:open="open">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Weather location</DialogTitle>
                    <DialogDescription>
                        Search for your town. Only the town's approximate
                        coordinates are sent to the free Open-Meteo forecast
                        service.
                    </DialogDescription>
                </DialogHeader>
                <form class="flex gap-2" @submit.prevent="search">
                    <Input
                        v-model="query"
                        placeholder="Town or city"
                        aria-label="Town or city"
                        maxlength="80"
                    />
                    <Button type="submit" :disabled="searching">
                        <Search class="size-4" /><span class="sr-only"
                            >Search</span
                        >
                    </Button>
                </form>
                <div
                    class="flex items-center gap-2 text-sm"
                    role="group"
                    aria-label="Temperature unit"
                >
                    <Button
                        type="button"
                        size="sm"
                        :variant="unit === 'f' ? 'default' : 'outline'"
                        :aria-pressed="unit === 'f'"
                        @click="unit = 'f'"
                        >°F</Button
                    >
                    <Button
                        type="button"
                        size="sm"
                        :variant="unit === 'c' ? 'default' : 'outline'"
                        :aria-pressed="unit === 'c'"
                        @click="unit = 'c'"
                        >°C</Button
                    >
                </div>
                <ul v-if="results.length" class="divide-y rounded-md border">
                    <li v-for="r in results" :key="`${r.lat},${r.lon}`">
                        <button
                            type="button"
                            class="w-full px-3 py-2.5 text-left text-sm hover:bg-accent"
                            @click="pick(r)"
                        >
                            {{ r.name }}
                        </button>
                    </li>
                </ul>
                <p v-else-if="searched" class="text-sm text-muted-foreground">
                    No places found. Try the town name only.
                </p>
                <Button
                    v-if="configured"
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="justify-self-start text-destructive"
                    @click="clear"
                >
                    <X class="mr-1 size-4" /> Remove weather
                </Button>
            </DialogContent>
        </Dialog>
    </div>
</template>
