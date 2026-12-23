import { ref } from 'vue';
import type { SectionKey } from '@/lib/sections';

/**
 * Which hubs the sidebar is currently folding out as a submenu. The sidebar fills this in; a hub page uses it to
 * drop its own in-page page switcher on a computer (it stays whenever the sidebar doesn't list the hub, or is
 * collapsed to icons, or is the phone drawer).
 */
const hubs = ref<SectionKey[]>([]);

export function useHubsInSidebar() {
    return {
        hubs,
        set(keys: SectionKey[]) {
            hubs.value = keys;
        },
    };
}
