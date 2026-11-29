import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';
import { VitePWA } from 'vite-plugin-pwa';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/js/app.ts'],
            ssr: 'resources/js/ssr.ts',
            refresh: true,
        }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        VitePWA({
            registerType: 'autoUpdate',
            injectRegister: false,
            buildBase: '/',
            // The worker is served from /sw.js (copied there by the build script) and must
            // control the whole site, not just /build/ (the Vite base).
            base: '/',
            scope: '/',
            manifest: {
                name: 'Czirr Family',
                short_name: 'Czirr',
                description: 'Family management app',
                theme_color: '#ffffff',
                background_color: '#ffffff',
                display: 'standalone',
                start_url: '/',
                // Lets the installed app receive photos/videos from the phone's Share sheet.
                share_target: {
                    action: '/share-target',
                    method: 'POST',
                    enctype: 'multipart/form-data',
                    params: {
                        files: [
                            { name: 'media', accept: ['image/*', 'video/*'] },
                        ],
                    },
                },
                scope: '/',
                icons: [
                    {
                        src: '/pwa-64x64.png',
                        sizes: '64x64',
                        type: 'image/png',
                    },
                    {
                        src: '/pwa-192x192.png',
                        sizes: '192x192',
                        type: 'image/png',
                    },
                    {
                        src: '/pwa-512x512.png',
                        sizes: '512x512',
                        type: 'image/png',
                    },
                    {
                        src: '/maskable-icon-512x512.png',
                        sizes: '512x512',
                        type: 'image/png',
                        purpose: 'maskable',
                    },
                ],
            },
            workbox: {
                importScripts: ['/push-sw.js'],
                // Keep importScripts at the top level of the worker: inside Workbox's async
                // module loader it is silently refused, so push-sw.js would never load.
                inlineWorkboxRuntime: true,
                navigateFallback: null,
                // The offline page is served by push-sw.js when a navigation fails, so precache it.
                // Don't use navigateFallback (it serves that page for *every* navigation) and
                // don't cache pages / Inertia JSON: they're per-user and must not outlive a logout.
                // Precache URLs are relative to /sw.js but the assets live under /build/.
                manifestTransforms: [
                    async (entries) => ({
                        manifest: entries.map((e) =>
                            e.url.startsWith('/')
                                ? e
                                : { ...e, url: `/build/${e.url}` },
                        ),
                        warnings: [],
                    }),
                ],
                // Precache only the shell. Page chunks are content-hashed and immutable, so they are
                // cached the first time they're used (below) instead of all ~140 up front.
                globPatterns: ['assets/app-*.js', 'assets/*.css', '**/*.woff2'],
                additionalManifestEntries: [
                    { url: '/offline', revision: String(Date.now()) },
                ],
                runtimeCaching: [
                    {
                        urlPattern: ({ url }) => url.pathname.startsWith('/build/assets/'),
                        handler: 'CacheFirst',
                        options: {
                            cacheName: 'build-assets',
                            expiration: { maxEntries: 200, maxAgeSeconds: 30 * 24 * 60 * 60 },
                        },
                    },
                    {
                        urlPattern: /^https:\/\/fonts\.bunny\.net\/css/,
                        handler: 'CacheFirst',
                        options: {
                            cacheName: 'bunny-font-stylesheets',
                            expiration: {
                                maxAgeSeconds: 365 * 24 * 60 * 60,
                            },
                        },
                    },
                    {
                        urlPattern: /^https:\/\/fonts\.bunny\.net\/.*\.(woff2?|ttf|otf|eot)$/,
                        handler: 'CacheFirst',
                        options: {
                            cacheName: 'bunny-font-files',
                            expiration: {
                                maxAgeSeconds: 365 * 24 * 60 * 60,
                                maxEntries: 30,
                            },
                        },
                    },
                    {
                        urlPattern: /\.(?:png|jpg|jpeg|svg|gif|webp|ico)$/,
                        handler: 'CacheFirst',
                        options: {
                            cacheName: 'images',
                            expiration: {
                                maxAgeSeconds: 30 * 24 * 60 * 60,
                                maxEntries: 100,
                            },
                        },
                    },
                ],
            },
        }),
    ],
});
