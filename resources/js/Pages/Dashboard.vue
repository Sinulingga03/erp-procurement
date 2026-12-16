<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { computed, ref, onUnmounted } from 'vue';

const props = defineProps({
    stats: { type: Object, default: () => ({}) },
    activities: { type: Array, default: () => [] },
    dueInvoices: { type: Array, default: () => [] },
    showTukarFaktur: { type: Boolean, default: false },
});

const search = ref('');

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

const filteredActivities = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return props.activities;
    return props.activities.filter((row) =>
        [row.document_number, row.vessel_name, row.company_code, row.pic_name, row.actor_name, row.reason, statusText(row.status)]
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
    window.location.href = route('dashboard.activities.export', q ? { q } : {});
};
</script>

<template>
    <Head title="Dashboard" />

    <AuthenticatedLayout>
        <div class="px-4 py-6 sm:px-6 lg:px-8">
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-[26px] font-bold tracking-tight text-[#14201C]">Pergerakan hari ini</h1>
                <span :class="['inline-flex rounded-full px-2.5 py-1 text-xs font-semibold', chips.wait]">Log sistem</span>
                <span class="text-[13.5px] text-[#55645D]">{{ todayLabel }} · semua PT/CV</span>
                <span class="ml-auto inline-flex items-center gap-1.5 rounded-lg bg-[#F7FAF9] px-3 py-1.5 text-sm font-mono font-medium text-[#0F5C4D] border border-[#CFD8D5]">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    {{ nowWIB }} WIB
                </span>
            </div>

            <div
                class="mt-5 grid gap-3.5 sm:grid-cols-2"
                :class="showTukarFaktur ? 'xl:grid-cols-4' : 'xl:grid-cols-1'"
            >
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

            <div
                class="mt-4 grid items-start gap-4"
                :class="showTukarFaktur ? 'lg:grid-cols-[minmax(0,1fr)_340px]' : 'lg:grid-cols-1'"
            >
                <section class="overflow-hidden rounded-xl border border-[#DDE4DF] bg-white">
                    <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-4">
                        <h2 class="text-base font-bold text-[#14201C]">Perubahan status</h2>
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
                                    class="border-t border-[#E8EDE9] text-[13.5px] text-[#14201C]"
                                >
                                    <td class="px-4 py-3 tabular-nums">{{ clock(row.created_at) }}</td>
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
                                        Belum ada aktivitas tercatat.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section v-if="showTukarFaktur" class="rounded-xl border border-[#DDE4DF] bg-white p-4">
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
            </div>
        </div>
    </AuthenticatedLayout>
</template>
