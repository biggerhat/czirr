<script setup lang="ts">
import { ScanBarcode } from '@lucide/vue';
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';

export interface Product {
    barcode: string;
    name: string;
    generic: string | null;
    brand: string | null;
    quantity: string | null;
}

// `raw` hands back just the digits (a book's ISBN) instead of looking up a grocery product.
const props = defineProps<{ raw?: boolean }>();
const emit = defineEmits<{
    picked: [product: Product];
    code: [digits: string];
}>();

// Minimal typing for the (Chromium-only) BarcodeDetector API.
type Detector = {
    detect(source: CanvasImageSource): Promise<{ rawValue: string }[]>;
};
const supported = typeof window !== 'undefined' && 'BarcodeDetector' in window;

const open = ref(false);
const code = ref('');
const busy = ref(false);
const error = ref<string | null>(null);
const video = ref<HTMLVideoElement | null>(null);
let stream: MediaStream | null = null;
let timer: number | null = null;

function stop() {
    if (timer) window.clearInterval(timer);
    timer = null;
    stream?.getTracks().forEach((t) => t.stop());
    stream = null;
}

async function lookup(value: string) {
    const digits = value.replace(/\D/g, '');
    if (digits.length < 8 || digits.length > 14) {
        error.value = 'A barcode has 8 to 14 digits.';

        return;
    }
    if (props.raw) {
        stop();
        open.value = false;
        emit('code', digits);

        return;
    }
    busy.value = true;
    error.value = null;
    try {
        const res = await fetch(`/products/barcode/${digits}`, {
            headers: { Accept: 'application/json' },
        });
        const data = await res.json().catch(() => null);
        if (!res.ok || !data?.name) {
            error.value =
                data?.message ?? "Couldn't look that up. Type the item in.";

            return;
        }
        stop();
        open.value = false;
        emit('picked', data as Product);
    } finally {
        busy.value = false;
    }
}

async function startCamera() {
    if (!supported || !navigator.mediaDevices?.getUserMedia) return;
    try {
        stream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: 'environment' },
        });
    } catch {
        error.value = 'Camera not available — type the digits instead.';

        return;
    }
    await nextTick();
    if (!video.value) return stop();
    video.value.srcObject = stream;
    await video.value.play().catch(() => undefined);

    const Ctor = (
        window as unknown as {
            BarcodeDetector: new (o: { formats: string[] }) => Detector;
        }
    ).BarcodeDetector;
    const detector = new Ctor({
        formats: ['ean_13', 'ean_8', 'upc_a', 'upc_e'],
    });
    timer = window.setInterval(async () => {
        if (!video.value || busy.value) return;
        const found = await detector.detect(video.value).catch(() => []);
        if (found[0]?.rawValue) await lookup(found[0].rawValue);
    }, 400);
}

watch(open, (isOpen) => {
    code.value = '';
    error.value = null;
    if (isOpen) startCamera();
    else stop();
});
onBeforeUnmount(stop);
</script>

<template>
    <Button
        type="button"
        variant="outline"
        size="icon"
        class="h-8 w-8 shrink-0"
        aria-label="Scan a barcode"
        @click="open = true"
    >
        <ScanBarcode class="h-4 w-4" />
    </Button>

    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-sm">
            <DialogHeader>
                <DialogTitle>Scan a barcode</DialogTitle>
                <DialogDescription>
                    {{
                        supported
                            ? 'Point the camera at the barcode, or type the digits.'
                            : 'Type the digits under the barcode.'
                    }}
                    Only the number is looked up ({{
                        raw ? 'Open Library' : 'Open Food Facts'
                    }}).
                </DialogDescription>
            </DialogHeader>
            <video
                v-if="supported"
                ref="video"
                class="aspect-video w-full rounded-md bg-muted object-cover"
                playsinline
                muted
                aria-label="Camera view"
            />
            <form class="flex gap-2" @submit.prevent="lookup(code)">
                <Input
                    v-model="code"
                    inputmode="numeric"
                    autocomplete="off"
                    placeholder="Barcode digits"
                    aria-label="Barcode digits"
                />
                <Button type="submit" :disabled="busy || !code.trim()">
                    {{ busy ? 'Looking…' : 'Look up' }}
                </Button>
            </form>
            <p v-if="error" class="text-sm text-destructive" role="alert">
                {{ error }}
            </p>
        </DialogContent>
    </Dialog>
</template>
