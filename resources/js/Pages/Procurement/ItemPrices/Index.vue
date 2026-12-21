<script setup>
import { ref, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Modal from '@/Components/Modal.vue';
import Pagination from '@/Components/Pagination.vue';
import SelectInput from '@/Components/SelectInput.vue';
import TextInput from '@/Components/TextInput.vue';

const props = defineProps({
    items: Object,
    filters: Object,
});

const q = ref(props.filters?.q ?? '');
const statusFilter = ref(props.filters?.status ?? '');
const perPage = ref(props.filters?.per_page ?? 15);

const statusOptions = [
    { value: '', label: 'Semua Status' },
    { value: 'approved', label: 'Disetujui (Approved/Sent/Complete)' },
    { value: 'in_pricing', label: 'Input Harga' },
    { value: 'submitted', label: 'Menunggu Approval' },
    { value: 'returned', label: 'Dikembalikan' },
    { value: 'cancelled', label: 'Dibatalkan' },
];

const perPageOptions = [
    { value: 10, label: '10' },
    { value: 15, label: '15' },
    { value: 25, label: '25' },
    { value: 50, label: '50' },
];

/* ---------- Design system tokens ---------- */
const statusBadge = {
    extracting: { backgroundColor: '#DCE8F5', color: '#17406E' },
    needs_review: { backgroundColor: '#FBE9CC', color: '#6B3F05' },
    in_pricing: { backgroundColor: '#F0E6FA', color: '#5C3D8E' },
    submitted: { backgroundColor: '#DCE8F5', color: '#17406E' },
    returned: { backgroundColor: '#FBE9CC', color: '#6B3F05' },
    approved: { backgroundColor: '#DDF0E8', color: '#0B4A3D' },
    sent: { backgroundColor: '#DCE8F5', color: '#17406E' },
    complete: { backgroundColor: '#DDF0E8', color: '#0B4A3D' },
    cancelled: { backgroundColor: '#F8DAD3', color: '#7A2412' },
};

const statusLabelMap = {
    extracting: 'Ekstraksi PDF',
    needs_review: 'Perlu Review',
    in_pricing: 'Input Harga',
    submitted: 'Menunggu Approval',
    returned: 'Dikembalikan',
    approved: 'Disetujui',
    sent: 'Terkirim',
    complete: 'Selesai',
    cancelled: 'Dibatalkan',
};

const statusLabel = (s) => statusLabelMap[s] || s || '-';

const formatCurrency = (val) => {
    if (val === null || val === undefined || val === '') return '—';
    return 'Rp ' + Number(val).toLocaleString('id-ID', { maximumFractionDigits: 2 });
};

const leadTimeDaysPerUnit = { hari: 1, minggu: 7, bulan: 30 };

const leadTimeLabel = (days, unit = 'hari') => {
    const n = Number(days);
    if (!Number.isFinite(n) || n < 0) return '?';
    const factor = leadTimeDaysPerUnit[unit] || 1;
    const amt = n / factor;
    return `${Number.isInteger(amt) ? amt : Number(amt.toFixed(2))} ${unit || 'hari'}`;
};

/* ---------- Debounced reload ---------- */
let reloadTimer = null;
const reload = () => {
    clearTimeout(reloadTimer);
    reloadTimer = setTimeout(() => {
        const params = {};
        if (q.value.trim()) params.q = q.value.trim();
        if (statusFilter.value) params.status = statusFilter.value;
        if (Number(perPage.value) !== 15) params.per_page = perPage.value;
        router.get(route('item-prices.index'), params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }, 200);
};

/* ---------- Modal daftar harga ---------- */
const showModal = ref(false);
const activeItem = ref(null);
const modalStatus = ref('');
const modalOptions = ref([]);
const modalLoading = ref(false);

const fetchItemPrices = async () => {
    if (!activeItem.value) return;
    modalLoading.value = true;
    modalOptions.value = [];
    try {
        const url = route('item-prices.options', {
            item_id: activeItem.value.id,
            status: modalStatus.value || '',
        });
        const res = await fetch(url, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        if (!res.ok) return;
        const json = await res.json();
        modalOptions.value = Array.isArray(json.data) ? json.data : [];
    } catch (_) {
        modalOptions.value = [];
    } finally {
        modalLoading.value = false;
    }
};

const openItemPriceModal = (item) => {
    activeItem.value = item;
    modalStatus.value = statusFilter.value || '';
    showModal.value = true;
    fetchItemPrices();
};

const setModalStatus = (val) => {
    modalStatus.value = val;
    fetchItemPrices();
};

const hasAnyFilter = computed(() => q.value.trim() || statusFilter.value);
const exportUrl = computed(() => route('item-prices.export', {
    ...(q.value.trim() ? { q: q.value.trim() } : {}),
    ...(statusFilter.value ? { status: statusFilter.value } : {}),
}));
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Daftar Harga per Item" />

        <div class="mx-auto w-full max-w-[1300px] px-4 py-5 sm:px-6 lg:px-8">
            <!-- Header -->
            <header class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                <div class="min-w-0">
                    <h1 class="text-2xl font-bold tracking-tight text-[#14201C]">Daftar Harga per Item</h1>
                    <p class="mt-1 text-[13px] text-[#55645D]">
                        Riwayat referensi harga per item dari seluruh request beserta status approval-nya.
                    </p>
                </div>
                <div v-if="hasAnyFilter" class="ml-auto inline-flex items-center gap-2 rounded-lg border border-[#CFD8D5] bg-[#F7FAF9] px-3 py-1.5 text-sm font-mono font-medium tabular-nums text-[#0F5C4D]">
                    <span>Filter aktif</span>
                    <button
                        type="button"
                        @click="q = ''; statusFilter = ''; reload()"
                        class="ml-2 rounded px-1.5 py-0.5 text-[11px] font-semibold text-[#0F5C4D] hover:bg-white"
                        aria-label="Hapus filter"
                    >
                        Hapus
                    </button>
                </div>
            </header>

            <!-- Filter bar -->
            <div
                class="mb-4 bg-white rounded-xl border border-[#DDE4DF] p-3"
                style="content-visibility: auto; contain-intrinsic-size: auto 120px;"
            >
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                    <div class="sm:col-span-2">
                        <label class="relative block">
                            <span class="sr-only">Cari item</span>
                            <svg class="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-[#8A968F]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" />
                            </svg>
                            <TextInput
                                v-model="q"
                                type="text"
                                placeholder="Cari nama item, kode, vendor, atau brand..."
                                class="w-full pl-9"
                                @input="reload"
                            />
                        </label>
                    </div>
                    <div>
                        <SelectInput
                            v-model="statusFilter"
                            :options="statusOptions"
                            class="w-full"
                            @change="reload"
                        />
                    </div>
                    <div>
                        <SelectInput
                            v-model="perPage"
                            :options="perPageOptions"
                            class="w-full"
                            @change="reload"
                        />
                    </div>
                </div>
            </div>

            <!-- Result count and export action -->
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                <span class="text-[13px] text-[#55645D]">
                    Menampilkan
                    <span class="font-semibold text-[#14201C]">{{ items.data?.length ?? 0 }}</span>
                    dari
                    <span class="font-semibold text-[#14201C] tabular-nums">{{ items.total ?? 0 }}</span>
                    item
                </span>
                <a
                    :href="exportUrl"
                    class="inline-flex min-h-10 items-center rounded-lg border border-[#0F5C4D] bg-white px-3 py-2 text-xs font-semibold text-[#0F5C4D] hover:bg-[#F3F8F6] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0F5C4D]"
                >
                    Export Excel
                </a>
            </div>

            <!-- Table -->
            <div class="bg-white rounded-xl border border-[#DDE4DF] shadow-sm overflow-hidden">
                <div
                    class="overflow-x-auto"
                    role="region"
                    aria-label="Tabel daftar harga item"
                    tabindex="0"
                >
                    <table class="w-full min-w-[820px] border-collapse text-sm">
                        <caption class="sr-only">Daftar harga per item</caption>
                        <thead class="sticky top-0 z-10">
                            <tr class="bg-[#F8FAF8] text-left text-[11px] uppercase tracking-wide text-[#55645D]">
                                <th scope="col" class="px-3 py-2.5 font-semibold">Item</th>
                                <th scope="col" class="px-3 py-2.5 font-semibold">Satuan</th>
                                <th scope="col" class="px-3 py-2.5 font-semibold text-center">Jumlah Referensi</th>
                                <th scope="col" class="px-3 py-2.5 font-semibold text-right">Harga Approved Terbaru</th>
                                <th scope="col" class="px-3 py-2.5 font-semibold text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody
                            class="divide-y divide-[#E8EDE9]"
                            style="content-visibility: auto; contain-intrinsic-size: auto 300px;"
                        >
                            <tr v-if="!items.data || items.data.length === 0">
                                <td colspan="5" class="px-4 py-12 text-center">
                                    <p class="text-[13px] font-medium text-[#55645D]">Belum ada data</p>
                                    <p class="mt-0.5 text-[12px] text-[#8A968F]">Tidak ada item dengan opsi harga yang sesuai filter.</p>
                                </td>
                            </tr>
                            <tr
                                v-for="item in items.data"
                                :key="item.id"
                                class="odd:bg-white even:bg-[#FCFDFC] hover:bg-[#F3F8F6] transition-colors"
                            >
                                <td class="px-3 py-3">
                                    <div class="font-medium text-[#14201C]">{{ item.name }}</div>
                                    <div class="flex items-center gap-1.5 mt-0.5 text-xs text-[#55645D]">
                                        <span class="font-mono">{{ item.code || '—' }}</span>
                                        <span v-if="item.category" class="text-[#8A968F]">·</span>
                                        <span v-if="item.category" class="truncate max-w-[160px]">{{ item.category }}</span>
                                    </div>
                                </td>
                                <td class="px-3 py-3 whitespace-nowrap text-[#4b4a48]">{{ item.unit_name }}</td>
                                <td class="px-3 py-3 text-center">
                                    <div class="inline-flex items-center justify-center gap-1.5 flex-wrap">
                                        <span class="rounded-full bg-[#F3F2ED] px-2 py-0.5 text-xs font-medium text-[#14201C]">
                                            {{ item.total_options }} opsi
                                        </span>
                                        <span
                                            v-if="item.approved_count > 0"
                                            class="rounded-full bg-[#DDF0E8] px-2 py-0.5 text-xs font-semibold text-[#0B4A3D]"
                                        >
                                            {{ item.approved_count }} approved
                                        </span>
                                    </div>
                                </td>
                                <td class="px-3 py-3 text-right font-mono font-semibold text-[#0F5C4D]">
                                    <span v-if="item.latest_approved_price !== null">{{ formatCurrency(item.latest_approved_price) }}</span>
                                    <span v-else class="text-xs font-sans font-normal text-[#8A968F]">Belum ada approved</span>
                                </td>
                                <td class="px-3 py-3 text-right">
                                    <button
                                        type="button"
                                        class="inline-flex items-center rounded-lg bg-[#0F5C4D] px-3 py-1.5 text-xs font-medium text-white hover:bg-[#0B4A3D] transition-colors"
                                        @click="openItemPriceModal(item)"
                                    >
                                        Daftar Harga Item
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="items.links && items.links.length > 3" class="px-4 py-3 border-t border-[#E8EDE9]">
                    <Pagination :links="items.links" />
                </div>
            </div>
        </div>

        <!-- Modal Daftar Harga Item -->
        <Modal :show="showModal" @close="showModal = false" maxWidth="2xl">
            <div class="p-5">
                <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h3 class="text-base font-semibold text-[#14201C]">Daftar Harga Item</h3>
                        <p class="mt-0.5 text-[12px] text-[#55645D]">
                            Item: <span class="font-medium text-[#14201C]">{{ activeItem?.name || '—' }}</span>
                            <span v-if="activeItem?.code" class="ml-1 font-mono text-[#55645D]">({{ activeItem.code }})</span>
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded border border-[#DDE4DF] px-2.5 py-1 text-xs font-medium text-[#55645D] hover:bg-[#F3F5F2]"
                        @click="showModal = false"
                    >
                        Tutup
                    </button>
                </div>

                <!-- Filter status modal -->
                <div class="mb-3 sticky top-0 z-10 bg-white py-2" style="content-visibility: auto;">
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="opt in [
                                { value: '', label: 'Semua' },
                                { value: 'approved', label: 'Disetujui' },
                                { value: 'in_pricing', label: 'Input Harga' },
                                { value: 'submitted', label: 'Menunggu Approval' },
                                { value: 'returned', label: 'Dikembalikan' },
                                { value: 'cancelled', label: 'Dibatalkan' },
                            ]"
                            :key="opt.value"
                            type="button"
                            class="rounded-full border px-2.5 py-1 text-[11px] font-medium transition-colors"
                            :class="modalStatus === opt.value
                                ? 'bg-[#0F5C4D] text-white border-[#0F5C4D]'
                                : 'bg-white text-[#4b4a48] border-[#DDE4DF] hover:bg-[#F3F5F2]'"
                            @click="setModalStatus(opt.value)"
                        >
                            {{ opt.label }}
                        </button>
                    </div>
                </div>

                <!-- List referensi harga -->
                <div class="rounded-lg border border-[#D6E7E1] bg-[#F4FAF8] p-3">
                    <div class="mb-2 flex items-center justify-between">
                        <span class="text-xs font-semibold text-[#0F5C4D]">Referensi Harga &amp; Status</span>
                        <span class="text-[11px] text-[#55645D]">
                            <span v-if="modalLoading">Memuat…</span>
                            <span v-else>{{ modalOptions.length }} opsi</span>
                        </span>
                    </div>

                    <div
                        v-if="!modalLoading && modalOptions.length === 0"
                        class="rounded border border-[#DDE4DF] bg-white py-6 text-center"
                    >
                        <p class="text-xs text-[#55645D]">Tidak ada daftar harga untuk status yang dipilih.</p>
                    </div>

                    <div
                        v-else
                        class="space-y-1.5 max-h-[480px] overflow-y-auto pr-1"
                        style="content-visibility: auto; contain-intrinsic-size: auto 400px;"
                    >
                        <div
                            v-for="s in modalOptions"
                            :key="s.id"
                            class="rounded border border-[#DDE4DF] bg-white px-3 py-2 text-xs"
                        >
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5 flex-wrap mb-0.5">
                                    <span class="truncate font-medium text-[#14201C]">{{ s.vendor_name || '—' }}</span>
                                    <span v-if="s.brand" class="text-[10px] text-[#8A968F]">({{ s.brand }})</span>
                                    <span
                                        class="rounded px-1.5 py-0.5 text-[10px] font-semibold whitespace-nowrap"
                                        :style="statusBadge[s.extraction_status] ?? statusBadge.cancelled"
                                    >
                                        {{ statusLabel(s.extraction_status) }}
                                    </span>
                                    <span
                                        v-if="s.is_selected"
                                        class="rounded bg-[#DDF0E8] px-1.5 py-0.5 text-[10px] font-medium text-[#0B4A3D] border border-[#B3E5D5]"
                                    >
                                        Dipilih
                                    </span>
                                    <span
                                        v-if="s.pic_name"
                                        class="rounded bg-[#DCE8F5] px-1.5 py-0.5 text-[10px] font-medium text-[#17406E]"
                                    >
                                        PIC: {{ s.pic_name }}
                                    </span>
                                </div>
                                <div class="flex flex-wrap items-center gap-2 text-[11px] text-[#55645D]">
                                    <span class="font-mono font-semibold text-[#0F5C4D]">{{ formatCurrency(s.cost_price) }}</span>
                                    <span>·</span>
                                    <span>{{ s.tax_rate_name || 'Tanpa pajak' }}</span>
                                    <span>·</span>
                                    <span>
                                        {{ s.availability === 'indent'
                                            ? `Indent ${s.lead_time_days ? leadTimeLabel(s.lead_time_days, s.lead_time_unit) : '?'}`
                                            : 'Ready' }}
                                    </span>
                                    <span v-if="s.request_number">· {{ s.request_number }}</span>
                                    <span v-if="s.request_date">({{ s.request_date }})</span>
                                </div>
                                <div v-if="s.item_name || s.printed_remark || s.note" class="mt-0.5 truncate text-[11px] text-[#4b4a48]">
                                    <span v-if="s.item_name" class="font-medium">{{ s.item_name }}</span>
                                    <span v-if="s.printed_remark" class="text-[#55645D]"> · Remark cetak: {{ s.printed_remark }}</span>
                                    <span v-if="s.note" class="text-[#55645D]"> · Catatan: {{ s.note }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
