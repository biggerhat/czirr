import type { Directive } from 'vue';

type Handlers = { left?: () => void; right?: () => void; disabled?: boolean };
type Store = { h: Handlers; cleanup: () => void };
const stores = new WeakMap<HTMLElement, Store>();

const THRESHOLD = 90;

/**
 * `v-swipe-row="{ right: complete, left: remove }"` — drag a row sideways like a mail app:
 * it follows the finger, tints green (right) or red (left), and fires past 90px.
 * Vertical scrolling and taps are left alone; touch only (a mouse never triggers it).
 */
export const vSwipeRow: Directive<HTMLElement, Handlers> = {
    mounted(el, binding) {
        const store: Store = {
            h: binding.value ?? {},
            cleanup: () => undefined,
        };
        let sx = 0;
        let sy = 0;
        let mode: 'idle' | 'pending' | 'horizontal' | 'vertical' = 'idle';
        let dx = 0;

        const reset = (animate: boolean) => {
            el.style.transition = animate
                ? 'transform .2s ease, background-color .2s ease'
                : '';
            el.style.transform = '';
            el.style.backgroundColor = '';
        };

        const start = (e: TouchEvent) => {
            if (store.h.disabled || e.touches.length !== 1) return;
            sx = e.touches[0].clientX;
            sy = e.touches[0].clientY;
            mode = 'pending';
            dx = 0;
            el.style.transition = '';
        };

        const move = (e: TouchEvent) => {
            if (mode === 'idle' || mode === 'vertical') return;
            const x = e.touches[0].clientX - sx;
            const y = e.touches[0].clientY - sy;
            if (mode === 'pending') {
                if (Math.abs(y) > 10 && Math.abs(y) > Math.abs(x)) {
                    mode = 'vertical';

                    return;
                }
                if (Math.abs(x) > 12 && Math.abs(x) > Math.abs(y) * 1.5)
                    mode = 'horizontal';
                else return;
            }
            // Only directions that have an action respond.
            if ((x > 0 && !store.h.right) || (x < 0 && !store.h.left)) {
                dx = 0;
                reset(false);

                return;
            }
            e.preventDefault();
            dx = Math.max(-140, Math.min(140, x * 0.7));
            el.style.transform = `translateX(${dx}px)`;
            const strength = Math.min(1, Math.abs(dx) / THRESHOLD);
            el.style.backgroundColor =
                dx > 0
                    ? `color-mix(in srgb, #10b981 ${Math.round(strength * 22)}%, transparent)`
                    : `color-mix(in srgb, #ef4444 ${Math.round(strength * 22)}%, transparent)`;
        };

        const end = () => {
            if (mode === 'horizontal' && Math.abs(dx) >= THRESHOLD * 0.7) {
                const fn = dx > 0 ? store.h.right : store.h.left;
                navigator.vibrate?.(15);
                reset(true);
                fn?.();
            } else {
                reset(true);
            }
            mode = 'idle';
            dx = 0;
        };

        el.addEventListener('touchstart', start, { passive: true });
        el.addEventListener('touchmove', move, { passive: false });
        el.addEventListener('touchend', end);
        el.addEventListener('touchcancel', end);
        store.cleanup = () => {
            el.removeEventListener('touchstart', start);
            el.removeEventListener('touchmove', move);
            el.removeEventListener('touchend', end);
            el.removeEventListener('touchcancel', end);
        };
        stores.set(el, store);
    },
    updated(el, binding) {
        const s = stores.get(el);
        if (s) s.h = binding.value ?? {};
    },
    unmounted(el) {
        stores.get(el)?.cleanup();
        stores.delete(el);
    },
};
