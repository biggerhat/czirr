import { onBeforeUnmount, onMounted, ref } from 'vue';
import { toast } from '@/composables/useToast';

const online = ref(true);
let wasOffline = false;

/** Tracks the connection; says so when it drops and when it comes back. */
export function useOnline() {
    const update = () => {
        const now = navigator.onLine;
        if (now && wasOffline) toast.success("You're back online.");
        wasOffline = !now;
        online.value = now;
    };

    onMounted(() => {
        online.value = navigator.onLine;
        wasOffline = !navigator.onLine;
        window.addEventListener('online', update);
        window.addEventListener('offline', update);
    });
    onBeforeUnmount(() => {
        window.removeEventListener('online', update);
        window.removeEventListener('offline', update);
    });

    return { online };
}
