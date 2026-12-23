import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/** Pages the whole family chose to hide from the menus (App\Support\FamilyMenu). Presentation only. */
export function useHiddenNav() {
    const page = usePage();
    const hidden = computed(
        () => (page.props as { hiddenNav?: string[] }).hiddenNav ?? [],
    );
    const isHidden = (href: string) => hidden.value.includes(href);

    return { hidden, isHidden };
}
