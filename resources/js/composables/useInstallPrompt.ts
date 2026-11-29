import { computed, onMounted, ref } from 'vue';

type InstallEvent = Event & {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
};

const KEY = 'install-prompt-dismissed';
const deferred = ref<InstallEvent | null>(null);
const dismissed = ref(false);
const standalone = ref(true); // assume installed until proven otherwise (avoids a flash on SSR/first paint)
const isIos = ref(false);

/**
 * "Install the app" nudge. Installing matters here: push notifications, share-to-gallery and
 * the offline page all need the installed app. Chrome/Android gives us a real prompt;
 * iOS Safari doesn't, so we show the manual steps instead.
 */
export function useInstallPrompt() {
    onMounted(() => {
        try {
            dismissed.value = localStorage.getItem(KEY) === '1';
        } catch {
            /* storage unavailable */
        }
        standalone.value =
            window.matchMedia('(display-mode: standalone)').matches ||
            (navigator as unknown as { standalone?: boolean }).standalone ===
                true;
        isIos.value =
            /iphone|ipad|ipod/i.test(navigator.userAgent) &&
            !(window as unknown as { MSStream?: unknown }).MSStream;

        window.addEventListener('beforeinstallprompt', (e) => {
            e.preventDefault();
            deferred.value = e as InstallEvent;
        });
        window.addEventListener(
            'appinstalled',
            () => (standalone.value = true),
        );
    });

    const canPrompt = computed(() => deferred.value !== null);
    const show = computed(
        () =>
            !standalone.value &&
            !dismissed.value &&
            (canPrompt.value || isIos.value),
    );

    async function install() {
        if (!deferred.value) return;
        await deferred.value.prompt();
        const { outcome } = await deferred.value.userChoice;
        deferred.value = null;
        if (outcome === 'dismissed') dismiss();
    }

    function dismiss() {
        dismissed.value = true;
        try {
            localStorage.setItem(KEY, '1');
        } catch {
            /* ignore */
        }
    }

    return { show, canPrompt, isIos, install, dismiss };
}
