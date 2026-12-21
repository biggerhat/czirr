import { computed, ref } from 'vue';

export const DASHBOARD_WIDGETS = [
    { key: 'weather', label: 'Weather' },
    { key: 'bills', label: "Today's bills" },
    { key: 'events', label: "Today's events" },
    { key: 'meals', label: "Today's meals" },
    { key: 'chores', label: "Today's chores" },
    { key: 'scoreboard', label: "This week's top" },
    { key: 'lists', label: 'Pinned lists' },
    { key: 'photos', label: 'On this day (photos)' },
] as const;

export type WidgetKey = (typeof DASHBOARD_WIDGETS)[number]['key'];

const STORAGE = 'dashboard-layout';
const defaults = DASHBOARD_WIDGETS.map((w) => w.key) as WidgetKey[];

const order = ref<WidgetKey[]>([...defaults]);
const hidden = ref<Set<WidgetKey>>(new Set());
let loaded = false;

function load() {
    if (loaded || typeof window === 'undefined') return;
    loaded = true;
    try {
        const raw = JSON.parse(localStorage.getItem(STORAGE) ?? 'null');
        if (raw && Array.isArray(raw.order)) {
            const known = raw.order.filter((k: string) =>
                defaults.includes(k as WidgetKey),
            ) as WidgetKey[];
            // New widgets added later slot in at the end.
            order.value = [
                ...known,
                ...defaults.filter((k) => !known.includes(k)),
            ];
            hidden.value = new Set(
                (raw.hidden ?? []).filter((k: string) =>
                    defaults.includes(k as WidgetKey),
                ),
            );
        }
    } catch {
        /* corrupt or unavailable storage: use defaults */
    }
}

function save() {
    try {
        localStorage.setItem(
            STORAGE,
            JSON.stringify({ order: order.value, hidden: [...hidden.value] }),
        );
    } catch {
        /* ignore */
    }
}

/** Per-device dashboard card order and visibility (applied with CSS `order` / `hidden`). */
export function useDashboardLayout() {
    load();

    return {
        order: computed(() => order.value),
        isHidden: (k: WidgetKey) => hidden.value.has(k),
        orderOf: (k: WidgetKey) => ({ order: order.value.indexOf(k) }),
        toggle(k: WidgetKey) {
            const next = new Set(hidden.value);
            if (next.has(k)) next.delete(k);
            else next.add(k);
            hidden.value = next;
            save();
        },
        move(k: WidgetKey, delta: -1 | 1) {
            const i = order.value.indexOf(k);
            const j = i + delta;
            if (j < 0 || j >= order.value.length) return;
            const next = [...order.value];
            [next[i], next[j]] = [next[j], next[i]];
            order.value = next;
            save();
        },
        reset() {
            order.value = [...defaults];
            hidden.value = new Set();
            save();
        },
    };
}
