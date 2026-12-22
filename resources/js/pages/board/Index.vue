<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    BarChart3,
    Pin,
    PinOff,
    Plus,
    Send,
    Trash2,
    X,
    MessageSquare,
} from 'lucide-vue-next';
import { ref, watch } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import PageShell from '@/components/PageShell.vue';
import RichText from '@/components/RichText.vue';
import RichTextEditor from '@/components/RichTextEditor.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useConfirm } from '@/composables/useConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import { htmlToText, isEmptyHtml } from '@/lib/richtext';
import type { BreadcrumbItem } from '@/types';

const { confirm: ask } = useConfirm();

interface Post {
    id: number;
    body: string;
    is_pinned: boolean;
    author: string;
    mine: boolean;
    created_at: string;
    poll: Poll | null;
}

interface Poll {
    options: { label: string; votes: number; voters: string[] }[];
    total: number;
    my_vote: number | null;
}

const props = defineProps<{
    posts: Post[];
    can: { post: boolean; moderate: boolean };
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Board' }];

const body = ref<string | null>(null);
const pollOn = ref(false);
const options = ref(['', '']);
const addOption = () => options.value.length < 6 && options.value.push('');
const removeOption = (i: number) =>
    options.value.length > 2 && options.value.splice(i, 1);
const cleanOptions = () => options.value.map((o) => o.trim()).filter(Boolean);
const canPost = () =>
    !isEmptyHtml(body.value) &&
    (!pollOn.value || new Set(cleanOptions()).size >= 2);

// Local copy so a vote updates instantly; refreshed from the server on every reload.
const polls = ref<Record<number, Poll>>({});
const pollOf = (p: Post) => polls.value[p.id] ?? p.poll;
watch(
    () => props.posts,
    () => (polls.value = {}),
);

async function vote(post: Post, i: number) {
    const current = pollOf(post);
    const res = await api<Poll>('POST', `/board/${post.id}/vote`, {
        option: current?.my_vote === i ? null : i,
    });
    if (res.ok && res.data)
        polls.value = { ...polls.value, [post.id]: res.data };
}

const pct = (poll: Poll, votes: number) =>
    poll.total ? Math.round((votes / poll.total) * 100) : 0;
const busy = ref(false);
const error = ref<string | null>(null);

const reload = () => router.reload({ only: ['posts'] });

async function submit() {
    if (!canPost() || busy.value) return;
    busy.value = true;
    error.value = null;
    const res = await api('POST', '/board', {
        body: body.value,
        ...(pollOn.value ? { poll_options: cleanOptions() } : {}),
    });
    busy.value = false;
    if (res.ok) {
        body.value = null;
        pollOn.value = false;
        options.value = ['', ''];
        reload();
    } else {
        error.value = res.message ?? 'Could not post.';
    }
}

async function pin(post: Post) {
    if ((await api('PATCH', `/board/${post.id}/pin`)).ok) reload();
}

async function remove(post: Post) {
    if (!(await ask('Delete this post?'))) return;
    if (
        (
            await api('DELETE', `/board/${post.id}`, undefined, {
                toast: 'Deleted',
            })
        ).ok
    )
        reload();
}

const when = (iso: string) =>
    new Date(iso).toLocaleString(undefined, {
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
</script>

<template>
    <Head title="Family Board" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="lg">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    Family board
                </h1>
                <p class="text-sm text-muted-foreground">
                    Quick notes for everyone — who's picking up, what's for
                    tonight, reminders.
                </p>
            </div>

            <form
                v-if="can.post"
                class="flex flex-col gap-2"
                @submit.prevent="submit"
            >
                <RichTextEditor
                    v-model="body"
                    label="Post"
                    min-height="5rem"
                    placeholder="Write something for the family…"
                />
                <div
                    v-if="pollOn"
                    class="space-y-2 rounded-xl border bg-card p-3"
                >
                    <p class="text-sm font-medium">Poll options</p>
                    <div
                        v-for="(_, i) in options"
                        :key="i"
                        class="flex items-center gap-2"
                    >
                        <Input
                            v-model="options[i]"
                            maxlength="60"
                            :aria-label="`Option ${i + 1}`"
                            :placeholder="`Option ${i + 1}`"
                        />
                        <Button
                            v-if="options.length > 2"
                            type="button"
                            variant="ghost"
                            size="icon"
                            :aria-label="`Remove option ${i + 1}`"
                            @click="removeOption(i)"
                        >
                            <X class="h-4 w-4" />
                        </Button>
                    </div>
                    <Button
                        v-if="options.length < 6"
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="addOption"
                    >
                        <Plus class="mr-1 h-4 w-4" /> Add option
                    </Button>
                </div>
                <p v-if="error" class="text-sm text-destructive">{{ error }}</p>
                <div class="flex items-center justify-between">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        :aria-pressed="pollOn"
                        @click="pollOn = !pollOn"
                    >
                        <BarChart3 class="mr-1 h-4 w-4" />
                        {{ pollOn ? 'Remove poll' : 'Add a poll' }}
                    </Button>
                    <Button type="submit" :disabled="busy || !canPost()">
                        <Send class="mr-2 h-4 w-4" /> Post
                    </Button>
                </div>
            </form>

            <EmptyState
                v-if="posts.length === 0"
                :icon="MessageSquare"
                title="The board is quiet"
                description="Post a quick note for the family: who's picking up, what's for dinner, a reminder — or start a poll."
            />

            <Card
                v-for="post in posts"
                :key="post.id"
                :class="post.is_pinned ? 'border-warning/60' : ''"
            >
                <CardContent class="flex gap-3 p-4">
                    <div class="min-w-0 flex-1">
                        <RichText :value="post.body" class="break-words" />
                        <ul
                            v-if="pollOf(post)"
                            class="mt-3 space-y-2"
                            :aria-label="`Poll: ${htmlToText(post.body)}`"
                        >
                            <li
                                v-for="(o, i) in pollOf(post)!.options"
                                :key="i"
                            >
                                <button
                                    type="button"
                                    class="relative w-full overflow-hidden rounded-md border px-3 py-2 text-left text-sm transition-colors hover:border-primary"
                                    :class="
                                        pollOf(post)!.my_vote === i
                                            ? 'border-primary'
                                            : ''
                                    "
                                    :aria-pressed="pollOf(post)!.my_vote === i"
                                    :title="o.voters.join(', ')"
                                    :disabled="!can.post"
                                    @click="vote(post, i)"
                                >
                                    <span
                                        class="absolute inset-y-0 left-0 bg-primary/15"
                                        :style="{
                                            width: `${pct(pollOf(post)!, o.votes)}%`,
                                        }"
                                        aria-hidden="true"
                                    />
                                    <span
                                        class="relative flex items-center justify-between gap-2"
                                    >
                                        <span
                                            :class="
                                                pollOf(post)!.my_vote === i
                                                    ? 'font-semibold'
                                                    : ''
                                            "
                                        >
                                            {{ o.label }}
                                        </span>
                                        <span
                                            class="shrink-0 text-xs text-foreground/80 tabular-nums"
                                        >
                                            {{ o.votes }} ·
                                            {{ pct(pollOf(post)!, o.votes) }}%
                                        </span>
                                    </span>
                                    <span
                                        v-if="o.voters.length"
                                        class="relative mt-0.5 block text-xs text-foreground/80"
                                    >
                                        {{ o.voters.join(', ') }}
                                    </span>
                                </button>
                            </li>
                        </ul>
                        <p class="mt-1 text-xs text-muted-foreground">
                            {{ post.author }} · {{ when(post.created_at) }}
                            <span v-if="post.is_pinned"> · 📌 pinned</span>
                        </p>
                    </div>
                    <div class="flex shrink-0 items-start gap-1">
                        <Button
                            v-if="can.moderate"
                            variant="ghost"
                            size="icon"
                            class="h-8 w-8"
                            :title="post.is_pinned ? 'Unpin' : 'Pin to top'"
                            @click="pin(post)"
                        >
                            <component
                                :is="post.is_pinned ? PinOff : Pin"
                                class="h-4 w-4"
                            />
                        </Button>
                        <Button
                            aria-label="Delete"
                            v-if="post.mine || can.moderate"
                            variant="ghost"
                            size="icon"
                            class="h-8 w-8 text-muted-foreground hover:text-destructive"
                            title="Delete"
                            @click="remove(post)"
                        >
                            <Trash2 class="h-4 w-4" />
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </PageShell>
    </AppLayout>
</template>
