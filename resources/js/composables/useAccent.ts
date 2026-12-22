import { ref } from 'vue';
import { api } from '@/lib/api';

export const ACCENTS = [
    { key: 'clay', label: 'Clay', swatch: 'hsl(14 72% 40%)' },
    { key: 'blue', label: 'Blue', swatch: 'hsl(221 83% 49%)' },
    { key: 'indigo', label: 'Indigo', swatch: 'hsl(243 75% 60%)' },
    { key: 'violet', label: 'Violet', swatch: 'hsl(262 83% 57%)' },
    { key: 'rose', label: 'Rose', swatch: 'hsl(346 77% 43%)' },
    { key: 'orange', label: 'Orange', swatch: 'hsl(21 90% 36%)' },
    { key: 'green', label: 'Green', swatch: 'hsl(142 72% 26%)' },
    { key: 'teal', label: 'Teal', swatch: 'hsl(173 80% 24%)' },
    { key: 'graphite', label: 'Graphite', swatch: 'hsl(0 0% 12%)' },
] as const;

export type AccentKey = (typeof ACCENTS)[number]['key'];

const DEFAULT: AccentKey = 'clay';
const valid = (v: string | null): v is AccentKey =>
    ACCENTS.some((a) => a.key === v);

const accent = ref<AccentKey>(DEFAULT);

function apply(key: AccentKey) {
    document.documentElement.setAttribute('data-accent', key);

    // Tint the phone's browser bar / installed-app title bar to match.
    const swatch = ACCENTS.find((a) => a.key === key)?.swatch;
    if (swatch) {
        let meta = document.querySelector<HTMLMetaElement>(
            'meta[name="theme-color"]',
        );
        if (!meta) {
            meta = document.createElement('meta');
            meta.name = 'theme-color';
            document.head.appendChild(meta);
        }
        meta.content = swatch;
    }
}

/** The server renders the authoritative choice (account > cookie > default) into <html>; just adopt it. */
export function initializeAccent(): void {
    if (typeof window === 'undefined') return;
    const current = document.documentElement.getAttribute('data-accent');
    if (!valid(current)) return;
    accent.value = current;
    apply(current); // also tints the browser bar
    try {
        localStorage.setItem('accent', current);
    } catch {
        /* storage unavailable */
    }
}

export function useAccent() {
    function setAccent(key: AccentKey) {
        accent.value = key;
        apply(key);
        try {
            localStorage.setItem('accent', key);
        } catch {
            /* ignore */
        }
        // Cookie so the server renders the right colour on first paint (no flash).
        document.cookie = `accent=${key};path=/;max-age=${365 * 24 * 60 * 60};SameSite=Lax`;
        // …and on the account, so it follows the person to their other devices.
        void api('PUT', '/settings/accent', { accent: key }, { quiet: true });
    }

    return { accent, setAccent };
}
