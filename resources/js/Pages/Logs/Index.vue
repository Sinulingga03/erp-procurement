<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';

const props = defineProps({
    logs: { type: Object, default: () => ({ data: [], links: [], current_page: 1, last_page: 1, per_page: 25, total: 0, from: 0, to: 0 }) },
    filters: { type: Object, default: () => ({}) },
});

const form = reactive({
    search: props.filters.search ?? '',
    range: props.filters.range ?? '',
    date_from: props.filters.date_from ?? '',
    date_to: props.filters.date_to ?? '',
    user_id: props.filters.user_id ?? '',
    action: props.filters.action ?? '',
    request_number: props.filters.request_number ?? '',
    per_page: props.filters.per_page ?? 25,
});

const ranges = [
    { value: '', label: 'Semua waktu' },
    { value: 'today', label: 'Hari ini' },
    { value: 'yesterday', label: 'Kemarin' },
    { value: '7days', label: '7 hari terakhir' },
    { value: '30days', label: '30 hari terakhir' },
    { value: '90days', label: '90 hari terakhir' },
];

const applyFilters = (overrides = {}) => {
    const params = { ...form, ...overrides };
    Object.keys(params).forEach((key) => {
        if (params[key] === '' || params[key] === null || params[key] === undefined) delete params[key];
    });
    router.get(route('logs.index'), params, { preserveScroll: true, preserveState: true });
};

const resetFilters = () => {
    Object.assign(form, {
        search: '',
        range: '',
        date_from: '',
        date_to: '',
        user_id: '',
        action: '',
        request_number: '',
        per_page: 25,
    });
    router.get(route('logs.index'), {}, { preserveScroll: false, preserveState: true });
};

let searchTimer = null;
const debouncedApply = () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => applyFilters(), 400);
};

const perPageOptions = [10, 25, 50, 100];

const exportLogs = () => {
    const params = { ...form };
    Object.keys(params).forEach((key) => {
        if (params[key] === '' || params[key] === null || params[key] === undefined) delete params[key];
    });
    window.location.href = route('logs.export', params);
};

const goPage = (url) => {
    if (!url) return;
    router.visit(url, { preserveScroll: true, preserveState: true });
};

const actionLabel = (action) => {
    const map = {
        'status.transition': 'Ganti Status',
        'request.pic_changed': 'Ganti PIC',
        'extraction.confirmed': 'Konfirmasi Ekstraksi',
        'request.items.pic_assigned': 'Assign PIC Item',
        'price_option.created': 'Buat Price Option',
        'request.header.updated': 'Update Header',
        'price_option.selected': 'Pilih Price Option',
        'request.item.deleted': 'Hapus Item',
    };
    return map[action] ?? action;
};

const dateTime = (value) => {
    if (!value) return '—';
    const d = new Date(value);
    return d.toLocaleDateString('id-ID', { timeZone: 'Asia/Jakarta', day: '2-digit', month: '2-digit', year: 'numeric' }) + ' ' +
           d.toLocaleTimeString('id-ID', { timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false });
};

const formatValues = (val) => {
    if (!val) return '—';
    try {
        const parsed = typeof val === 'string' ? JSON.parse(val) : val;
        return Object.entries(parsed).map(([k, v]) => `${k}: ${typeof v === 'object' ? JSON.stringify(v) : v}`).join(', ');
    } catch {
        return String(val);
    }
};

const hasFilters = ref(false);
const checkFilters = () => {
    hasFilters.value = Object.values(form).some((v) => v !== '' && v !== 25 && v !== '25');
};

const paginationClass = (link) =>
    link.active
        ? 'bg-[#0F5C4D] text-white border-[#0F5C4D]'
        : link.url
            ? 'bg-white text-[#14201C] border-[#BFCBC4] hover:bg-[#F3F5F2]'
            : 'bg-[#F8FAF8] text-[#8A968F] border-[#DDE4DF] cursor-not-allowed';
</script>

<template>
    <Head title="Activity Logs" />

    <AuthenticatedLayout>
        <div class="px-4 py-6 sm:px-6 lg:px-8">
            <!-- Header -->
            <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
                <div>
                    <h1 class="text-[26px] font-bold tracking-tight text-[#14201C]">Activity Logs</h1>
                    <p class="mt-1 text-[13.5px] text-[#55645D]">
                        Riwayat lengkap seluruh aktivitas sistem — {{ logs.total ?? 0 }} entri tercatat
                    </p>
                </div>
                <button
                    type="button"
                    @click="exportLogs"
                    class="rounded-lg border border-[#BFCBC4] bg-white px-4 py-2 text-sm font-semibold text-[#14201C] hover:bg-[#F3F5F2]"
                >
                    Ekspor Excel
                </button>
            </div>

            <!-- Filter Card -->
            <section class="mb-5 rounded-xl border border-[#DDE4DF] bg-white p-4">
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <!-- Search -->
                    <div class="lg:col-span-2">
                        <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[#55645D]">Cari</label>
                        <input
                            v-model="form.search"
                            @input="debouncedApply"
                            type="search"
                            placeholder="User, aksi, request, alasan..."
                            class="w-full rounded-lg border border-[#BFCBC4] bg-white px-3 py-2 text-[13px] text-[#14201C] placeholder:text-[#8A968F] focus:border-[#0F5C4D] focus:outline-none"
                        />
                    </div>

                    <!-- Range Preset -->
                    <div>
                        <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[#55645D]">Rentang Waktu</label>
                        <select
                            v-model="form.range"
                            @change="form.date_from = ''; form.date_to = ''; applyFilters()"
                            class="w-full rounded-lg border border-[#BFCBC4] bg-white px-3 py-2 text-[13px] text-[#14201C] focus:border-[#0F5C4D] focus:outline-none"
                        >
                            <option v-for="r in ranges" :key="r.value" :value="r.value">{{ r.label }}</option>
                        </select>
                    </div>

                    <!-- User -->
                    <div>
                        <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[#55645D]">User</label>
                        <select
                            v-model="form.user_id"
                            @change="applyFilters()"
                            class="w-full rounded-lg border border-[#BFCBC4] bg-white px-3 py-2 text-[13px] text-[#14201C] focus:border-[#0F5C4D] focus:outline-none"
                        >
                            <option value="">Semua user</option>
                            <option v-for="u in filters.users" :key="u.id" :value="u.id">{{ u.name }}</option>
                        </select>
                    </div>

                    <!-- Action -->
                    <div>
                        <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[#55645D]">Aksi</label>
                        <select
                            v-model="form.action"
                            @change="applyFilters()"
                            class="w-full rounded-lg border border-[#BFCBC4] bg-white px-3 py-2 text-[13px] text-[#14201C] focus:border-[#0F5C4D] focus:outline-none"
                        >
                            <option value="">Semua aksi</option>
                            <option v-for="a in filters.actions" :key="a" :value="a">{{ actionLabel(a) }}</option>
                        </select>
                    </div>

                    <!-- Date From -->
                    <div>
                        <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[#55645D]">Dari Tanggal</label>
                        <input
                            v-model="form.date_from"
                            @change="form.range = ''; applyFilters()"
                            type="date"
                            class="w-full rounded-lg border border-[#BFCBC4] bg-white px-3 py-2 text-[13px] text-[#14201C] focus:border-[#0F5C4D] focus:outline-none"
                        />
                    </div>

                    <!-- Date To -->
                    <div>
                        <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[#55645D]">Sampai Tanggal</label>
                        <input
                            v-model="form.date_to"
                            @change="form.range = ''; applyFilters()"
                            type="date"
                            class="w-full rounded-lg border border-[#BFCBC4] bg-white px-3 py-2 text-[13px] text-[#14201C] focus:border-[#0F5C4D] focus:outline-none"
                        />
                    </div>

                    <!-- Request Number -->
                    <div>
                        <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[#55645D]">No. Request</label>
                        <input
                            v-model="form.request_number"
                            @input="debouncedApply"
                            type="text"
                            placeholder="PR/..."
                            class="w-full rounded-lg border border-[#BFCBC4] bg-white px-3 py-2 text-[13px] text-[#14201C] placeholder:text-[#8A968F] focus:border-[#0F5C4D] focus:outline-none"
                        />
                    </div>

                    <!-- Per page -->
                    <div>
                        <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wide text-[#55645D]">Baris / Halaman</label>
                        <select
                            v-model="form.per_page"
                            @change="applyFilters()"
                            class="w-full rounded-lg border border-[#BFCBC4] bg-white px-3 py-2 text-[13px] text-[#14201C] focus:border-[#0F5C4D] focus:outline-none"
                        >
                            <option v-for="n in perPageOptions" :key="n" :value="n">{{ n }}</option>
                        </select>
                    </div>
                </div>

                <div class="mt-3 flex items-center justify-between">
                    <button
                        type="button"
                        @click="resetFilters"
                        class="text-[13px] font-medium text-[#55645D] hover:text-[#14201C] hover:underline"
                    >
                        Reset filter
                    </button>
                    <span class="text-[12px] text-[#55645D]">
                        Menampilkan {{ logs.from ?? 0 }}–{{ logs.to ?? 0 }} dari {{ logs.total ?? 0 }} entri
                    </span>
                </div>
            </section>

            <!-- Table -->
            <section class="overflow-hidden rounded-xl border border-[#DDE4DF] bg-white">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[960px] border-collapse">
                        <thead>
                            <tr class="bg-[#F8FAF8] text-left text-xs text-[#55645D]">
                                <th class="px-4 py-3 font-semibold w-12">No</th>
                                <th class="px-4 py-3 font-semibold">Waktu</th>
                                <th class="px-4 py-3 font-semibold">User</th>
                                <th class="px-4 py-3 font-semibold">Aksi</th>
                                <th class="px-4 py-3 font-semibold">Request</th>
                                <th class="px-4 py-3 font-semibold">Alasan</th>
                                <th class="px-4 py-3 font-semibold">Detail Perubahan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(log, index) in logs.data"
                                :key="log.id"
                                class="border-t border-[#E8EDE9] text-[12.5px] text-[#14201C] hover:bg-[#F8FAF8]"
                            >
                                <td class="px-4 py-3 tabular-nums text-[#8A968F]">{{ (logs.from ?? 1) + index }}</td>
                                <td class="px-4 py-3 tabular-nums whitespace-nowrap">{{ dateTime(log.created_at) }}</td>
                                <td class="px-4 py-3 font-medium">{{ log.user_name }}</td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex rounded px-1.5 py-0.5 text-[11px] font-medium bg-[#E8F0E9] text-[#0F5C4D]">
                                        {{ actionLabel(log.action) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 tabular-nums">{{ log.request_number }}</td>
                                <td class="px-4 py-3 text-[#55645D] max-w-[220px]">{{ log.reason ?? '—' }}</td>
                                <td class="px-4 py-3">
                                    <details v-if="log.old_values || log.new_values">
                                        <summary class="cursor-pointer text-[12px] text-[#0F5C4D] hover:underline">Lihat detail</summary>
                                        <div class="mt-2 space-y-1 rounded-lg bg-[#F8FAF8] p-2.5 font-mono text-[11px] text-[#55645D]">
                                            <div v-if="log.old_values"><strong>Lama:</strong> {{ formatValues(log.old_values) }}</div>
                                            <div v-if="log.new_values"><strong>Baru:</strong> {{ formatValues(log.new_values) }}</div>
                                        </div>
                                    </details>
                                    <span v-else class="text-[#8A968F]">—</span>
                                </td>
                            </tr>
                            <tr v-if="logs.data.length === 0">
                                <td colspan="7" class="px-4 py-14 text-center text-[13.5px] text-[#55645D]">
                                    Tidak ada log aktivitas yang cocok dengan filter.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div
                    v-if="logs.last_page > 1"
                    class="flex flex-wrap items-center justify-between gap-3 border-t border-[#E8EDE9] px-4 py-3"
                >
                    <span class="text-[12.5px] text-[#55645D]">
                        Halaman {{ logs.current_page }} dari {{ logs.last_page }}
                    </span>
                    <nav class="flex flex-wrap items-center gap-1" aria-label="Pagination">
                        <template v-for="(link, i) in logs.links" :key="i">
                            <button
                                v-if="link.url"
                                type="button"
                                @click="goPage(link.url)"
                                class="min-w-[34px] rounded-lg border px-2.5 py-1.5 text-[13px] font-medium transition-colors"
                                :class="paginationClass(link)"
                                v-html="link.label"
                            ></button>
                            <span
                                v-else
                                class="min-w-[34px] rounded-lg border px-2.5 py-1.5 text-center text-[13px] border-[#DDE4DF] bg-[#F8FAF8] text-[#8A968F]"
                                v-html="link.label"
                            ></span>
                        </template>
                    </nav>
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
