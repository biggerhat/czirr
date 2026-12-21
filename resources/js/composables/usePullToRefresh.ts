import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';

const TRIGGER = 80;

/**
 * Pull down at the top of a page on a phone to reload its data (Inertia partial-free reload,
 * so it works on every page). Touch screens only; ignored inside dialogs, form fields,
 * horizontally scrolling areas and when the page isn't scrolled to the very top.
 */
export function usePullToRefresh() {
    const pull = ref(0); // 0..TRIGGER+, drives the indicator
    const refreshing = ref(false);
    let startY = 0;
    let active = false;

    const scroller = () =>
        document.getElementById('main-content') ?? document.scrollingElement;
    const atTop = () =>
        (scroller()?.scrollTop ?? 0) <= 0 && window.scrollY <= 0;

    function start(e: TouchEvent) {
        const t = e.target as HTMLElement | null;
        if (
            refreshing.value ||
            e.touches.length !== 1 ||
            !atTop() ||
            t?.closest(
                '[role="dialog"], input, textarea, select, [data-no-pull], .overflow-x-auto',
            )
        ) {
            active = false;

            return;
        }
        startY = e.touches[0].clientY;
        active = true;
    }

    function move(e: TouchEvent) {
        if (!active) return;
        const dy = e.touches[0].clientY - startY;
        if (dy <= 0) {
            pull.value = 0;

            return;
        }
        pull.value = Math.min(TRIGGER * 1.5, dy * 0.5);
    }

    function end() {
        if (!active) return;
        active = false;
        if (pull.value >= TRIGGER) {
            refreshing.value = true;
            pull.value = TRIGGER;
            router.reload({
                onFinish: () => {
                    refreshing.value = false;
                    pull.value = 0;
                },
            });
        } else {
            pull.value = 0;
        }
    }

    onMounted(() => {
        if (!window.matchMedia('(pointer: coarse)').matches) return;
        window.addEventListener('touchstart', start, { passive: true });
        window.addEventListener('touchmove', move, { passive: true });
        window.addEventListener('touchend', end);
    });
    onBeforeUnmount(() => {
        window.removeEventListener('touchstart', start);
        window.removeEventListener('touchmove', move);
        window.removeEventListener('touchend', end);
    });

    return { pull, refreshing, TRIGGER };
}
