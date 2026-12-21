<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { Link, usePage, useForm, router } from '@inertiajs/vue3';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';

const page = usePage();
const user = computed(() => page.props.auth.user);
const sidebarOpen = ref(true);
const mobileSidebarOpen = ref(false);

/* Rail = tampilan sidebar menyempit (hanya ikon). */
const rail = computed(() => !sidebarOpen.value);

/* Auto-collapse: sidebar menyempit 3 detik setelah tidak disentuh. */
const AUTO_COLLAPSE_MS = 3000;
let collapseTimer = null;
const isDesktop = () => window.matchMedia('(min-width: 1024px)').matches;
const clearCollapseTimer = () => {
    if (collapseTimer) {
        clearTimeout(collapseTimer);
        collapseTimer = null;
    }
};
const scheduleCollapse = () => {
    clearCollapseTimer();
    if (!isDesktop() || !sidebarOpen.value) return;
    collapseTimer = setTimeout(() => {
        sidebarOpen.value = false;
        railFlyout.value = null;
    }, AUTO_COLLAPSE_MS);
};
/* Kursor/keyboard di dalam sidebar menahan collapse, keluar melanjutkan hitungan. */
const holdSidebar = () => clearCollapseTimer();
const toggleSidebar = () => {
    sidebarOpen.value = !sidebarOpen.value;
    railFlyout.value = null;
    scheduleCollapse();
};

/* Flyout grup saat rail: panel melayang di samping ikon, tidak terpotong overflow nav. */
const railFlyout = ref(null);
let flyoutTimer = null;
const railFlyoutGroup = computed(() => {
    if (!railFlyout.value?.key) return null;
    return visibleNavigation.value.find((item) => item.key === railFlyout.value.key) ?? null;
});
const openRailFlyout = (item, event) => {
    if (!rail.value || !item.children) return;
    clearTimeout(flyoutTimer);
    const rect = event.currentTarget.getBoundingClientRect();
    const panelHeight = Math.min(320, (item.children.length + 1) * 38 + 24);
    railFlyout.value = {
        key: item.key,
        top: Math.max(12, Math.min(rect.top - 10, window.innerHeight - panelHeight - 12)),
        left: rect.right + 10,
    };
};
const keepRailFlyout = () => clearTimeout(flyoutTimer);
const closeRailFlyoutSoon = () => {
    clearTimeout(flyoutTimer);
    flyoutTimer = setTimeout(() => {
        railFlyout.value = null;
    }, 160);
};
const expandToGroup = (item) => {
    sidebarOpen.value = true;
    railFlyout.value = null;
    if (item.key) expandedGroups.value[item.key] = true;
    scheduleCollapse();
};
const groupActive = (item) =>
    (item.children ?? []).some((child) => route().current(child.route.replace('.index', '.*')));

const onKeydown = (event) => {
    if (event.key !== 'Escape') return;
    if (railFlyout.value) {
        railFlyout.value = null;
        return;
    }
    if (mobileSidebarOpen.value) mobileSidebarOpen.value = false;
};
const expandedGroups = ref({
    'master-data': true,
    'procurement': true,
    'logistik': true,
    'finance': true,
    'pengaturan': true,
});

/* Ikon per item untuk rail (menggunakan stroke SVG path). */
const navIcon = {
    dashboard: 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6',
    logs: 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
    'master-data': 'M4 7c0-1.657 3.582-3 8-3s8 1.343 8 3-3.582 3-8 3-8-1.343-8-3zm0 0v5c0 1.657 3.582 3 8 3s8-1.343 8-3V7m-16 5v5c0 1.657 3.582 3 8 3s8-1.343 8-3v-5',
    procurement: 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z',
    logistik: 'M9 17a2 2 0 11-4 0 2 2 0 014 0zm10 0a2 2 0 11-4 0 2 2 0 014 0zM13 16V6a1 1 0 00-1-1H3v11h10zm0-6h4l3 4v2h-7V10z',
    finance: 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8V6m0 12v-2m0-10c1.657 0 3 .895 3 2m-6 6c0 1.105 1.343 2 3 2',
    pengaturan: 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065zM15 12a3 3 0 11-6 0 3 3 0 016 0z',
};

const navigation = [
    { name: 'Dashboard', route: 'dashboard', icon: 'dashboard' },
    { name: 'Activity Logs', route: 'logs.index', icon: 'logs' },
    {
        name: 'Master Data',
        key: 'master-data',
        icon: 'master-data',
        children: [
            { name: 'Perusahaan (PT/CV)', route: 'companies.index' },
            { name: 'Pelanggan', route: 'customers.index' },
            { name: 'Kapal', route: 'vessels.index' },
            { name: 'Vendor', route: 'vendors.index' },
            { name: 'Item (Barang/Jasa)', route: 'items.index' },
            { name: 'Satuan', route: 'units.index' },
            { name: 'Mata Uang', route: 'currencies.index' },
        ],
    },
    {
        name: 'Procurement',
        key: 'procurement',
        icon: 'procurement',
        children: [
            { name: 'Request', route: 'requests.index' },
            { name: 'Daftar Harga Item', route: 'item-prices.index' },
            { name: 'Quotation', route: 'quotations.index' },
            { name: 'PO Customer', route: 'customer-pos.index' },
            { name: 'PR Vendor', route: 'vendor-prs.index' },
            { name: 'Quotation Vendor', route: 'vendor-quotations.index' },
            { name: 'PO Vendor', route: 'vendor-pos.index' },
            { name: 'Invoice Vendor', route: 'vendor-invoices.index' },
            { name: 'Tukar Faktur', route: 'tukar-fakturs.index' },
        ],
    },
    {
        name: 'Logistik',
        key: 'logistik',
        icon: 'logistik',
        children: [
            { name: 'Penerimaan Barang', route: 'goods-receipts.index' },
            { name: 'Delivery Order', route: 'delivery-orders.index' },
            { name: 'Pengantaran', route: 'deliveries.index' },
        ],
    },
    {
        name: 'Finance',
        key: 'finance',
        icon: 'finance',
        children: [
            { name: 'Invoice Customer', route: 'customer-invoices.index' },
        ],
    },
    {
        name: 'Pengaturan',
        key: 'pengaturan',
        icon: 'pengaturan',
        children: [
            { name: 'Kelola User', route: 'users.index' },
        ],
    },
];

const toggleGroup = (key) => {
    expandedGroups.value[key] = !expandedGroups.value[key];
};

/* Menu yang hanya untuk role tertentu — mencegah tombol/menu yang pasti 403. */
const roles = computed(() => page.props.auth?.roles ?? []);
const hasAnyRole = (...names) => names.some((n) => roles.value.includes(n));
/* Menu mengikuti role yang benar-benar diizinkan route middleware —
   role yang tidak punya akses tidak melihat menunya sama sekali. */
const STAFF_ROLES = ['super-admin', 'it-admin', 'admin-procurement', 'manajemen-purchasing', 'finance-admin', 'finance', 'pic-purchasing', 'logistik'];
const navGate = {
    // Master data
    'companies.index': () => hasAnyRole('super-admin', 'it-admin', 'finance-admin'),
    'units.index': () => hasAnyRole('super-admin', 'it-admin', 'finance-admin'),
    'currencies.index': () => hasAnyRole('super-admin', 'it-admin', 'finance-admin'),
    // Procurement
    'requests.index': () => hasAnyRole(...STAFF_ROLES),
    'item-prices.index': () => hasAnyRole(...STAFF_ROLES),
    'quotations.index': () => hasAnyRole('it-admin', 'admin-procurement'),
    'customer-pos.index': () => hasAnyRole('it-admin', 'admin-procurement'),
    'vendor-prs.index': () => hasAnyRole('it-admin', 'admin-procurement'),
    'vendor-quotations.index': () => hasAnyRole('it-admin', 'admin-procurement'),
    'vendor-pos.index': () => hasAnyRole('it-admin', 'admin-procurement', 'finance-admin'),
    'vendor-invoices.index': () => hasAnyRole('it-admin', 'finance-admin', 'finance'),
    'tukar-fakturs.index': () => hasAnyRole('it-admin'),
    // Logistik
    'goods-receipts.index': () => hasAnyRole('it-admin','logistik'),
    'delivery-orders.index': () => hasAnyRole('it-admin','logistik'),
    'deliveries.index': () => hasAnyRole('it-admin','logistik'),
    // Finance
    'customer-invoices.index': () => hasAnyRole( 'it-admin','finance-admin', 'finance'),
    // Pengaturan
    'users.index': () => hasAnyRole('super-admin','it-admin'),
};
/* Menu dasar; role non-operasional (tanpa akses modul) otomatis tidak melihat grup. */
const visibleNavigation = computed(() =>
    navigation
        .map((group) => group.children
            ? { ...group, children: group.children.filter((c) => !navGate[c.route] || navGate[c.route]()) }
            : group)
        .filter((group) => group.children ? group.children.length > 0 : true)
);

const flash = computed(() => page.props.flash ?? {});
const flashDismissed = ref(false);
const mustChangePassword = computed(() => Boolean(page.props.auth?.mustChangePassword));
const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});
const submitDefaultPasswordChange = () => {
    passwordForm.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => {
            passwordForm.reset();
        },
        onError: () => {
            if (passwordForm.errors.password) {
                passwordForm.reset('password', 'password_confirmation');
            }
            if (passwordForm.errors.current_password) {
                passwordForm.reset('current_password');
            }
        },
    });
};
const logout = () => {
    router.post(route('logout'));
};

/* Lifecycle: jalankan timer collapse pertama kali, event global Escape, dan cleanup. */
onMounted(() => {
    scheduleCollapse();
    document.addEventListener('keydown', onKeydown);
});
onBeforeUnmount(() => {
    clearCollapseTimer();
    clearTimeout(flyoutTimer);
    document.removeEventListener('keydown', onKeydown);
});
/* Jadwalkan ulang collapse setiap sidebar dibuka manual. */
watch(sidebarOpen, (open) => {
    if (open) scheduleCollapse();
});
</script>

<template>
    <div class="min-h-screen bg-[#f5f4ef] font-['Plus_Jakarta_Sans',_system-ui,_sans-serif] text-[#1f1e1d]">
        <div
            v-if="mobileSidebarOpen"
            class="fixed inset-0 z-40 bg-black/30 lg:hidden"
            @click="mobileSidebarOpen = false"
        />
        <aside
            :class="[
                'fixed top-0 left-0 z-50 h-screen bg-white border-r border-[#e5e4df] transition-all duration-200 motion-reduce:transition-none flex flex-col',
                'w-64',
                rail ? 'lg:w-20' : 'lg:w-64',
                mobileSidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0',
            ]"
            @pointerenter="holdSidebar"
            @pointerleave="scheduleCollapse"
        >
            <!-- Handle collapse/expand di rail (tombol chevron di tepi kanan) -->
            <button
                @click="toggleSidebar"
                class="absolute -right-3 top-20 z-10 hidden h-6 w-6 place-items-center rounded-full border border-[#e5e4df] bg-white text-[#6b6a68] shadow-sm hover:text-[#0F5C4D] lg:grid"
                :title="rail ? 'Lebarkan menu' : 'Ciutkan menu'"
                :aria-label="rail ? 'Lebarkan menu' : 'Ciutkan menu'"
                :aria-expanded="!rail"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path v-if="!rail" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 19l-7-7 7-7m8 14l-7-7 7-7" />
                    <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 5l7 7-7 7M5 5l7 7-7 7" />
                </svg>
            </button>

            <div class="h-16 flex items-center gap-3 px-3 border-b border-[#e5e4df]">
                <Link :href="route('dashboard')" class="flex items-center gap-3 min-w-0 flex-1" :class="rail ? 'lg:justify-center' : ''">
                    <div class="w-9 h-9 rounded-lg bg-[#0F5C4D] flex items-center justify-center text-white font-bold text-base flex-shrink-0">
                        S
                    </div>
                    <div class="flex flex-col leading-tight min-w-0" :class="rail ? 'lg:hidden' : ''">
                        <span class="font-bold text-[#0F5C4D] text-base tracking-tight truncate">ERP PROCUREMENT</span>
                        <span class="text-[11px] text-[#6b6a68] truncate">Procurement System</span>
                    </div>
                </Link>
            </div>
            <nav
                class="flex-1 overflow-y-auto p-3 space-y-1"
                aria-label="Navigasi utama"
                @click="mobileSidebarOpen = false"
            >
                <div v-for="item in visibleNavigation" :key="item.name" class="relative">
                    <template v-if="!item.children">
                        <!-- Leaf item: Link tunggal — mobile/desktop expanded pakai label, rail hanya ikon -->
                        <Link
                            :href="route(item.route)"
                            :class="[
                                'flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium transition-colors',
                                route().current(item.route)
                                    ? 'bg-[#ecf7f5] text-[#0F5C4D] font-semibold'
                                    : 'text-[#6b6a68] hover:bg-[#f5f4ef] hover:text-[#1f1e1d]',
                                rail ? 'lg:justify-center lg:px-0' : '',
                            ]"
                            :title="item.name"
                        >
                            <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="navIcon[item.icon] ?? navIcon.dashboard" />
                            </svg>
                            <span class="truncate" :class="rail ? 'lg:hidden' : ''">{{ item.name }}</span>
                        </Link>
                    </template>
                    <template v-else>
                        <!-- Grup: expanded desktop + mobile -->
                        <button
                            @click="toggleGroup(item.key)"
                            class="w-full flex items-center justify-between px-3 py-2 text-xs font-semibold uppercase tracking-wider text-[#9e9d99] hover:text-[#1f1e1d] mt-4 first:mt-1"
                            :class="rail ? 'lg:hidden' : ''"
                        >
                            <span>{{ item.name }}</span>
                            <svg
                                class="w-3.5 h-3.5 transition-transform duration-150"
                                :class="expandedGroups[item.key] ? 'rotate-90' : ''"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24"
                            >
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                            </svg>
                        </button>
                        <div
                            v-show="rail ? expandedGroups[item.key] : true"
                            class="space-y-0.5"
                            :class="rail ? 'lg:hidden' : ''"
                        >
                            <Link
                                v-for="child in item.children"
                                :key="child.name"
                                :href="route(child.route)"
                                :class="[
                                    'flex items-center gap-2.5 px-3 py-1.5 rounded-lg text-sm transition-colors',
                                    route().current(child.route.replace('.index', '.*'))
                                        ? 'bg-[#ecf7f5] text-[#0F5C4D] font-semibold'
                                        : 'text-[#6b6a68] hover:bg-[#f5f4ef] hover:text-[#1f1e1d]',
                                    !sidebarOpen ? 'justify-center px-2' : 'pl-4',
                                ]"
                                :title="child.name"
                            >
                                <span class="w-1.5 h-1.5 rounded-full flex-shrink-0" :class="route().current(child.route.replace('.index', '.*')) ? 'bg-[#0F5C4D]' : 'bg-[#c5c4be]'" />
                                <span v-if="!rail" class="truncate text-[13px]">{{ child.name }}</span>
                            </Link>
                        </div>

                        <!-- Rail: tombol ikon + flyout grup -->
                        <button
                            class="hidden w-full items-center justify-center rounded-lg py-2.5"
                            :class="[
                                rail ? 'lg:flex' : '',
                                groupActive(item) ? 'text-[#0F5C4D]' : 'text-[#6b6a68] hover:text-[#1f1e1d] hover:bg-[#f5f4ef]',
                            ]"
                            :title="item.name"
                            :aria-label="item.name"
                            @mouseenter="openRailFlyout(item, $event)"
                            @mouseleave="closeRailFlyoutSoon"
                            @focus="openRailFlyout(item, $event)"
                            @click="expandToGroup(item)"
                        >
                            <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="navIcon[item.icon] ?? navIcon.dashboard" />
                            </svg>
                        </button>
                    </template>
                </div>
            </nav>
            <div class="p-3 border-t border-[#e5e4df] bg-[#faf9f5]">
                <div class="flex items-center gap-2.5" :class="rail ? 'lg:flex-col lg:justify-center' : 'justify-between'">
                    <div class="flex items-center gap-2.5 min-w-0" :class="rail ? 'lg:justify-center' : ''">
                        <div class="w-8 h-8 rounded-full bg-[#0F5C4D]/10 text-[#0F5C4D] font-bold text-xs flex items-center justify-center flex-shrink-0"
                             :title="user?.name"
                             :aria-label="user?.name">
                            {{ user?.name ? user.name.charAt(0).toUpperCase() : 'U' }}
                        </div>
                        <div class="truncate" :class="rail ? 'lg:hidden' : ''">
                            <p class="text-xs font-semibold text-[#1f1e1d] truncate">{{ user?.name }}</p>
                            <p class="text-[11px] text-[#6b6a68] truncate">{{ user?.email }}</p>
                        </div>
                    </div>
                    <button
                        @click="logout"
                        class="p-1.5 text-[#6b6a68] hover:text-[#d9383a] hover:bg-white rounded transition"
                        :class="rail ? 'lg:block' : ''"
                        title="Keluar"
                        aria-label="Keluar"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                        </svg>
                    </button>
                </div>
            </div>
        </aside>
        <div :class="['transition-all duration-200 motion-reduce:transition-none min-h-screen flex flex-col', rail ? 'lg:pl-20' : 'lg:pl-64']">
            <header class="h-16 bg-white border-b border-[#e5e4df] sticky top-0 z-30 flex items-center justify-between px-4 sm:px-6">
                <div class="flex items-center gap-3">
                    <button
                        @click="mobileSidebarOpen = true"
                        class="p-2 rounded-lg text-[#6b6a68] hover:bg-[#f5f4ef] lg:hidden"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>
                    <div>
                        <slot name="header" />
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <Link
                        :href="route('profile.edit')"
                        class="text-xs font-medium text-[#6b6a68] hover:text-[#0F5C4D] px-2 py-1 rounded"
                    >
                        Profil
                    </Link>
                </div>
            </header>
            <main class="flex-1 p-4 sm:p-6 lg:p-8 max-w-7xl w-full mx-auto">
                <div
                    v-if="!flashDismissed && flash.success"
                    class="mb-4 flex items-start justify-between gap-3 rounded-lg border border-[#0F5C4D]/30 bg-[#ecf7f5] px-4 py-3 text-sm text-[#0F5C4D]"
                >
                    <span>{{ flash.success }}</span>
                    <button @click="flashDismissed = true" class="text-[#0F5C4D]/70 hover:text-[#0F5C4D]" aria-label="Tutup">×</button>
                </div>
                <div
                    v-if="!flashDismissed && flash.error"
                    class="mb-4 flex items-start justify-between gap-3 rounded-lg border border-[#d9383a]/30 bg-[#fdecec] px-4 py-3 text-sm text-[#a52324]"
                >
                    <span>{{ flash.error }}</span>
                    <button @click="flashDismissed = true" class="text-[#a52324]/70 hover:text-[#a52324]" aria-label="Tutup">×</button>
                </div>
                <slot />
            </main>
        </div>

        <!-- Alert / Modal wajib ganti password default saat pertama kali login -->
        <div
            v-if="mustChangePassword"
            class="fixed inset-0 z-[100] flex items-center justify-center bg-black/50 p-4 backdrop-blur-xs"
            role="dialog"
            aria-modal="true"
            aria-labelledby="force-password-title"
        >
            <div class="w-full max-w-md rounded-xl border border-[#e5e4df] bg-white p-6 shadow-xl">
                <div class="mb-4 flex items-start gap-3 rounded-lg border border-amber-300 bg-amber-50 p-3 text-amber-900">
                    <svg class="mt-0.5 h-5 w-5 flex-shrink-0 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z" />
                    </svg>
                    <div>
                        <h2 id="force-password-title" class="text-sm font-bold">Ganti Password Default</h2>
                        <p class="mt-0.5 text-xs text-amber-800">
                            Anda masih menggunakan password default. Silakan isi password baru sebelum melanjutkan.
                        </p>
                    </div>
                </div>

                <form @submit.prevent="submitDefaultPasswordChange" class="space-y-4">
                    <div>
                        <label for="force_current_password" class="block text-xs font-semibold text-[#1f1e1d]">
                            Password Saat Ini (Default)
                        </label>
                        <input
                            id="force_current_password"
                            v-model="passwordForm.current_password"
                            type="password"
                            required
                            autocomplete="current-password"
                            class="mt-1 block w-full rounded-lg border border-[#d6d4cd] px-3 py-2 text-sm focus:border-[#0F5C4D] focus:ring-[#0F5C4D]"
                        />
                        <p v-if="passwordForm.errors.current_password" class="mt-1 text-xs text-[#d9383a]">
                            {{ passwordForm.errors.current_password }}
                        </p>
                    </div>

                    <div>
                        <label for="force_new_password" class="block text-xs font-semibold text-[#1f1e1d]">
                            Password Baru
                        </label>
                        <input
                            id="force_new_password"
                            v-model="passwordForm.password"
                            type="password"
                            required
                            autocomplete="new-password"
                            class="mt-1 block w-full rounded-lg border border-[#d6d4cd] px-3 py-2 text-sm focus:border-[#0F5C4D] focus:ring-[#0F5C4D]"
                        />
                        <p v-if="passwordForm.errors.password" class="mt-1 text-xs text-[#d9383a]">
                            {{ passwordForm.errors.password }}
                        </p>
                    </div>

                    <div>
                        <label for="force_password_confirmation" class="block text-xs font-semibold text-[#1f1e1d]">
                            Konfirmasi Password Baru
                        </label>
                        <input
                            id="force_password_confirmation"
                            v-model="passwordForm.password_confirmation"
                            type="password"
                            required
                            autocomplete="new-password"
                            class="mt-1 block w-full rounded-lg border border-[#d6d4cd] px-3 py-2 text-sm focus:border-[#0F5C4D] focus:ring-[#0F5C4D]"
                        />
                        <p v-if="passwordForm.errors.password_confirmation" class="mt-1 text-xs text-[#d9383a]">
                            {{ passwordForm.errors.password_confirmation }}
                        </p>
                    </div>

                    <div class="flex items-center justify-between pt-2">
                        <button
                            type="button"
                            @click="logout"
                            class="text-xs font-medium text-[#6b6a68] hover:text-[#d9383a]"
                        >
                            Keluar
                        </button>
                        <button
                            type="submit"
                            :disabled="passwordForm.processing"
                            class="rounded-lg bg-[#0F5C4D] px-4 py-2 text-sm font-semibold text-white hover:bg-[#0c4a3e] disabled:opacity-50"
                        >
                            {{ passwordForm.processing ? 'Menyimpan...' : 'Simpan Password Baru' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Flyout grup saat rail (teleport ke body agar tidak terpotong overflow sidebar) -->
        <Teleport to="body">
            <div
                v-if="railFlyoutGroup"
                class="fixed z-[70] w-60 rounded-xl border border-[#e5e4df] bg-white p-2 shadow-xl"
                :style="railFlyout ? { top: railFlyout.top + 'px', left: railFlyout.left + 'px' } : {}"
                @mouseenter="keepRailFlyout"
                @mouseleave="closeRailFlyoutSoon"
            >
                <p class="px-2 pb-1.5 pt-1 text-[11px] font-semibold uppercase tracking-wider text-[#9e9d99]">{{ railFlyoutGroup.name }}</p>
                <Link
                    v-for="child in railFlyoutGroup.children"
                    :key="child.name"
                    :href="route(child.route)"
                    @click="railFlyout = null"
                    :class="[
                        'flex items-center gap-2.5 px-3 py-1.5 rounded-lg text-sm transition-colors',
                        route().current(child.route.replace('.index', '.*'))
                            ? 'bg-[#ecf7f5] text-[#0F5C4D] font-semibold'
                            : 'text-[#6b6a68] hover:bg-[#f5f4ef] hover:text-[#1f1e1d]',
                    ]"
                >
                    <span class="w-1.5 h-1.5 rounded-full flex-shrink-0" :class="route().current(child.route.replace('.index', '.*')) ? 'bg-[#0F5C4D]' : 'bg-[#c5c4be]'" />
                    <span class="truncate text-[13px]">{{ child.name }}</span>
                </Link>
            </div>
        </Teleport>
    </div>
</template>