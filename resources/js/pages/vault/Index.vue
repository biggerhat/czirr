<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    Copy,
    History,
    Eye,
    EyeOff,
    ExternalLink,
    KeyRound,
    Lock,
    Pencil,
    Plus,
    Search,
    Trash2,
    Users,
    Wand2,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import ActivityTrail from '@/components/ActivityTrail.vue';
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
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import VaultEmergency from '@/components/vault/VaultEmergency.vue';
import type { Emergency } from '@/components/vault/VaultEmergency.vue';
import { useConfirm } from '@/composables/useConfirm';
import { toast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { api } from '@/lib/api';
import type { BreadcrumbItem } from '@/types';

type Item = {
    id: number;
    title: string;
    username: string | null;
    password: string | null;
    url: string | null;
    notes: string | null;
};
type Person = { id: number; name: string; has_access: boolean };

const props = defineProps<{
    state: 'none' | 'nokey' | 'locked' | 'unlocked';
    idleMinutes: number;
    items: Item[];
    people: Person[];
    me: number;
    emergency: Emergency;
}>();

const { confirm: ask } = useConfirm();

// Keep browsers and password managers (Chrome, 1Password, LastPass, Bitwarden) from filling or suggesting here.
const noFill = {
    autocomplete: 'off',
    autocorrect: 'off',
    autocapitalize: 'off',
    spellcheck: false,
    'data-lpignore': 'true',
    'data-1p-ignore': 'true',
    'data-bwignore': 'true',
    'data-form-type': 'other',
} as const;
// Secret fields: "new-password" is what stops browsers filling a saved login into them.
const noFillSecret = { ...noFill, autocomplete: 'new-password' } as const;
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Family', href: '/family' },
    { title: 'Passwords' },
];

// ── first-time setup & unlock ──
const pin = ref('');
const pin2 = ref('');
const pinError = ref<string | null>(null);
const busy = ref(false);

function go(next: string | null | undefined) {
    if (next) window.location.href = next;
    else router.reload();
}

async function setup() {
    pinError.value = null;
    if (pin.value.length < 6) {
        pinError.value = 'Use at least 6 characters.';

        return;
    }
    if (pin.value !== pin2.value) {
        pinError.value = "The two PINs don't match.";

        return;
    }
    busy.value = true;
    const res = await api<{ next: string | null }>('POST', '/vault/setup', {
        pin: pin.value,
    });
    busy.value = false;
    if (!res.ok) {
        pinError.value = res.message ?? 'Could not set that up.';

        return;
    }
    pin.value = pin2.value = '';
    go(res.data?.next);
}

async function unlock() {
    pinError.value = null;
    busy.value = true;
    const res = await api<{ next: string | null }>(
        'POST',
        '/vault/unlock',
        { pin: pin.value },
        { quiet: true },
    );
    busy.value = false;
    if (!res.ok) {
        pinError.value = res.message ?? 'Could not unlock.';
        pin.value = '';

        return;
    }
    pin.value = '';
    go(res.data?.next);
}

async function lockNow() {
    await api('POST', '/vault/lock');
    router.reload();
}

// The server locks after the idle time; reload then so the page follows.
let idle: ReturnType<typeof setTimeout>;
function resetIdle() {
    clearTimeout(idle);
    if (props.state === 'unlocked')
        idle = setTimeout(() => router.reload(), props.idleMinutes * 60_000);
}
onMounted(() => {
    resetIdle();
    for (const e of ['pointerdown', 'keydown']) addEventListener(e, resetIdle);
});
onBeforeUnmount(() => {
    clearTimeout(idle);
    for (const e of ['pointerdown', 'keydown'])
        removeEventListener(e, resetIdle);
});

// ── items ──
// Shown from a local copy so a save or delete appears at once; it re-syncs whenever the page's data is reloaded.
const list = ref<Item[]>([...props.items]);
watch(
    () => props.items,
    (v) => (list.value = [...v]),
);
const search = ref('');
const revealed = ref<Record<number, boolean>>({});
const shown = computed(() => {
    const q = search.value.trim().toLowerCase();

    return [...list.value]
        .filter(
            (i) =>
                !q ||
                i.title.toLowerCase().includes(q) ||
                (i.username ?? '').toLowerCase().includes(q),
        )
        .sort((a, b) => a.title.localeCompare(b.title));
});

async function copy(text: string | null, what: string) {
    if (!text) return;
    try {
        await navigator.clipboard.writeText(text);
        toast.success(`${what} copied`);
    } catch {
        toast.error("Couldn't copy. Tap and hold to select it instead.");
    }
}

const open = ref(false);
const editing = ref<Item | null>(null);
const saving = ref(false);
const errors = ref<Record<string, string>>({});
const showPw = ref(false);
const showPin = ref(false);
const form = ref({
    title: '',
    username: '',
    password: '',
    url: '',
    notes: '',
});

function openForm(item: Item | null) {
    editing.value = item;
    errors.value = {};
    showPw.value = false;
    form.value = {
        title: item?.title ?? '',
        username: item?.username ?? '',
        password: item?.password ?? '',
        url: item?.url ?? '',
        notes: item?.notes ?? '',
    };
    open.value = true;
}

function generate() {
    const chars =
        'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789!@#$%^&*-_';
    const bytes = crypto.getRandomValues(new Uint32Array(20));
    form.value.password = Array.from(
        bytes,
        (b) => chars[b % chars.length],
    ).join('');
    showPw.value = true;
}

async function save() {
    saving.value = true;
    errors.value = {};
    const res = await api<Item>(
        editing.value ? 'PUT' : 'POST',
        editing.value ? `/vault/items/${editing.value.id}` : '/vault/items',
        form.value,
        { quiet: true },
    );
    saving.value = false;
    if (!res.ok) {
        if (res.status === 423) {
            toast.error('The vault locked itself. Unlock it and try again.');
            router.reload();

            return;
        }
        errors.value = { title: res.message ?? 'Could not save that.' };

        return;
    }
    toast.success('Saved');
    open.value = false;
    const saved = res.data;
    if (saved) {
        const at = list.value.findIndex((i) => i.id === saved.id);
        if (at >= 0) list.value.splice(at, 1, saved);
        else list.value.push(saved);
    }
}

async function remove(item: Item) {
    if (!(await ask(`Delete "${item.title}" from the vault?`))) return;
    const res = await api('DELETE', `/vault/items/${item.id}`, undefined, {
        toast: 'Deleted',
    });
    if (res.ok) list.value = list.value.filter((i) => i.id !== item.id);
}

// ── people & PIN ──
const trailOpen = ref(false);
const peopleOpen = ref(false);
const target = ref<Person | null>(null);
const newPin = ref('');
const newPin2 = ref('');
const peopleError = ref<string | null>(null);

function openPeople() {
    peopleOpen.value = true;
    target.value = null;
    newPin.value = newPin2.value = '';
    peopleError.value = null;
}

async function savePin() {
    peopleError.value = null;
    if (!target.value) return;
    if (newPin.value.length < 6) {
        peopleError.value = 'Use at least 6 characters.';

        return;
    }
    if (newPin.value !== newPin2.value) {
        peopleError.value = "The two PINs don't match.";

        return;
    }
    const res = await api('POST', '/vault/access', {
        user_id: target.value.id,
        pin: newPin.value,
    });
    if (!res.ok) {
        peopleError.value = res.message ?? 'Could not save that PIN.';

        return;
    }
    toast.success(
        target.value.id === props.me ? 'Your PIN was changed' : 'PIN set',
    );
    target.value = null;
    newPin.value = newPin2.value = '';
    router.reload({ only: ['people'] });
}

async function revoke(p: Person) {
    if (!(await ask(`Remove ${p.name}'s access to the vault?`))) return;
    const res = await api('DELETE', `/vault/access/${p.id}`, undefined, {
        toast: 'Access removed',
    });
    if (res.ok) router.reload({ only: ['people'] });
}
</script>

<template>
    <Head title="Passwords" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageShell width="lg" section="family">
            <div class="space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h1 class="text-2xl font-semibold tracking-tight">
                        Passwords
                    </h1>
                    <div v-if="state === 'unlocked'" class="flex gap-2">
                        <Button
                            variant="outline"
                            size="icon"
                            aria-label="People and PINs"
                            @click="openPeople"
                        >
                            <Users class="h-4 w-4" />
                        </Button>
                        <Button
                            variant="outline"
                            size="icon"
                            aria-label="Activity"
                            @click="trailOpen = true"
                        >
                            <History class="h-4 w-4" />
                        </Button>
                        <Button variant="outline" @click="lockNow">
                            <Lock class="mr-1 h-4 w-4" /> Lock
                        </Button>
                        <Button @click="openForm(null)">
                            <Plus class="mr-1 h-4 w-4" /> Add
                        </Button>
                    </div>
                </div>

                <!-- No vault yet -->
                <div v-if="state === 'none'" class="space-y-3">
                    <p class="text-sm text-muted-foreground">
                        Keep streaming, school and other logins somewhere safer
                        than a sticky note. Everything is sealed with a key that
                        only a PIN opens, so the database, a backup or the
                        server's own files can't read it.
                    </p>
                    <form
                        class="max-w-sm space-y-3 rounded-xl border bg-card p-4"
                        @submit.prevent="setup"
                    >
                        <div class="space-y-1">
                            <Label for="v-pin">Choose a PIN</Label>
                            <Input
                                id="v-pin"
                                v-bind="noFillSecret"
                                v-model="pin"
                                :type="showPin ? 'text' : 'password'"
                                required
                            />
                            <p class="text-xs text-muted-foreground">
                                At least 6 characters. Longer is stronger: a
                                short phrase beats a short number.
                            </p>
                        </div>
                        <div class="space-y-1">
                            <Label for="v-pin2">Type it again</Label>
                            <Input
                                id="v-pin2"
                                v-bind="noFillSecret"
                                v-model="pin2"
                                :type="showPin ? 'text' : 'password'"
                                required
                            />
                        </div>
                        <button
                            type="button"
                            class="text-xs text-primary underline-offset-2 hover:underline"
                            @click="showPin = !showPin"
                        >
                            {{ showPin ? 'Hide PIN' : 'Show PIN' }}
                        </button>
                        <p v-if="pinError" class="text-sm text-destructive">
                            {{ pinError }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            <strong>There is no reset.</strong> If every parent
                            forgets their PIN, what's inside is gone for good.
                        </p>
                        <Button type="submit" :disabled="busy"
                            >Create the vault</Button
                        >
                    </form>
                </div>

                <!-- A vault exists but this person has no PIN yet -->
                <EmptyState
                    v-else-if="state === 'nokey'"
                    :icon="KeyRound"
                    title="You don't have a PIN for the vault yet"
                    description="Ask another parent to open the vault and give you access (People button). They choose a first PIN for you; you can change it afterwards."
                />

                <!-- Locked -->
                <div v-else-if="state === 'locked'" class="space-y-3">
                    <p class="text-sm text-muted-foreground">
                        Locked. Enter your PIN to open the vault. It locks again
                        after {{ idleMinutes }} minutes without use.
                    </p>
                    <form
                        class="max-w-sm space-y-3 rounded-xl border bg-card p-4"
                        @submit.prevent="unlock"
                    >
                        <div class="space-y-1">
                            <Label for="v-unlock">PIN</Label>
                            <Input
                                id="v-unlock"
                                v-bind="noFillSecret"
                                v-model="pin"
                                :type="showPin ? 'text' : 'password'"
                                autofocus
                                required
                            />
                        </div>
                        <button
                            type="button"
                            class="text-xs text-primary underline-offset-2 hover:underline"
                            @click="showPin = !showPin"
                        >
                            {{ showPin ? 'Hide PIN' : 'Show PIN' }}
                        </button>
                        <p
                            v-if="pinError"
                            class="text-sm text-destructive"
                            role="alert"
                        >
                            {{ pinError }}
                        </p>
                        <Button type="submit" :disabled="busy">
                            <Lock class="mr-1 h-4 w-4" /> Unlock
                        </Button>
                    </form>
                </div>

                <!-- Unlocked -->
                <template v-else>
                    <div class="relative">
                        <Search
                            class="absolute top-2.5 left-2.5 h-4 w-4 text-muted-foreground"
                        />
                        <Input
                            v-model="search"
                            class="pl-8"
                            v-bind="noFill"
                            placeholder="Search logins"
                            aria-label="Search logins"
                        />
                    </div>

                    <EmptyState
                        v-if="list.length === 0"
                        :icon="KeyRound"
                        title="Nothing saved yet"
                        description="Add a login for a subscription, the school portal or the Wi-Fi router."
                    >
                        <Button @click="openForm(null)">Add a login</Button>
                    </EmptyState>
                    <p
                        v-else-if="shown.length === 0"
                        class="py-6 text-center text-sm text-muted-foreground"
                    >
                        No logins match.
                    </p>

                    <ul v-else class="space-y-2">
                        <li
                            v-for="i in shown"
                            :key="i.id"
                            class="rounded-xl border bg-card p-3"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="font-medium">{{ i.title }}</p>
                                    <a
                                        v-if="i.url"
                                        :href="i.url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center gap-1 text-xs text-primary underline-offset-2 hover:underline"
                                    >
                                        <ExternalLink class="h-3 w-3" />
                                        {{ i.url.replace(/^https?:\/\//i, '') }}
                                    </a>
                                </div>
                                <div class="flex shrink-0">
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="h-8 w-8"
                                        :aria-label="`Edit ${i.title}`"
                                        @click="openForm(i)"
                                    >
                                        <Pencil class="h-4 w-4" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="h-8 w-8"
                                        :aria-label="`Delete ${i.title}`"
                                        @click="remove(i)"
                                    >
                                        <Trash2 class="h-4 w-4" />
                                    </Button>
                                </div>
                            </div>
                            <div
                                v-if="i.username"
                                class="mt-2 flex items-center justify-between gap-2 text-sm"
                            >
                                <span class="truncate">{{ i.username }}</span>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    :aria-label="`Copy username for ${i.title}`"
                                    @click="copy(i.username, 'Username')"
                                >
                                    <Copy class="mr-1 h-3.5 w-3.5" /> Copy
                                </Button>
                            </div>
                            <div
                                v-if="i.password"
                                class="mt-1 flex items-center justify-between gap-2 text-sm"
                            >
                                <span class="truncate font-mono">{{
                                    revealed[i.id] ? i.password : '••••••••••'
                                }}</span>
                                <span class="flex shrink-0">
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="h-8 w-8"
                                        :aria-label="
                                            revealed[i.id]
                                                ? `Hide password for ${i.title}`
                                                : `Show password for ${i.title}`
                                        "
                                        @click="
                                            revealed[i.id] = !revealed[i.id]
                                        "
                                    >
                                        <EyeOff
                                            v-if="revealed[i.id]"
                                            class="h-4 w-4"
                                        />
                                        <Eye v-else class="h-4 w-4" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        :aria-label="`Copy password for ${i.title}`"
                                        @click="copy(i.password, 'Password')"
                                    >
                                        <Copy class="mr-1 h-3.5 w-3.5" /> Copy
                                    </Button>
                                </span>
                            </div>
                            <p
                                v-if="i.notes"
                                class="mt-2 text-sm whitespace-pre-line text-muted-foreground"
                            >
                                {{ i.notes }}
                            </p>
                        </li>
                    </ul>
                </template>
            </div>

            <Dialog v-model:open="open">
                <DialogContent class="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{{
                            editing ? 'Edit login' : 'Add a login'
                        }}</DialogTitle>
                        <DialogDescription>
                            Sealed with the vault key before it is saved.
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        class="space-y-3"
                        autocomplete="off"
                        @submit.prevent="save"
                    >
                        <div class="space-y-1">
                            <Label for="vi-title">Name</Label>
                            <Input
                                id="vi-title"
                                v-bind="noFill"
                                v-model="form.title"
                                placeholder="Netflix"
                                required
                            />
                            <p
                                v-if="errors.title"
                                class="text-sm text-destructive"
                            >
                                {{ errors.title }}
                            </p>
                        </div>
                        <div class="space-y-1">
                            <Label for="vi-user">Username or email</Label>
                            <Input
                                id="vi-user"
                                v-bind="noFill"
                                v-model="form.username"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="vi-pw">Password</Label>
                            <div class="flex gap-2">
                                <Input
                                    id="vi-pw"
                                    v-bind="noFillSecret"
                                    v-model="form.password"
                                    :type="showPw ? 'text' : 'password'"
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    :aria-label="
                                        showPw
                                            ? 'Hide password'
                                            : 'Show password'
                                    "
                                    @click="showPw = !showPw"
                                >
                                    <EyeOff v-if="showPw" class="h-4 w-4" />
                                    <Eye v-else class="h-4 w-4" />
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label="Make a strong password"
                                    @click="generate"
                                >
                                    <Wand2 class="h-4 w-4" />
                                </Button>
                            </div>
                        </div>
                        <div class="space-y-1">
                            <Label for="vi-url">Website (optional)</Label>
                            <Input
                                id="vi-url"
                                v-bind="noFill"
                                v-model="form.url"
                                type="url"
                                placeholder="https://"
                            />
                        </div>
                        <div class="space-y-1">
                            <Label for="vi-notes">Notes (optional)</Label>
                            <Textarea
                                id="vi-notes"
                                v-bind="noFill"
                                v-model="form.notes"
                                rows="3"
                            />
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                @click="open = false"
                                >Cancel</Button
                            >
                            <Button type="submit" :disabled="saving">{{
                                saving ? 'Saving…' : 'Save'
                            }}</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <ActivityTrail v-model:open="trailOpen" scope="vault" />

            <Dialog v-model:open="peopleOpen">
                <DialogContent class="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>People and PINs</DialogTitle>
                        <DialogDescription>
                            Each parent has their own PIN. Setting one for
                            someone else also resets a forgotten PIN. The same
                            PIN guards opening document files.
                        </DialogDescription>
                    </DialogHeader>
                    <ul v-if="!target" class="space-y-2">
                        <li
                            v-for="p in people"
                            :key="p.id"
                            class="flex items-center justify-between gap-2 text-sm"
                        >
                            <span
                                >{{ p.name }}
                                <span
                                    v-if="p.id === me"
                                    class="text-muted-foreground"
                                    >(you)</span
                                ></span
                            >
                            <span class="flex shrink-0 gap-1">
                                <Button
                                    size="sm"
                                    variant="outline"
                                    @click="target = p"
                                >
                                    {{
                                        p.id === me
                                            ? 'Change my PIN'
                                            : p.has_access
                                              ? 'Reset PIN'
                                              : 'Give access'
                                    }}
                                </Button>
                                <Button
                                    v-if="p.has_access && p.id !== me"
                                    size="sm"
                                    variant="ghost"
                                    @click="revoke(p)"
                                    >Remove</Button
                                >
                            </span>
                        </li>
                    </ul>
                    <form
                        v-else
                        autocomplete="off"
                        class="space-y-3"
                        @submit.prevent="savePin"
                    >
                        <p class="text-sm">
                            New PIN for <strong>{{ target.name }}</strong>
                        </p>
                        <Input
                            v-model="newPin"
                            :type="showPin ? 'text' : 'password'"
                            v-bind="noFillSecret"
                            aria-label="New PIN"
                            required
                        />
                        <Input
                            v-model="newPin2"
                            :type="showPin ? 'text' : 'password'"
                            v-bind="noFillSecret"
                            aria-label="New PIN again"
                            required
                        />
                        <button
                            type="button"
                            class="text-xs text-primary underline-offset-2 hover:underline"
                            @click="showPin = !showPin"
                        >
                            {{ showPin ? 'Hide PIN' : 'Show PIN' }}
                        </button>
                        <p v-if="peopleError" class="text-sm text-destructive">
                            {{ peopleError }}
                        </p>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                @click="target = null"
                                >Back</Button
                            >
                            <Button type="submit">Save PIN</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <VaultEmergency
                class="mt-4"
                :emergency="emergency"
                :unlocked="state === 'unlocked'"
                :people="people"
                :me="me"
            />
        </PageShell>
    </AppLayout>
</template>
