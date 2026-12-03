import { createInertiaApp } from '@inertiajs/vue3';
import { createApp, h, type DefineComponent } from 'vue';
import '../css/app.css';

// Lazy per-page chunks: visitors to the public site don't download the whole portal.
const pages = import.meta.glob<{ default: DefineComponent }>('./pages/**/*.vue');

void createInertiaApp({
    // Thin progress bar only for slow visits; matches the brand colour.
    progress: { delay: 200, color: '#047857', showSpinner: false },
    resolve: async (name) => {
        const page = pages[`./pages/${name}.vue`];

        if (!page) {
            throw new Error(`Inertia page not found: ${name}`);
        }

        return (await page()).default;
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);
    },
});

// Installable app + offline page (public/sw.js). Production builds only, so the
// Vite dev server's hot-reloaded files are never served from a cache.
if (import.meta.env.PROD && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        void navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => undefined);
    });
}
