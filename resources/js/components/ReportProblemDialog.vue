<script setup lang="ts">
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { reportState } from '@/composables/useReportProblem';
import { toast } from '@/composables/useToast';
import { api } from '@/lib/api';

const note = ref('');
const error = ref('');
const sending = ref(false);

watch(
    () => reportState.open,
    (open) => {
        if (open) {
            note.value = '';
            error.value = '';
        }
    },
);

async function send() {
    sending.value = true;
    error.value = '';
    const res = await api('POST', '/problem-reports', {
        note: note.value,
        // The page they are on, never the query string (it can hold search words).
        path: window.location.pathname,
    });
    sending.value = false;
    if (res.ok) {
        reportState.open = false;
        toast.success('Thanks, that was sent to the person who runs the app.');
    } else {
        error.value = res.message ?? 'Please say a little more.';
    }
}
</script>

<template>
    <Dialog v-model:open="reportState.open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Something looks wrong</DialogTitle>
                <DialogDescription>
                    Tell us what you saw. We note the page you are on and the
                    time, so you don't need to explain where.
                </DialogDescription>
            </DialogHeader>
            <div class="space-y-1.5">
                <Label for="problem-note">What happened?</Label>
                <Textarea
                    id="problem-note"
                    v-model="note"
                    rows="4"
                    maxlength="1000"
                    placeholder="e.g. It says today is Christmas but it isn't"
                />
                <p v-if="error" role="alert" class="text-sm text-destructive">
                    {{ error }}
                </p>
            </div>
            <DialogFooter>
                <Button variant="outline" @click="reportState.open = false">
                    Cancel
                </Button>
                <Button
                    :disabled="sending || note.trim().length < 3"
                    @click="send"
                >
                    Send
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
