<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { PartyPopper } from 'lucide-vue-next';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { api } from '@/lib/api';

// Public page behind an unguessable link: no account, no sidebar, nothing about the family beyond what the host shared.
type Dish = {
    id: number;
    name: string;
    category: string | null;
    taken: boolean;
};

const props = defineProps<{
    token: string;
    closed: boolean;
    party: {
        title: string;
        when: string;
        location: string | null;
        host_name: string | null;
        description: string | null;
        potluck: boolean;
    };
    dishes: Dish[];
    categories: string[];
}>();

const name = ref('');
const status = ref<'yes' | 'maybe' | 'no' | ''>('');
const size = ref(1);
const note = ref('');
const dishId = ref<number | ''>('');
const newDish = ref('');
const newCat = ref('');
const saving = ref(false);
const done = ref(false);
const error = ref<string | null>(null);

async function send() {
    if (!status.value) {
        error.value = 'Please choose whether you can come.';
        return;
    }
    saving.value = true;
    error.value = null;
    const res = await api('POST', `/rsvp/${props.token}`, {
        name: name.value,
        status: status.value,
        party_size: status.value === 'no' ? 1 : size.value || 1,
        note: note.value || null,
        dish_id: dishId.value || null,
        new_dish: newDish.value || null,
        new_dish_category: newCat.value || null,
    });
    saving.value = false;
    if (!res.ok) {
        error.value = res.message ?? 'Something went wrong. Please try again.';
        return;
    }
    done.value = true;
}
</script>

<template>
    <Head :title="`RSVP · ${party.title}`">
        <meta name="robots" content="noindex,nofollow" />
    </Head>
    <div class="min-h-screen bg-background text-foreground">
        <main class="mx-auto max-w-lg space-y-5 p-4 pt-8">
            <header class="space-y-1 text-center">
                <PartyPopper class="mx-auto size-8 text-primary" />
                <h1 class="font-display text-3xl font-semibold">
                    {{ party.title }}
                </h1>
                <p class="text-muted-foreground">{{ party.when }}</p>
                <p v-if="party.location">{{ party.location }}</p>
                <p v-if="party.host_name" class="text-sm text-muted-foreground">
                    Hosted by {{ party.host_name }}
                </p>
                <p
                    v-if="party.description"
                    class="pt-2 text-sm whitespace-pre-line"
                >
                    {{ party.description }}
                </p>
            </header>

            <p
                v-if="closed"
                class="rounded-2xl border bg-card p-4 text-center shadow-card"
            >
                RSVPs for this gathering are closed.
            </p>

            <p
                v-else-if="done"
                class="rounded-2xl border bg-card p-4 text-center shadow-card"
                role="status"
            >
                Thanks, {{ name }}! Your answer is saved. You can use this page
                again with the same name to change it.
            </p>

            <form
                v-else
                class="space-y-4 rounded-2xl border bg-card p-4 shadow-card"
                @submit.prevent="send"
            >
                <label class="block space-y-1 text-sm font-medium">
                    Your name
                    <Input v-model="name" maxlength="80" required />
                </label>

                <fieldset class="space-y-1">
                    <legend class="text-sm font-medium">Can you come?</legend>
                    <div class="grid grid-cols-3 gap-2">
                        <button
                            v-for="o in [
                                ['yes', 'Yes'],
                                ['maybe', 'Maybe'],
                                ['no', 'No'],
                            ] as const"
                            :key="o[0]"
                            type="button"
                            class="rounded-xl border px-3 py-2 text-sm font-medium"
                            :class="
                                status === o[0]
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'bg-background'
                            "
                            :aria-pressed="status === o[0]"
                            @click="status = o[0]"
                        >
                            {{ o[1] }}
                        </button>
                    </div>
                </fieldset>

                <label
                    v-if="status === 'yes' || status === 'maybe'"
                    class="block space-y-1 text-sm font-medium"
                >
                    How many people (including you)?
                    <Input
                        v-model.number="size"
                        type="number"
                        min="1"
                        max="20"
                    />
                </label>

                <template
                    v-if="
                        party.potluck &&
                        (status === 'yes' || status === 'maybe')
                    "
                >
                    <label class="block space-y-1 text-sm font-medium">
                        What will you bring?
                        <select
                            v-model="dishId"
                            class="w-full rounded-md border border-input bg-background px-3 py-2"
                        >
                            <option value="">Not sure yet</option>
                            <option
                                v-for="d in dishes"
                                :key="d.id"
                                :value="d.id"
                                :disabled="d.taken"
                            >
                                {{ d.name
                                }}{{ d.category ? ` (${d.category})` : ''
                                }}{{ d.taken ? ' — taken' : '' }}
                            </option>
                        </select>
                    </label>
                    <div class="grid grid-cols-[1fr_auto] gap-2">
                        <label class="block space-y-1 text-sm font-medium">
                            Or something else
                            <Input
                                v-model="newDish"
                                maxlength="80"
                                placeholder="Lemonade"
                            />
                        </label>
                        <label class="block space-y-1 text-sm font-medium">
                            Type
                            <select
                                v-model="newCat"
                                class="w-full rounded-md border border-input bg-background px-2 py-2"
                            >
                                <option value="">Any</option>
                                <option
                                    v-for="c in categories"
                                    :key="c"
                                    :value="c"
                                >
                                    {{ c }}
                                </option>
                            </select>
                        </label>
                    </div>
                </template>

                <label class="block space-y-1 text-sm font-medium">
                    Note for the host (allergies, etc.)
                    <Textarea v-model="note" rows="2" maxlength="200" />
                </label>

                <p v-if="error" class="text-sm text-destructive" role="alert">
                    {{ error }}
                </p>
                <Button type="submit" class="w-full" :disabled="saving">{{
                    saving ? 'Sending…' : 'Send my answer'
                }}</Button>
            </form>
        </main>
    </div>
</template>
