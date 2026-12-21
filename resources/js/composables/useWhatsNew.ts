import { usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const KEY = 'whatsnew-seen';

function read(): string | null {
    try {
        return localStorage.getItem(KEY);
    } catch {
        return null;
    }
}

// Shared by the sidebar (the dot) and the page (marks it read).
const seen = ref<string | null>(read());

/** Tracks, per device, whether the newest release in What's new has been opened. */
export function useWhatsNew() {
    const page = usePage();
    const latest = computed(
        () =>
            (page.props as { latestRelease?: string | null }).latestRelease ??
            null,
    );
    const hasNew = computed(
        () => !!latest.value && seen.value !== latest.value,
    );

    function markSeen() {
        if (!latest.value) return;
        seen.value = latest.value;
        try {
            localStorage.setItem(KEY, latest.value);
        } catch {
            /* storage unavailable: the dot just returns next visit */
        }
    }

    return { hasNew, markSeen };
}
