<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Check, Copy, KeyRound, Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useConfirm } from '@/composables/useConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { api } from '@/lib/api';
import type { BreadcrumbItem } from '@/types';

type Token = {
    id: number;
    name: string;
    abilities: string[];
    last_used_at: string | null;
    expires_at: string | null;
    expired: boolean;
};

const props = defineProps<{
    tokens: Token[];
    abilities: { key: string; label: string }[];
    baseUrl: string;
}>();

const breadcrumbItems: BreadcrumbItem[] = [
    { title: 'Integrations', href: '/settings/integrations' },
];

const { confirm: ask } = useConfirm();

const open = ref(false);
const name = ref('');
const picked = ref<string[]>(props.abilities.map((a) => a.key));
const expires = ref<string>('');
const creating = ref(false);
const error = ref('');
const created = ref<string | null>(null);
const copied = ref(false);

function toggle(key: string, on: boolean) {
    picked.value = on
        ? [...new Set([...picked.value, key])]
        : picked.value.filter((k) => k !== key);
}

async function create() {
    creating.value = true;
    error.value = '';
    const res = await api<{ token: string }>(
        'POST',
        '/settings/api-tokens',
        {
            name: name.value,
            abilities: picked.value,
            expires_in_days: expires.value ? Number(expires.value) : null,
        },
        { quiet: true },
    );
    creating.value = false;
    if (!res.ok) {
        error.value = res.message ?? 'Could not create the token.';

        return;
    }
    created.value = res.data?.token ?? null;
    name.value = '';
    router.reload({ only: ['tokens'] });
}

async function copy(text: string) {
    await navigator.clipboard.writeText(text);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
}

function closeCreate() {
    open.value = false;
    created.value = null;
    error.value = '';
}

async function revoke(t: Token) {
    if (
        !(await ask(
            `Delete the token "${t.name}"? Anything using it will stop working.`,
        ))
    )
        return;
    const res = await api('DELETE', `/settings/api-tokens/${t.id}`, undefined, {
        toast: 'Token deleted',
    });
    if (res.ok) router.reload({ only: ['tokens'] });
}

function when(iso: string | null, fallback: string): string {
    return iso
        ? new Date(iso).toLocaleDateString(undefined, {
              month: 'short',
              day: 'numeric',
              year: 'numeric',
          })
        : fallback;
}

const exampleToken = computed(() => created.value ?? 'czt_your_token');
const curlList = computed(
    () =>
        `curl -X POST ${props.baseUrl}/lists/items \\\n  -H "Authorization: Bearer ${exampleToken.value}" \\\n  -H "Accept: application/json" \\\n  -d list="Groceries" -d item="Milk"`,
);
const curlPet = computed(
    () =>
        `curl -X POST ${props.baseUrl}/pets/logs \\\n  -H "Authorization: Bearer ${exampleToken.value}" \\\n  -H "Accept: application/json" \\\n  -d pet="Biscuit" -d kind=fed`,
);
const curlToday = computed(
    () =>
        `curl ${props.baseUrl}/today \\\n  -H "Authorization: Bearer ${exampleToken.value}"`,
);
const curlNotify = computed(
    () =>
        `curl -X POST ${props.baseUrl}/notify \\\n  -H "Authorization: Bearer ${exampleToken.value}" \\\n  -H "Accept: application/json" \\\n  -d title="Garage door open" -d body="It has been open for 10 minutes"`,
);
const homeAssistant = computed(
    () =>
        `# configuration.yaml\nrest_command:\n  czirr_add_item:\n    url: "${props.baseUrl}/lists/items"\n    method: POST\n    headers:\n      Authorization: "Bearer ${exampleToken.value}"\n      Accept: "application/json"\n    payload: "list=Groceries&item={{ item }}"\n    content_type: "application/x-www-form-urlencoded"\n  czirr_notify:\n    url: "${props.baseUrl}/notify"\n    method: POST\n    headers:\n      Authorization: "Bearer ${exampleToken.value}"\n      Accept: "application/json"\n    payload: "title={{ title }}"\n    content_type: "application/x-www-form-urlencoded"`,
);
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbItems">
        <Head title="Integrations" />

        <SettingsLayout>
            <div class="space-y-6">
                <Heading
                    variant="small"
                    title="Integrations"
                    description="Personal tokens let Home Assistant, Siri Shortcuts or a voice assistant do a few things for you"
                />

                <div class="space-y-3">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="text-sm font-semibold">Your tokens</h3>
                        <Button size="sm" @click="open = true">
                            <Plus class="mr-1 size-4" /> New token
                        </Button>
                    </div>

                    <p
                        v-if="tokens.length === 0"
                        class="rounded-lg border border-dashed p-4 text-sm text-muted-foreground"
                    >
                        No tokens yet. A token acts as you — it can only do what
                        your account can — and is limited to the abilities you
                        tick.
                    </p>
                    <ul v-else class="divide-y rounded-lg border">
                        <li
                            v-for="t in tokens"
                            :key="t.id"
                            class="flex items-start justify-between gap-3 p-3"
                        >
                            <div class="min-w-0">
                                <p class="flex items-center gap-2 font-medium">
                                    <KeyRound
                                        class="size-4 shrink-0 text-muted-foreground"
                                    />
                                    <span class="truncate">{{ t.name }}</span>
                                    <span
                                        v-if="t.expired"
                                        class="rounded bg-destructive/10 px-1.5 py-0.5 text-xs text-destructive"
                                        >Expired</span
                                    >
                                </p>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    {{ t.abilities.join(', ') }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    Last used
                                    {{ when(t.last_used_at, 'never') }}
                                    · expires
                                    {{ when(t.expires_at, 'never') }}
                                </p>
                            </div>
                            <Button
                                variant="outline"
                                size="icon"
                                :aria-label="`Delete token ${t.name}`"
                                @click="revoke(t)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </li>
                    </ul>
                </div>

                <div class="space-y-3">
                    <h3 class="text-sm font-semibold">Using a token</h3>
                    <p class="text-sm text-muted-foreground">
                        Send it as <code>Authorization: Bearer …</code>. Every
                        call is limited to 60 per minute per token. Names are
                        matched ignoring capitals; pets also accept "fed",
                        "walked", "pottied"… as the kind.
                    </p>
                    <div class="space-y-2 text-xs">
                        <p class="font-medium">Add to a list</p>
                        <pre
                            tabindex="0"
                            class="overflow-x-auto rounded-md bg-muted p-3"
                        ><code>{{ curlList }}</code></pre>
                        <p class="font-medium">Log a pet activity</p>
                        <pre
                            tabindex="0"
                            class="overflow-x-auto rounded-md bg-muted p-3"
                        ><code>{{ curlPet }}</code></pre>
                        <p class="font-medium">Notify the family (webhook)</p>
                        <pre
                            tabindex="0"
                            class="overflow-x-auto rounded-md bg-muted p-3"
                        ><code>{{ curlNotify }}</code></pre>
                        <p class="font-medium">
                            Read today (events, chores, meals, bills)
                        </p>
                        <pre
                            tabindex="0"
                            class="overflow-x-auto rounded-md bg-muted p-3"
                        ><code>{{ curlToday }}</code></pre>
                        <p class="font-medium">Home Assistant</p>
                        <pre
                            tabindex="0"
                            class="overflow-x-auto rounded-md bg-muted p-3"
                        ><code>{{ homeAssistant }}</code></pre>
                        <p class="font-medium">Siri Shortcuts (4 recipes)</p>
                        <p class="text-muted-foreground">
                            In every one: add a "Get contents of URL" action,
                            set the header <code>Authorization</code> =
                            <code>Bearer {{ exampleToken }}</code
                            >, and choose Request Body → Form.
                        </p>
                        <ol
                            class="list-decimal space-y-2 pl-5 text-muted-foreground"
                        >
                            <li>
                                <strong>"Hey Siri, add to groceries"</strong>:
                                "Ask for Input" (text) first, then URL
                                <code>{{ baseUrl }}/lists/items</code>, POST,
                                fields <code>list</code> = Groceries and
                                <code>item</code> = Provided Input.
                            </li>
                            <li>
                                <strong>"Hey Siri, Biscuit was fed"</strong>:
                                URL <code>{{ baseUrl }}/pets/logs</code>, POST,
                                fields <code>pet</code> = Biscuit and
                                <code>kind</code> = fed. Make a second copy with
                                <code>kind</code> = walked.
                            </li>
                            <li>
                                <strong>"Hey Siri, what's on today"</strong>:
                                URL <code>{{ baseUrl }}/today</code>, GET, then
                                "Get Dictionary Value" for <code>events</code> →
                                "Speak Text".
                            </li>
                            <li>
                                <strong>"Hey Siri, tell the family"</strong>
                                (parent tokens only): "Ask for Input" first,
                                then URL <code>{{ baseUrl }}/notify</code>,
                                POST, fields <code>title</code> = Provided
                                Input.
                            </li>
                        </ol>
                    </div>
                </div>
            </div>

            <Dialog
                v-model:open="open"
                @update:open="(v) => !v && closeCreate()"
            >
                <DialogContent>
                    <template v-if="!created">
                        <DialogHeader>
                            <DialogTitle>New token</DialogTitle>
                            <DialogDescription>
                                Name it after what will use it, like "Home
                                Assistant".
                            </DialogDescription>
                        </DialogHeader>
                        <form class="space-y-4" @submit.prevent="create">
                            <div class="space-y-1.5">
                                <Label for="token-name">Name</Label>
                                <Input
                                    id="token-name"
                                    v-model="name"
                                    maxlength="80"
                                    required
                                />
                            </div>
                            <fieldset class="space-y-2">
                                <legend class="text-sm font-medium">
                                    Allowed to
                                </legend>
                                <label
                                    v-for="a in abilities"
                                    :key="a.key"
                                    class="flex items-center gap-2 text-sm"
                                >
                                    <Checkbox
                                        :model-value="picked.includes(a.key)"
                                        @update:model-value="
                                            (v) => toggle(a.key, v === true)
                                        "
                                    />
                                    {{ a.label }}
                                </label>
                            </fieldset>
                            <div class="space-y-1.5">
                                <Label for="token-exp">Expires</Label>
                                <select
                                    id="token-exp"
                                    v-model="expires"
                                    class="w-full rounded-md border bg-background px-3 py-2 text-sm"
                                >
                                    <option value="">Never</option>
                                    <option value="30">In 30 days</option>
                                    <option value="90">In 90 days</option>
                                    <option value="365">In a year</option>
                                </select>
                            </div>
                            <p
                                v-if="error"
                                class="text-sm text-destructive"
                                role="alert"
                            >
                                {{ error }}
                            </p>
                            <DialogFooter>
                                <Button
                                    type="submit"
                                    :disabled="creating || picked.length === 0"
                                >
                                    Create token
                                </Button>
                            </DialogFooter>
                        </form>
                    </template>
                    <template v-else>
                        <DialogHeader>
                            <DialogTitle>Copy your token now</DialogTitle>
                            <DialogDescription>
                                This is the only time it is shown. If you lose
                                it, delete the token and make a new one.
                            </DialogDescription>
                        </DialogHeader>
                        <div class="flex items-center gap-2">
                            <code
                                class="min-w-0 flex-1 rounded-md bg-muted p-2 text-xs break-all"
                                >{{ created }}</code
                            >
                            <Button
                                variant="outline"
                                size="icon"
                                aria-label="Copy token"
                                @click="copy(created)"
                            >
                                <Check v-if="copied" class="size-4" />
                                <Copy v-else class="size-4" />
                            </Button>
                        </div>
                        <DialogFooter>
                            <Button @click="closeCreate">Done</Button>
                        </DialogFooter>
                    </template>
                </DialogContent>
            </Dialog>
        </SettingsLayout>
    </AppLayout>
</template>
