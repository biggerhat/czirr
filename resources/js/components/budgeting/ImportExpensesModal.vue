<script setup lang="ts">
import { ref, watch } from 'vue';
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
import { api } from '@/lib/api';

const props = defineProps<{
    open: boolean;
    categories: { id: number; name: string }[];
    canSuggest?: boolean;
}>();
const emit = defineEmits<{ 'update:open': [value: boolean]; imported: [] }>();

interface Result {
    imported: number;
    duplicates: number;
    skipped: number;
    errors: string[];
    review: ReviewRow[];
}

interface ReviewRow {
    key: string;
    name: string;
    count: number;
    expense_ids: number[];
    category_id: number;
    source: 'ai' | 'default';
}

const file = ref<File | null>(null);
const busy = ref(false);
const error = ref<string | null>(null);
const result = ref<Result | null>(null);
const suggest = ref(false);
const review = ref<ReviewRow[]>([]);
const saving = ref(false);
const remembered = ref<number | null>(null);

watch(
    () => props.open,
    (open) => {
        if (!open) return;
        file.value = null;
        error.value = null;
        result.value = null;
        review.value = [];
        remembered.value = null;
    },
);

function pick(event: Event) {
    file.value = (event.target as HTMLInputElement).files?.[0] ?? null;
    error.value = null;
}

async function saveReview() {
    saving.value = true;
    const res = await api('POST', '/expenses/import/review', {
        items: review.value.map((r) => ({
            key: r.key,
            category_id: r.category_id,
            expense_ids: r.expense_ids,
        })),
    });
    saving.value = false;
    if (res.ok) {
        remembered.value = review.value.length;
        review.value = [];
        emit('imported');
    }
}

async function upload() {
    if (!file.value) return;
    busy.value = true;
    error.value = null;

    const body = new FormData();
    body.append('file', file.value);
    if (suggest.value) body.append('suggest', '1');

    try {
        const res = await fetch('/expenses/import', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(
                    document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
                ),
            },
            body,
        });
        const data = await res.json().catch(() => null);

        if (res.ok) {
            result.value = data as Result;
            review.value = (data as Result).review ?? [];
            emit('imported');
        } else {
            error.value =
                data?.message ??
                data?.errors?.file?.[0] ??
                `Import failed (${res.status}).`;
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Import expenses from CSV</DialogTitle>
                <DialogDescription>
                    Export transactions from your bank or card as CSV. The file
                    needs a header row with date, description and amount
                    columns. Negative amounts are treated as spending, and
                    anything already imported is skipped.
                </DialogDescription>
            </DialogHeader>

            <input
                type="file"
                accept=".csv,text/csv,text/plain"
                class="block w-full text-sm file:mr-3 file:rounded-md file:border file:bg-muted file:px-3 file:py-1.5"
                @change="pick"
            />

            <label
                v-if="canSuggest && !result"
                class="flex items-start gap-2 text-sm"
            >
                <Checkbox v-model="suggest" class="mt-0.5" />
                <span>
                    Let Claude suggest categories. Only the merchant names are
                    sent, nothing else. You approve them before they are
                    remembered.
                </span>
            </label>

            <p v-if="error" class="text-sm text-destructive">{{ error }}</p>

            <div v-if="result" class="space-y-1 rounded-md border p-3 text-sm">
                <p class="font-medium">
                    Imported {{ result.imported }} expense{{
                        result.imported === 1 ? '' : 's'
                    }}.
                </p>
                <p v-if="result.duplicates" class="text-muted-foreground">
                    {{ result.duplicates }} already existed.
                </p>
                <p v-if="result.skipped" class="text-muted-foreground">
                    {{ result.skipped }} skipped (deposits or zero amounts).
                </p>
                <p v-for="e in result.errors" :key="e" class="text-warning">
                    {{ e }}
                </p>
                <p
                    v-if="!review.length"
                    class="pt-1 text-xs text-muted-foreground"
                >
                    {{
                        remembered
                            ? `Saved. Next time these ${remembered} merchants are filed automatically.`
                            : 'Everything was filed by your file or by merchants you already taught.'
                    }}
                </p>
            </div>

            <div v-if="review.length" class="space-y-2">
                <p class="text-sm font-medium">
                    Check these once — they are remembered for next time
                </p>
                <ul class="max-h-56 space-y-2 overflow-y-auto">
                    <li
                        v-for="r in review"
                        :key="r.key"
                        class="flex items-center gap-2 text-sm"
                    >
                        <span class="min-w-0 flex-1 truncate" :title="r.name">
                            {{ r.name }}
                            <span class="text-xs text-muted-foreground"
                                >×{{ r.count
                                }}{{
                                    r.source === 'ai' ? ' · Claude' : ''
                                }}</span
                            >
                        </span>
                        <select
                            v-model="r.category_id"
                            class="h-9 rounded-md border bg-background px-2"
                            :aria-label="`Category for ${r.name}`"
                        >
                            <option
                                v-for="c in categories"
                                :key="c.id"
                                :value="c.id"
                            >
                                {{ c.name }}
                            </option>
                        </select>
                    </li>
                </ul>
                <Button size="sm" :disabled="saving" @click="saveReview">
                    {{ saving ? 'Saving…' : 'Looks right — remember these' }}
                </Button>
            </div>

            <DialogFooter>
                <Button variant="outline" @click="emit('update:open', false)">
                    {{ result ? 'Done' : 'Cancel' }}
                </Button>
                <Button
                    v-if="!result"
                    :disabled="!file || busy"
                    @click="upload"
                >
                    {{ busy ? 'Importing…' : 'Import' }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
