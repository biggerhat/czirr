import { computed } from 'vue';
import { usePermissions } from '@/composables/usePermissions';
import { allPages, type PageEntry } from '@/lib/pageCatalog';

const RECENT_KEY = 'cmd-recent';

export function recentHrefs(): string[] {
    try {
        return JSON.parse(localStorage.getItem(RECENT_KEY) ?? '[]');
    } catch {
        return [];
    }
}

export function rememberHref(href: string) {
    try {
        const next = [href, ...recentHrefs().filter((h) => h !== href)];
        localStorage.setItem(RECENT_KEY, JSON.stringify(next.slice(0, 5)));
    } catch {
        // private mode: no recents, nothing breaks
    }
}

/** The pages this person may open, and a forgiving search over them (title, area, synonyms). */
export function usePageSearch() {
    const { can, canAny } = usePermissions();

    const pages = computed<PageEntry[]>(() =>
        allPages().filter(
            (p) =>
                (!p.permission || can(p.permission)) &&
                (!p.anyPermission || canAny(p.anyPermission)),
        ),
    );

    /** Pages grouped by where they live, in sidebar order. */
    const grouped = computed(() => {
        const map = new Map<string, PageEntry[]>();
        for (const p of pages.value)
            map.set(p.area, [...(map.get(p.area) ?? []), p]);

        return [...map].map(([label, items]) => ({ label, items }));
    });

    function find(query: string, limit = 7): PageEntry[] {
        const words = query.toLowerCase().split(/\s+/).filter(Boolean);
        if (!words.length) return [];

        return pages.value
            .map((p) => {
                const title = p.title.toLowerCase();
                const rest =
                    `${p.area} ${p.blurb ?? ''} ${p.keywords ?? ''}`.toLowerCase();
                let score = 0;
                for (const w of words) {
                    if (title.startsWith(w)) score += 5;
                    else if (title.includes(` ${w}`)) score += 4;
                    else if (title.includes(w)) score += 3;
                    else if (rest.includes(w)) score += 1;
                    else return { p, score: 0 };
                }

                return { p, score };
            })
            .filter((x) => x.score > 0)
            .sort((a, b) => b.score - a.score)
            .slice(0, limit)
            .map((x) => x.p);
    }

    return { pages, grouped, find };
}
