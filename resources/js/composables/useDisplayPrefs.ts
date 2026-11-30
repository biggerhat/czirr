import { ref } from 'vue';

export const TEXT_SIZES = [
    { key: 'default', label: 'Default' },
    { key: 'large', label: 'Large' },
    { key: 'xlarge', label: 'Extra large' },
] as const;
export type TextSize = (typeof TEXT_SIZES)[number]['key'];
export type Motion = 'system' | 'reduced';

const textSize = ref<TextSize>('default');
const motion = ref<Motion>('system');

const cookie = (name: string, value: string) => {
    document.cookie = `${name}=${value};path=/;max-age=${365 * 24 * 60 * 60};SameSite=Lax`;
};

/** Per-device display preferences. The server renders them into <html> from cookies (no flash). */
export function initializeDisplayPrefs(): void {
    if (typeof window === 'undefined') return;
    const el = document.documentElement;
    textSize.value = (el.dataset.text as TextSize) ?? 'default';
    motion.value = (el.dataset.motion as Motion) ?? 'system';
}

export function useDisplayPrefs() {
    function setTextSize(v: TextSize) {
        textSize.value = v;
        document.documentElement.dataset.text = v;
        cookie('textsize', v);
    }
    function setMotion(v: Motion) {
        motion.value = v;
        document.documentElement.dataset.motion = v;
        cookie('motion', v);
    }

    return { textSize, motion, setTextSize, setMotion };
}
