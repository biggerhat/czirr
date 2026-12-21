import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted } from 'vue';
import { toast } from '@/composables/useToast';
import { flush, queue } from '@/lib/offlineQueue';

/** Sends queued captures when the connection returns (mounted once, in the app layout). */
export function useOfflineSync() {
    async function sync(announce = true) {
        if (!queue.items.length || queue.syncing) return;
        const { sent, dropped } = await flush();
        if (sent && announce) {
            toast.success(
                sent === 1
                    ? 'Synced 1 saved entry'
                    : `Synced ${sent} saved entries`,
            );
            router.reload();
        }
        if (dropped) {
            toast.error(
                dropped === 1
                    ? "One saved entry couldn't be accepted and was dropped."
                    : `${dropped} saved entries couldn't be accepted and were dropped.`,
            );
        }
    }

    const online = () => void sync();
    let timer: ReturnType<typeof setInterval> | undefined;

    onMounted(() => {
        window.addEventListener('online', online);
        void sync();
        // A flaky signal may never fire `online`; check now and then while something waits.
        timer = setInterval(() => {
            if (queue.items.length) void sync();
        }, 30_000);
    });
    onBeforeUnmount(() => {
        window.removeEventListener('online', online);
        clearInterval(timer);
    });

    return { sync };
}
