import { onBeforeUnmount, onMounted, ref } from 'vue';

type Sentinel = { release: () => Promise<void> };

/** Keep the screen on while `active`, and take the lock back when the tab returns to the foreground. */
export function useWakeLock() {
    const supported =
        typeof navigator !== 'undefined' && 'wakeLock' in navigator;
    const wanted = ref(false);
    let sentinel: Sentinel | null = null;

    async function acquire() {
        if (!supported) return;
        try {
            sentinel = await (
                navigator as unknown as {
                    wakeLock: { request: (t: 'screen') => Promise<Sentinel> };
                }
            ).wakeLock.request('screen');
        } catch {
            /* denied (battery saver, hidden tab…) */
        }
    }

    async function request() {
        wanted.value = true;
        await acquire();
    }

    async function release() {
        wanted.value = false;
        await sentinel?.release().catch(() => undefined);
        sentinel = null;
    }

    const onVisible = () => {
        if (wanted.value && document.visibilityState === 'visible') {
            void acquire();
        }
    };
    onMounted(() => document.addEventListener('visibilitychange', onVisible));
    onBeforeUnmount(() => {
        document.removeEventListener('visibilitychange', onVisible);
        void release();
    });

    return { supported, request, release };
}
