<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Lightbulb, Plus, SpellCheck, Trash2, Volume2 } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import PageShell from '@/components/PageShell.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useConfirm } from '@/composables/useConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import { confetti } from '@/lib/celebrate';
import type { BreadcrumbItem } from '@/types';

type List = {
    id: number;
    title: string;
    family_member_id: number | null;
    words: string[];
};

const props = defineProps<{
    lists: List[];
    members: { id: number; name: string }[];
    can: { create: boolean; delete: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Game night', href: '/games' },
    { title: 'Spelling' },
];
const { confirm } = useConfirm();
const who = (id: number | null) =>
    props.members.find((m) => m.id === id)?.name ?? null;

// ── practice ────────────────────────────────────────────────────────────────
const queue = ref<string[]>([]);
const title = ref('');
const index = ref(0);
const typed = ref('');
const phase = ref<'ask' | 'right' | 'wrong' | 'retype'>('ask');
const missed = ref<string[]>([]);
const done = ref(false);
const hint = ref<{
    part: string | null;
    meaning: string;
    example: string | null;
} | null>(null);
const hintMsg = ref('');
const input = ref<InstanceType<typeof Input> | null>(null);

const word = computed(() => queue.value[index.value] ?? '');
const practising = computed(() => queue.value.length > 0 && !done.value);
const canSpeak = typeof window !== 'undefined' && 'speechSynthesis' in window;

function say(text: string) {
    if (!canSpeak) return;
    window.speechSynthesis.cancel();
    const u = new SpeechSynthesisUtterance(text);
    u.lang = 'en-US';
    u.rate = 0.85;
    window.speechSynthesis.speak(u);
}

function start(l: { title: string; words: string[] }) {
    // A fresh shuffle each time.
    queue.value = [...l.words].sort(() => Math.random() - 0.5);
    title.value = l.title;
    index.value = 0;
    missed.value = [];
    done.value = false;
    ready();
}

function ready() {
    typed.value = '';
    phase.value = 'ask';
    hint.value = null;
    hintMsg.value = '';
    say(word.value);
    nextTick(() => (input.value?.$el as HTMLInputElement | undefined)?.focus());
}

async function getHint() {
    hintMsg.value = '';
    const res = await fetch(
        `/games/spelling/define?word=${encodeURIComponent(word.value)}`,
        { headers: { Accept: 'application/json' } },
    ).catch(() => null);
    const data = res ? await res.json().catch(() => null) : null;
    if (res?.ok && data?.meaning) hint.value = data;
    else hintMsg.value = data?.message ?? 'No hint right now.';
}

function check() {
    const answer = typed.value.trim().toLowerCase();
    if (!answer) return;
    if (phase.value === 'retype') {
        if (answer === word.value) advance();
        else typed.value = '';

        return;
    }
    if (answer === word.value) {
        phase.value = 'right';
    } else {
        phase.value = 'wrong';
        if (!missed.value.includes(word.value)) missed.value.push(word.value);
    }
}

function advance() {
    if (index.value + 1 >= queue.value.length) {
        done.value = true;
        if (!missed.value.length) confetti();

        return;
    }
    index.value++;
    ready();
}

function retype() {
    typed.value = '';
    phase.value = 'retype';
    nextTick(() => (input.value?.$el as HTMLInputElement | undefined)?.focus());
}

function stop() {
    queue.value = [];
    done.value = false;
    if (canSpeak) window.speechSynthesis.cancel();
}

// ── new list ────────────────────────────────────────────────────────────────
const adding = ref(false);
const form = ref({ title: '', member: '' as number | '', text: '' });
const suggestions = ref<Record<string, string>>({});
const saving = ref(false);
const checking = ref(false);
const error = ref('');

const draftWords = computed(() =>
    form.value.text
        .split(/[\n,;]+/)
        .map((w) => w.trim())
        .filter(Boolean),
);

function openAdd() {
    form.value = { title: '', member: '', text: '' };
    suggestions.value = {};
    error.value = '';
    adding.value = true;
}

async function checkSpelling() {
    checking.value = true;
    suggestions.value = {};
    const res = await api<{ suggestions: Record<string, string> }>(
        'POST',
        '/games/spelling/check',
        { words: draftWords.value.slice(0, 30) },
        { quiet: true },
    );
    checking.value = false;
    suggestions.value = res.data?.suggestions ?? {};
    if (!Object.keys(suggestions.value).length)
        error.value = res.ok ? 'Everything looks right.' : '';
    else error.value = '';
}

function useSuggestion(w: string, s: string) {
    form.value.text = form.value.text.replace(
        new RegExp(`(^|[\\n,;]\\s*)${w}(?=\\s*([\\n,;]|$))`, 'i'),
        `$1${s}`,
    );
    delete suggestions.value[w];
}

async function save() {
    saving.value = true;
    error.value = '';
    const res = await api('POST', '/games/spelling', {
        title: form.value.title,
        family_member_id: form.value.member || null,
        words: draftWords.value,
    });
    saving.value = false;
    if (res.ok) {
        adding.value = false;
        router.reload({ only: ['lists'] });
    } else error.value = res.message ?? 'Could not save that list.';
}

async function remove(l: List) {
    if (!(await confirm(`Delete the list "${l.title}"?`))) return;
    const res = await api('DELETE', `/games/spelling/${l.id}`, undefined, {
        toast: 'Deleted',
    });
    if (res.ok) router.reload({ only: ['lists'] });
}
</script>

<template>
    <Head title="Spelling" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="sm" section="games">
            <div class="flex items-start justify-between gap-3">
                <h1
                    class="flex items-center gap-2 text-2xl font-semibold tracking-tight"
                >
                    <SpellCheck class="size-6 text-primary" /> Spelling
                </h1>
                <Button
                    v-if="can.create && !practising && !done"
                    size="sm"
                    @click="openAdd"
                >
                    <Plus class="mr-1 size-4" /> New list
                </Button>
            </div>

            <!-- Picking a list -->
            <template v-if="!practising && !done">
                <p class="text-sm text-muted-foreground">
                    The phone says each word and you type it. Misspelled ones
                    come back for another go.
                </p>
                <EmptyState
                    v-if="!lists.length"
                    :icon="SpellCheck"
                    title="No spelling lists yet"
                    description="Type in this week's words and practise them here."
                >
                    <Button v-if="can.create" size="sm" @click="openAdd"
                        >Add a list</Button
                    >
                </EmptyState>
                <ul v-else class="mt-3 space-y-2">
                    <li
                        v-for="l in lists"
                        :key="l.id"
                        class="flex items-center gap-2 rounded-2xl border bg-card p-3 shadow-card"
                    >
                        <button
                            type="button"
                            class="min-w-0 flex-1 text-left"
                            @click="start(l)"
                        >
                            <span class="block font-medium">{{ l.title }}</span>
                            <span class="block text-xs text-muted-foreground"
                                >{{ l.words.length }} words<template
                                    v-if="who(l.family_member_id)"
                                >
                                    · {{ who(l.family_member_id) }}</template
                                ></span
                            >
                        </button>
                        <Button size="sm" @click="start(l)">Practise</Button>
                        <Button
                            v-if="can.delete"
                            variant="ghost"
                            size="icon"
                            :aria-label="`Delete ${l.title}`"
                            @click="remove(l)"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </li>
                </ul>
            </template>

            <!-- A word -->
            <section
                v-else-if="practising"
                class="mt-4 space-y-4 rounded-2xl border bg-card p-4 shadow-card"
                aria-label="Spell the word"
            >
                <div
                    class="flex items-center justify-between text-sm text-muted-foreground"
                >
                    <span
                        >{{ title }} · word {{ index + 1 }} of
                        {{ queue.length }}</span
                    >
                    <button type="button" class="underline" @click="stop">
                        Stop
                    </button>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        v-if="canSpeak"
                        variant="outline"
                        @click="say(word)"
                    >
                        <Volume2 class="mr-1 size-4" /> Say it again
                    </Button>
                    <Button
                        v-if="phase === 'ask'"
                        variant="outline"
                        @click="getHint"
                    >
                        <Lightbulb class="mr-1 size-4" /> Hint
                    </Button>
                </div>
                <div v-if="hint" class="rounded-xl bg-muted/50 p-3 text-sm">
                    <p>
                        <span v-if="hint.part" class="text-muted-foreground"
                            >({{ hint.part }})</span
                        >
                        {{ hint.meaning }}
                    </p>
                    <p v-if="hint.example" class="mt-1 text-muted-foreground">
                        “{{ hint.example }}”
                    </p>
                </div>
                <p v-else-if="hintMsg" class="text-sm text-muted-foreground">
                    {{ hintMsg }}
                </p>

                <form class="space-y-3" @submit.prevent="check">
                    <label class="block space-y-1 text-sm font-medium">
                        {{
                            phase === 'retype'
                                ? 'Type it once more to learn it'
                                : 'Type the word'
                        }}
                        <Input
                            ref="input"
                            v-model="typed"
                            class="h-12 text-lg"
                            autocomplete="off"
                            autocapitalize="none"
                            autocorrect="off"
                            spellcheck="false"
                            :disabled="phase === 'right' || phase === 'wrong'"
                            maxlength="40"
                        />
                    </label>
                    <Button
                        v-if="phase === 'ask' || phase === 'retype'"
                        type="submit"
                        class="w-full"
                        :disabled="!typed.trim()"
                        >Check</Button
                    >
                </form>

                <div
                    v-if="phase === 'right'"
                    class="space-y-2"
                    aria-live="polite"
                >
                    <p class="font-medium text-success">Correct!</p>
                    <Button class="w-full" @click="advance">Next word</Button>
                </div>
                <div
                    v-if="phase === 'wrong'"
                    class="space-y-2"
                    aria-live="polite"
                >
                    <p class="text-sm">
                        Not quite. It's spelled
                        <span class="font-semibold tracking-wide">{{
                            word
                        }}</span>.
                    </p>
                    <Button class="w-full" @click="retype"
                        >Type it again</Button
                    >
                </div>
            </section>

            <!-- Results -->
            <section
                v-else
                class="mt-4 space-y-3 rounded-2xl border bg-card p-4 shadow-card"
                aria-label="Results"
            >
                <h2 class="text-lg font-semibold">
                    {{
                        missed.length
                            ? `${queue.length - missed.length} of ${queue.length} first time`
                            : 'Perfect! Every word right'
                    }}
                </h2>
                <div v-if="missed.length">
                    <p class="text-sm text-muted-foreground">Still tricky:</p>
                    <p class="font-medium">{{ missed.join(', ') }}</p>
                </div>
                <div class="flex gap-2">
                    <Button
                        v-if="missed.length"
                        class="flex-1"
                        @click="start({ title, words: missed })"
                        >Practise the tricky ones</Button
                    >
                    <Button variant="outline" class="flex-1" @click="stop"
                        >Back to lists</Button
                    >
                </div>
            </section>
        </PageShell>

        <Dialog v-model:open="adding">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>New spelling list</DialogTitle>
                    <DialogDescription>
                        One word per line (or separated by commas). Up to 30.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-3" @submit.prevent="save">
                    <label class="block space-y-1 text-sm font-medium">
                        Name
                        <Input
                            v-model="form.title"
                            maxlength="80"
                            required
                            placeholder="Week 12"
                        />
                    </label>
                    <label
                        v-if="members.length"
                        class="block space-y-1 text-sm font-medium"
                    >
                        Whose list? (optional)
                        <select
                            v-model="form.member"
                            class="block h-10 w-full rounded-md border bg-background px-2"
                        >
                            <option value="">Anyone</option>
                            <option
                                v-for="m in members"
                                :key="m.id"
                                :value="m.id"
                            >
                                {{ m.name }}
                            </option>
                        </select>
                    </label>
                    <label class="block space-y-1 text-sm font-medium">
                        Words
                        <Textarea
                            v-model="form.text"
                            rows="6"
                            spellcheck="false"
                            placeholder="necessary&#10;separate&#10;beautiful"
                        />
                    </label>
                    <div class="flex items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="!draftWords.length || checking"
                            @click="checkSpelling"
                        >
                            {{ checking ? 'Checking…' : 'Check the spelling' }}
                        </Button>
                        <span class="text-xs text-muted-foreground"
                            >{{ draftWords.length }} word{{
                                draftWords.length === 1 ? '' : 's'
                            }}</span
                        >
                    </div>
                    <ul
                        v-if="Object.keys(suggestions).length"
                        class="space-y-1 text-sm"
                        aria-label="Possible typos"
                    >
                        <li v-for="(s, w) in suggestions" :key="w">
                            “{{ w }}” — did you mean
                            <button
                                type="button"
                                class="font-medium text-primary underline"
                                @click="useSuggestion(String(w), s)"
                            >
                                {{ s }}
                            </button>
                            ?
                        </li>
                    </ul>
                    <p v-if="error" class="text-sm" role="alert">{{ error }}</p>
                    <DialogFooter>
                        <Button
                            type="submit"
                            :disabled="saving || !draftWords.length"
                            >Save list</Button
                        >
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
