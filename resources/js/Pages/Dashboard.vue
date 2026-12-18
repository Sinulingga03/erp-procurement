<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { computed, ref, onUnmounted } from 'vue';

const props = defineProps({
    stats: { type: Object, default: () => ({}) },
    activities: { type: Array, default: () => [] },
    auditLogs: { type: Array, default: () => [] },
    employeeStats: { type: Array, default: () => [] },
    dueInvoices: { type: Array, default: () => [] },
    showTukarFaktur: { type: Boolean, default: false },
    dateRange: { type: String, default: 'today' },
});

const search = ref('');
const auditSearch = ref('');

/* ---------- Jam WIB ---------- */
const nowWIB = ref('');
const startWIBClock = () => {
    const update = () => {
        nowWIB.value = new Date().toLocaleTimeString('id-ID', {
            timeZone: 'Asia/Jakarta',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: false,
        });
    };
    update();
    const id = setInterval(update, 1000);
    onUnmounted(() => clearInterval(id));
};
startWIBClock();

const todayLabel = computed(() =>
    new Date().toLocaleDateString('id-ID', {
        timeZone: 'Asia/Jakarta',
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    })
);

/* ---------- Token warna status ---------- */
const statusColors = {
    ok: { backgroundColor: '#DDF0E8', color: '#0B4A3D' },
    go: { backgroundColor: '#DCE8F5', color: '#17406E' },
    wait: { backgroundColor: '#FBE9CC', color: '#6B3F05' },
    late: { backgroundColor: '#F8DAD3', color: '#7A2412' },
    netral: { backgroundColor: '#E9EDEA', color: '#3B4A44' },
};

const LABELS = {
    draft: ['Draft', 'netral'],
    extracting: ['Ekstraksi PDF', 'go'],
    needs_review: ['Perlu Review', 'wait'],
    in_pricing: ['Input Harga', 'go'],
    submitted: ['Diajukan', 'wait'],
    returned: ['Dikembalikan (Revisi)', 'late'],
    unapprove: ['Tolak Setuju (Kembali ke Input Harga)', 'late'],
    approved: ['Disetujui', 'ok'],
    sent: ['Dikirim', 'go'],
    revision: ['Revisi', 'go'],
    rejected: ['Ditolak', 'late'],
    in_quotation: ['Proses Quotation', 'go'],
    po_received: ['PO Diterima', 'ok'],
    complete: ['Selesai', 'ok'],
    completed: ['Selesai', 'ok'],
    cancelled: ['Dibatalkan', 'netral'],
    scheduled_payment: ['Terjadwal Bayar', 'ok'],
    paid: ['Lunas', 'ok'],
    printed: ['Dicetak', 'go'],
    in_progress: ['Diproses', 'wait'],
    delivered: ['Terkirim', 'ok'],
    created: ['Dibuat', 'ok'],
    updated: ['Diperbarui', 'go'],
    deleted: ['Dihapus', 'late'],
};

const statusText = (status) => (LABELS[status] ? LABELS[status][0] : status || '—');
const statusStyle = (status) => statusColors[LABELS[status] ? LABELS[status][1] : 'netral'] ?? statusColors.netral;

const clock = (value) => {
    if (!value) return '—';
    return new Date(value).toLocaleTimeString('id-ID', { timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit' }).replace(':', '.');
};

const dateTime = (value) => {
    if (!value) return '—';
    const d = new Date(value);
    return d.toLocaleDateString('id-ID', { timeZone: 'Asia/Jakarta', day: '2-digit', month: '2-digit', year: 'numeric' }) + ' ' +
           d.toLocaleTimeString('id-ID', { timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false });
};

/* ---------- Pencarian lokal (di-debounce agar INP tetap rendah) ---------- */
const searchDebounced = ref('');
const auditSearchDebounced = ref('');
let searchTimer = null;
let auditTimer = null;

const onSearchInput = () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => { searchDebounced.value = search.value; }, 150);
};
const onAuditSearchInput = () => {
    clearTimeout(auditTimer);
    auditTimer = setTimeout(() => { auditSearchDebounced.value = auditSearch.value; }, 150);
};

const filteredActivities = computed(() => {
    const q = searchDebounced.value.trim().toLowerCase();
    if (!q) return props.activities;
    return props.activities.filter((row) =>
        [row.document_number, row.vessel_name, row.company_code, row.pic_name, row.actor_name, row.reason, statusText(row.status)]
            .filter(Boolean)
            .some((cell) => String(cell).toLowerCase().includes(q))
    );
});

const filteredAuditLogs = computed(() => {
    const q = auditSearchDebounced.value.trim().toLowerCase();
    if (!q) return props.auditLogs;
    return props.auditLogs.filter((log) =>
        [log.user_name, log.action, log.request_number, log.reason, JSON.stringify(log.old_values), JSON.stringify(log.new_values)]
            .filter(Boolean)
            .some((cell) => String(cell).toLowerCase().includes(q))
    );
});

/* ---------- KPI ---------- */
const cards = computed(() => {
    const list = [{
        key: 'active',
        label: 'Request aktif',
        value: props.stats.activeRequests ?? 0,
        href: route('requests.index'),
        tone: 'ok',
    }];
    if (props.showTukarFaktur) {
        list.push({
            key: 'receipts',
            label: 'Menunggu penerimaan barang',
            value: props.stats.pendingReceipts ?? 0,
            href: null,
            tone: 'go',
        });
        list.push({
            key: 'due',
            label: 'Tukar Faktur jatuh tempo ≤ 7 hari',
            value: props.stats.dueInvoicesCount ?? 0,
            href: null,
            tone: 'wait',
            warn: true,
        });
        list.push({
            key: 'unsigned',
            label: 'DO belum ditandatangani',
            value: props.stats.unsignedDOs ?? 0,
            href: null,
            tone: 'netral',
        });
    }
    return list;
});

const dueChip = (days) => (days <= 2 ? statusColors.late : statusColors.wait);

const exportActivities = () => {
    const q = search.value.trim();
    window.location.href = route('dashboard.activities.export', { ...(q ? { q } : {}), range: props.dateRange });
};

const ranges = [
    { value: 'today', label: 'Hari ini' },
    { value: 'yesterday', label: 'Kemarin' },
    { value: '7days', label: '7 hari' },
    { value: '30days', label: '30 hari' },
];

const rangeLabel = computed(() => ranges.find((r) => r.value === props.dateRange)?.label ?? 'Hari ini');

const setRange = (value) => {
    if (value === props.dateRange) return;
    router.get(route('dashboard'), { range: value }, { preserveScroll: true, preserveState: true });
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

const formatJson = (val) => {
    if (!val) return '—';
    try {
        const parsed = typeof val === 'string' ? JSON.parse(val) : val;
        return JSON.stringify(parsed, null, 2);
    } catch {
        return String(val);
    }
};

/* ---------- Grafik kinerja ---------- */
const CHART_H = 200;
const maxEmployeeTotal = computed(() => Math.max(...props.employeeStats.map((e) => e.total_activities), 1));

const chartTicks = computed(() => {
    const max = maxEmployeeTotal.value;
    return [1, 0.75, 0.5, 0.25, 0].map((f) => ({
        pct: f * 100,
        value: Math.round(max * f),
    }));
});

const employeeSegments = computed(() => props.employeeStats.map((emp) => {
    const total = maxEmployeeTotal.value;
    const scale = (v) => (total > 0 ? (v / total) * CHART_H : 0);
    return {
        id: emp.user_id,
        name: emp.name,
        total: emp.total_activities,
        segments: [
            { key: 'audit', val: emp.audit_count, color: '#0F5C4D', label: 'Audit', height: scale(emp.audit_count) },
            { key: 'status', val: emp.status_transitions, color: '#17406E', label: 'Status Transitions', height: scale(emp.status_transitions) },
            { key: 'histories', val: emp.status_histories, color: '#6B3F05', label: 'Status Histories', height: scale(emp.status_histories) },
        ].filter((s) => s.val > 0),
    };
}));
</script>

<template>
    <Head title="Dashboard" />

    <AuthenticatedLayout>
        <div class="mx-auto w-full max-w-[1400px] px-4 py-5 sm:px-6 lg:px-8">
            <!-- Header -->
            <header class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div class="min-w-0">
                    <h1 class="text-2xl font-bold tracking-tight text-[#14201C]">Dashboard</h1>
                    <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px] text-[#55645D]">
                        <span>{{ todayLabel }}</span>
                        <span aria-hidden="true" class="text-[#BFCBC4]">·</span>
                        <span>Semua PT/CV</span>
                        <span aria-hidden="true" class="text-[#BFCBC4]">·</span>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-[#FBE9CC] px-2 py-0.5 text-xs font-semibold text-[#6B3F05]">
                            {{ rangeLabel }}
                        </span>
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <div class="inline-flex rounded-lg border border-[#DDE4DF] bg-white p-0.5" role="group" aria-label="Rentang waktu">
                        <button
                            v-for="r in ranges"
                            :key="r.value"
                            type="button"
                            :aria-pressed="r.value === props.dateRange"
                            @click="setRange(r.value)"
                            class="rounded-md px-3 py-1.5 text-[13px] font-medium transition-colors"
                            :class="r.value === props.dateRange
                                ? 'bg-[#0F5C4D] text-white shadow-sm'
                                : 'text-[#55645D] hover:bg-[#F3F5F2]'"
                        >
                            {{ r.label }}
                        </button>
                    </div>
                    <span class="inline-flex items-center gap-1.5 rounded-lg border border-[#CFD8D5] bg-[#F7FAF9] px-3 py-1.5 font-mono text-[13px] font-medium tabular-nums text-[#0F5C4D]">
                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        {{ nowWIB }} WIB
                    </span>
                </div>
            </header>

            <!-- KPI -->
            <div class="mb-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <component
                    :is="card.href ? 'a' : 'div'"
                    v-for="card in cards"
                    :key="card.key"
                    :href="card.href || undefined"
                    class="group rounded-xl border border-[#DDE4DF] bg-white p-4 transition-colors"
                    :class="card.href ? 'hover:border-[#0F5C4D] hover:bg-[#F7FAF9]' : ''"
                >
                    <div class="flex items-start justify-between gap-2">
                        <span class="text-[12.5px] leading-snug text-[#55645D]">{{ card.label }}</span>
                        <span
                            class="mt-0.5 h-2 w-2 shrink-0 rounded-full"
                            :style="{ backgroundColor: statusColors[card.tone].color, opacity: 0.75 }"
                            aria-hidden="true"
                        ></span>
                    </div>
                    <div
                        class="mt-2 text-[30px] font-bold leading-none tabular-nums"
                        :class="card.warn ? 'text-[#8A4B06]' : 'text-[#14201C]'"
                    >
                        {{ card.value }}
                    </div>
                </component>
            </div>

            <!-- Grafik Kinerja -->
            <section
                v-if="employeeStats.length > 0"
                class="mb-5 rounded-xl border border-[#DDE4DF] bg-white"
                style="content-visibility: auto; contain-intrinsic-size: auto 340px;"
            >
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#E8EDE9] px-4 py-3">
                    <h2 class="text-[15px] font-bold text-[#14201C]">
                        Kinerja karyawan
                        <span class="ml-1 text-[13px] font-normal text-[#55645D]">{{ rangeLabel }}</span>
                    </h2>
                    <a :href="route('logs.index')" class="text-[13px] font-medium text-[#0F5C4D] hover:underline">
                        Lihat semua log →
                    </a>
                </div>

                <div class="px-4 py-4">
                    <div class="flex gap-3">
                        <!-- Sumbu Y -->
                        <div class="relative w-9 shrink-0" :style="{ height: CHART_H + 'px' }" aria-hidden="true">
                            <span
                                v-for="t in chartTicks"
                                :key="t.pct"
                                class="absolute right-0 -translate-y-1/2 pr-1 text-[10px] tabular-nums text-[#8A968F]"
                                :style="{ bottom: t.pct + '%' }"
                            >{{ t.value }}</span>
                        </div>

                        <!-- Area batang -->
                        <div class="relative min-w-0 flex-1">
                            <!-- Garis bantu -->
                            <div class="absolute inset-0" :style="{ height: CHART_H + 'px' }" aria-hidden="true">
                                <div
                                    v-for="t in chartTicks"
                                    :key="t.pct"
                                    class="absolute inset-x-0 border-t border-dashed border-[#E8EDE9]"
                                    :style="{ bottom: t.pct + '%' }"
                                ></div>
                            </div>

                            <div class="relative flex items-end gap-1 overflow-x-auto pb-1" :style="{ minHeight: CHART_H + 'px' }">
                                <div
                                    v-for="emp in employeeSegments"
                                    :key="emp.id"
                                    class="flex min-w-[64px] flex-1 flex-col items-center"
                                >
                                    <div
                                        class="flex w-9 flex-col-reverse overflow-hidden rounded-t-[3px]"
                                        :style="{ height: CHART_H + 'px' }"
                                        :title="`${emp.name}: ${emp.total} aktivitas`"
                                    >
                                        <div class="flex flex-col-reverse" :style="{ height: (emp.total / maxEmployeeTotal * CHART_H) + 'px' }">
                                            <div
                                                v-for="seg in emp.segments"
                                                :key="seg.key"
                                                :style="{ height: seg.height + 'px', backgroundColor: seg.color }"
                                                :title="`${seg.label}: ${seg.val}`"
                                            ></div>
                                        </div>
                                    </div>
                                    <div class="mt-1.5 w-full truncate text-center text-[11px] text-[#55645D]" :title="emp.name">{{ emp.name }}</div>
                                    <div class="text-[11px] font-semibold tabular-nums text-[#14201C]">{{ emp.total }}</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 border-t border-[#E8EDE9] pt-3 text-[11px] text-[#55645D]">
                        <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" style="background:#0F5C4D"></span> Audit Logs</span>
                        <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" style="background:#17406E"></span> Status Transitions</span>
                        <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" style="background:#6B3F05"></span> Status Histories</span>
                    </div>
                </div>
            </section>

            <!-- Konten utama -->
            <div class="grid gap-4" :class="showTukarFaktur ? 'xl:grid-cols-[minmax(0,1fr)_320px]' : 'xl:grid-cols-1'">
                <div class="space-y-4">
                    <!-- Perubahan status -->
                    <section
                        class="overflow-hidden rounded-xl border border-[#DDE4DF] bg-white"
                        style="content-visibility: auto; contain-intrinsic-size: auto 420px;"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#E8EDE9] px-4 py-3">
                            <div class="flex items-baseline gap-2">
                                <h2 class="text-[15px] font-bold text-[#14201C]">Perubahan status</h2>
                                <span class="rounded-full bg-[#F3F5F2] px-2 py-0.5 text-[11px] font-semibold tabular-nums text-[#55645D]">
                                    {{ filteredActivities.length }}
                                </span>
                            </div>
                            <div class="flex items-center gap-2">
                                <label class="relative">
                                    <span class="sr-only">Cari dokumen atau user</span>
                                    <svg class="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-[#8A968F]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" />
                                    </svg>
                                    <input
                                        v-model="search"
                                        type="search"
                                        placeholder="Cari dokumen / user"
                                        class="w-44 rounded-lg border border-[#BFCBC4] bg-white py-1.5 pl-8 pr-2.5 text-[13px] text-[#14201C] placeholder:text-[#8A968F] focus:border-[#0F5C4D] focus:outline-none focus:ring-1 focus:ring-[#0F5C4D] sm:w-56"
                                        @input="onSearchInput"
                                    />
                                </label>
                                <button
                                    type="button"
                                    @click="exportActivities"
                                    class="rounded-lg border border-[#BFCBC4] bg-white px-3 py-1.5 text-[13px] font-semibold text-[#14201C] hover:bg-[#F3F5F2]"
                                >
                                    Ekspor Excel
                                </button>
                            </div>
                        </div>

                        <div class="max-h-[520px] overflow-auto" role="region" aria-label="Tabel perubahan status" tabindex="0">
                            <table class="w-full min-w-[860px] border-collapse text-[13px]">
                                <caption class="sr-only">Perubahan status request pada {{ rangeLabel }}</caption>
                                <thead class="sticky top-0 z-10">
                                    <tr class="bg-[#F8FAF8] text-left text-[11px] uppercase tracking-wide text-[#55645D]">
                                        <th scope="col" class="px-3 py-2.5 font-semibold">Waktu</th>
                                        <th scope="col" class="px-3 py-2.5 font-semibold">Dokumen</th>
                                        <th scope="col" class="px-3 py-2.5 font-semibold">Kapal</th>
                                        <th scope="col" class="px-3 py-2.5 font-semibold">PT/CV</th>
                                        <th scope="col" class="px-3 py-2.5 font-semibold">PIC</th>
                                        <th scope="col" class="px-3 py-2.5 font-semibold">Status</th>
                                        <th scope="col" class="px-3 py-2.5 font-semibold">Oleh</th>
                                        <th scope="col" class="px-3 py-2.5 font-semibold">Catatan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="row in filteredActivities"
                                        :key="row.id"
                                        class="border-t border-[#E8EDE9] text-[#14201C] odd:bg-white even:bg-[#FCFDFC] hover:bg-[#F3F8F6]"
                                    >
                                        <td class="whitespace-nowrap px-3 py-2 tabular-nums text-[#55645D]">{{ clock(row.created_at) }}</td>
                                        <td class="whitespace-nowrap px-3 py-2 font-medium tabular-nums">{{ row.document_number }}</td>
                                        <td class="px-3 py-2">{{ row.vessel_name || '—' }}</td>
                                        <td class="whitespace-nowrap px-3 py-2">{{ row.company_code || '—' }}</td>
                                        <td class="px-3 py-2">{{ row.pic_name || '—' }}</td>
                                        <td class="px-3 py-2">
                                            <span class="inline-flex whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-semibold" :style="statusStyle(row.status)">
                                                {{ statusText(row.status) }}
                                            </span>
                                        </td>
                                        <td class="px-3 py-2">{{ row.actor_name || '—' }}</td>
                                        <td class="max-w-[240px] truncate px-3 py-2 text-[12px] text-[#55645D]" :title="row.reason || ''">
                                            {{ row.reason || '—' }}
                                        </td>
                                    </tr>
                                    <tr v-if="filteredActivities.length === 0">
                                        <td colspan="8" class="px-4 py-12 text-center">
                                            <p class="text-[13px] font-medium text-[#55645D]">Belum ada aktivitas</p>
                                            <p class="mt-0.5 text-[12px] text-[#8A968F]">Tidak ada perubahan status pada {{ rangeLabel.toLowerCase() }}.</p>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <!-- Activity log detail -->
                    <section
                        class="overflow-hidden rounded-xl border border-[#DDE4DF] bg-white"
                        style="content-visibility: auto; contain-intrinsic-size: auto 420px;"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#E8EDE9] px-4 py-3">
                            <div class="flex items-baseline gap-2">
                                <h2 class="text-[15px] font-bold text-[#14201C]">Activity log detail</h2>
                                <span class="rounded-full bg-[#F3F5F2] px-2 py-0.5 text-[11px] font-semibold tabular-nums text-[#55645D]">
                                    {{ filteredAuditLogs.length }}
                                </span>
                            </div>
                            <label class="relative">
                                <span class="sr-only">Cari log aktivitas</span>
                                <svg class="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-[#8A968F]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" />
                                </svg>
                                <input
                                    v-model="auditSearch"
                                    type="search"
                                    placeholder="Cari user / aksi / request"
                                    class="w-56 rounded-lg border border-[#BFCBC4] bg-white py-1.5 pl-8 pr-2.5 text-[13px] text-[#14201C] placeholder:text-[#8A968F] focus:border-[#0F5C4D] focus:outline-none focus:ring-1 focus:ring-[#0F5C4D] sm:w-72"
                                    @input="onAuditSearchInput"
                                />
                            </label>
                        </div>

                        <div class="max-h-[520px] overflow-auto" role="region" aria-label="Tabel activity log" tabindex="0">
                            <table class="w-full min-w-[900px] border-collapse text-[13px]">
                                <caption class="sr-only">Audit log aktivitas pengguna pada {{ rangeLabel }}</caption>
                                <thead class="sticky top-0 z-10">
                                    <tr class="bg-[#F8FAF8] text-left text-[11px] uppercase tracking-wide text-[#55645D]">
                                        <th scope="col" class="px-3 py-2.5 font-semibold">Waktu</th>
                                        <th scope="col" class="px-3 py-2.5 font-semibold">User</th>
                                        <th scope="col" class="px-3 py-2.5 font-semibold">Aksi</th>
                                        <th scope="col" class="px-3 py-2.5 font-semibold">Request</th>
                                        <th scope="col" class="px-3 py-2.5 font-semibold">Alasan</th>
                                        <th scope="col" class="px-3 py-2.5 font-semibold">Detail</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="log in filteredAuditLogs"
                                        :key="log.id"
                                        class="border-t border-[#E8EDE9] text-[#14201C] odd:bg-white even:bg-[#FCFDFC] hover:bg-[#F3F8F6]"
                                    >
                                        <td class="whitespace-nowrap px-3 py-2 tabular-nums text-[#55645D]">{{ dateTime(log.created_at) }}</td>
                                        <td class="whitespace-nowrap px-3 py-2 font-medium">{{ log.user_name }}</td>
                                        <td class="px-3 py-2">
                                            <span class="inline-flex whitespace-nowrap rounded bg-[#E8F0E9] px-1.5 py-0.5 text-[11px] font-medium text-[#0F5C4D]">
                                                {{ actionLabel(log.action) }}
                                            </span>
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-2 tabular-nums">{{ log.request_number || '—' }}</td>
                                        <td class="max-w-[220px] truncate px-3 py-2 text-[#55645D]" :title="log.reason || ''">{{ log.reason || '—' }}</td>
                                        <td class="px-3 py-2">
                                            <details class="group">
                                                <summary class="cursor-pointer text-[12px] font-medium text-[#0F5C4D] hover:underline">
                                                    Lihat perubahan
                                                </summary>
                                                <div class="mt-2 max-h-64 overflow-auto rounded-lg bg-[#F8FAF8] p-3 font-mono text-[11px] leading-relaxed text-[#55645D]">
                                                    <div v-if="log.old_values">
                                                        <strong class="text-[#7A2412]">Old:</strong>
                                                        <pre class="mt-1 whitespace-pre-wrap break-words">{{ formatJson(log.old_values) }}</pre>
                                                    </div>
                                                    <div v-if="log.new_values" class="mt-2">
                                                        <strong class="text-[#0B4A3D]">New:</strong>
                                                        <pre class="mt-1 whitespace-pre-wrap break-words">{{ formatJson(log.new_values) }}</pre>
                                                    </div>
                                                    <div v-if="!log.old_values && !log.new_values">—</div>
                                                </div>
                                            </details>
                                        </td>
                                    </tr>
                                    <tr v-if="filteredAuditLogs.length === 0">
                                        <td colspan="6" class="px-4 py-12 text-center">
                                            <p class="text-[13px] font-medium text-[#55645D]">Belum ada audit log</p>
                                            <p class="mt-0.5 text-[12px] text-[#8A968F]">Tidak ada aktivitas tercatat pada {{ rangeLabel.toLowerCase() }}.</p>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>

                <!-- Sidebar jatuh tempo -->
                <aside v-if="showTukarFaktur" class="space-y-4">
                    <section class="rounded-xl border border-[#DDE4DF] bg-white">
                        <div class="flex items-center justify-between gap-2 border-b border-[#E8EDE9] px-4 py-3">
                            <h2 class="text-[15px] font-bold text-[#14201C]">Jatuh tempo</h2>
                            <span class="rounded-full bg-[#FBE9CC] px-2 py-0.5 text-[11px] font-semibold text-[#6B3F05]">≤ 7 hari</span>
                        </div>
                        <ul class="divide-y divide-[#E8EDE9]">
                            <li
                                v-for="inv in dueInvoices"
                                :key="inv.id"
                                class="flex items-center justify-between gap-3 px-4 py-2.5"
                            >
                                <div class="min-w-0">
                                    <div class="truncate text-[13px] font-semibold text-[#14201C]" :title="inv.vendor_name">{{ inv.vendor_name }}</div>
                                    <div class="truncate tabular-nums text-[12px] text-[#55645D]">
                                        {{ inv.invoice_number }} · {{ inv.company_code }}
                                    </div>
                                </div>
                                <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold" :style="dueChip(inv.days_left)">
                                    {{ inv.days_left }} hari
                                </span>
                            </li>
                        </ul>
                        <div v-if="dueInvoices.length === 0" class="px-4 py-8 text-center">
                            <p class="text-[13px] font-medium text-[#55645D]">Tidak ada jatuh tempo</p>
                            <p class="mt-0.5 text-[12px] text-[#8A968F]">Tidak ada Tukar Faktur jatuh tempo ≤ 7 hari.</p>
                        </div>
                    </section>
                </aside>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
