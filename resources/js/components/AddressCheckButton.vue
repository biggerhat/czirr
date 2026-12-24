<script setup lang="ts">
import { MapPin } from '@lucide/vue';
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';

export interface AddressMatch {
    formatted: string;
    line1: string;
    city: string;
    state: string;
    zip: string;
    lat: number | null;
    lon: number | null;
}

const props = defineProps<{ query: string }>();
const emit = defineEmits<{ picked: [match: AddressMatch] }>();

const busy = ref(false);
const matches = ref<AddressMatch[]>([]);
const message = ref<string | null>(null);

// A new answer is only meaningful for the text it was asked about.
watch(
    () => props.query,
    () => {
        matches.value = [];
        message.value = null;
    },
);

async function check() {
    busy.value = true;
    matches.value = [];
    message.value = null;
    try {
        const res = await fetch(
            `/address/check?q=${encodeURIComponent(props.query.trim())}`,
            { headers: { Accept: 'application/json' } },
        );
        const data = await res.json().catch(() => null);
        if (res.ok && data?.matches?.length) {
            matches.value = data.matches;
        } else {
            message.value =
                data?.message ?? 'The address check did not work. Try again.';
        }
    } catch {
        message.value = 'No connection. Try again, or keep it as typed.';
    } finally {
        busy.value = false;
    }
}

function pick(match: AddressMatch) {
    emit('picked', match);
    matches.value = [];
    message.value = 'Address updated.';
}
</script>

<template>
    <div class="space-y-2">
        <Button
            type="button"
            variant="outline"
            size="sm"
            :disabled="busy || query.trim().length < 5"
            @click="check"
        >
            <MapPin class="size-4" />
            {{ busy ? 'Checking…' : 'Check address' }}
        </Button>

        <div role="status" aria-live="polite" class="space-y-2">
            <ul v-if="matches.length" class="space-y-1.5">
                <li
                    v-for="m in matches"
                    :key="m.formatted"
                    class="flex items-center justify-between gap-2 rounded-lg border bg-muted/40 px-3 py-2 text-sm"
                >
                    <span class="min-w-0 break-words">{{ m.formatted }}</span>
                    <Button
                        type="button"
                        size="sm"
                        class="shrink-0"
                        @click="pick(m)"
                    >
                        Use this
                    </Button>
                </li>
            </ul>
            <p v-if="message" class="text-sm text-muted-foreground">
                {{ message }}
            </p>
        </div>
    </div>
</template>
