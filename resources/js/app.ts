import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import type { DefineComponent } from 'vue';
import { createApp, h } from 'vue';
import '../css/app.css';
import { initializeAccent } from './composables/useAccent';
import { initializeTheme } from './composables/useAppearance';
import { initializeDisplayPrefs } from './composables/useDisplayPrefs';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: (name) =>
        resolvePageComponent(
            `./pages/${name}.vue`,
            import.meta.glob<DefineComponent>('./pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on page load...
initializeTheme();
initializeAccent();
initializeDisplayPrefs();

// Register service worker for PWA support (SSR-safe)
if (typeof window !== 'undefined') {
    import('virtual:pwa-register').then(({ registerSW }) => {
        registerSW({
            immediate: true,
            onRegisteredSW(_swUrl, registration) {
                if (registration) {
                    setInterval(() => registration.update(), 60 * 60 * 1000);
                }
            },
        });
    });
}
