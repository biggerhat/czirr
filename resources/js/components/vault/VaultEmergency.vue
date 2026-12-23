<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { LifeBuoy } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useConfirm } from '@/composables/useConfirm';
import { toast } from '@/composables/useToast';
import { api } from '@/lib/api';

export type Emergency = {
    configured: boolean;
    grantee_name: string | null;
    wait_days: number | null;
    is_grantee: boolean;
    has_key: boolean;
    request: { available_at: string; ready: boolean } | null;
};
type Person = { id: number; name: string; has_access: boolean };

const props = defineProps<{
    emergency: Emergency;
    unlocked: boolean;
    people: Person[];
    me: number;
}>();

const { confirm } = useConfirm();
const code = ref('');
const pin = ref('');
const error = ref<string | null>(null);
const busy = ref(false);
const grantee = ref<number | null>(null);
const waitDays = ref(3);
const shownCode = ref<string | null>(null);
const replacing = ref(false);

const candidates = computed(() =>
    props.people.filter((p) => p.id !== props.me),
);
const when = computed(() =>
    props.emergency.request
        ? new Date(props.emergency.request.available_at).toLocaleString([], {
              dateStyle: 'medium',
              timeStyle: 'short',
          })
        : '',
);
// Nothing to show: no emergency set up and this person can't set one up.
const visible = computed(() => props.emergency.configured || props.unlocked);

async function call(
    method: 'POST' | 'DELETE',
    url: string,
    body?: unknown,
    done?: string,
) {
    busy.value = true;
    error.value = null;
    const res = await api<{ code?: string; message?: string }>(
        method,
        url,
        body,
        { quiet: true },
    );
    busy.value = false;
    if (!res.ok) {
        error.value =
            (res.data as { message?: string } | null)?.message ??
            res.message ??
            'Something went wrong.';

        return null;
    }
    if (done) toast.success(done);

    return res;
}

async function setUp() {
    if (!grantee.value) return;
    const res = await call('POST', '/vault/emergency', {
        grantee_user_id: grantee.value,
        wait_days: waitDays.value,
    });
    if (res) {
        shownCode.value = (res.data as { code: string }).code;
        replacing.value = false;
    }
}

async function turnOff() {
    if (
        !(await confirm(
            'Turn off emergency access? The old code stops working.',
        ))
    )
        return;
    if (await call('DELETE', '/vault/emergency', undefined, 'Turned off')) {
        shownCode.value = null;
        router.reload();
    }
}

async function ask() {
    if (
        await call(
            'POST',
            '/vault/emergency/request',
            { code: code.value },
            'Requested. The family has been told.',
        )
    ) {
        code.value = '';
        router.reload();
    }
}

async function cancel() {
    if (!(await confirm('Cancel this emergency request?'))) return;
    if (await call('POST', '/vault/emergency/cancel', undefined, 'Cancelled'))
        router.reload();
}

async function open() {
    if (
        await call('POST', '/vault/emergency/open', {
            code: code.value,
            pin: pin.value,
        })
    ) {
        toast.success('You now have your own PIN for the vault.');
        code.value = pin.value = '';
        router.reload();
    }
}
</script>

<template>
    <section
        v-if="visible || emergency.is_grantee || emergency.request"
        class="space-y-3 rounded-xl border bg-card p-4"
        aria-label="Emergency access"
    >
        <h2 class="flex items-center gap-2 font-display text-lg font-semibold">
            <LifeBuoy class="h-5 w-5" /> Emergency access
        </h2>

        <!-- A request is open: any parent with access can stop it -->
        <div
            v-if="emergency.request"
            class="space-y-2 rounded-md border border-warning/40 bg-warning/10 p-3 text-sm"
            role="status"
        >
            <p>
                {{ emergency.grantee_name }} asked for emergency access to the
                vault.
                {{
                    emergency.request.ready
                        ? 'The waiting period is over.'
                        : `It becomes available on ${when}.`
                }}
            </p>
            <Button
                v-if="emergency.has_key"
                size="sm"
                variant="outline"
                :disabled="busy"
                @click="cancel"
            >
                That wasn't us — cancel
            </Button>
        </div>

        <!-- The trusted parent -->
        <div v-if="emergency.is_grantee" class="space-y-2 text-sm">
            <template v-if="!emergency.request">
                <p class="text-muted-foreground">
                    You are the emergency contact. If you can't reach the other
                    parents, enter the emergency code you were given. Everyone
                    is told and the vault opens for you after
                    {{ emergency.wait_days }} day{{
                        emergency.wait_days === 1 ? '' : 's'
                    }}, unless a parent cancels.
                </p>
                <form class="flex gap-2" @submit.prevent="ask">
                    <Input
                        v-model="code"
                        autocomplete="off"
                        placeholder="XXXX-XXXX-XXXX-XXXX-XXXX-XXXX"
                        aria-label="Emergency code"
                        required
                    />
                    <Button type="submit" :disabled="busy"
                        >Ask for access</Button
                    >
                </form>
            </template>
            <form
                v-else-if="emergency.request.ready"
                class="space-y-2"
                @submit.prevent="open"
            >
                <p class="text-muted-foreground">
                    Enter the code again and choose a PIN for yourself.
                </p>
                <Input
                    v-model="code"
                    autocomplete="off"
                    aria-label="Emergency code"
                    placeholder="Emergency code"
                    required
                />
                <div class="space-y-1">
                    <Label for="em-pin">New PIN (6+ characters)</Label>
                    <Input
                        id="em-pin"
                        v-model="pin"
                        type="password"
                        autocomplete="new-password"
                        minlength="6"
                        required
                    />
                </div>
                <Button type="submit" :disabled="busy">Open the vault</Button>
            </form>
        </div>

        <!-- An unlocked parent sets it up -->
        <template v-if="unlocked">
            <div
                v-if="shownCode"
                class="space-y-2 rounded-md border p-3 text-sm"
            >
                <p class="font-medium">
                    Give this code to
                    {{ emergency.grantee_name ?? 'your emergency contact' }}
                    — it is shown only once.
                </p>
                <p
                    class="rounded bg-muted p-2 text-center font-mono text-lg tracking-wider select-all"
                >
                    {{ shownCode }}
                </p>
                <p class="text-xs text-muted-foreground">
                    Write it down and keep it somewhere safe (a sealed envelope,
                    a safe). It is not stored anywhere in readable form. Anyone
                    with the code can ask for access, but the family is told and
                    can cancel during the waiting period.
                </p>
                <Button
                    size="sm"
                    variant="outline"
                    @click="
                        shownCode = null;
                        router.reload();
                    "
                >
                    I've saved it
                </Button>
            </div>
            <div
                v-else-if="emergency.configured && !replacing"
                class="space-y-2 text-sm"
            >
                <p>
                    Emergency contact:
                    <strong>{{ emergency.grantee_name }}</strong> ({{
                        emergency.wait_days
                    }}
                    day wait).
                </p>
                <div class="flex gap-2">
                    <Button
                        size="sm"
                        variant="outline"
                        @click="replacing = true"
                    >
                        New code or contact
                    </Button>
                    <Button size="sm" variant="outline" @click="turnOff">
                        Turn off
                    </Button>
                </div>
            </div>
            <form v-else class="space-y-2 text-sm" @submit.prevent="setUp">
                <p class="text-muted-foreground">
                    If every PIN is ever forgotten, the vault is gone for good.
                    Name a trusted parent who can ask for emergency access with
                    a code you hand them offline. Everyone is told when they
                    ask, and can cancel during the waiting period.
                </p>
                <div class="flex flex-wrap items-end gap-2">
                    <div class="space-y-1">
                        <Label for="em-who">Trusted parent</Label>
                        <select
                            id="em-who"
                            v-model="grantee"
                            class="h-10 rounded-md border bg-background px-2"
                            required
                        >
                            <option :value="null" disabled>Choose…</option>
                            <option
                                v-for="p in candidates"
                                :key="p.id"
                                :value="p.id"
                            >
                                {{ p.name }}
                            </option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <Label for="em-wait">Waiting period</Label>
                        <select
                            id="em-wait"
                            v-model="waitDays"
                            class="h-10 rounded-md border bg-background px-2"
                        >
                            <option
                                v-for="d in [1, 3, 7, 14]"
                                :key="d"
                                :value="d"
                            >
                                {{ d }} day{{ d === 1 ? '' : 's' }}
                            </option>
                        </select>
                    </div>
                    <Button type="submit" :disabled="busy || !grantee">
                        Create emergency code
                    </Button>
                </div>
            </form>
        </template>

        <p v-if="error" class="text-sm text-destructive" role="alert">
            {{ error }}
        </p>
    </section>
</template>
