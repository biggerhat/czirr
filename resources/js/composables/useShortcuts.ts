import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, reactive } from 'vue';

export const shortcutsState = reactive({ open: false });

/** "g" then a letter jumps to a page (like GitHub); "?" opens the cheat sheet. */
export const NAV_SHORTCUTS: { keys: string; label: string; href: string }[] = [
    { keys: 'g d', label: 'Dashboard', href: '/dashboard' },
    { keys: 'g c', label: 'Calendar', href: '/calendar' },
    { keys: 'g y', label: 'My Day', href: '/my-day' },
    { keys: 'g l', label: 'Lists', href: '/lists' },
    { keys: 'g m', label: 'Meal plans', href: '/meal-plans' },
    { keys: 'g r', label: 'Recipes', href: '/recipes' },
    { keys: 'g h', label: 'Chores', href: '/chores' },
    { keys: 'g f', label: 'Family', href: '/family' },
    { keys: 'g p', label: 'Photos (gallery)', href: '/gallery' },
    { keys: 'g b', label: 'Board', href: '/board' },
    { keys: 'g t', label: 'Pets', href: '/pets' },
    { keys: 'g e', label: 'Gatherings', href: '/gatherings' },
    { keys: 'g v', label: 'Vehicles', href: '/vehicles' },
];

const isTyping = (t: EventTarget | null) => {
    const el = t as HTMLElement | null;

    return (
        !!el &&
        (el.isContentEditable ||
            ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName))
    );
};

export function useShortcuts() {
    let pendingG = false;
    let timer: ReturnType<typeof setTimeout>;

    function onKey(e: KeyboardEvent) {
        if (e.ctrlKey || e.metaKey || e.altKey || isTyping(e.target)) return;
        // Don't steal keys while a dialog is open.
        if (document.querySelector('[role="dialog"]') && !shortcutsState.open)
            return;

        if (e.key === '?') {
            e.preventDefault();
            shortcutsState.open = !shortcutsState.open;

            return;
        }
        if (pendingG) {
            pendingG = false;
            clearTimeout(timer);
            const hit = NAV_SHORTCUTS.find(
                (s) => s.keys === `g ${e.key.toLowerCase()}`,
            );
            if (hit) {
                e.preventDefault();
                shortcutsState.open = false;
                router.visit(hit.href);
            }

            return;
        }
        if (e.key.toLowerCase() === 'g') {
            pendingG = true;
            timer = setTimeout(() => (pendingG = false), 1200);
        }
    }

    onMounted(() => window.addEventListener('keydown', onKey));
    onBeforeUnmount(() => {
        window.removeEventListener('keydown', onKey);
        clearTimeout(timer);
    });
}
