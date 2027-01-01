<script setup lang="ts">
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { api } from '@/lib/api';

const props = defineProps<{
    member: { id: number; name: string; email: string } | null;
}>();
const open = defineModel<boolean>('open', { required: true });

const password = ref('');
const confirmation = ref('');
const mine = ref('');
const show = ref(false);
const saving = ref(false);
const error = ref<string | null>(null);

// Nothing typed here outlives the dialog.
watch(open, () => {
    password.value = '';
    confirmation.value = '';
    mine.value = '';
    show.value = false;
    error.value = null;
});

async function save() {
    saving.value = true;
    error.value = null;
    const res = await api(
        'PUT',
        `/family/${props.member!.id}/password`,
        {
            password: password.value,
            password_confirmation: confirmation.value,
            current_password: mine.value,
        },
        { toast: `New password set for ${props.member!.name}` },
    );
    saving.value = false;
    if (!res.ok) {
        error.value = res.message ?? 'Could not set that password.';

        return;
    }
    open.value = false;
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent v-if="member" class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Reset {{ member.name }}'s password</DialogTitle>
                <DialogDescription>
                    They sign in with {{ member.email }}. They'll be signed out
                    everywhere and told that you changed it.
                </DialogDescription>
            </DialogHeader>
            <form class="space-y-3" @submit.prevent="save">
                <div class="space-y-1">
                    <Label for="reset-password">New password</Label>
                    <Input
                        id="reset-password"
                        v-model="password"
                        :type="show ? 'text' : 'password'"
                        autocomplete="new-password"
                        required
                    />
                </div>
                <div class="space-y-1">
                    <Label for="reset-confirm">New password again</Label>
                    <Input
                        id="reset-confirm"
                        v-model="confirmation"
                        :type="show ? 'text' : 'password'"
                        autocomplete="new-password"
                        required
                    />
                </div>
                <label class="flex min-h-10 items-center gap-2 text-sm">
                    <input v-model="show" type="checkbox" class="size-4" />
                    Show the new password
                </label>
                <div class="space-y-1">
                    <Label for="reset-mine">Your own password</Label>
                    <Input
                        id="reset-mine"
                        v-model="mine"
                        type="password"
                        autocomplete="current-password"
                        required
                    />
                </div>
                <p v-if="error" class="text-sm text-destructive" role="alert">
                    {{ error }}
                </p>
                <Button type="submit" class="w-full" :disabled="saving">
                    {{ saving ? 'Saving…' : 'Set new password' }}
                </Button>
            </form>
        </DialogContent>
    </Dialog>
</template>
