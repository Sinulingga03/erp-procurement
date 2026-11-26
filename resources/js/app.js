import '../css/app.css';
import './bootstrap';

import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';
const resolve = (name) => resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob('./Pages/**/*.vue'));

let app;

/**
 * Setup Inertia/Vue app. Dipakai oleh jalur boot token maupun fallback data-page.
 */
const setupInertiaApp = ({ el, App, props, plugin }) => {
    app = createApp({ render: () => h(App, props) });
    app.use(plugin).use(ZiggyVue);

    // Token boot hanya sekali pakai: hapus dari DOM setelah dipakai.
    if (el?.removeAttribute) {
        el.removeAttribute('data-page-token');
    }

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
};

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

/**
 * Render pesan gagal boot tanpa membocorkan detail props.
 */
const renderBootError = (message) => {
    const el = document.getElementById('app');
    if (!el) return;

    el.innerHTML = '';
    const box = document.createElement('div');
    box.setAttribute(
        'style',
        'max-width:32rem;margin:4rem auto;padding:1.5rem;border:1px solid #e5e4df;border-radius:.75rem;font-family:system-ui,sans-serif;color:#1f1e1d;background:#fff',
    );

    const title = document.createElement('h1');
    title.textContent = 'Halaman gagal dimuat';
    title.setAttribute('style', 'font-size:1rem;font-weight:600;margin:0 0 .5rem');

    const text = document.createElement('p');
    text.textContent = `${message} Silakan muat ulang halaman.`;
    text.setAttribute('style', 'font-size:.875rem;color:#6b6a68;margin:0 0 1rem');

    const button = document.createElement('button');
    button.textContent = 'Muat ulang';
    button.setAttribute(
        'style',
        'padding:.5rem .875rem;border-radius:.5rem;border:0;background:#0F5C4D;color:#fff;font-size:.875rem;cursor:pointer',
    );
    button.addEventListener('click', () => window.location.reload());

    box.append(title, text, button);
    el.append(box);
};

/**
 * Ambil payload halaman Inertia.
 *
 * Prioritas 1: token sesi dari atribut data-page-token (props tidak ada di HTML/DOM).
 * Prioritas 2: atribut data-page (kompatibilitas HTML lama/cache) lalu langsung dihapus.
 */
const bootInertia = async () => {
    const appRoot = document.getElementById('app');
    const token = appRoot?.dataset?.pageToken;

    if (!token) {
        if (appRoot?.dataset?.page) {
            const initialPage = JSON.parse(appRoot.dataset.page);
            appRoot.removeAttribute('data-page');
            await createInertiaApp({ page: initialPage, title: (t) => `${t} - ${appName}`, resolve, setup: setupInertiaApp, progress: { color: '#4B5563' } });
            return;
        }

        // Tidak ada sumber data apa pun: biarkan Inertia mencoba sendiri.
        await createInertiaApp({ title: (t) => `${t} - ${appName}`, resolve, setup: setupInertiaApp, progress: { color: '#4B5563' } });
        return;
    }

    const bootUrl = document.querySelector('meta[name="inertia-boot-url"]')?.content;
    if (!bootUrl) {
        renderBootError('Konfigurasi boot halaman tidak ditemukan.');
        return;
    }

    try {
        const response = await fetch(`${bootUrl.replace(/\/+$/, '')}/${encodeURIComponent(token)}`, {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { Accept: 'application/json' },
        });

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        const initialPage = await response.json();
        await createInertiaApp({ page: initialPage, title: (t) => `${t} - ${appName}`, resolve, setup: setupInertiaApp, progress: { color: '#4B5563' } });
    } catch (error) {
        // Token kedaluwarsa / sesi habis: reload sekali, lalu tampilkan pesan.
        const guardKey = 'inertia-boot-retry';
        if (!sessionStorage.getItem(guardKey)) {
            sessionStorage.setItem(guardKey, '1');
            window.location.reload();
            return;
        }
        sessionStorage.removeItem(guardKey);
        renderBootError(`Data halaman tidak dapat diambil (${error.message}).`);
    }
};

bootInertia();
