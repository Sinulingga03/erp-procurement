<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { computed, ref, onUnmounted } from 'vue';
import { usePage, router } from '@inertiajs/vue3';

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

const nowWIB = ref('');
const startWIBClock = () => {
    const update = () => {
        nowWIB.value = new Date().toLocaleTimeString('id-ID', {
            timeZone: 'Asia/Jakarta',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: false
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

const chips = {
    ok: 'bg-[#DDF0E8] text-[#0B4A3D]',
    go: 'bg-[#DCE8F5] text-[#17406E]',
    wait: 'bg-[#FBE9CC] text-[#6B3F05]',
    late: 'bg-[#F8DAD3] text-[#7A2412]',
    netral: 'bg-[#E9EDEA] text-[#3B4A44]',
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
const statusChip = (status) => chips[LABELS[status] ? LABELS[status][1] : 'netral'];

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

const filteredActivities = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return props.activities;
    return props.activities.filter((row) =>
        [row.document_number, row.vessel_name, row.company_code, row.pic_name, row.actor_name, row.reason, statusText(row.status)]
            .filter(Boolean)
            .some((cell) => String(cell).toLowerCase().includes(q))
    );
});

const filteredAuditLogs = computed(() => {
    const q = auditSearch.value.trim().toLowerCase();
    if (!q) return props.auditLogs;
    return props.auditLogs.filter((log) =>
        [log.user_name, log.action, log.request_number, log.reason, JSON.stringify(log.old_values), JSON.stringify(log.new_values)]
            .filter(Boolean)
            .some((cell) => String(cell).toLowerCase().includes(q))
    );
});

const cards = computed(() => {
    const list = [{ label: 'Request aktif', value: props.stats.activeRequests ?? 0 }];
    if (props.showTukarFaktur) {
        list.push({ label: 'Menunggu penerimaan barang', value: props.stats.pendingReceipts ?? 0 });
        list.push({ label: 'Tukar Faktur jatuh tempo ≤ 7 hari', value: props.stats.dueInvoicesCount ?? 0, warn: true });
        list.push({ label: 'DO belum ditandatangani', value: props.stats.unsignedDOs ?? 0 });
    }
    return list;
});

const dueChip = (days) => (days <= 2 ? chips.late : chips.wait);

const exportActivities = () => {
    const q = search.value.trim();
    window.location.href = route('dashboard.activities.export', { ...(q ? { q } : {}), range: props.dateRange });
};

const ranges = [
    { value: 'today', label: 'Hari ini' },
    { value: 'yesterday', label: 'Kemarin' },
    { value: '7days', label: '7 hari terakhir' },
    { value: '30days', label: '30 hari terakhir' },
];

const rangeLabel = computed(() => ranges.find(r => r.value === props.dateRange)?.label ?? 'Hari ini');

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

const computeStacks = () => {
    return props.employeeStats.map(emp => {
        const segments = [
            { key: 'audit', val: emp.audit_count, color: '#0F5C4D', label: 'Audit' },
            { key: 'status', val: emp.status_transitions, color: '#17406E', label: 'Status' },
            { key: 'histories', val: emp.status_histories, color: '#6B3F05', label: 'Histories' },
        ];
        let bottom = 0;
        return {
            name: emp.name,
            total: emp.total_activities,
            segments: segments.map(s => {
                const height = s.val / maxEmployeeTotal.value * barMaxHeight;
                const res = { ...s, height, bottom };
                bottom += height;
                return res;
            }),
        };
    });
};

const maxEmployeeTotal = computed(() => Math.max(...props.employeeStats.map(e => e.total_activities), 1));
const chartHeight = 220;
const barMaxHeight = chartHeight - 30; // leave space for labels
const barWidth = 40;

const segments = (emp) => [
    { key: 'audit', val: emp.audit_count, color: '#0F5C4D', label: 'Audit' },
    { key: 'status', val: emp.status_transitions, color: '#17406E', label: 'Status Transitions' },
    { key: 'histories', val: emp.status_histories, color: '#6B3F05', label: 'Status Histories' },
];

const segmentHeight = (seg, emp) => {
    const total = maxEmployeeTotal.value;
    return total > 0 ? (seg.val / total) * 200 : 0;
};
</script>

<template>
    <Head title="Dashboard" />

    <AuthenticatedLayout>
        <div class="px-4 py-6 sm:px-6 lg:px-8">
            <!-- Header -->
            <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="text-[26px] font-bold tracking-tight text-[#14201C]">Dashboard</h1>
                    <span :class="['inline-flex rounded-full px-2.5 py-1 text-xs font-semibold', chips.wait]">
                        {{ rangeLabel }}
                    </span>
                    <span class="text-[13.5px] text-[#55645D]">{{ todayLabel }} · semua PT/CV</span>
                </div>
                <div class="flex items-center gap-2">
                    <div class="inline-flex rounded-lg border border-[#DDE4DF] bg-white p-1" role="group">
                        <button
                            v-for="r in ranges"
                            :key="r.value"
                            type="button"
                            @click="setRange(r.value)"
                            :class="[
                                'rounded-md px-3 py-1.5 text-sm font-medium transition-colors',
                                r.value === props.dateRange
                                    ? 'bg-[#0F5C4D] text-white shadow-sm'
                                    : 'text-[#55645D] hover:bg-[#F3F5F2]'
                            ]"
                        >
                            {{ r.label }}
                        </button>
                    </div>
                    <span class="ml-auto inline-flex items-center gap-1.5 rounded-lg bg-[#F7FAF9] px-3 py-1.5 text-sm font-mono font-medium text-[#0F5C4D] border border-[#CFD8D5]">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        {{ nowWIB }} WIB
                    </span>
                </div>
            </div>

            <!-- Stats Cards -->
            <div class="grid gap-3.5 sm:grid-cols-2 xl:grid-cols-4 mb-6">
                <div
                    v-for="card in cards"
                    :key="card.label"
                    class="rounded-xl border border-[#DDE4DF] bg-white p-5"
                >
                    <div class="text-[13px] text-[#55645D]">{{ card.label }}</div>
                    <div
                        class="mt-1.5 text-[32px] font-bold leading-none tabular-nums"
                        :class="card.warn ? 'text-[#8A4B06]' : 'text-[#14201C]'"
                    >
                        {{ card.value }}
                    </div>
                </div>
            </div>

            <!-- Employee Performance Chart -->
            <section v-if="employeeStats.length > 0" class="mb-6 rounded-xl border border-[#DDE4DF] bg-white p-5">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-base font-bold text-[#14201C]">Kinerja Karyawan — {{ rangeLabel }}</h2>
                    <a
                        :href="route('logs.index')"
                        class="text-sm font-medium text-[#0F5C4D] hover:underline"
                    >
                        Lihat semua log →
                    </a>
                </div>
                <div class="flex items-end gap-2 h-[220px] overflow-x-auto pb-4" :style="{ minWidth: employeeStats.length * 70 + 'px' }">
                    <template v-for="emp in employeeStats" :key="emp.user_id">
                        <div class="flex flex-col items-center gap-1 min-w-[70px]">
                            <div class="relative w-[48px] flex items-end justify-center" style="height: 200px;">
                                <div class="flex flex-col-reverse w-full" style="height: 100%">
                                    <div
                                        v-for="seg in segments(emp)"
                                        :key="seg.key"
                                        :style="{ height: segmentHeight(seg, emp) + 'px', backgroundColor: seg.color, borderRadius: '4px 4px 0 0', transition: 'height 0.3s ease' }"
                                        :title="seg.label + ': ' + seg.val"
                                    ></div>
                                </div>
                            </div>
                            <div class="w-[70px] text-center text-[11px] text-[#55645D] truncate" :title="emp.name">{{ emp.name }}</div>
                            <div class="w-[70px] text-center text-[11px] font-semibold text-[#14201C] tabular-nums">{{ emp.total_activities }}</div>
                        </div>
                    </template>
                </div>
                <div class="flex flex-wrap items-center gap-4 mt-2 text-[11px] text-[#55645D]">
                    <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded" style="background:#0F5C4D"></span> Audit Logs</span>
                    <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded" style="background:#17406E"></span> Status Transitions</span>
                    <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded" style="background:#6B3F05"></span> Status Histories</span>
                </div>
            </section>

            <!-- Main Content Grid -->
            <div class="grid gap-4" :class="showTukarFaktur ? 'xl:grid-cols-[minmax(0,1fr)_340px]' : 'xl:grid-cols-1'">
                <!-- Left Column: Status Changes + Audit Logs -->
                <div class="space-y-4 xl:col-start-1">
                    <!-- Status Changes Section -->
                    <section class="overflow-hidden rounded-xl border border-[#DDE4DF] bg-white">
                        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-4">
                            <h2 class="text-base font-bold text-[#14201C]">Perubahan status — {{ rangeLabel }}</h2>
                            <div class="flex items-center gap-2">
                                <input
                                    v-model="search"
                                    type="search"
                                    placeholder="Cari dokumen / user"
                                    class="w-52 rounded-lg border border-[#BFCBC4] bg-white px-3 py-2 text-[13px] text-[#14201C] placeholder:text-[#8A968F] focus:border-[#0F5C4D] focus:outline-none"
                                />
                                <button
                                    type="button"
                                    @click="exportActivities"
                                    class="rounded-lg border border-[#BFCBC4] bg-white px-3.5 py-2 text-[13px] font-semibold text-[#14201C] hover:bg-[#F3F5F2]"
                                >
                                    Ekspor Excel
                                </button>
                            </div>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[760px] border-collapse">
                                <thead>
                                    <tr class="bg-[#F8FAF8] text-left text-xs text-[#55645D]">
                                        <th class="px-4 py-3 font-semibold">Waktu</th>
                                        <th class="px-4 py-3 font-semibold">Dokumen</th>
                                        <th class="px-4 py-3 font-semibold">Kapal</th>
                                        <th class="px-4 py-3 font-semibold">PT/CV</th>
                                        <th class="px-4 py-3 font-semibold">PIC</th>
                                        <th class="px-4 py-3 font-semibold">Status</th>
                                        <th class="px-4 py-3 font-semibold">Oleh</th>
                                        <th class="px-4 py-3 font-semibold">Catatan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="row in filteredActivities"
                                        :key="row.id"
                                        class="border-t border-[#E8EDE9] text-[13.5px] text-[#14201C] hover:bg-[#F8FAF8]"
                                    >
                                        <td class="px-4 py-3 tabular-nums whitespace-nowrap">{{ clock(row.created_at) }}</td>
                                        <td class="px-4 py-3 font-medium tabular-nums">{{ row.document_number }}</td>
                                        <td class="px-4 py-3">{{ row.vessel_name }}</td>
                                        <td class="px-4 py-3">{{ row.company_code }}</td>
                                        <td class="px-4 py-3">{{ row.pic_name }}</td>
                                        <td class="px-4 py-3">
                                            <span :class="['inline-flex rounded-full px-2.5 py-1 text-xs font-semibold', statusChip(row.status)]">
                                                {{ statusText(row.status) }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3">{{ row.actor_name }}</td>
                                        <td class="px-4 py-3 text-[12.5px] text-[#55645D]">{{ row.reason ?? '—' }}</td>
                                    </tr>
                                    <tr v-if="filteredActivities.length === 0">
                                        <td colspan="8" class="px-4 py-10 text-center text-[13.5px] text-[#55645D]">
                                            Belum ada aktivitas pada rentang ini.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <!-- Audit Logs Detail Section -->
                    <section class="overflow-hidden rounded-xl border border-[#DDE4DF] bg-white">
                        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-4">
                            <h2 class="text-base font-bold text-[#14201C]">Activity Log Detail — {{ rangeLabel }}</h2>
                            <input
                                v-model="auditSearch"
                                type="search"
                                placeholder="Cari user / action / request / alasan"
                                class="w-64 rounded-lg border border-[#BFCBC4] bg-white px-3 py-2 text-[13px] text-[#14201C] placeholder:text-[#8A968F] focus:border-[#0F5C4D] focus:outline-none"
                            />
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[900px] border-collapse">
                                <thead>
                                    <tr class="bg-[#F8FAF8] text-left text-xs text-[#55645D]">
                                        <th class="px-4 py-3 font-semibold">Waktu</th>
                                        <th class="px-4 py-3 font-semibold">User</th>
                                        <th class="px-4 py-3 font-semibold">Aksi</th>
                                        <th class="px-4 py-3 font-semibold">Request</th>
                                        <th class="px-4 py-3 font-semibold">Alasan</th>
                                        <th class="px-4 py-3 font-semibold">Detail</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="log in filteredAuditLogs"
                                        :key="log.id"
                                        class="border-t border-[#E8EDE9] text-[12.5px] text-[#14201C] hover:bg-[#F8FAF8]"
                                    >
                                        <td class="px-4 py-3 tabular-nums whitespace-nowrap">{{ dateTime(log.created_at) }}</td>
                                        <td class="px-4 py-3 font-medium">{{ log.user_name }}</td>
                                        <td class="px-4 py-3">
                                            <span class="inline-flex rounded px-1.5 py-0.5 text-[11px] font-medium bg-[#E8F0E9] text-[#0F5C4D]">{{ actionLabel(log.action) }}</span>
                                        </td>
                                        <td class="px-4 py-3 tabular-nums">{{ log.request_number }}</td>
                                        <td class="px-4 py-3 text-[#55645D]">{{ log.reason ?? '—' }}</td>
                                        <td class="px-4 py-3">
                                            <details class="w-full">
                                                <summary class="cursor-pointer text-[12px] text-[#0F5C4D] hover:underline">Lihat perubahan</summary>
                                                <div class="mt-2 p-3 bg-[#F8FAF8] rounded-lg font-mono text-[11px] text-[#55645D] space-y-2">
                                                    <div v-if="log.old_values">
                                                        <strong>Old:</strong> {{ formatJson(log.old_values) }}
                                                    </div>
                                                    <div v-if="log.new_values">
                                                        <strong>New:</strong> {{ formatJson(log.new_values) }}
                                                    </div>
                                                    <div v-if="!log.old_values && !log.new_values" class="text-[#8A968F]">—</div>
                                                </div>
                                            </details>
                                        </td>
                                    </tr>
                                    <tr v-if="filteredAuditLogs.length === 0">
                                        <td colspan="6" class="px-4 py-10 text-center text-[13.5px] text-[#55645D]">
                                            Belum ada audit log pada rentang ini.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>

                <!-- Right Sidebar: Due Invoices (it-admin only) -->
                <aside v-if="showTukarFaktur" class="space-y-4 xl:col-start-2 xl:row-start-1 xl:row-span-2">
                    <section class="rounded-xl border border-[#DDE4DF] bg-white p-4">
                        <h2 class="mb-2 text-base font-bold text-[#14201C]">Jatuh tempo Tukar Faktur</h2>
                        <div
                            v-for="inv in dueInvoices"
                            :key="inv.id"
                            class="flex items-center justify-between gap-3 border-t border-[#E8EDE9] py-3"
                        >
                            <div class="min-w-0">
                                <div class="truncate text-sm font-semibold text-[#14201C]">{{ inv.vendor_name }}</div>
                                <div class="tabular-nums text-[12.5px] text-[#55645D]">
                                    {{ inv.invoice_number }} · {{ inv.company_code }}
                                </div>
                            </div>
                            <span :class="['shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold', dueChip(inv.days_left)]">
                                {{ inv.days_left }} hari
                            </span>
                        </div>
                        <div v-if="dueInvoices.length === 0" class="border-t border-[#E8EDE9] py-8 text-center text-[13px] text-[#55645D]">
                            Tidak ada Tukar Faktur jatuh tempo ≤ 7 hari.
                        </div>
                    </section>
                </aside>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
