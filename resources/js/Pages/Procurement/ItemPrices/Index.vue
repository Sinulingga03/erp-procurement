<script setup>
import { ref } from 'vue';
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

const statusLabels = {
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

const statusLabel = (s) => statusLabels[s] || s || '-';

const getBadgeClass = (s) => {
    const map = {
        extracting: 'bg-blue-100 text-blue-800',
        needs_review: 'bg-amber-100 text-amber-800',
        in_pricing: 'bg-purple-100 text-purple-800',
        submitted: 'bg-indigo-100 text-indigo-800',
        returned: 'bg-orange-100 text-orange-800',
        approved: 'bg-emerald-100 text-emerald-800',
        sent: 'bg-sky-100 text-sky-800',
        complete: 'bg-emerald-100 text-emerald-800',
        cancelled: 'bg-red-100 text-red-800',
    };
    return map[s] || 'bg-gray-100 text-gray-700';
};

const formatCurrency = (val) => {
    if (val === null || val === undefined || val === '') return '-';
    return 'Rp ' + Number(val).toLocaleString('id-ID', { maximumFractionDigits: 2 });
};

const leadTimeDaysPerUnit = { hari: 1, minggu: 7, bulan: 30 };

const leadTimeAmount = (days, unit = 'hari') => {
    if (days === null || days === undefined || days === '') return '';
    const n = Number(days);
    if (!Number.isFinite(n) || n < 0) return '';
    const factor = leadTimeDaysPerUnit[unit] || 1;
    const amt = n / factor;
    return Number.isInteger(amt) ? String(amt) : Number(amt.toFixed(2)).toString();
};

const leadTimeLabel = (days, unit = 'hari') => {
    const amt = leadTimeAmount(days, unit);
    if (amt === '') return '?';
    return `${amt} ${unit || 'hari'}`;
};

let timer = null;
const reload = () => {
    clearTimeout(timer);
    timer = setTimeout(() => {
        const params = {};
        if (q.value.trim()) params.q = q.value.trim();
        if (statusFilter.value) params.status = statusFilter.value;
        if (Number(perPage.value) !== 15) params.per_page = perPage.value;
        router.get(route('item-prices.index'), params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }, 250);
};

/* ---------- Modal Daftar Harga Item ---------- */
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
</script>

<template>
    <AuthenticatedLayout>
        <Head title="Daftar Harga per Item" />

        <div class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h1 class="text-xl font-bold text-[#1f1e1d]">Daftar Harga per Item</h1>
                    <p class="text-xs text-[#6b6a68] mt-0.5">
                        Lihat riwayat referensi harga per item dari seluruh request beserta status approval-nya.
                    </p>
                </div>
            </div>

            <!-- Filter Bar -->
            <div class="bg-white rounded-xl border border-[#e5e4df] p-4 shadow-sm">
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                    <div class="sm:col-span-2">
                        <TextInput
                            v-model="q"
                            type="text"
                            placeholder="Cari nama item, kode, vendor, atau brand..."
                            class="w-full"
                            @input="reload"
                        />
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

            <!-- Table -->
            <div class="bg-white rounded-xl border border-[#e5e4df] shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-[#e5e4df] text-sm">
                        <thead class="bg-[#f8f7f3] text-xs font-semibold text-[#6b6a68] uppercase tracking-wider">
                            <tr>
                                <th class="px-4 py-3 text-left">Item</th>
                                <th class="px-4 py-3 text-left">Satuan</th>
                                <th class="px-4 py-3 text-center">Jumlah Referensi</th>
                                <th class="px-4 py-3 text-right">Harga Approved Terbaru</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#e5e4df]">
                            <tr v-if="!items.data || items.data.length === 0">
                                <td colspan="5" class="px-4 py-8 text-center text-sm text-[#6b6a68]">
                                    Belum ada item dengan opsi harga yang sesuai filter.
                                </td>
                            </tr>
                            <tr v-for="item in items.data" :key="item.id" class="hover:bg-[#faf9f5] transition">
                                <td class="px-4 py-3">
                                    <div class="font-medium text-[#1f1e1d]">{{ item.name }}</div>
                                    <div class="text-xs text-[#6b6a68]">
                                        {{ item.code || '-' }}
                                        <span v-if="item.category"> · {{ item.category }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-[#4b4a48]">{{ item.unit_name }}</td>
                                <td class="px-4 py-3 text-center">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-[#f3f2ed] text-[#1f1e1d]">
                                        {{ item.total_options }} opsi
                                    </span>
                                    <span
                                        v-if="item.approved_count > 0"
                                        class="ml-1 inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800"
                                    >
                                        {{ item.approved_count }} approved
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right font-mono font-semibold text-[#0F5C4D]">
                                    <span v-if="item.latest_approved_price !== null">{{ formatCurrency(item.latest_approved_price) }}</span>
                                    <span v-else class="text-xs font-sans font-normal text-[#6b6a68]">Belum ada approved</span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <button
                                        type="button"
                                        class="inline-flex items-center px-3 py-1.5 rounded-lg bg-[#0F5C4D] text-white text-xs font-medium hover:bg-[#0b4a3d] transition"
                                        @click="openItemPriceModal(item)"
                                    >
                                        Daftar Harga Item
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="items.links && items.links.length > 3" class="px-4 py-3 border-t border-[#e5e4df]">
                    <Pagination :links="items.links" />
                </div>
            </div>
        </div>

        <!-- Modal Daftar Harga Item (UI Referensi Harga + Status) -->
        <Modal :show="showModal" @close="showModal = false" maxWidth="2xl">
            <div class="p-6">
                <div class="flex items-start justify-between gap-3 mb-2">
                    <div>
                        <h3 class="text-base font-semibold text-[#1f1e1d]">Daftar Harga Item</h3>
                        <p class="text-xs text-[#6b6a68] mt-0.5">
                            Item: <span class="font-medium text-[#1f1e1d]">{{ activeItem?.name || '-' }}</span>
                            <span v-if="activeItem?.code" class="ml-1">({{ activeItem.code }})</span>
                        </p>
                    </div>
                    <button
                        type="button"
                        class="text-xs px-2.5 py-1 rounded border border-[#e5e4df] text-[#6b6a68] hover:bg-[#f5f4ef]"
                        @click="showModal = false"
                    >
                        Tutup
                    </button>
                </div>

                <!-- Filter Status dalam Modal -->
                <div class="flex flex-wrap gap-1.5 mb-3">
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
                        class="px-2.5 py-1 rounded-full text-[11px] font-medium border transition"
                        :class="modalStatus === opt.value
                            ? 'bg-[#0F5C4D] text-white border-[#0F5C4D]'
                            : 'bg-white text-[#4b4a48] border-[#e5e4df] hover:bg-[#f5f4ef]'"
                        @click="setModalStatus(opt.value)"
                    >
                        {{ opt.label }}
                    </button>
                </div>

                <!-- List Referensi Harga + Status -->
                <div class="rounded-lg border border-[#d6e7e1] bg-[#f4faf8] p-3">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-xs font-semibold text-[#0F5C4D]">Referensi Harga &amp; Status</span>
                        <span v-if="modalLoading" class="text-[11px] text-[#6b6a68]">Memuat...</span>
                        <span v-else class="text-[11px] text-[#6b6a68]">{{ modalOptions.length }} opsi</span>
                    </div>

                    <div v-if="!modalLoading && modalOptions.length === 0" class="py-6 text-center text-xs text-[#6b6a68] bg-white rounded border border-[#e5e4df]">
                        Tidak ada daftar harga untuk status yang dipilih.
                    </div>

                    <div v-else class="space-y-1.5 max-h-96 overflow-y-auto pr-1">
                        <div
                            v-for="s in modalOptions"
                            :key="s.id"
                            class="flex items-center justify-between gap-2 rounded border border-[#e5e4df] bg-white px-3 py-2 text-xs"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="font-medium text-[#1f1e1d] truncate">{{ s.vendor_name || '-' }}</span>
                                    <span v-if="s.brand" class="text-[11px] text-[#6b6a68]">({{ s.brand }})</span>
                                    <span
                                        class="px-1.5 py-0.5 rounded text-[10px] font-semibold"
                                        :class="getBadgeClass(s.extraction_status)"
                                    >
                                        {{ statusLabel(s.extraction_status) }}
                                    </span>
                                    <span
                                        v-if="s.is_selected"
                                        class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-medium"
                                    >
                                        Dipilih
                                    </span>
                                    <span
                                        v-if="s.pic_name"
                                        class="px-1.5 py-0.5 rounded bg-blue-100 text-blue-800 text-[10px] font-medium"
                                    >
                                        PIC: {{ s.pic_name }}
                                    </span>
                                </div>
                                <div class="text-[11px] text-[#6b6a68] mt-0.5">
                                    <span class="font-mono font-semibold text-[#0F5C4D]">{{ formatCurrency(s.cost_price) }}</span>
                                    · {{ s.tax_rate_name || 'Tanpa pajak' }}
                                    · {{ s.availability === 'indent' ? `Indent ${s.lead_time_days ? leadTimeLabel(s.lead_time_days, s.lead_time_unit) : '?'}` : 'Ready' }}
                                    <span v-if="s.request_number"> · {{ s.request_number }}</span>
                                    <span v-if="s.request_date"> ({{ s.request_date }})</span>
                                </div>
                                <div v-if="s.item_name || s.printed_remark || s.note" class="text-[11px] text-[#4b4a48] mt-0.5 truncate">
                                    <span v-if="s.item_name" class="font-medium">{{ s.item_name }}</span>
                                    <span v-if="s.printed_remark" class="text-[#6b6a68]"> · Remark cetak: {{ s.printed_remark }}</span>
                                    <span v-if="s.note" class="text-[#6b6a68]"> · Catatan: {{ s.note }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
