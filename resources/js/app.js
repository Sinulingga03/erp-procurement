import '../css/app.css';
import './bootstrap';

import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

/**
 * Terapkan filter halaman index: kirim ulang query string dari props.filters.
 * Dipakai oleh shim $page.reload() agar halaman lama (v-model pada filters +
 * @change="$page.reload()") benar-benar memuat data terfilter.
 */
const reloadWithFilters = (extra = {}) => {
    const globalPage = app.config.globalProperties.$page;
    const filters = { ...(globalPage?.props?.filters || {}), ...extra };

    const params = {};
    Object.entries(filters).forEach(([key, value]) => {
        if (value === '' || value === null || value === undefined) return;
        params[key] = value;
    });

    router.get(window.location.pathname, params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

let app;

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        app = createApp({ render: () => h(App, props) });
        app.use(plugin).use(ZiggyVue);

        // Filter halaman index: kirim ulang query string dari props.filters.
        // Dipakai lewat $applyFilters() (pengganti $page.reload() yang tidak ada di Inertia).
        app.config.globalProperties.$applyFilters = (extra = {}) => {
            const filters = { ...(props.filters || {}), ...extra };
            const params = {};
            Object.entries(filters).forEach(([key, value]) => {
                if (value === '' || value === null || value === undefined) return;
                params[key] = value;
            });

            router.get(window.location.pathname, params, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        };

        return app.mount(el);
    },
    progress: {
        color: '#4B5563',
    },
});
