<script setup>
import { ref, watch, computed, onMounted, nextTick } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { Head } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SelectInput from '@/Components/SelectInput.vue';
import Pagination from '@/Components/Pagination.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import Modal from '@/Components/Modal.vue';
import TextInput from '@/Components/TextInput.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import VendorAutocomplete from '@/Components/VendorAutocomplete.vue';
import ItemAutocomplete from '@/Components/ItemAutocomplete.vue';

const props = defineProps({
    items: Object,
    picPivot: {
        type: Array,
        default: () => [],
    },
    picPivotTotals: {
        type: Object,
        default: () => ({ requests: 0, items: 0 }),
    },
    filters: Object,
    statuses: Array,
    pics: {
        type: Array,
        default: () => [],
    },
    can: Object,
    counts: Object,
    myCounts: Object,
    customers: {
        type: Array,
        default: () => [],
    },
    companies: {
        type: Array,
        default: () => [],
    },
    vessels: {
        type: Array,
        default: () => [],
    },
    masterItems: {
        type: Array,
        default: () => [],
    },
    taxRates: {
        type: Array,
        default: () => [],
    },
    currencies: {
        type: Array,
        default: () => [],
    },
    units: {
        type: Array,
        default: () => [],
    },
    vendors: {
        type: Array,
        default: () => [],
    },
    approval_threshold: [Number, String],
    user_approval_tier: String,
    is_approver: Boolean,
});

const page = usePage();
const isAdminProcurement = computed(() => (page.props.auth?.roles ?? []).includes('admin-procurement'));
const isPicPurchasing = computed(() => (page.props.auth?.roles ?? []).includes('pic-purchasing'));
const myStatusSummary = computed(() => (props.statuses || []).map((status) => ({
    ...status,
    count: Number(props.myCounts?.[status.value] || 0),
})));

// Cache master-data lokal: Inertia mengosongkan props lazy pada navigasi status/filter.
const masterData = ref({ customers: [], companies: [], vessels: [], masterItems: [], units: [], vendors: [], pics: [], currencies: [] });
watch(() => [props.customers, props.companies, props.vessels, props.masterItems, props.units, props.vendors, props.pics, props.currencies], ([customers, companies, vessels, masterItems, units, vendors, pics, currencies]) => {
    for (const [key, value] of Object.entries({ customers, companies, vessels, masterItems, units, vendors, pics, currencies })) {
        if (Array.isArray(value) && value.length) masterData.value[key] = value;
    }
}, { immediate: true });
const customers = computed(() => masterData.value.customers);
const currencies = computed(() => masterData.value.currencies.length ? masterData.value.currencies : [{ code: 'IDR', name: 'Rupiah Indonesia', symbol: 'Rp' }]);
const currencyOptions = computed(() => currencies.value.map(c => ({ value: c.code, label: `${c.code} - ${c.name}` })));
const toIdrAmount = (amount, code, rate) => {
    const value = Number(amount) || 0;
    if (String(code || 'IDR').toUpperCase() === 'IDR') return value;
    return value * (Number(rate) || 0);
};
const isForeignCurrency = (code) => String(code || 'IDR').toUpperCase() !== 'IDR';
const companies = computed(() => masterData.value.companies);
const vessels = computed(() => masterData.value.vessels);
const masterItems = computed(() => masterData.value.masterItems);
const units = computed(() => masterData.value.units);
const vendors = computed(() => masterData.value.vendors);
const pics = computed(() => masterData.value.pics);
const vendorOptions = computed(() => vendors.value.map(v => ({ value: v.id, label: v.name })));

// Master data dikirim lazy; hydrate saat masuk, lalu cache bertahan saat props direset.
onMounted(() => {
    ensureMasterData();
    if (!Array.isArray(pics.value) || !pics.value.length) {
        router.reload({ only: ['pics'], preserveState: true, preserveScroll: true });
    }
});
const expandedId = ref(null);
const expandedItemId = ref(null);
const bulkAssignDialog = ref(false);
const bulkAssignForm = ref({ lineFrom: 1, lineTo: 1, picId: null });
const bulkAssignSaving = ref(false);

const openBulkAssign = (request) => {
    const detail = detailFor(request);
    const itemCount = detail.items?.length || 1;
    bulkAssignForm.value = {
        lineFrom: 1,
        lineTo: itemCount,
        picId: request.pic_id || null,
    };
    bulkAssignDialog.value = request.id;
};

const closeBulkAssign = () => {
    bulkAssignDialog.value = false;
    bulkAssignForm.value = { lineFrom: 1, lineTo: 1, picId: null };
};

const saveBulkAssign = (request) => {
    if (!bulkAssignForm.value.picId) return;
    bulkAssignSaving.value = true;
    router.post(
        route('requests.items.assign-pic', request.id),
        {
            pic_id: bulkAssignForm.value.picId,
            line_from: bulkAssignForm.value.lineFrom,
            line_to: bulkAssignForm.value.lineTo,
            version: versionOf(request),
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                closeBulkAssign();
                refreshDetail(request.id);
            },
            onError: (e) => {
                const flat = Object.values(e || {}).flat().filter(Boolean);
                alert(flat.join('\n') || 'Gagal menyimpan delegasi PIC.');
            },
            onFinish: () => {
                bulkAssignSaving.value = false;
            },
        }
    );
};

const printRfqFor = (request, picId = null) => {
    return picId
        ? route('print.request-rfq', { request: request.id, pic_id: picId })
        : route('print.request-rfq', request.id);
};

const uniquePicsInRequest = (request) => {
    const detail = detailFor(request);
    if (!detail.items?.length) return [];
    const picIds = new Set();
    detail.items.forEach((it) => {
        const effectivePic = it.pic_id ?? request.pic_id;
        if (effectivePic) picIds.add(effectivePic);
    });
    return Array.from(picIds)
        .map((id) => detail.pics?.find((p) => p.id === id))
        .filter(Boolean);
};

const itemNo = (it, fallbackIdx) => {
    if (it.line_no) {
        return it.line_no + (it.sub_line ? '.' + it.sub_line : '');
    }
    return fallbackIdx + 1;
};

const hasAnyDelegation = (request) => {
    const detail = detailFor(request);
    return detail.items?.some((it) => it.pic_id && Number(it.pic_id) !== Number(request.pic_id)) ?? false;
};

// PIC yang menerima delegasi item. Index mengirim `delegated_pics` (tanpa perlu expand);
// fallback ke detail item bila baris sudah dibuka.
const delegatedPics = (request) => {
    if (Array.isArray(request.delegated_pics) && request.delegated_pics.length) {
        return request.delegated_pics;
    }
    const detail = detailFor(request);
    const ids = new Set();
    (detail.items || []).forEach((it) => {
        if (it.pic_id && Number(it.pic_id) !== Number(request.pic_id)) ids.add(Number(it.pic_id));
    });
    return Array.from(ids)
        .map((id) => (detail.pics || []).find((p) => Number(p.id) === id) || { id, name: 'PIC #' + id })
        .sort((a, b) => String(a.name).localeCompare(String(b.name)));
};

const hasDelegatedPics = (request) => delegatedPics(request).length > 0;
const delegatedPicNames = (request) => delegatedPics(request).map((p) => p.name).join(', ');

const inlinePicSaving = ref(null);
const inlinePicEditItemId = ref(null);
const inlinePicDraft = ref(null);
const saveInlinePic = async (request, item, picId) => {
    if (inlinePicSaving.value) return;
    inlinePicSaving.value = item.id;
    try {
        const result = await jsonRequest(
            'PATCH',
            route('requests.items.update', [request.id, item.id]),
            { pic_id: picId || null, version: versionOf(request) },
        );
        item.pic_id = picId || null;
        item.pic = (detailFor(request).pics || []).find((pic) => Number(pic.id) === Number(picId)) || null;
        applyVersion(request, result.version);
        versionErrors.value.item = '';
    } catch (error) {
        versionErrors.value.item = error.message || 'Gagal mengubah PIC item.';
        if (error.isVersionConflict) await refreshRow(request.id);
    } finally {
        inlinePicSaving.value = null;
        inlinePicEditItemId.value = null;
    }
};

const delegatedPicIds = (request) => new Set(
    (detailFor(request).items || [])
        .map((it) => Number(it.pic_id))
        .filter((id) => id && id !== Number(request.pic_id))
);

const attachmentInputs = ref({});
const uploadingRequestId = ref(null);
const attachmentErrors = ref({});

const uploadRequestAttachments = (request, event) => {
    const input = event.target;
    const files = Array.from(input.files || []);
    input.value = '';
    if (!files.length) return;
    uploadingRequestId.value = request.id;
    attachmentErrors.value[request.id] = '';
    const data = new FormData();
    files.forEach((file) => data.append('files[]', file));
    router.post(route('requests.attachments.store', request.id), data, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => refreshDetail(request.id),
        onError: (errors) => {
            attachmentErrors.value[request.id] = Object.values(errors || {}).flat().join(' ');
        },
        onFinish: () => { uploadingRequestId.value = null; },
    });
};

const attachmentListFor = (request) => requestDetails.value[request.id]?.attachments || [];

const formatBytes = (bytes) => {
    const n = Number(bytes || 0);
    if (n < 1024) return `${n} B`;
    if (n < 1024 * 1024) return `${(n / 1024).toFixed(1)} KB`;
    return `${(n / (1024 * 1024)).toFixed(1)} MB`;
};

const deleteAttachment = (request, attachment) => {
    if (!confirm(`Hapus lampiran "${attachment.name}"?`)) return;
    router.delete(route('requests.attachments.destroy', [request.id, attachment.id]), {
        preserveScroll: true,
        onSuccess: () => refreshDetail(request.id),
        onError: (errors) => {
            attachmentErrors.value[request.id] = Object.values(errors || {}).flat().join(' ');
        },
    });
};

// Baris tidak terbuka saat tombol "+ Tambah Item" di baris diklik:
// buka panel lalu masuk ke mode edit item baru.
const addItemFromRow = async (request) => {
    if (expandedId.value !== request.id) {
        expandedId.value = request.id;
        if (!requestDetails.value[request.id]) {
            await loadDetail(request.id);
        }
    }
    openItemEdit(request, {});
};
const requestDetails = ref({});
const loadingDetails = ref({});
const editingRequest = ref(null);
const editingItem = ref(null);
const deletingItem = ref(null);
const showDeleteModal = ref(false);
const showStatusModal = ref(false);
const pendingTransition = ref(null);
const processingTransition = ref(false);
const statusReason = ref('');
const deleteReason = ref('');
const versionErrors = ref({});
const remarkErrors = ref({});
const remarkSaveTimers = new Map();
const remarkSaveQueues = new Map();
const remarkDrafts = ref({});
// Sel remark yang sedang difokuskan: draft ketikan tidak boleh dihapus selama
// textarea aktif, supaya respons server tidak menimpa spasi/kursor.
const remarkFocusedKey = ref('');

// Versi terakhir yang diketahui per request. Aksi inline (remark, opsi harga,
// toggle cetak) hanya memuat ulang detail, sehingga props baris bisa tertinggal.
// Gunakan cache versi dari respons server; hindari tebakan manual +1.
const versions = ref({});

const versionOf = (request) => Number(
    versions.value[request?.id] ?? request?.version ?? 0
);

const applyVersion = (request, v) => {
    if (v !== undefined && v !== null) {
        versions.value[request.id] = Number(v);
    }
};

const resetVersionCache = (requestId) => {
    if (requestId != null) delete versions.value[requestId];
};

const masterKeys = ['customers', 'companies', 'vessels', 'masterItems', 'units', 'vendors'];
const ensureMasterData = () => {
    const need = masterKeys.filter(k => !Array.isArray(props[k]) || props[k].length === 0);
    if (!need.length) return Promise.resolve();
    return router.reload({ only: need, preserveState: true, preserveScroll: true });
};

const getXsrfToken = () => {
    const m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
};

const jsonRequest = async (method, url, body) => {
    const res = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': getXsrfToken(),
        },
        body: body ? JSON.stringify(body) : undefined,
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        const errors = Object.values(data?.errors || {}).flat().filter(Boolean);
        const rawMessage = data?.message || errors[0] || 'Permintaan gagal.';
        const conflict = errors.some((message) => String(message).includes('diperbarui pengguna lain'))
            || String(rawMessage).includes('diperbarui pengguna lain');
        const msg = conflict
            ? 'Data request baru saja berubah. Sedang menyinkronkan data terbaru; coba simpan kembali.'
            : rawMessage;
        const err = new Error(msg);
        err.status = res.status;
        err.isVersionConflict = conflict;
        throw err;
    }
    return data;
};

const remarkKey = (item, column) => `${item?.id ?? 0}:${column?.id ?? 0}`;
const remarkErr = (request) => remarkErrors.value[request.id] || '';
const setRemarkErr = (request, msg) => { remarkErrors.value[request.id] = msg || ''; };

// Opsi harga: satu aksi per request dalam satu waktu, error terpisah per baris.
const priceBusy = ref({});
const priceErrors = ref({});
const priceErr = (request) => priceErrors.value[request.id] || '';
const setPriceErr = (request, msg) => { priceErrors.value[request.id] = msg || ''; };
const isPriceBusy = (request) => !!priceBusy.value[request.id];
const setPriceBusy = (request, busy) => { priceBusy.value[request.id] = !!busy; };
const flushPendingRemarks = () => {
    remarkSaveTimers.forEach((t) => clearTimeout(t));
    remarkSaveTimers.clear();
    remarkSaveQueues.forEach((q) => q.forEach((cb) => cb()));
    remarkSaveQueues.clear();
};

// Modal states for Dynamic Remark Column
const showRemarkColumnModal = ref(false);
const remarkColumnForm = ref({ label: '', print_on_quotation: true });
const pendingRemarkRequest = ref(null);
const deletingColumn = ref(null);
const showDeleteColumnModal = ref(false);

// Modal states for Price Option
const showPriceOptionModal = ref(false);
const leadTimeUnits = [
    { value: 'hari', label: 'Hari', days: 1 },
    { value: 'minggu', label: 'Minggu', days: 7 },
    { value: 'bulan', label: 'Bulan', days: 30 },
];
const leadTimeDaysPerUnit = (unit) => leadTimeUnits.find((option) => option.value === unit)?.days ?? 1;
const leadTimeAmount = (days, unit) => {
    if (days === null || days === undefined || days === '') return '';
    const value = Number(days);
    if (!Number.isFinite(value)) return '';
    const amount = value / leadTimeDaysPerUnit(unit);
    return Number.isInteger(amount) ? amount : Math.round(amount * 100) / 100;
};
const leadTimeToDays = (amount, unit) => {
    const value = Number(amount);
    if (!Number.isFinite(value)) return null;
    return Math.round(value * leadTimeDaysPerUnit(unit));
};
const leadTimeLabel = (days, unit) => {
    if (days === null || days === undefined || days === '') return '';
    const normalized = leadTimeUnits.some((option) => option.value === unit) ? unit : 'hari';
    return `${leadTimeAmount(days, normalized)} ${normalized}`;
};

const priceOptionForm = ref({
    kind: 'vendor',
    label: '',
    vendor_id: '',
    brand: '',
    availability: 'ready',
    lead_time_days: null,
    lead_time_unit: 'hari',
    cost_price: '',
    currency_code: 'IDR',
    exchange_rate: 1,
    price_includes_tax: false,
    tax_rate_id: null,
    discount_pct: 0,
    is_selected: false,
    note: '',
    attachment: null,
});
const pendingPriceOptionItem = ref(null);
const deletingPriceOptionData = ref(null);
const showDeletePriceOptionModal = ref(false);
const editingPriceOptionId = ref(null);
const editingPriceOptionForm = ref({
    kind: 'vendor',
    label: '',
    vendor_id: null,
    brand: '',
    availability: 'ready',
    lead_time_days: null,
    lead_time_unit: 'hari',
    cost_price: '',
    currency_code: 'IDR',
    exchange_rate: 1,
    price_includes_tax: false,
    tax_rate_id: null,
    discount_pct: 0,
    note: '',
});

// Modal states for Upload PDF PR
const showUploadPdfModal = ref(false);
const uploadPdfForm = useForm({
    file: null,
    customer_id: '',
    vessel_id: '',
});
const onPdfFileSelected = (e) => {
    uploadPdfForm.file = e.target.files[0] || null;
};
const submitUploadPdf = () => {
    if (!uploadPdfForm.file) return;
    uploadPdfForm.post(route('requests.upload-pdf'), {
        forceFormData: true,
        onSuccess: () => {
            showUploadPdfModal.value = false;
            uploadPdfForm.reset();
        },
    });
};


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

const perPageOpts = [
    { value: 10, label: '10' },
    { value: 15, label: '15' },
    { value: 25, label: '25' },
    { value: 50, label: '50' },
    { value: 100, label: '100' },
];

const ownerOpts = [
    { value: 'all', label: 'Semua' },
    { value: 'mine', label: 'Request saya' },
];
const approvalOpts = [
    { value: '', label: 'Semua Request' },
    { value: 'mine', label: 'Perlu Saya Setujui' },
];
const fmtRupiah = (n) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(n);

const kindOpts = [
    { value: 'vendor', label: 'Vendor' },
    { value: 'stock', label: 'Stok Internal' },
    { value: 'other', label: 'Lainnya' },
];

const getBadgeClass = (status) => {
    const map = {
        extracting: 'bg-blue-100 text-blue-800',
        in_pricing: 'bg-purple-100 text-purple-800',
        submitted: 'bg-indigo-100 text-indigo-800',
        returned: 'bg-orange-100 text-orange-800',
        approved: 'bg-green-100 text-green-800',
        sent: 'bg-sky-100 text-sky-800',
        complete: 'bg-emerald-100 text-emerald-800',
        cancelled: 'bg-red-100 text-red-800',
    };
    return map[status] || 'bg-gray-100 text-gray-700';
};

const statusLabel = (status) => statusLabels[status] || status;

// Klik pill "Semua" = tampilkan seluruh status lintas PIC.
const clickStatusPill = (key) => {
    if (key === 'all') {
        statusFilter.value = '';
        ownerFilter.value = 'all';
        return;
    }
    statusFilter.value = statusFilter.value === key ? '' : key;
};

// Local filter state synced from props, debounced
const search = ref(props.filters?.search || '');
const statusFilter = ref(props.filters?.status || '');
const ownerFilter = ref(props.filters?.owner || 'mine');
const vesselFilter = ref(props.filters?.vessel_id ?? '');
const picFilter = ref(props.filters?.pic_id ?? '');
const hasAttachmentFilter = ref(props.filters?.has_attachment ?? '');
const sortFilter = ref(props.filters?.sort ?? '');
const approvalFilter = ref(props.filters?.approval ?? '');
const perPage = ref(props.filters?.per_page || 15);

const debounce = (fn, delay) => {
    let timer = null;
    return (...args) => {
        clearTimeout(timer);
        timer = setTimeout(() => fn(...args), delay);
    };
};

const activeFilterChips = computed(() => {
    const chips = [];
    if (search.value) {
        chips.push({
            key: 'search',
            label: `Cari: "${search.value}"`,
            tone: 'wait', // amber
            clear: () => { search.value = ''; },
        });
    }
    if (statusFilter.value) {
        const opt = props.statuses?.find(s => s.value === statusFilter.value);
        chips.push({
            key: 'status',
            label: `Status: ${opt?.label ?? statusFilter.value}`,
            tone: 'go', // blue
            clear: () => { statusFilter.value = ''; },
        });
    }
    if (vesselFilter.value) {
        const v = (vessels.value || []).find(x => String(x.id) === String(vesselFilter.value));
        chips.push({
            key: 'vessel',
            label: `Kapal: ${v ? (v.code ? `${v.code} - ${v.name}` : v.name) : vesselFilter.value}`,
            tone: 'go',
            clear: () => { vesselFilter.value = ''; },
        });
    }
    if (picFilter.value) {
        const p = (pics.value || []).find(x => String(x.id) === String(picFilter.value));
        chips.push({
            key: 'pic',
            label: `PIC: ${p?.name ?? picFilter.value}`,
            tone: 'ok',
            clear: () => { picFilter.value = ''; },
        });
    }
    if (hasAttachmentFilter.value !== '' && hasAttachmentFilter.value !== null) {
        chips.push({
            key: 'has_attachment',
            label: String(hasAttachmentFilter.value) === '1' ? 'Lampiran: Ada' : 'Lampiran: Tidak ada',
            tone: String(hasAttachmentFilter.value) === '1' ? 'go' : 'wait',
            clear: () => { hasAttachmentFilter.value = ''; applyFilters(); },
        });
    }
    if (ownerFilter.value && ownerFilter.value !== 'mine') {
        chips.push({
            key: 'owner',
            label: ownerFilter.value === 'all' ? 'Tampilkan: Semua' : `Tampilkan: ${ownerFilter.value}`,
            tone: 'ok',
            removable: true,
            clear: () => { ownerFilter.value = 'mine'; },
        });
    } else {
        chips.push({
            key: 'owner',
            label: 'Tampilkan: Request saya',
            tone: 'ok',
            removable: false,
            clear: () => {},
        });
    }
    if (approvalFilter.value) {
        const opt = approvalOpts.find(o => o.value === approvalFilter.value);
        chips.push({
            key: 'approval',
            label: opt?.label ?? approvalFilter.value,
            tone: 'wait',
            clear: () => { approvalFilter.value = ''; },
        });
    }
    return chips;
});

const chipToneClass = {
    ok: 'bg-[#DDF0E8] text-[#0B4A3D]',
    go: 'bg-[#DCE8F5] text-[#17406E]',
    wait: 'bg-[#FBE9CC] text-[#6B3F05]',
};

const clearAllFilters = () => {
    search.value = '';
    statusFilter.value = '';
    vesselFilter.value = '';
    picFilter.value = '';
    hasAttachmentFilter.value = '';
    sortFilter.value = '';
    approvalFilter.value = '';
    ownerFilter.value = 'mine';
    perPage.value = 15;
};

// Prevent duplicate identical query navigation
let lastQuerySignature = null;
const applyFilters = () => {
    const params = {};
    if (search.value.trim()) params.search = search.value.trim();
    if (statusFilter.value) params.status = statusFilter.value;
    if (vesselFilter.value) params.vessel_id = vesselFilter.value;
    if (picFilter.value) params.pic_id = picFilter.value;
    if (hasAttachmentFilter.value !== '' && hasAttachmentFilter.value !== null) params.has_attachment = hasAttachmentFilter.value;
    if (sortFilter.value) params.sort = sortFilter.value;
    if (approvalFilter.value) params.approval = approvalFilter.value;
    params.owner = ownerFilter.value || 'all';
    if (perPage.value !== 15) params.per_page = perPage.value;

    const sig = JSON.stringify(params);
    if (sig === lastQuerySignature) return;
    lastQuerySignature = sig;

    router.get(route('requests.index'), params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const debouncedApplyFilters = debounce(applyFilters, 300);

watch(search, () => debouncedApplyFilters());
watch([statusFilter, ownerFilter, vesselFilter, picFilter, hasAttachmentFilter, sortFilter, approvalFilter, perPage], () => applyFilters());
watch(
    () => page?.props?.filters,
    (f) => {
        if (!f) return;
        // Server (TrimStrings) mengembalikan search tanpa spasi di ujung.
        // Jangan timpa draft lokal saat nilainya sama setelah di-trim,
        // supaya spasi yang sedang diketik tidak hilang dari textbox.
        const incomingSearch = f.search || '';
        if (incomingSearch !== search.value.trim()) {
            search.value = incomingSearch;
        }
        statusFilter.value = f.status || '';
        ownerFilter.value = f.owner || 'mine';
        vesselFilter.value = f.vessel_id ?? '';
        picFilter.value = f.pic_id ?? '';
        hasAttachmentFilter.value = f.has_attachment ?? '';
        sortFilter.value = f.sort ?? '';
        approvalFilter.value = f.approval ?? '';
        perPage.value = f.per_page || 15;
    },
    { deep: true },
);

// --- Inline edit sel tabel (klik sel → input, Enter simpan, Escape batal) ---
const inlineEdit = ref({ id: null, field: null, value: '' });
const inlineValue = computed({
    get: () => inlineEdit.value.value,
    set: (value) => { inlineEdit.value.value = value; },
});
const inlineSaving = ref(false);
const inlineError = ref('');

const vesselsFor = (req) =>
    (vessels.value || []).filter((v) => String(v.customer_id) === String(req.customer_id));

const INLINE_FIELDS = {
    request_date: { attr: 'request_date' },
    customer: { attr: 'customer_id' },
    vessel: { attr: 'vessel_id' },
    pic: { attr: 'pic_id', owner: true },
    request_number: { attr: 'request_number', owner: false, route: 'requests.number.update', check: 'change_number' },
};

const isEditing = (req, field) => inlineEdit.value.id === req.id && inlineEdit.value.field === field;

const startEdit = async (req, field) => {
    const cfg = INLINE_FIELDS[field];
    if (!cfg) return;
    const permKey = cfg.check || (cfg.owner ? 'change_owner' : 'update');
    if (!req.can?.[permKey]) return;
    // Jika sel yang sama sudah diedit, jangan reset nilai yang sedang diketik
    if (isEditing(req, field)) return;
    if (field === 'customer' || field === 'vessel') {
        await ensureMasterData();
    }
    inlineError.value = '';
    const raw = req[cfg.attr] ?? '';
    const val = field === 'request_date'
        ? String(raw).slice(0, 10)
        : String(raw);
    inlineEdit.value = { id: req.id, field, value: val };
    nextTick(() => {
        const el = document.querySelector('[data-inline-editor]');
        const target = el?.matches('input, select, textarea') ? el : el?.querySelector('input, select, textarea');
        target?.focus();
    });
};

const cancelInline = () => {
    inlineEdit.value = { id: null, field: null, value: '' };
    inlineError.value = '';
};

const saveInline = (req) => {
    const { field, value } = inlineEdit.value;
    if (!field || inlineSaving.value) return;
    const cfg = INLINE_FIELDS[field];
    // Normalisasi current sesuai tipe field agar perbandingan akurat
    const rawCurrent = req[cfg.attr] ?? '';
    const current = field === 'request_date'
        ? String(rawCurrent).slice(0, 10)
        : String(rawCurrent);
    const next = String(value ?? '').trim();
    if (next === current) {
        cancelInline();
        return;
    }
    // Validasi tanggal wajib diisi
    if (field === 'request_date' && !next) {
        inlineError.value = 'Tanggal request wajib diisi.';
        return;
    }
    if (field === 'request_number' && !next) {
        inlineError.value = 'Nomor request wajib diisi.';
        return;
    }
    if (!cfg.owner && next === '' && field === 'customer') {
        inlineError.value = 'Pelanggan wajib diisi.';
        return;
    }

    inlineSaving.value = true;
    const currentVersion = versionOf(req);
    const payload = cfg.owner
        ? { pic_id: next }
        : (cfg.route
            ? { [cfg.attr]: next }
            : { [cfg.attr]: next === '' ? null : next, version: currentVersion });
    const routeName = cfg.owner ? 'requests.owner.update' : (cfg.route || 'requests.header.update');
    const previousValue = req[cfg.attr];
    const previousCustomer = req.customer;
    const previousVessel = req.vessel;

    router.patch(route(routeName, req.id), payload, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            // Guard: pastikan masih mengedit baris/field yang sama sebelum cancel
            if (inlineEdit.value.id !== req.id || inlineEdit.value.field !== field) return;
            if (!cfg.owner) {
                // Versi baru datang dari props hasil kunjungan Inertia; jangan menebak.
                resetVersionCache(req.id);
                // Tanggal & nomor request selalu string; jangan dikonversi ke Number
                req[cfg.attr] = next === ''
                    ? null
                    : ((field === 'request_date' || field === 'request_number')
                        ? next
                        : (Number.isNaN(Number(next)) ? next : Number(next)));
                if (field === 'customer') {
                    req.customer = customers.value?.find((item) => Number(item.id) === Number(next)) || null;
                    if (req.vessel && Number(req.vessel.customer_id) !== Number(next)) {
                        req.vessel_id = null;
                        req.vessel = null;
                    }
                } else if (field === 'vessel') {
                    req.vessel = vesselsFor(req).find((item) => Number(item.id) === Number(next)) || null;
                    if (req.vessel) req.vessel_id = req.vessel.id;
                }
            }
            cancelInline();
        },
        onError: (errors) => {
            req[cfg.attr] = previousValue;
            if (field === 'customer') req.customer = previousCustomer;
            if (field === 'vessel') req.vessel = previousVessel;
            inlineError.value = Object.values(errors || {}).flat().find(Boolean) || 'Gagal menyimpan.';
        },
        onFinish: () => {
            inlineSaving.value = false;
        },
    });
};

// Ambil ulang detail satu baris dari server (tanpa reload daftar, tanpa hapus cache).
// Gunakan untuk aksi inline di panel (remark, opsi harga, cetak) agar tidak
// menutup menu yang sedang terbuka dan tidak mem-flash baris.
const loadDetail = async (requestId, { silent = false } = {}) => {
    if (!silent) loadingDetails.value[requestId] = true;
    try {
        const response = await fetch(route('requests.detail', requestId), {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        const data = await response.json();
        requestDetails.value[requestId] = data.request;
        if (data.request?.version != null) {
            // Versi detail adalah versi server; jadikan sumber kebenaran.
            versions.value[requestId] = Number(data.request.version);
        }
    } catch (error) {
        console.error('Gagal memuat detail request', error);
        // Jangan timpa cache yang sudah ada saat refresh senyap: isi panel tetap
        // utuh (tidak berkedip) meski jaringan gagal sesaat.
        if (!silent || !requestDetails.value[requestId]) {
            requestDetails.value[requestId] = { items: [], remark_columns: [], load_error: true };
        }
    } finally {
        if (!silent) loadingDetails.value[requestId] = false;
    }
};

const refreshDetail = (requestId, options) => loadDetail(requestId, options);

// Setelah aksi sukses yang mengubah daftar (status, header, item add/delete):
// reload daftar + refresh detail jika panel terbuka.
const refreshRow = async (requestId) => {
    // Jangan buang cache detail saat perubahan inline. Itu menyebabkan baris item
    // unmount sesaat dan menutup input/menu yang sedang dipakai.
    // Ambil data terbaru lebih dulu, lalu pertahankan panel tetap terbuka.
    if (requestId && expandedId.value === requestId) {
        await loadDetail(requestId);
    }
    router.reload({
        only: ['items', 'counts', 'picPivot'],
        preserveState: true,
        preserveScroll: true,
    });
};

const toggleExpand = async (request) => {
    if (expandedId.value === request.id) {
        expandedId.value = null;
        editingRequest.value = null;
        editingItem.value = null;
        expandedItemId.value = null;
        return;
    }

    expandedId.value = request.id;
    editingRequest.value = null;
    editingItem.value = null;
    expandedItemId.value = null;

    if (requestDetails.value[request.id]) return;
    await loadDetail(request.id);
};

const detailFor = (request) => requestDetails.value[request.id] || { items: [], remark_columns: [] };
const detailLoading = (request) => !!loadingDetails.value[request.id];

const inlineItemEdit = ref(null);
const inlineItemDraft = ref('');
const inlineItemUnitDraft = ref('hari');
const inlineItemVendorId = ref(null);
const inlineItemSaving = ref(false);
// vendor sementara untuk item yang belum punya price_option
const pendingVendors = ref({});

const syncVendorMaster = (vendor) => {
    if (!vendor?.id || !vendor?.name) return;
    if (!masterData.value.vendors.some(v => String(v.id) === String(vendor.id))) {
        masterData.value.vendors = [...masterData.value.vendors, { id: vendor.id, name: vendor.name }]
            .sort((a, b) => a.name.localeCompare(b.name));
    }
};

const vendorNameOf = (item) => {
    const opt = selectedPrice(item);
    if (opt?.vendor?.name) return opt.vendor.name;
    if (opt?.vendor_id) {
        const found = (vendors.value || []).find(v => String(v.id) === String(opt.vendor_id));
        if (found?.name) return found.name;
    }
    if (opt?.label && opt.label !== 'Harga manual') return opt.label;
    return pendingVendors.value[item.id]?.name ?? '';
};

const startInlineItemEdit = async (request, item, field) => {
    if (!request.can?.update || inlineItemSaving.value) return;
    await ensureMasterData();
    inlineItemEdit.value = { requestId: request.id, itemId: item.id, field };
    inlineItemDraft.value = field === 'line_no'
        ? String(item.line_no ?? '')
        : field === 'price'
            ? (selectedPrice(item)?.cost_price ?? '')
            : field === 'name_raw'
            ? String(item.item?.name ?? item.name_raw ?? '')
            : field === 'vendor_id'
                ? String(vendorNameOf(item) ?? '')
                : field === 'availability'
                    ? String(selectedAvailability(item) ?? 'ready')
                    : field === 'lead_time'
                        ? String(leadTimeAmount(selectedLeadTime(item), selectedLeadTimeUnit(item)) ?? '')
                        : String(item[field] ?? '');
    if (field === 'lead_time') {
        inlineItemUnitDraft.value = selectedLeadTimeUnit(item);
    }
    if (field === 'vendor_id') {
        inlineItemVendorId.value = selectedPrice(item)?.vendor_id ?? pendingVendors.value[item.id]?.id ?? null;
    }
    // auto-focus the editor when it appears
    await nextTick();
    const el = Array.from(document.querySelectorAll('.inline-item-editor')).find(n => n.offsetParent !== null);
    const focusTarget = el?.matches?.('input,select,textarea') ? el : el?.querySelector?.('input,select,textarea');
    focusTarget?.focus();
    focusTarget?.select?.();
};

const cancelInlineItemEdit = () => { inlineItemEdit.value = null; inlineItemDraft.value = ''; inlineItemUnitDraft.value = 'hari'; inlineItemVendorId.value = null; };
const handleInlineLeadTimeBlur = (event, request, item) => {
    const next = event?.relatedTarget;
    if (next && event.currentTarget?.parentElement?.contains(next)) return;
    saveInlineItemEdit(request, item);
};

const saveInlineItemEdit = async (request, item, overrideValue) => {
    if (!inlineItemEdit.value || inlineItemSaving.value) return;
    const { field } = inlineItemEdit.value;
    const value = overrideValue !== undefined && overrideValue !== null ? overrideValue : inlineItemDraft.value;
    if (field === 'vendor_id') {
        const picked = (overrideValue && typeof overrideValue === 'object') ? overrideValue : null;
        const text = String(picked ? picked.name : (overrideValue !== undefined && overrideValue !== null ? overrideValue : inlineItemDraft.value) ?? '').trim();
        if (!text) { cancelInlineItemEdit(); return; }
        const matchedVendor = picked?.id
            ? { id: picked.id, name: picked.name }
            : (vendors.value.find(v => v.name.toLowerCase() === text.toLowerCase() || String(v.id) === text) || null);
        const vendorId = matchedVendor ? matchedVendor.id : (inlineItemVendorId.value || null);
        const vendorLabel = matchedVendor ? matchedVendor.name : text;

        const option = selectedPrice(item);
        if (!option) {
            // Belum ada harga: simpan sementara nama/id vendor
            pendingVendors.value[item.id] = { id: vendorId, name: vendorLabel };
            cancelInlineItemEdit();
            return;
        }
        inlineItemSaving.value = true;
        try {
            const result = await jsonRequest(
                'PATCH',
                route('requests.price-options.update', [request.id, option.id]),
                { vendor_id: vendorId, label: vendorLabel, version: versionOf(request) },
            );
            const savedOpt = result.option || {};
            option.vendor_id = savedOpt.vendor_id ?? vendorId;
            option.vendor = savedOpt.vendor ?? (matchedVendor ? { id: matchedVendor.id, name: matchedVendor.name } : null);
            option.label = savedOpt.label ?? vendorLabel;
            if (savedOpt.vendor) syncVendorMaster(savedOpt.vendor);
            applyVersion(request, result.version);
            versionErrors.value.item = '';
            cancelInlineItemEdit();
        } catch (error) {
            versionErrors.value.item = error.message || 'Gagal menyimpan vendor.';
            if (error.isVersionConflict) {
                refreshRow(request.id).then(() => {
                    setTimeout(() => {
                        versionErrors.value.item = 'Data sudah disinkronkan ulang. Silakan coba simpan kembali.';
                    }, 800);
                });
            }
        } finally {
            inlineItemSaving.value = false;
        }
        return;
    }
    if (field === 'line_no') {
        const lineNo = Number(value);
        if (!Number.isInteger(lineNo) || lineNo < 1) { cancelInlineItemEdit(); return; }
        inlineItemSaving.value = true;
        try {
            const result = await jsonRequest(
                'PATCH',
                route('requests.items.update', [request.id, item.id]),
                { line_no: lineNo, version: versionOf(request) },
            );
            item.line_no = lineNo;
            const detailItems = detailFor(request)?.items;
            if (Array.isArray(detailItems)) {
                detailItems.sort((a, b) => {
                    const diff = (Number(a.line_no) || 0) - (Number(b.line_no) || 0);
                    if (diff !== 0) return diff;
                    return String(a.sub_line || '').localeCompare(String(b.sub_line || ''));
                });
            }
            applyVersion(request, result.version);
            versionErrors.value.item = '';
            cancelInlineItemEdit();
        } catch (error) {
            versionErrors.value.item = error.message || 'Gagal memperbarui nomor item.';
            if (error.isVersionConflict) refreshRow(request.id);
        } finally {
            inlineItemSaving.value = false;
        }
        return;
    }
    if (field === 'price') {
            const option = selectedPrice(item);
            const pending = pendingVendors.value[item.id] ?? null;
            if (!option) {
                // Create a new price option if none selected
                if (value === '' || Number(value) < 0) return;
                inlineItemSaving.value = true;
                try {
                    const result = await jsonRequest(
                        'POST',
                        route('requests.items.price-options.store', [request.id, item.id]),
                        {
                            kind: 'vendor',
                            label: pending?.name ?? '',
                            vendor_id: pending?.id ?? null,
                            availability: selectedAvailability(item),
                            lead_time_days: selectedLeadTime(item),
                            lead_time_unit: selectedLeadTimeUnit(item),
                            cost_price: Number(value),
                            price_includes_tax: false,
                            tax_rate_id: null,
                            is_selected: true,
                            version: versionOf(request),
                        },
                    );
                    const options = priceOptionsOf(item);
                    const newOpt = result.option;
                    newOpt.is_selected = true;
                    if (newOpt.vendor) {
                        syncVendorMaster(newOpt.vendor);
                    }
                    if (pending) {
                        newOpt.vendor_id = newOpt.vendor_id ?? pending.id;
                        newOpt.vendor = newOpt.vendor ?? (pending.id ? { id: pending.id, name: pending.name } : null);
                        newOpt.label = newOpt.label ?? pending.name;
                        delete pendingVendors.value[item.id];
                    }
                    options.unshift(newOpt);
                    item.price_options = options;
                    item.priceOptions = options;
                    applyVersion(request, result.version);
                    cancelInlineItemEdit();
                } catch (error) {
                    versionErrors.value.item = error.message;
                    if (error.isVersionConflict) {
                        refreshRow(request.id).then(() => {
                            setTimeout(() => {
                                versionErrors.value.item = 'Data sudah disinkronkan ulang. Silakan coba simpan kembali.';
                            }, 800);
                        });
                    }
                }
                finally { inlineItemSaving.value = false; }
                return;
            }
            if (value === '' || Number(value) < 0) return;
            inlineItemSaving.value = true;
            try {
                const result = await jsonRequest('PATCH', route('requests.price-options.update', [request.id, option.id]), { cost_price: Number(value), version: versionOf(request) });
                option.cost_price = Number(value);
                applyVersion(request, result.version);
                cancelInlineItemEdit();
            } catch (error) {
                versionErrors.value.item = error.message;
                if (error.isVersionConflict) {
                    refreshRow(request.id).then(() => {
                        setTimeout(() => {
                            versionErrors.value.item = 'Data sudah disinkronkan ulang. Silakan coba simpan kembali.';
                        }, 800);
                    });
                }
            }
            finally { inlineItemSaving.value = false; }
            return;
        }
    if (field === 'availability' || field === 'lead_time') {
        const nextValue = String(value ?? '').trim();
        if (field === 'availability' && !['ready', 'indent'].includes(nextValue)) { cancelInlineItemEdit(); return; }
        const nextUnit = ['hari', 'minggu', 'bulan'].includes(inlineItemUnitDraft.value) ? inlineItemUnitDraft.value : 'hari';
        const nextDays = field === 'lead_time' && nextValue !== '' ? leadTimeToDays(nextValue, nextUnit) : null;
        if (field === 'lead_time' && nextValue !== '' && (nextDays === null || !Number.isInteger(nextDays) || nextDays < 0 || nextDays > 3650)) { cancelInlineItemEdit(); return; }
        inlineItemSaving.value = true;
        try {
            const options = priceOptionsOf(item);
            const option = selectedPrice(item) || options[0] || null;
            if (!option) {
                const payload = { version: versionOf(request) };
                if (field === 'availability') {
                    payload.availability = nextValue;
                    if (nextValue !== 'indent') {
                        payload.lead_time = null;
                        payload.lead_time_unit = 'hari';
                    }
                } else {
                    payload.lead_time = nextDays === null ? null : String(nextDays);
                    payload.lead_time_unit = nextUnit;
                }
                const result = await jsonRequest('PATCH', route('requests.items.update', [request.id, item.id]), payload);
                if (Object.hasOwn(payload, 'availability')) item.availability = payload.availability;
                if (Object.hasOwn(payload, 'lead_time')) item.lead_time = payload.lead_time;
                if (Object.hasOwn(payload, 'lead_time_unit')) item.lead_time_unit = payload.lead_time_unit;
                applyVersion(request, result.version);
                cancelInlineItemEdit();
                return;
            }
            // Jika belum ada opsi terpilih, header menggunakan opsi pertama.
            if (!selectedPrice(item)) options.forEach(o => { o.is_selected = o === option; });
            // Perubahan manual ikut disimpan ke opsi yang ditampilkan pada header.
            const patch = field === 'availability'
                ? { availability: nextValue, ...(nextValue !== 'indent' ? { lead_time_days: null, lead_time_unit: 'hari' } : {}) }
                : { lead_time_days: nextDays, lead_time_unit: nextUnit };
            const result = await jsonRequest('PATCH', route('requests.price-options.update', [request.id, option.id]), { ...patch, version: versionOf(request) });
            if (field === 'availability') {
                option.availability = nextValue;
                if (nextValue !== 'indent') {
                    option.lead_time_days = null;
                    option.lead_time_unit = 'hari';
                }
            } else {
                option.lead_time_days = nextDays;
                option.lead_time_unit = nextUnit;
            }
            applyVersion(request, result.version);
            cancelInlineItemEdit();
        } catch (error) {
            versionErrors.value.item = error.message || 'Gagal memperbarui status ketersediaan.';
        } finally {
            inlineItemSaving.value = false;
        }
        return;
    }
    const payload = { version: versionOf(request) };
        if (field === 'name_raw') {
            const name = String(value ?? '').trim();
            const current = String(item.item?.name ?? item.name_raw ?? '');
            if (!name || name === current) { cancelInlineItemEdit(); return; }
            payload.name_raw = name;
            if (item.item_id) {
                // Sudah tertaut master: baris utama ikut rename master item,
                // sub-item (A/B/...) dilepas agar namanya independen.
                payload.item_id = item.sub_line ? null : item.item_id;
            } else {
                // cari master item yang nama-nya sama (case-insensitive, trim)
                const match = masterItems.value.find(m => m.name.trim().toLowerCase() === name.toLowerCase());
                if (match) {
                    payload.item_id = match.id;
                } else {
                    // Tidak ada di master: create_item=true agar backend auto-create via ItemMasterService
                    payload.create_item = true;
                }
            }
        } else if (field === 'quantity') {
            const qty = Number(value);
            if (!Number.isFinite(qty) || qty <= 0) { cancelInlineItemEdit(); return; }
            payload.quantity = qty;
        } else if (field === 'unit_id') {
            const unitId = Number(value);
            if (!Number.isFinite(unitId) || unitId <= 0) { cancelInlineItemEdit(); return; }
            payload.unit_id = unitId;
        } else if (field === 'availability') {
            if (!['ready', 'indent'].includes(String(value))) { cancelInlineItemEdit(); return; }
            payload.availability = String(value);
        } else if (field === 'lead_time') {
            payload.lead_time = String(value).trim() || null;
        }
        inlineItemSaving.value = true;
        try {
            const result = await jsonRequest(
                'PATCH',
                route('requests.items.update', [request.id, item.id]),
                payload,
            );
            if (Object.hasOwn(payload, 'name_raw')) {
                item.name_raw = payload.name_raw;
                if (result.created_item) {
                    // Backend membuat master baru → tambahkan ke cache (jika belum ada) dan tautkan hanya baris ini
                    const newItem = result.created_item;
                    const cacheIdx = masterItems.value.findIndex(m => Number(m.id) === Number(newItem.id));
                    if (cacheIdx === -1) {
                        masterItems.value.push(newItem);
                    } else {
                        masterItems.value[cacheIdx] = { ...masterItems.value[cacheIdx], ...newItem };
                    }
                    item.item = newItem;
                    item.item_id = newItem.id;
                } else if (result.item) {
                    // Backend memakai master yang sudah ada → tautkan hanya baris ini, jangan mutasi objek master
                    const fresh = result.item;
                    item.item = fresh;
                    item.item_id = fresh.id;
                } else if (payload.item_id) {
                    const master = masterItems.value.find(m => Number(m.id) === Number(payload.item_id)) || item.item;
                    if (master) {
                        item.item = { ...master };
                    } else {
                        item.item = payload.name_raw ? { ...(item.item || {}), id: payload.item_id, name: payload.name_raw } : item.item;
                    }
                } else {
                    item.item = null;
                    item.item_id = null;
                }
            }
            if (Object.hasOwn(payload, 'quantity')) item.quantity = payload.quantity;
            if (Object.hasOwn(payload, 'unit_id')) {
                item.unit_id = payload.unit_id;
                item.unit = units.value.find(u => Number(u.id) === Number(payload.unit_id)) || item.unit;
            }
            if (Object.hasOwn(payload, 'availability')) item.availability = payload.availability;
            if (Object.hasOwn(payload, 'lead_time')) item.lead_time = payload.lead_time;
            applyVersion(request, result.version);
            versionErrors.value.item = '';
            cancelInlineItemEdit();
        } catch (error) {
            versionErrors.value.item = error.message || 'Gagal menyimpan perubahan.';
            if (error.isVersionConflict) {
                refreshRow(request.id).then(() => {
                    setTimeout(() => {
                        versionErrors.value.item = 'Data sudah disinkronkan ulang. Silakan coba simpan kembali.';
                    }, 800);
                });
            }
        } finally {
            inlineItemSaving.value = false;
        }
};

const inlineItemKeydown = (event, request, item) => {
    if (event.key === 'Enter') { event.preventDefault(); saveInlineItemEdit(request, item); }
    if (event.key === 'Escape') { event.preventDefault(); cancelInlineItemEdit(); }
};

const toggleItemExpand = (item) => {
    if (inlineItemEdit.value) cancelInlineItemEdit();
    expandedItemId.value = expandedItemId.value === item.id ? null : item.id;
};

/* ---------- header ---------- */
const customerVessels = computed(() => {
    if (!editingRequest.value?.customer_id) return [];
    return vessels.value.filter((vessel) => Number(vessel.customer_id) === Number(editingRequest.value.customer_id));
});

const openHeaderEdit = (request) => {
    ensureMasterData();
    editingRequest.value = {
        customer_id: request.customer_id,
        company_id: request.company_id,
        vessel_id: request.vessel_id,
        vessel_name_custom: request.vessel_name_custom || '',
        pic_id: request.pic_id,
        request_date: request.request_date ? String(request.request_date).slice(0, 10) : '',
        notes: request.notes || '',
        markup_pct: request.markup_pct ?? detailFor(request)?.markup_pct ?? '',
        version: versionOf(request),
    };
    versionErrors.value = {};
};

const saveHeader = (request) => {
    if (!editingRequest.value) return;
    router.patch(route('requests.header.update', request), editingRequest.value, {
        preserveScroll: true,
        onSuccess: () => {
            editingRequest.value = null;
            refreshRow(request.id);
        },
        onError: (e) => {
            const flat = Object.values(e || {}).flat().filter(Boolean);
            const conflict = flat.some((m) => String(m).includes('diperbarui pengguna lain'));
            if (conflict) {
                versionErrors.value.header = 'Data request baru saja berubah. Sedang menyinkronkan data terbaru; silakan coba simpan kembali.';
                refreshRow(request.id).then(() => {
                    // Segarkan versi pada form agar percobaan berikutnya memakai versi terbaru.
                    if (editingRequest.value) editingRequest.value.version = versionOf(request);
                });
            } else {
                versionErrors.value.header = e.version;
            }
        },
    });
};

/* ---------- items ---------- */
const openItemEdit = (request, item) => {
    editingItem.value = {
        requestId: request.id,
        id: item.id || null,
        item_id: item.item_id || '',
        name_raw: item.name_raw || item.name || '',
        spec: item.spec || '',
        quantity: item.quantity ?? 1,
        sub_line: item.sub_line || '',
        line_no: item.line_no || '',
        unit_id: item.unit_id || item.item?.unit_id || '',
        availability: item.availability || 'ready',
        lead_time: leadTimeAmount(item.lead_time ?? null, item.lead_time_unit || 'hari'),
        lead_time_unit: ['hari', 'minggu', 'bulan'].includes(item.lead_time_unit) ? item.lead_time_unit : 'hari',
        notes: item.notes || '',
        needs_review: !!item.needs_review,
        version: versionOf(request),
    };
    versionErrors.value = {};
};

const saveItem = () => {
    if (!editingItem.value) return;
    const { requestId, id, ...rest } = editingItem.value;
    const payload = {
        ...rest,
        line_no: rest.line_no === '' || rest.line_no === null || rest.line_no === undefined ? null : Number(rest.line_no),
        name_raw: typeof rest.name_raw === 'string' ? rest.name_raw.trim() : rest.name_raw,
        spec: typeof rest.spec === 'string' ? rest.spec.trim() : rest.spec,
        notes: typeof rest.notes === 'string' ? rest.notes.trim() : rest.notes,
    };
    if (String(payload.availability).toLowerCase() !== 'indent') {
        payload.lead_time = null;
        payload.lead_time_unit = 'hari';
    } else {
        const amount = payload.lead_time;
        payload.lead_time = amount === null || amount === '' || amount === undefined ? null : leadTimeToDays(amount, payload.lead_time_unit);
        payload.lead_time_unit = ['hari', 'minggu', 'bulan'].includes(payload.lead_time_unit) ? payload.lead_time_unit : 'hari';
    }
    // Auto-create master item bila nama diisi manual dan belum tertaut item master
    if (!payload.item_id && payload.name_raw) {
        const match = masterItems.value.find(m => m.name.trim().toLowerCase() === String(payload.name_raw).toLowerCase());
        if (match) {
            payload.item_id = match.id;
        } else {
            payload.create_item = true;
        }
    }
    const opts = {
        preserveScroll: true,
        onSuccess: () => { editingItem.value = null; refreshRow(requestId); },
        onError: (errors) => {
            const messages = Object.values(errors || {}).flat().filter(Boolean);
            versionErrors.value.item = messages.join(' ') || 'Gagal menyimpan perubahan.';
        },
    };
    if (id) {
        router.patch(route('requests.items.update', [requestId, id]), payload, opts);
    } else {
        router.post(route('requests.items.store', requestId), payload, opts);
    }
};

const splittingItemId = ref(null);
const splitItem = async (request, item) => {
    if (splittingItemId.value) return;
    splittingItemId.value = item.id;
    try {
        const res = await jsonRequest('POST', route('requests.items.split', [request.id, item.id]), {
            version: versionOf(request),
        });
        applyVersion(request, res.version);
        await refreshRow(request.id);
    } catch (error) {
        versionErrors.value.item = error.message || 'Gagal memecah sub-item.';
        if (error.isVersionConflict) refreshRow(request.id);
    } finally {
        splittingItemId.value = null;
    }
};

const unsplittingItemId = ref(null);
const unsplitItem = async (request, item) => {
    const lineNo = item.line_no;
    if (!window.confirm(`Reset semua sub-item nomor ${lineNo} menjadi satu item ${lineNo}? Jika hanya satu sub-item yang memiliki harga, item itu akan dipertahankan. Sub-item lainnya akan dihapus.`)) return;
    if (unsplittingItemId.value) return;
    unsplittingItemId.value = item.id;
    try {
        const res = await jsonRequest('POST', route('requests.items.unsplit', [request.id, item.id]), {
            version: versionOf(request),
        });
        applyVersion(request, res.version);
        await refreshRow(request.id);
    } catch (error) {
        versionErrors.value.item = error.message || 'Gagal mereset sub-nomor.';
        if (error.isVersionConflict) refreshRow(request.id);
    } finally {
        unsplittingItemId.value = null;
    }
};

const confirmDeleteItem = (request, item) => {
    deletingItem.value = { requestId: request.id, itemId: item.id, version: versionOf(request) };
    deleteReason.value = '';
    showDeleteModal.value = true;
};

const deleteItem = () => {
    if (!deletingItem.value) return;
    const { requestId, itemId, version } = deletingItem.value;
    router.delete(route('requests.items.destroy', [requestId, itemId]), {
        data: { version, reason: deleteReason.value },
        preserveScroll: true,
        onSuccess: () => {
            showDeleteModal.value = false;
            deletingItem.value = null;
            deleteReason.value = '';
            refreshRow(requestId);
        },
        onError: (e) => { versionErrors.value.item = e.version; showDeleteModal.value = false; },
    });
};

/* ---------- status ---------- */
const transitions = {
    extracting: ['cancel'],
    needs_review: ['price', 'cancel'],
    in_pricing: ['submit', 'cancel'],
    submitted: ['approve', 'return', 'cancel'],
    returned: ['price', 'cancel'],
    approved: ['send', 'cancel'],
    sent: ['complete', 'cancel'],
    cancelled: ['uncancel'],
    complete: [],
};

const actionLabels = {
    price: 'Mulai Pricing',
    submit: 'Ajukan Approval',
    approve: 'Setujui Harga',
    return: 'Tolak Harga',
    send: 'Kirim',
    complete: 'Selesai',
    cancel: 'Batalkan',
    unapprove: 'Tolak Setuju (Kembali ke Input Harga)',
    uncancel: 'Kembalikan dari Dibatalkan',
};

const canTransition = (request, action) => {
    if (isAdminProcurement.value) {
        return ['price', 'return', 'unapprove', 'uncancel'].includes(action);
    }
    const fromServer = request.available_actions;
    if (fromServer && fromServer.length) return fromServer.includes(action);
    return (transitions[request.extraction_status] || []).includes(action);
};

const actionVariant = (action) => {
    if (['approve', 'send', 'complete', 'uncancel'].includes(action)) return 'primary';
    if (['return', 'cancel', 'unapprove'].includes(action)) return 'danger';
    return 'secondary';
};

const openStatusModal = (request, action) => {
    pendingTransition.value = { request, action };
    statusReason.value = '';
    versionErrors.value = {};
    showStatusModal.value = true;
};

const needsReason = (action) => ['return', 'cancel', 'unapprove', 'uncancel'].includes(action);

const executeTransition = () => {
    if (!pendingTransition.value || processingTransition.value) return;
    const { request, action } = pendingTransition.value;

    // 'return', 'unapprove', dan 'cancel' wajib alasan (validasi sama dengan RequestStatusService).
    if (needsReason(action) && statusReason.value.trim() === '') {
        versionErrors.value.transition = action === 'cancel'
            ? 'Alasan pembatalan wajib diisi.'
            : (action === 'unapprove'
                ? 'Alasan pembatalan persetujuan wajib diisi.'
                : 'Alasan penolakan harga wajib diisi.');
        return;
    }

    versionErrors.value.transition = '';
    processingTransition.value = true;

    router.post(route('requests.transition', request), {
        action,
        reason: statusReason.value,
        version: versionOf(request),
    }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            // Versi baru sudah ada di props hasil kunjungan Inertia; buang cache lama
            // lalu muat detail agar panel mengikuti status terbaru.
            showStatusModal.value = false;
            pendingTransition.value = null;
            statusReason.value = '';
            resetVersionCache(request.id);
            refreshRow(request.id);
        },
        onError: (e) => {
            // Tangani error konflik versi dengan ramah: auto-refresh baris dan
            // beri pesan jelas agar pengguna tidak bingung.
            const msg = e.version || e.reason || e.status || 'Transisi status gagal diproses.';
            versionErrors.value.transition = msg;

            if (String(msg).includes('diperbarui pengguna lain')) {
                // Sinkronkan ulang otomatis dari server.
                refreshRow(request.id).then(() => {
                    setTimeout(() => {
                        versionErrors.value.transition = 'Data sudah disinkronkan ulang. Silakan coba kembali.';
                    }, 800);
                });
            }
        },
        onFinish: () => { processingTransition.value = false; },
    });
};

/* ---------- remark columns ---------- */
const openAddRemarkColumn = (request) => {
    pendingRemarkRequest.value = request;
    remarkColumnForm.value = { label: '', print_on_quotation: true };
    versionErrors.value.remarkColumn = '';
    showRemarkColumnModal.value = true;
};

const insertRemarkColumnLocal = (request, column) => {
    const detail = requestDetails.value[request.id];
    if (!detail) return;
    detail.remark_columns = [...(detail.remark_columns || []), column];
};

const addRemarkRow = async (request) => {
    setRemarkErr(request, '');
    try {
        const data = await jsonRequest('POST', route('requests.remark-columns.store', request.id), {
            label: 'Remark / Deskripsi',
            print_on_quotation: true,
            version: versionOf(request),
        });
        applyVersion(request, data.version);
        if (data.column) insertRemarkColumnLocal(request, data.column);
    } catch (e) {
        setRemarkErr(request, e.message);
    }
};

const submitRemarkColumn = async () => {
    if (!pendingRemarkRequest.value || !remarkColumnForm.value.label.trim()) return;
    const target = pendingRemarkRequest.value;
    setRemarkErr(target, '');
    try {
        const data = await jsonRequest('POST', route('requests.remark-columns.store', target.id), {
            label: remarkColumnForm.value.label.trim(),
            print_on_quotation: remarkColumnForm.value.print_on_quotation,
            version: versionOf(target),
        });
        applyVersion(target, data.version);
        if (data.column) insertRemarkColumnLocal(target, data.column);
        showRemarkColumnModal.value = false;
        remarkColumnForm.value = { label: '', print_on_quotation: true };
        pendingRemarkRequest.value = null;
    } catch (e) {
        versionErrors.value.remarkColumn = e.message;
        setRemarkErr(target, e.message);
        if (e.isVersionConflict) {
            await refreshRow(target.id);
            versionErrors.value.remarkColumn = 'Data sudah disinkronkan ulang. Silakan periksa kembali lalu coba simpan.';
            setRemarkErr(target, versionErrors.value.remarkColumn);
        }
    }
};

const pendingToggles = ref({});
const togglePrintOnQuotation = async (request, item, column) => {
    const remark = (item.remarks || []).find(r => String(r.column_id) === String(column.id));
    const key = `item-${item.id}-column-${column.id}`;
    if (pendingToggles.value[key]) return;
    const prevVal = remark?.print_on_quotation ?? true;
    const nextVal = !prevVal;
    if (remark) remark.print_on_quotation = nextVal;
    else item.remarks = [...(item.remarks || []), { id: null, column_id: column.id, value: '', print_on_quotation: nextVal }];
    pendingToggles.value[key] = true;
    setRemarkErr(request, '');
    try {
        const data = await jsonRequest('POST', route('requests.items.remarks.update', [request.id, item.id]), {
            column_id: column.id,
            print_on_quotation: nextVal,
        });
        const saved = (item.remarks || []).find(r => String(r.column_id) === String(data.column_id));
        if (saved) Object.assign(saved, data);
    } catch (e) {
        if (remark) remark.print_on_quotation = prevVal;
        else item.remarks = (item.remarks || []).filter(r => String(r.column_id) !== String(column.id));
        setRemarkErr(request, e.message);
    } finally {
        pendingToggles.value[key] = false;
    }
};

const confirmDeleteRemarkColumn = (request, column) => {
    deletingColumn.value = { request, column };
    showDeleteColumnModal.value = true;
};

const deleteRemarkColumn = async () => {
    if (!deletingColumn.value) return;
    const { request, column } = deletingColumn.value;
    setRemarkErr(request, '');
    try {
        const data = await jsonRequest('DELETE', route('requests.remark-columns.destroy', [request.id, column.id]), {
            version: versionOf(request),
        });
        applyVersion(request, data.version);

        const detail = requestDetails.value[request.id];
        if (detail) {
            detail.remark_columns = (detail.remark_columns || []).filter(c => String(c.id) !== String(column.id));
            (detail.items || []).forEach((it) => {
                if (Array.isArray(it.remarks)) {
                    it.remarks = it.remarks.filter(r => String(r.column_id) !== String(column.id));
                }
            });
        }
        Object.keys(remarkDrafts.value).forEach((k) => {
            if (k.endsWith(`:${column.id}`)) delete remarkDrafts.value[k];
        });

        showDeleteColumnModal.value = false;
        deletingColumn.value = null;
    } catch (e) {
        showDeleteColumnModal.value = false;
        setRemarkErr(request, e.message);
    }
};

// Simpan remark: debounce 450 ms, tanpa reload halaman. Urutan dijaga per sel
// (item:kolom) supaya respons lama tidak menimpa hasil ketikan terbaru.
const persistRemark = async (request, item, column) => {
    if (!request?.id || !item?.id) return;
    const key = remarkKey(item, column);
    const value = remarkDrafts.value[key] ?? '';
    const stored = (item.remarks || []).find(r => String(r.column_id) === String(column?.id ?? 0));
    if ((stored ? (stored.value ?? '') : '') === value) {
        delete remarkDrafts.value[key];
        return;
    }

    const queue = remarkSaveQueues.get(key) || [];
    if (queue.length) {
        // Sudah ada pengiriman berjalan untuk sel ini; jalankan setelah selesai.
        remarkSaveQueues.set(key, [...queue, () => persistRemark(request, item, column)]);
        return;
    }
    remarkSaveQueues.set(key, []);

    const seq = (remarkSaveSeqs[key] = (remarkSaveSeqs[key] || 0) + 1);
    try {
        const data = await jsonRequest('POST', route('requests.items.remarks.update', [request.id, item.id]), {
            column_id: column?.id ?? null,
            value,
        });
        if (remarkSaveSeqs[key] !== seq) return;
        if (!Array.isArray(item.remarks)) item.remarks = [];
        const idx = item.remarks.findIndex(r => String(r.column_id) === String(data.column_id));
        if (idx >= 0) item.remarks[idx].value = data.value;
        else item.remarks.push({ id: null, column_id: data.column_id, value: data.value });
        if (remarkDrafts.value[key] === value && remarkFocusedKey.value !== key) delete remarkDrafts.value[key];
        setRemarkErr(request, '');
    } catch (e) {
        if (remarkSaveSeqs[key] !== seq) return;
        // Teks tetap di layar (draft dipertahankan) supaya ketikan tidak hilang.
        setRemarkErr(request, e.message);
    } finally {
        const pending = remarkSaveQueues.get(key) || [];
        remarkSaveQueues.delete(key);
        pending.forEach((cb) => cb());
    }
};

const remarkSaveSeqs = {};

const saveRemarkValue = (request, item, column, value) => {
    if (!item?.id) return;
    const key = remarkKey(item, column);
    remarkDrafts.value[key] = value;
    clearTimeout(remarkSaveTimers.get(key));
    remarkSaveTimers.set(key, setTimeout(() => {
        remarkSaveTimers.delete(key);
        persistRemark(request, item, column);
    }, 450));
};

const flushRemarkValue = (request, item, column) => {
    if (!item?.id) return;
    const key = remarkKey(item, column);
    if (remarkSaveTimers.has(key)) {
        clearTimeout(remarkSaveTimers.get(key));
        remarkSaveTimers.delete(key);
    }
    if (key in remarkDrafts.value) persistRemark(request, item, column);
};

/** Tandai sel remark aktif; draft tetap dipakai sebagai sumber tampilan. */
const focusRemarkValue = (item, column) => {
    remarkFocusedKey.value = remarkKey(item, column);
};

/** Lepas fokus lalu simpan sisa ketikan; draft baru dihapus setelah tersimpan. */
const blurRemarkValue = (request, item, column) => {
    if (remarkFocusedKey.value === remarkKey(item, column)) {
        remarkFocusedKey.value = '';
    }
    flushRemarkValue(request, item, column);
};

/* ---------- price options ---------- */
const defaultTaxId = () => {
    const zero = (props.taxRates || []).find(t => Number(t.rate) === 0);
    return zero ? zero.id : ((props.taxRates || [])[0]?.id ?? '');
};

const priceSuggestions = ref([]);
const priceSuggestionsLoading = ref(false);
const priceSuggestionsSearchQuery = ref('');

const loadPriceSuggestions = async (request, item) => {
    priceSuggestions.value = [];
    priceSuggestionsSearchQuery.value = '';
    const nameRaw = String(item.item?.name || item.name_raw || '').trim();
    priceSuggestionsLoading.value = true;
    try {
        const url = route('requests.price-suggestions', {
            item_id: item.item_id || '',
            name_raw: nameRaw,
            exclude_request_id: request.id,
            current_pic_id: request.pic_id || '',
            q: priceSuggestionsSearchQuery.value,
            limit: 9,
        });
        const res = await fetch(url, {
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        if (!res.ok) return;
        const json = await res.json();
        priceSuggestions.value = Array.isArray(json.data) ? json.data : [];
    } catch (_) {
        priceSuggestions.value = [];
    } finally {
        priceSuggestionsLoading.value = false;
    }
};

const searchPriceSuggestions = debounce(async (request, item) => {
    priceSuggestionsLoading.value = true;
    try {
        const nameRaw = String(item.item?.name || item.name_raw || '').trim();
        const url = route('requests.price-suggestions', {
            item_id: item.item_id || '',
            name_raw: nameRaw,
            exclude_request_id: request.id,
            current_pic_id: request.pic_id || '',
            q: priceSuggestionsSearchQuery.value,
            limit: 9,
        });
        const res = await fetch(url, {
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        if (!res.ok) return;
        const json = await res.json();
        priceSuggestions.value = Array.isArray(json.data) ? json.data : [];
    } catch (_) {
        priceSuggestions.value = [];
    } finally {
        priceSuggestionsLoading.value = false;
    }
}, 400);

watch(priceSuggestionsSearchQuery, () => {
    if (pendingPriceOptionItem.value) {
        searchPriceSuggestions(pendingPriceOptionItem.value.request, pendingPriceOptionItem.value.item);
    }
});

const applyPriceSuggestion = (s) => {
    priceOptionForm.value.kind = s.kind || 'vendor';
    priceOptionForm.value.vendor_id = s.vendor_id || null;
    priceOptionForm.value.label = s.vendor_name || s.label || '';
    priceOptionForm.value.brand = s.brand || '';
    priceOptionForm.value.cost_price = s.currency_code && s.currency_code !== 'IDR'
        ? (s.foreign_price ?? s.cost_price ?? '')
        : (s.cost_price ?? '');
    priceOptionForm.value.currency_code = s.currency_code || 'IDR';
    priceOptionForm.value.exchange_rate = s.exchange_rate ?? 1;
    priceOptionForm.value.price_includes_tax = Boolean(s.price_includes_tax);
    priceOptionForm.value.tax_rate_id = s.tax_rate_id || defaultTaxId();
    priceOptionForm.value.discount_pct = s.discount_pct ?? 0;
    priceOptionForm.value.availability = s.availability || 'ready';
    priceOptionForm.value.lead_time_unit = s.availability === 'indent' && ['hari', 'minggu', 'bulan'].includes(s.lead_time_unit) ? s.lead_time_unit : 'hari';
    priceOptionForm.value.lead_time_days = s.availability === 'indent' && s.lead_time_days !== null && s.lead_time_days !== undefined
        ? leadTimeAmount(s.lead_time_days, priceOptionForm.value.lead_time_unit)
        : null;
};

const openAddPriceOption = (request, item) => {
    pendingPriceOptionItem.value = { request, item };
    priceOptionForm.value = {
        kind: 'vendor',
        label: '',
        vendor_id: '',
        brand: '',
        availability: 'ready',
        lead_time_days: null,
        lead_time_unit: 'hari',
        cost_price: '',
        currency_code: 'IDR',
        exchange_rate: 1,
        price_includes_tax: false,
        tax_rate_id: defaultTaxId(),
        discount_pct: 0,
        is_selected: false,
        note: '',
        attachment: null,
    };
    versionErrors.value.priceOption = '';
    showPriceOptionModal.value = true;
    loadPriceSuggestions(request, item);
};

const onVendorSelect = (vendorId) => {
    priceOptionForm.value.vendor_id = vendorId;
    if (vendorId) {
        const found = vendors.value.find(v => String(v.id) === String(vendorId));
        if (found && !priceOptionForm.value.label) {
            priceOptionForm.value.label = found.name;
        }
    }
};

const MAX_PRICE_OPTION_FILE_BYTES = 20 * 1024 * 1024;
const ALLOWED_PRICE_OPTION_EXTS = ['pdf', 'xls', 'xlsx', 'jpg', 'jpeg'];

const validatePriceOptionFile = (file) => {
    if (!file) return null;
    const ext = (file.name.split('.').pop() || '').toLowerCase();
    if (!ALLOWED_PRICE_OPTION_EXTS.includes(ext)) {
        return 'Format file harus PDF, Excel (.xls/.xlsx), atau gambar JPG/JPEG.';
    }
    if (file.size > MAX_PRICE_OPTION_FILE_BYTES) {
        return 'Ukuran file maksimal 20 MB.';
    }
    return null;
};

const onPriceOptionModalFileChange = (e) => {
    const file = e.target?.files?.[0] || null;
    if (!file) {
        priceOptionForm.value.attachment = null;
        return;
    }
    const err = validatePriceOptionFile(file);
    if (err) {
        versionErrors.value.priceOption = err;
        e.target.value = '';
        priceOptionForm.value.attachment = null;
        return;
    }
    versionErrors.value.priceOption = '';
    priceOptionForm.value.attachment = file;
};

const uploadPriceOptionAttachment = async (requestId, optionId, file) => {
    const fd = new FormData();
    fd.append('file', file);
    const res = await fetch(route('requests.price-options.attachments.store', [requestId, optionId]), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': getXsrfToken(),
        },
        body: fd,
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        const errors = Object.values(data?.errors || {}).flat().filter(Boolean);
        throw new Error(data?.message || errors[0] || 'Gagal mengunggah lampiran.');
    }
    return data.attachment;
};

const uploadInlinePriceOptionAttachment = async (req, opt, e) => {
    const file = e.target?.files?.[0];
    if (!file) return;
    const err = validatePriceOptionFile(file);
    if (err) {
        setPriceErr(req, err);
        e.target.value = '';
        return;
    }
    setPriceBusy(req, true);
    setPriceErr(req, '');
    try {
        await uploadPriceOptionAttachment(req.id, opt.id, file);
        await refreshDetail(req.id, { silent: true });
    } catch (errUpload) {
        setPriceErr(req, errUpload.message || 'Gagal mengunggah lampiran.');
    } finally {
        setPriceBusy(req, false);
        e.target.value = '';
    }
};

const deletePriceOptionAttachment = async (req, opt, att) => {
    if (isPriceBusy(req)) return;
    setPriceBusy(req, true);
    setPriceErr(req, '');
    try {
        await jsonRequest('DELETE', att.delete_url || route('requests.price-options.attachments.destroy', [req.id, opt.id, att.id]));
        await refreshDetail(req.id, { silent: true });
    } catch (errDel) {
        setPriceErr(req, errDel.message || 'Gagal menghapus lampiran.');
    } finally {
        setPriceBusy(req, false);
    }
};

const submitPriceOption = async () => {
    if (!pendingPriceOptionItem.value) return;
    const form = priceOptionForm.value;
    if (!form.label.trim() || form.cost_price === '' || !Number.isFinite(Number(form.cost_price)) || Number(form.cost_price) < 0) {
        versionErrors.value.priceOption = 'Nama sumber dan harga pokok wajib diisi angka valid.';
        return;
    }
    const target = pendingPriceOptionItem.value.request;
    if (isPriceBusy(target)) return;
    const item = pendingPriceOptionItem.value.item;
    const requestId = target.id;
    setPriceBusy(target, true);
    versionErrors.value.priceOption = '';
    setPriceErr(target, '');
    try {
        const idrPrice = toIdrAmount(form.cost_price, form.currency_code, form.exchange_rate);
        const data = await jsonRequest('POST', route('requests.items.price-options.store', [requestId, item.id]), {
            kind: form.kind,
            label: form.label.trim(),
            vendor_id: form.vendor_id ? Number(form.vendor_id) : null,
            brand: form.brand.trim() || null,
            availability: form.availability || 'ready',
            lead_time_days: form.availability === 'indent' && form.lead_time_days !== null && form.lead_time_days !== ''
                ? leadTimeToDays(form.lead_time_days, form.lead_time_unit)
                : null,
            lead_time_unit: form.availability === 'indent' ? (form.lead_time_unit || 'hari') : 'hari',
            cost_price: idrPrice,
            currency_code: form.currency_code || 'IDR',
            exchange_rate: form.exchange_rate || 1,
            foreign_price: isForeignCurrency(form.currency_code) ? parseFloat(form.cost_price) : null,
            price_includes_tax: Boolean(form.price_includes_tax),
            tax_rate_id: form.tax_rate_id ? Number(form.tax_rate_id) : null,
            discount_pct: form.discount_pct !== '' && form.discount_pct !== null && form.discount_pct !== undefined ? Math.min(100, Math.max(0, parseFloat(form.discount_pct) || 0)) : 0,
            is_selected: Boolean(form.is_selected),
            note: form.note.trim() || null,
            version: versionOf(target),
        });
        applyVersion(target, data.version);
        if (data.option?.vendor) {
            syncVendorMaster(data.option.vendor);
        }
        if (form.attachment && data.option?.id) {
            try {
                await uploadPriceOptionAttachment(requestId, data.option.id, form.attachment);
            } catch (uploadErr) {
                setPriceErr(target, `Opsi harga tersimpan, namun lampiran gagal diunggah: ${uploadErr.message}`);
            }
        }
        showPriceOptionModal.value = false;
        pendingPriceOptionItem.value = null;
        await refreshDetail(requestId, { silent: true });
    } catch (e) {
        versionErrors.value.priceOption = e.message;
        setPriceErr(target, e.message);
        if (e.isVersionConflict) {
            await refreshRow(requestId);
            versionErrors.value.priceOption = 'Data sudah disinkronkan ulang. Silakan periksa kembali lalu coba simpan.';
            setPriceErr(target, versionErrors.value.priceOption);
        }
    } finally {
        setPriceBusy(target, false);
    }
};

const selectPriceOption = async (request, option) => {
    if (isPriceBusy(request)) return;
    setPriceBusy(request, true);
    setPriceErr(request, '');
    // Update opsi dan baris item dari objek detail yang sama sebelum request selesai.
    const item = detailFor(request).items?.find(i =>
        String(i.id) === String(option.request_item_id)
        || priceOptionsOf(i).some(o => String(o.id) === String(option.id))
    );
    const list = item ? priceOptionsOf(item) : [];
    const prev = list.map(o => ({ id: o.id, is_selected: o.is_selected }));
    list.forEach(o => { o.is_selected = String(o.id) === String(option.id); });
    if (item) {
        item.price_options = list;
        item.priceOptions = list;
    }
    try {
        const data = await jsonRequest('PATCH', route('requests.price-options.select', [request.id, option.id]), {
            version: versionOf(request),
        });
        applyVersion(request, data.version);
        await refreshDetail(request.id, { silent: true });
    } catch (e) {
        (list || []).forEach(o => {
            const p = prev.find(x => String(x.id) === String(o.id));
            if (p) o.is_selected = p.is_selected;
        });
        setPriceErr(request, e.message);
    } finally {
        setPriceBusy(request, false);
    }
};

const editingBreakdown = computed(() => {
    const tax = (props.taxRates || []).find(t => String(t.id) === String(editingPriceOptionForm.value.tax_rate_id)) || null;
    const idrPrice = toIdrAmount(editingPriceOptionForm.value.cost_price, editingPriceOptionForm.value.currency_code, editingPriceOptionForm.value.exchange_rate);
    return priceBreakdown(idrPrice, tax, !!editingPriceOptionForm.value.price_includes_tax, editingPriceOptionForm.value.discount_pct);
});

const startInlinePriceOptionEdit = (request, opt) => {
    if (!request?.can?.update || isPriceBusy(request)) return;
    setPriceErr(request, '');
    editingPriceOptionId.value = opt.id;
    editingPriceOptionForm.value = {
        kind: opt.kind || 'vendor',
        label: opt.label || opt.vendor?.name || '',
        vendor_id: opt.vendor_id || null,
        brand: opt.brand || '',
        availability: opt.availability || 'ready',
        lead_time_days: opt.availability === 'indent' ? leadTimeAmount(opt.lead_time_days ?? null, opt.lead_time_unit || 'hari') : null,
        lead_time_unit: ['hari', 'minggu', 'bulan'].includes(opt.lead_time_unit) ? opt.lead_time_unit : 'hari',
        cost_price: opt.currency_code && opt.currency_code !== 'IDR'
            ? (opt.foreign_price ?? opt.cost_price ?? '')
            : (opt.cost_price ?? ''),
        currency_code: opt.currency_code || 'IDR',
        exchange_rate: opt.exchange_rate ?? 1,
        price_includes_tax: Boolean(opt.price_includes_tax),
        tax_rate_id: opt.tax_rate_id || null,
        discount_pct: opt.discount_pct ?? 0,
        note: opt.note || '',
    };
};

const cancelInlinePriceOptionEdit = () => {
    editingPriceOptionId.value = null;
};

const saveInlinePriceOptionEdit = async (request, opt) => {
    if (isPriceBusy(request)) return;
    const form = editingPriceOptionForm.value;
    const label = String(form.label ?? '').trim();
    const cost = form.cost_price;
    if (!label || cost === '' || !Number.isFinite(Number(cost)) || Number(cost) < 0) {
        setPriceErr(request, 'Nama sumber dan harga pokok wajib diisi angka valid.');
        return;
    }

    setPriceBusy(request, true);
    setPriceErr(request, '');
    try {
        const idrPrice = toIdrAmount(form.cost_price, form.currency_code, form.exchange_rate);
        const data = await jsonRequest('PATCH', route('requests.price-options.update', [request.id, opt.id]), {
            kind: form.kind || 'vendor',
            label,
            vendor_id: (form.kind || 'vendor') === 'vendor' ? (form.vendor_id ? Number(form.vendor_id) : null) : null,
            brand: String(form.brand ?? '').trim() || null,
            availability: form.availability || 'ready',
            lead_time_days: form.availability === 'indent' && form.lead_time_days !== null && form.lead_time_days !== ''
                ? leadTimeToDays(form.lead_time_days, form.lead_time_unit)
                : null,
            lead_time_unit: form.availability === 'indent' ? (form.lead_time_unit || 'hari') : 'hari',
            cost_price: idrPrice,
            currency_code: form.currency_code || 'IDR',
            exchange_rate: form.exchange_rate || 1,
            foreign_price: isForeignCurrency(form.currency_code) ? parseFloat(form.cost_price) : null,
            price_includes_tax: Boolean(form.price_includes_tax),
            tax_rate_id: form.tax_rate_id ? Number(form.tax_rate_id) : null,
            discount_pct: form.discount_pct !== '' && form.discount_pct !== null && form.discount_pct !== undefined ? Math.min(100, Math.max(0, parseFloat(form.discount_pct) || 0)) : 0,
            note: String(form.note ?? '').trim() || null,
            version: versionOf(request),
        });
        applyVersion(request, data.version);
        if (data.option?.vendor) {
            syncVendorMaster(data.option.vendor);
        }
        editingPriceOptionId.value = null;
        await refreshDetail(request.id, { silent: true });
    } catch (e) {
        setPriceErr(request, e.message);
        if (e.isVersionConflict) {
            await refreshRow(request.id);
            setPriceErr(request, 'Data sudah disinkronkan ulang. Silakan periksa kembali lalu coba simpan.');
        }
    } finally {
        setPriceBusy(request, false);
    }
};

const confirmDeletePriceOption = (request, item, option) => {
    deletingPriceOptionData.value = { request, item, option };
    showDeletePriceOptionModal.value = true;
};

const deletePriceOption = async () => {
    if (!deletingPriceOptionData.value) return;
    const { request, option } = deletingPriceOptionData.value;
    if (isPriceBusy(request)) return;
    setPriceBusy(request, true);
    setPriceErr(request, '');
    try {
        const data = await jsonRequest('DELETE', route('requests.price-options.destroy', [request.id, option.id]), {
            version: versionOf(request),
        });
        applyVersion(request, data.version);
        showDeletePriceOptionModal.value = false;
        deletingPriceOptionData.value = null;
        await refreshDetail(request.id, { silent: true });
    } catch (e) {
        showDeletePriceOptionModal.value = false;
        setPriceErr(request, e.message);
    } finally {
        setPriceBusy(request, false);
    }
};

/* ---------- hapus request (super-admin) ---------- */
const showDeleteRequestModal = ref(false);
const deletingRequest = ref(null);
const deleteRequestReason = ref('');
const confirmDeleteRequest = (request) => {
    deletingRequest.value = request;
    deleteRequestReason.value = '';
    versionErrors.value.deleteRequest = '';
    showDeleteRequestModal.value = true;
};
const executeDeleteRequest = () => {
    if (!deletingRequest.value) return;
    router.delete(route('requests.destroy', deletingRequest.value.id), {
        data: { reason: deleteRequestReason.value },
        preserveScroll: true,
        onSuccess: () => {
            showDeleteRequestModal.value = false;
            deletingRequest.value = null;
            // request dihapus, reload daftar tanpa cache detail (baris hilang).
            router.reload({ only: ['items', 'counts'], preserveState: true, preserveScroll: true });
        },
        onError: (e) => {
            versionErrors.value.deleteRequest = e.reason || 'Gagal menghapus request.';
        },
    });
};

const priceOptionsOf = (item) => item.price_options || item.priceOptions || [];

/* ---------- pajak ---------- */
const taxOptions = computed(() => (props.taxRates || []).map(t => ({
    value: t.id,
    label: `${t.name} (${(Number(t.rate) * 100).toFixed(Number(t.rate) * 100 % 1 === 0 ? 0 : 1)}%)`,
})));

const taxOf = (option) => {
    if (!option) return null;
    if (option.tax) return option.tax;
    const id = option.tax_rate_id;
    if (!id) return null;
    return (props.taxRates || []).find(t => String(t.id) === String(id)) || null;
};

/** Pecah harga jadi DPP, pajak, total. price_includes_tax = harga sudah termasuk pajak. */
const priceBreakdown = (costPrice, tax, includesTax, discountPct = 0) => {
    const original = Number(costPrice) || 0;
    const discountRate = Math.min(100, Math.max(0, Number(discountPct) || 0)) / 100;
    const discount = original * discountRate;
    const gross = original - discount;
    const rate = Number(tax?.rate) || 0;
    if (includesTax && rate > 0) {
        const dpp = gross / (1 + rate);
        return { dpp, tax: gross - dpp, total: gross, rate, discount, discount_pct: discountRate * 100 };
    }
    const taxAmount = gross * rate;
    return { dpp: gross, tax: taxAmount, total: gross + taxAmount, rate, discount, discount_pct: discountRate * 100 };
};

const optionBreakdown = (option) => priceBreakdown(option?.cost_price, taxOf(option), !!option?.price_includes_tax, option?.discount_pct);

/** Status yang sudah final approval — harga di-markup (default 10%, bisa custom desimal per request). */
const MARKUP_STATUSES = ['approved', 'sent', 'complete'];
const DEFAULT_MARKUP_PCT = 10;

const effectiveMarkupPct = (request) => {
    const raw = detailFor(request)?.markup_pct ?? request?.markup_pct;
    if (raw === null || raw === undefined || raw === '') return DEFAULT_MARKUP_PCT;
    const num = Number(raw);
    return Number.isFinite(num) && num >= 0 ? num : DEFAULT_MARKUP_PCT;
};

/**
 * Breakdown harga tampilan dengan markup setelah approval.
 * cost_price di DB tidak diubah — markup hanya untuk tampilan (view-only).
 */
const markedUpBreakdown = (option, request) => {
    if (!option) return { dpp: 0, tax: 0, total: 0, rate: 0, marked_up: false, markup_pct: 0, discount: 0, discount_pct: 0 };
    const isApproved = MARKUP_STATUSES.includes(request?.extraction_status);
    const pct = isApproved ? effectiveMarkupPct(request) : 0;
    const baseCost = Number(option.cost_price) || 0;
    const effectiveCost = isApproved ? baseCost * (1 + pct / 100) : baseCost;
    const result = priceBreakdown(effectiveCost, taxOf(option), !!option.price_includes_tax, option.discount_pct);
    return { ...result, marked_up: isApproved, markup_pct: pct };
};
const formBreakdown = computed(() => {
    const tax = (props.taxRates || []).find(t => String(t.id) === String(priceOptionForm.value.tax_rate_id)) || null;
    const idrPrice = toIdrAmount(priceOptionForm.value.cost_price, priceOptionForm.value.currency_code, priceOptionForm.value.exchange_rate);
    return priceBreakdown(idrPrice, tax, !!priceOptionForm.value.price_includes_tax, priceOptionForm.value.discount_pct);
});
const remarkColumnsOf = (request) => {
    const detail = requestDetails.value[request.id];
    return detail?.remark_columns || request.remark_columns || request.remarkColumns || [];
};
const remarkValueOf = (item, column) => {
    const key = remarkKey(item, column);
    if (key in remarkDrafts.value) {
        return remarkDrafts.value[key];
    }
    const rows = item.remarks || [];
    const hit = column ? rows.find(r => String(r.column_id) === String(column.id)) : rows[0];
    return hit ? (hit.value ?? '') : '';
};
const remarkPrintEnabled = (item, column) => {
    const row = (item.remarks || []).find(r => String(r.column_id) === String(column?.id));
    return row?.print_on_quotation ?? true;
};
const selectedPrice = (item) => priceOptionsOf(item).find(o => o.is_selected) || null;
const selectedPriceLabel = (item) => {
    const option = selectedPrice(item);
    if (!option) return '';
    return option.vendor?.name || option.label || (option.kind === 'vendor' ? 'Vendor' : 'Stok');
};
const selectedAvailability = (item) => {
    const options = priceOptionsOf(item);
    const option = options.find(o => o.is_selected) || options[0] || null;
    if (option && option.availability) return option.availability;
    return item.availability || 'ready';
};
const selectedLeadTime = (item) => {
    const options = priceOptionsOf(item);
    const option = options.find(o => o.is_selected) || options[0] || null;
    if (!option) return item.lead_time ?? null;
    if (option.availability === 'indent') return option.lead_time_days ?? item.lead_time ?? null;
    return option.lead_time_days ?? null;
};
const selectedLeadTimeUnit = (item) => {
    const options = priceOptionsOf(item);
    const option = options.find(o => o.is_selected) || options[0] || null;
    if (!option) return item.lead_time_unit ?? 'hari';
    if (option.availability === 'indent') return option.lead_time_unit ?? item.lead_time_unit ?? 'hari';
    return option.lead_time_unit ?? 'hari';
};

const viewMode = ref('table');
const viewTabs = [
    { id: 'table', label: 'Tabel' },
    { id: 'kanban', label: 'Kanban' },
    { id: 'pivot', label: 'Pivot' },
    { id: 'graph', label: 'Grafik' },
];
const statusViewRows = computed(() => {
    const rows = props.items?.data || [];
    return (props.statuses || []).map((status) => {
        const key = status.value ?? status.id ?? status;
        const label = status.label ?? status.name ?? statusLabel(key);
        const requests = rows.filter((row) => row.extraction_status === key);
        return { key, label, requests, count: requests.length, itemCount: requests.reduce((sum, row) => sum + Number(row.items_count || 0), 0) };
    }).filter((group) => group.count > 0 || (props.filters?.status && String(group.key) === String(props.filters.status)));
});
const picPivotRows = computed(() => {
    // Gunakan agregasi server-side (seluruh filter) bila dikirim; fallback ke halaman aktif.
    if (props.picPivot && props.picPivot.length) {
        return props.picPivot.map(r => ({
            name: r.name,
            requests: r.requests,
            items: r.items,
            statuses: r.statuses || {},
        })).sort((a, b) => b.requests - a.requests || a.name.localeCompare(b.name));
    }
    // Fallback: halaman aktif (client-side, hanya untuk data lama / kompat).
    const groups = new Map();
    for (const row of (props.items?.data || [])) {
        const breakdown = row.pic_breakdown || [];
        if (breakdown.length) {
            for (const b of breakdown) {
                const name = b.name || ('PIC #' + b.id);
                const current = groups.get(name) || { name, requests: 0, items: 0, statuses: {} };
                current.requests += 1;
                current.items += Number(b.items || 0);
                const st = row.extraction_status;
                if (st) current.statuses[st] = (current.statuses[st] || 0) + 1;
                groups.set(name, current);
            }
        } else {
            const name = row.pic?.name || 'Tanpa PIC';
            const current = groups.get(name) || { name, requests: 0, items: 0, statuses: {} };
            current.requests += 1;
            current.items += Number(row.items_count || 0);
            const st = row.extraction_status;
            if (st) current.statuses[st] = (current.statuses[st] || 0) + 1;
            groups.set(name, current);
        }
    }
    return [...groups.values()].sort((a, b) => b.requests - a.requests || a.name.localeCompare(b.name));
});
const maxStatusCount = computed(() => Math.max(1, ...statusViewRows.value.map((row) => row.count)));

const formatDate = (val) => val ? new Date(val).toLocaleDateString('id-ID') : '-';
const formatCurrency = (val) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(val || 0);
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h2 class="text-xl font-semibold text-[#1f1e1d]">Requests</h2>
                    <p class="text-xs text-[#4a4a46] mt-0.5">Smart Request-to-Quotation</p>
                </div>
                <div class="flex items-center gap-2 w-fit">
                    <div class="flex border border-[#e5e4df] rounded-lg overflow-hidden bg-white" role="tablist" aria-label="Pilih tampilan">
                        <button
                            v-for="tab in viewTabs"
                            :key="tab.id"
                            type="button"
                            role="tab"
                            :aria-selected="viewMode === tab.id"
                            @click="viewMode = tab.id"
                            class="px-3 py-1.5 text-sm font-medium transition relative"
                            :class="viewMode === tab.id
                                ? 'bg-[#0F5C4D] text-white z-10'
                                : 'text-[#4a4a46] hover:bg-[#f5f4ef] hover:text-[#1f1e1d]'"
                        >
                            {{ tab.label }}
                        </button>
                    </div>
                    <button
                        v-if="can?.create"
                        type="button"
                        @click="showUploadPdfModal = true"
                        class="px-3 py-1.5 text-sm font-medium text-[#0F5C4D] bg-white border border-[#0F5C4D] rounded-lg hover:bg-[#f0faf6] transition"
                    >
                        Upload PDF PR
                    </button>
                    <a v-if="can?.create" :href="route('requests.create')" class="px-3 py-1.5 text-sm font-medium text-white bg-[#0F5C4D] rounded-lg hover:bg-[#0d4d41] transition">
                        + Request Baru
                    </a>
                </div>
            </div>
        </template>

        <div class="bg-white rounded-xl border border-[#e5e4df] p-4 sm:p-6">
            <Head title="Requests" />
            
            <!-- Status Summary untuk PIC Purchasing -->
            <div v-if="isPicPurchasing" class="mb-5 p-4 bg-[#faf9f5] rounded-lg border border-[#eef0ec]">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="flex items-center gap-3 flex-wrap">
                        <span class="text-sm font-semibold text-[#4a4947] whitespace-nowrap">Status Request Saya:</span>
                        <div class="flex items-center gap-1.5 flex-wrap" role="group" aria-label="Filter status request saya">
                            <button
                                type="button"
                                @click="ownerFilter = 'mine'; statusFilter = ''"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-sm font-medium transition whitespace-nowrap"
                                :class="!statusFilter
                                    ? 'bg-[#0F5C4D] text-white shadow-sm'
                                    : 'bg-white text-[#4a4947] border border-[#e5e4df] hover:border-[#0F5C4D] hover:text-[#0F5C4D] hover:bg-[#f0faf6]'"
                                :aria-pressed="!statusFilter"
                                :title="`Semua request saya (${props.myCounts?.all || 0})`"
                            >
                                <span class="font-medium">Semua</span>
                                <span
                                    class="px-2 py-0.5 rounded-full text-xs font-semibold"
                                    :class="!statusFilter
                                        ? 'bg-white/20 text-white'
                                        : 'bg-[#f5f4ef] text-[#4a4947]'"
                                >{{ props.myCounts?.all || 0 }}</span>
                            </button>
                            <button
                                v-for="status in myStatusSummary"
                                :key="status.value"
                                type="button"
                                @click="ownerFilter = 'mine'; statusFilter = statusFilter === status.value ? '' : status.value"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-sm font-medium transition whitespace-nowrap"
                                :class="statusFilter === status.value
                                    ? 'bg-[#0F5C4D] text-white shadow-sm'
                                    : 'bg-white text-[#4a4947] border border-[#e5e4df] hover:border-[#0F5C4D] hover:text-[#0F5C4D] hover:bg-[#f0faf6]'"
                                :aria-pressed="statusFilter === status.value"
                                :title="`Filter: ${status.label} (${status.count} request)`"
                            >
                                <span class="font-medium">{{ status.label }}</span>
                                <span
                                    class="px-2 py-0.5 rounded-full text-xs font-semibold"
                                    :class="statusFilter === status.value
                                        ? 'bg-white/20 text-white'
                                        : 'bg-[#f5f4ef] text-[#4a4947]'"
                                >{{ status.count }}</span>
                            </button>
                        </div>
                    </div>
                    <div v-if="statusFilter" class="flex items-center gap-2 sm:ml-auto">
                        <span class="text-xs text-[#4a4a46]">Filter aktif:</span>
                        <button
                            type="button"
                            @click="ownerFilter = 'all'; statusFilter = ''"
                            class="text-xs font-medium text-[#0F5C4D] hover:underline"
                        >
                            Tampilkan semua
                        </button>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 mb-5">
                <div>
                    <InputLabel value="Cari" />
                    <div class="relative mt-1">
                        <svg class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 w-4 h-4 text-[#9a9995]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0" />
                        </svg>
                        <TextInput
                            v-model="search"
                            placeholder="Nomor, pelanggan, kapal..."
                            class="w-full pl-9"
                        />
                    </div>
                </div>
                <div>
                    <InputLabel value="Status" />
                    <SelectInput
                        v-model="statusFilter"
                        :options="statuses"
                        placeholder="Semua Status"
                        class="mt-1"
                    />
                </div>
                <div>
                    <InputLabel value="Kapal" />
                    <SelectInput
                        v-model="vesselFilter"
                        :options="vessels || []"
                        placeholder="Semua Kapal"
                        class="mt-1"
                    />
                </div>
                <div>
                    <InputLabel value="PIC" />
                    <SelectInput
                        v-model="picFilter"
                        :options="pics || []"
                        placeholder="Semua PIC"
                        class="mt-1"
                    />
                </div>
                <div>
                    <InputLabel value="Tampilkan Request" />
                    <SelectInput
                        v-model="ownerFilter"
                        :options="ownerOpts"
                    />
                </div>
                <div v-if="is_approver">
                    <InputLabel value="Approval" />
                    <SelectInput
                        v-model="approvalFilter"
                        :options="approvalOpts"
                        class="mt-1"
                    />
                </div>
                <div>
                    <InputLabel value="Per Halaman" />
                    <SelectInput
                        v-model="perPage"
                        :options="perPageOpts"
                        placeholder="15"
                        class="mt-1"
                    />
                </div>
            </div>

            <!-- Filter chips aktif & Tombol Cepat Lampiran -->
            <div class="flex flex-wrap items-center justify-between gap-2 mb-4 min-h-7">
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        v-for="chip in activeFilterChips"
                        :key="chip.key"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold"
                        :class="chipToneClass[chip.tone]"
                    >
                        {{ chip.label }}
                        <button
                            v-if="chip.removable !== false"
                            type="button"
                            class="opacity-60 hover:opacity-100 transition"
                            :aria-label="`Hapus filter ${chip.label}`"
                            @click="chip.clear()"
                        >
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </span>
                    <button
                        v-if="activeFilterChips.some(c => c.removable !== false)"
                        type="button"
                        class="text-xs text-[#0F5C4D] hover:underline font-semibold ml-1"
                        @click="clearAllFilters"
                    >
                        Reset semua filter
                    </button>
                </div>

                <!-- Tombol aksi cepat: Berkas/Lampiran Terbaru -->
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium border transition"
                        :class="hasAttachmentFilter === '1'
                            ? 'bg-[#0F5C4D] text-white border-[#0F5C4D]'
                            : 'bg-white text-[#1f1e1d] border-[#e5e4df] hover:bg-[#f5f4ef]'"
                        @click="hasAttachmentFilter = hasAttachmentFilter === '1' ? '' : '1'"
                        title="Tampilkan hanya nomor request yang memiliki lampiran berkas"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" />
                        </svg>
                        <span>Ada Lampiran</span>
                    </button>

                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium border transition"
                        :class="sortFilter === 'latest_attachment'
                            ? 'bg-[#0F5C4D] text-white border-[#0F5C4D]'
                            : 'bg-white text-[#1f1e1d] border-[#e5e4df] hover:bg-[#f5f4ef]'"
                        @click="sortFilter = sortFilter === 'latest_attachment' ? '' : 'latest_attachment'"
                        title="Urutkan request berdasarkan berkas lampiran yang terbaru dibuat atau diperbarui"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span>Lampiran Terbaru</span>
                    </button>
                </div>
            </div>

            <div class="flex flex-wrap gap-2 mb-5">
                <button
                    v-for="(count, key) in counts"
                    :key="key"
                    type="button"
                    @click="clickStatusPill(key)"
                    class="px-2.5 py-1 text-xs font-medium rounded-full transition"
                    :class="(key === 'all' ? statusFilter === '' : statusFilter === key) ? 'bg-[#0F5C4D] text-white' : 'bg-[#f5f4ef] text-[#4a4a46] hover:bg-[#e5e4df]'"
                >
                    {{ key === 'all' ? 'Semua' : statusLabel(key) }} ({{ count }})
                </button>
            </div>

            <div v-if="viewMode === 'table'" class="overflow-x-auto">
                <table class="w-full text-sm table-fixed">
                    <colgroup>
                        <col class="w-[3%]" />
                        <col class="w-[15%]" />
                        <col class="w-[9%]" />
                        <col class="w-[15%]" />
                        <col class="w-[12%]" />
                        <col class="w-[15%]" />
                        <col class="w-[11%]" />
                        <col class="w-[9%]" />
                        <col class="w-[8%]" />
                        <col class="w-[3%]" />
                    </colgroup>
                    <thead>
                        <tr class="border-b-2 border-[#c9c7c1] bg-[#f5f3ed]">
                            <th class="px-2 py-3 w-8"></th>
                            <th class="px-2 py-3 text-left font-semibold text-[#1f1e1d]">Nomor Request</th>
                            <th class="px-2 py-3 text-left font-semibold text-[#1f1e1d]">Tanggal</th>
                            <th class="px-2 py-3 text-left font-semibold text-[#1f1e1d]">Pelanggan</th>
                            <th class="px-2 py-3 text-left font-semibold text-[#1f1e1d]">Kapal</th>
                            <th class="px-2 py-3 text-left font-semibold text-[#1f1e1d]">Dokumen sumber</th>
                            <th class="px-2 py-3 text-left font-semibold text-[#1f1e1d]">PIC</th>
                            <th class="px-2 py-3 text-left font-semibold text-[#1f1e1d]">Status</th>
                            <th class="px-2 py-3 text-right font-semibold text-[#1f1e1d]">Total</th>
                            <th class="px-2 py-3 text-right font-semibold text-[#1f1e1d]">Item</th>
                       
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#d5d3cc]">
                        <template v-for="req in items.data" :key="req.id">
                            <tr class="hover:bg-[#faf9f5] cursor-pointer" :class="expandedId === req.id ? 'bg-[#f0faf6]' : ''" @click="toggleExpand(req)">
                                <td class="px-2 py-3 break-words">
                                    <svg class="w-4 h-4 text-[#4a4a46] transition-transform" :class="expandedId === req.id ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" /></svg>
                                </td>
                                <td class="px-2 py-3 font-medium text-[#1f1e1d] break-words" @click.stop="req.can?.change_number && startEdit(req, 'request_number')">
                                    <div v-if="isEditing(req, 'request_number')" @click.stop class="relative">
                                        <input data-inline-editor type="text" v-model="inlineValue"
                                            class="w-full rounded border border-[#0F5C4D] px-2 py-1 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-[#0F5C4D]/20"
                                            @keydown.enter.prevent="saveInline(req)"
                                            @keydown.esc.prevent="cancelInline"
                                            @blur="saveInline(req)" />
                                        <div v-if="inlineError && isEditing(req, 'request_number')" class="text-xs text-red-600 mt-0.5 whitespace-nowrap">{{ inlineError }}</div>
                                    </div>
                                    <div v-else class="flex items-start gap-1 flex-wrap">
                                        <span :class="req.can?.change_number ? 'cursor-pointer border-b border-dashed border-transparent hover:border-[#0F5C4D] font-mono' : 'font-mono'">{{ req.request_number }}</span>
                                        <!-- Marking Boolean Lampiran (1 = ada lampiran, 0 = tidak ada) -->
                                        <span v-if="Number(req.has_attachment) === 1"
                                            class="inline-flex items-center gap-0.5 px-1 py-0.5 rounded text-[10px] font-medium bg-[#ddf0e8] text-[#0b4a3d] border border-[#a2d3c2] shrink-0"
                                            :title="req.latest_attachment ? `Lampiran terbaru: ${req.latest_attachment.name} (${formatDate(req.latest_attachment.updated_at || req.latest_attachment.created_at)})` : 'Memiliki lampiran'">
                                            <svg class="w-2.5 h-2.5 text-[#0b4a3d]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" />
                                            </svg>
                                            <span class="font-mono text-[9px]">1</span>
                                        </span>
                                        <span v-else
                                            class="inline-flex items-center px-1 py-0.5 rounded text-[10px] font-medium bg-[#f3f2ee] text-[#9a9995] border border-[#e5e4df] shrink-0"
                                            title="Belum ada lampiran">
                                            <span class="font-mono text-[9px]">0</span>
                                        </span>
                                        <!-- Tombol cepat buka lampiran terbaru -->
                                        <a
                                            v-if="req.latest_attachment"
                                            :href="req.latest_attachment.url"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="p-0.5 rounded hover:bg-white/40 transition shrink-0"
                                            title="Buka lampiran terbaru"
                                            @click.stop
                                        >
                                            <svg class="w-3 h-3 text-[#0b4a3d]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                                            </svg>
                                        </a>
                                    </div>
                                </td>
                                <td class="px-2 py-3 text-[#4a4a46]" @click.stop="startEdit(req, 'request_date')">
                                    <div v-if="isEditing(req, 'request_date')" @click.stop class="relative">
                                        <input data-inline-editor type="date" v-model="inlineValue" class="w-full rounded border border-[#0F5C4D] px-2 py-1 text-sm focus:outline-none focus:ring-2 focus:ring-[#0F5C4D]/20" @keydown.enter.prevent="saveInline(req)" @keydown.esc.prevent="cancelInline" @blur="saveInline(req)" />
                                        <div v-if="inlineError && isEditing(req, 'request_date')" class="text-xs text-red-600 mt-0.5 whitespace-nowrap">{{ inlineError }}</div>
                                    </div>
                                    <span v-else :class="req.can?.update ? 'cursor-pointer border-b border-dashed border-transparent hover:border-[#0F5C4D]' : ''">{{ formatDate(req.request_date) }}</span>
                                </td>
                                <td class="px-2 py-3 text-[#1f1e1d] break-words" @click.stop="startEdit(req, 'customer')">
                                    <SelectInput v-if="isEditing(req, 'customer')" data-inline-editor v-model="inlineValue" :options="customers" placeholder="Pilih pelanggan" @keydown.enter.prevent="saveInline(req)" @keydown.esc.prevent="cancelInline" @blur="saveInline(req)" />
                                    <span v-else :class="req.can?.update ? 'cursor-pointer border-b border-dashed border-transparent hover:border-[#0F5C4D]' : ''">{{ req.customer?.name ?? '-' }}</span>
                                </td>
                                <td class="px-2 py-3 text-[#1f1e1d] break-words" @click.stop="startEdit(req, 'vessel')">
                                    <SelectInput v-if="isEditing(req, 'vessel')" data-inline-editor v-model="inlineValue" :options="vesselsFor(req)" placeholder="Pilih kapal" @keydown.enter.prevent="saveInline(req)" @keydown.esc.prevent="cancelInline" @blur="saveInline(req)" />
                                    <template v-else>
                                        <span v-if="req.vessel?.name" :class="req.can?.update ? 'cursor-pointer border-b border-dashed border-transparent hover:border-[#0F5C4D]' : ''">{{ req.vessel.name }}</span>
                                        <span v-else-if="req.vessel_name_custom">{{ req.vessel_name_custom }}</span>
                                        <button v-else type="button" class="inline-flex items-center gap-1 px-2 py-0.5 text-xs font-medium rounded-full bg-amber-100 text-amber-800 hover:bg-amber-200 transition" @click.stop="startEdit(req, 'vessel')">+ Isi Kapal</button>
                                    </template>
                                </td>
                                <td class="px-2 py-3 break-words">
                                    <a
                                        v-if="req.source_attachment_id && (req.source_attachment?.original_name || req.sourceAttachment?.original_name)"
                                        :href="route('requests.source-pdf', req.id)"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="text-[#0F5C4D] hover:underline"
                                        @click.stop
                                        :title="req.notes || 'Buka dokumen sumber'"
                                    >{{ req.source_attachment?.original_name || req.sourceAttachment?.original_name }}</a>
                                    <span v-else class="text-[#9a9995]">-</span>
                                </td>
                                <td class="px-2 py-3 text-[#1f1e1d]" @click.stop="startEdit(req, 'pic')">
                                    <SelectInput v-if="isEditing(req, 'pic')" data-inline-editor v-model="inlineValue" :options="pics" placeholder="Pilih PIC" @keydown.enter.prevent="saveInline(req)" @keydown.esc.prevent="cancelInline" @blur="saveInline(req)" />
                                    <div v-else class="flex items-center gap-1.5">
                                        <span :class="req.can?.change_owner ? 'cursor-pointer border-b border-dashed border-transparent hover:border-[#0F5C4D]' : ''">{{ req.pic?.name ?? '-' }}</span>
                                        <span
                                            v-if="hasDelegatedPics(req)"
                                            class="inline-flex items-center rounded-full bg-[#eef4ff] px-1.5 py-0.5 text-[10px] font-medium text-[#3457b2]"
                                            :title="`Didelegasikan ke: ${delegatedPicNames(req)}`"
                                        >
                                            {{ delegatedPicNames(req) }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-2 py-3 break-words">
                                    <span class="inline-flex px-2 py-0.5 text-xs font-medium rounded-full" :class="getBadgeClass(req.extraction_status)">{{ statusLabel(req.extraction_status) }}</span>
                                </td>
                                <td class="px-2 py-3 text-right text-[#1f1e1d] font-medium">{{ fmtRupiah(req.request_total) }}</td>
                                <td class="px-2 py-3 text-right text-[#4a4a46]">{{ req.items_count ?? detailFor(req).items?.length ?? 0 }}</td>
                            </tr>

                            <tr v-if="expandedId === req.id">
                                                            <td colspan="10" class="p-0 bg-[#faf9f5]">
                                    <div class="p-4 sm:p-6 border-t border-[#e5e4df] space-y-6">

                                        <section>
                                            <div class="flex items-center justify-between mb-3">
                                                <h4 class="font-semibold text-[#1f1e1d]">Header Request</h4>
                                                <button v-if="!editingRequest && req.can?.update" @click="openHeaderEdit(req)" class="text-sm text-[#0F5C4D] hover:underline">Edit</button>
                                            </div>

                                            <div v-if="!editingRequest" class="grid grid-cols-2 lg:grid-cols-4 gap-4 text-sm">
                                                <div><div class="text-[#4a4a46]">Tanggal</div><div class="font-medium">{{ formatDate(req.request_date) }}</div></div>
                                                <div><div class="text-[#4a4a46]">Pelanggan</div><div class="font-medium">{{ req.customer?.name ?? '-' }}</div></div>
                                                <div><div class="text-[#4a4a46]">Perusahaan (PT/CV)</div><div class="font-medium">{{ req.company?.name ?? '-' }}</div></div>
                                                <div><div class="text-[#4a4a46]">Kapal</div><div class="font-medium">{{ req.vessel?.name ?? req.vessel_name_custom ?? '-' }}</div></div>
                                                <div><div class="text-[#4a4a46]">PIC</div><div class="font-medium flex items-center gap-1.5">
                                                    <span>{{ req.pic?.name ?? '-' }}</span>
                                                    <span
                                                        v-if="hasDelegatedPics(req)"
                                                        class="inline-flex items-center rounded-full bg-[#eef4ff] px-2 py-0.5 text-[11px] font-medium text-[#3457b2]"
                                                        :title="`Item didelegasikan ke: ${delegatedPicNames(req)}`"
                                                    >
                                                        {{ delegatedPicNames(req) }}
                                                    </span>
                                                </div></div>
                                                <div v-if="MARKUP_STATUSES.includes(req.extraction_status)"><div class="text-[#4a4a46]">Markup Harga (%)</div><div class="font-medium">{{ effectiveMarkupPct(req) }}%</div></div>
                                                <div class="col-span-2 lg:col-span-4">
                                                    <div class="text-[#4a4a46]">File PDF PR</div>
                                                    <a
                                                        v-if="req.source_attachment_id && (req.source_attachment?.original_name || req.sourceAttachment?.original_name)"
                                                        :href="route('requests.source-pdf', req.id)"
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        class="font-medium text-[#0F5C4D] hover:underline break-all"
                                                    >{{ req.source_attachment?.original_name || req.sourceAttachment?.original_name }}</a>
                                                    <div v-else class="font-medium text-[#4a4a46]">-</div>
                                                </div>
                                                <div class="col-span-2 lg:col-span-4" v-if="req.notes"><div class="text-[#4a4a46]">Catatan</div><div class="whitespace-pre-line">{{ req.notes }}</div></div>
                                            </div>

                                            <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                                                <div>
                                                    <InputLabel value="Pelanggan" />
                                                    <SelectInput v-model="editingRequest.customer_id" :options="customers" class="mt-1" />
                                                </div>
                                                <div>
                                                    <InputLabel value="Perusahaan (PT/CV)" />
                                                    <SelectInput v-model="editingRequest.company_id" :options="companies" class="mt-1" />
                                                </div>
                                                <div>
                                                    <InputLabel value="Kapal" />
                                                    <SelectInput v-model="editingRequest.vessel_id" :options="customerVessels" placeholder="Pilih kapal pelanggan" class="mt-1" />
                                                    <TextInput
                                                        v-model="editingRequest.vessel_name_custom"
                                                        placeholder="Atau ketik nama kapal khusus (mis. ATK-GA)"
                                                        class="mt-2 w-full"
                                                        @input="editingRequest.vessel_id = ''"
                                                    />
                                                    <p class="mt-1 text-xs text-[#4a4a46]">Isi salah satu: pilih kapal pelanggan atau ketik nama kapal khusus.</p>
                                                </div>
                                                <div v-if="can?.change_owner">
                                                    <InputLabel value="PIC" />
                                                    <SelectInput v-model="editingRequest.pic_id" :options="pics" class="mt-1" />
                                                </div>
                                                <div>
                                                    <InputLabel value="Tanggal Request" />
                                                    <TextInput v-model="editingRequest.request_date" type="date" class="mt-1 w-full" />
                                                </div>
                                                <div v-if="MARKUP_STATUSES.includes(req.extraction_status)">
                                                    <InputLabel value="Custom Markup (%)" />
                                                    <TextInput v-model="editingRequest.markup_pct" type="number" step="0.01" min="0" max="1000" placeholder="10" class="mt-1 w-full" />
                                                    <p class="mt-1 text-xs text-[#4a4a46]">Kosongkan untuk default 10% (desimal, mis. 12.5).</p>
                                                </div>
                                                <div class="sm:col-span-2 lg:col-span-4">
                                                    <InputLabel value="Catatan" />
                                                    <textarea v-model="editingRequest.notes" rows="2" class="mt-1 w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-[#0F5C4D] focus:border-transparent" />
                                                </div>
                                                <div class="sm:col-span-2 lg:col-span-4 flex gap-2">
                                                    <PrimaryButton @click="saveHeader(req)">Simpan</PrimaryButton>
                                                    <SecondaryButton @click="editingRequest = null">Batal</SecondaryButton>
                                                </div>
                                                <InputError :message="versionErrors.header" class="sm:col-span-2 lg:col-span-4" />
                                            </div>
                                        </section>

                                        <section>
                                            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                                                <h4 class="font-semibold text-[#1f1e1d]">Item</h4>
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <button
                                                        v-if="req.can?.change_owner && (detailFor(req).can_delegate ?? false)"
                                                        @click="openBulkAssign(req)"
                                                        class="px-3 py-1.5 text-sm font-medium rounded-lg border border-[#4b6a62] text-[#4b6a62] hover:bg-[#f4f9f7] transition"
                                                    >
                                                        Delegasi PIC (rentang baris)
                                                    </button>
                                                    <button v-if="req.can?.update" @click="openItemEdit(req, {})" class="px-3 py-1.5 text-sm font-medium text-white bg-[#0F5C4D] rounded-lg hover:bg-[#0d4d41] transition">+ Tambah Item</button>
                                                </div>
                                            </div>

                                            <div v-if="bulkAssignDialog === req.id" class="mb-3 rounded-lg border border-[#cfe3da] bg-[#f6fbf9] p-3">
                                                <div class="grid grid-cols-1 sm:grid-cols-4 gap-2 items-end">
                                                    <label class="text-xs text-[#4a4a46]">
                                                        <span class="block mb-1">PIC tujuan</span>
                                                        <select v-model="bulkAssignForm.picId" class="w-full px-2 py-1.5 text-sm border border-[#e5e4df] rounded-lg bg-white">
                                                            <option :value="null">— pilih PIC —</option>
                                                            <option v-for="p in (detailFor(req).pics?.length ? detailFor(req).pics : pics)" :key="p.id" :value="p.id">{{ p.name }}</option>
                                                        </select>
                                                    </label>
                                                    <label class="text-xs text-[#4a4a46]">
                                                        <span class="block mb-1">Dari baris</span>
                                                        <input v-model.number="bulkAssignForm.lineFrom" type="number" min="1" class="w-full px-2 py-1.5 text-sm border border-[#e5e4df] rounded-lg bg-white" />
                                                    </label>
                                                    <label class="text-xs text-[#4a4a46]">
                                                        <span class="block mb-1">Sampai baris</span>
                                                        <input v-model.number="bulkAssignForm.lineTo" type="number" min="1" class="w-full px-2 py-1.5 text-sm border border-[#e5e4df] rounded-lg bg-white" />
                                                    </label>
                                                    <div class="flex items-center gap-2">
                                                        <button @click="saveBulkAssign(req)" :disabled="bulkAssignSaving" class="px-3 py-1.5 text-sm font-medium text-white bg-[#0F5C4D] rounded-lg hover:bg-[#0d4d41] transition disabled:opacity-60">
                                                            {{ bulkAssignSaving ? 'Menyimpan…' : 'Tugaskan' }}
                                                        </button>
                                                        <button @click="closeBulkAssign" class="px-3 py-1.5 text-sm rounded-lg border border-[#e5e4df] text-[#4a4a46] bg-white">Batal</button>
                                                    </div>
                                                </div>
                                                <p class="mt-2 text-xs text-[#4a4a46]">Baris di luar rentang tetap memakai PIC request ({{ req.pic?.name ?? '-' }}). Nomor baris mengikuti kolom No pada tabel.</p>
                                            </div>

                                            <div class="overflow-x-auto">
                                                <table class="w-full text-sm min-w-[880px]">
                                                    <thead>
                                                        <tr class="border-b-2 border-[#c9c7c1] bg-[#f5f3ed]">
                                                            <th class="px-3 py-2 w-10 text-left font-semibold text-[#1f1e1d]">No</th>
                                                            <th class="px-3 py-2 text-left font-semibold text-[#1f1e1d]">Item</th>
                                                            <th class="px-3 py-2 text-right font-semibold text-[#1f1e1d]">Qty</th>
                                                            <th class="px-3 py-2 text-left font-semibold text-[#1f1e1d]">Satuan</th>
                                                            <th class="px-3 py-2 text-left font-semibold text-[#1f1e1d]">Status Ketersediaan</th>
                                                            <th class="px-3 py-2 text-left font-semibold text-[#1f1e1d]">Vendor</th>
                                                            <th class="px-3 py-2 text-right font-semibold text-[#1f1e1d]">Harga Terpilih</th>
                                                            <th v-if="hasAnyDelegation(req)" class="px-3 py-2 text-left font-semibold text-[#1f1e1d]">PIC</th>
                                                            <th class="px-3 py-2"></th>
                                                        </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-[#d5d3cc] bg-white">
                                                        <template v-for="(it, idx) in detailFor(req).items" :key="it.id">
                                                            <tr
                                                                v-if="!editingItem || editingItem.id !== it.id"
                                                                class="hover:bg-[#faf9f5] cursor-pointer transition"
                                                                :class="[expandedItemId === it.id ? 'bg-[#f0faf6]' : '', selectedPrice(it) ? 'transition-colors duration-300' : '']"
                                                                @click="toggleItemExpand(it)"
                                                            >
                                                                <td class="px-3 py-2 text-[#4a4a46]">
                                                                    <div class="flex items-center gap-1.5">
                                                                        <input v-if="inlineItemEdit?.itemId === it.id && inlineItemEdit.field === 'line_no'" v-model="inlineItemDraft" type="number" min="1" step="1" class="inline-item-editor w-16 px-2 py-1 border border-[#0F5C4D] rounded text-sm" @click.stop @keydown="inlineItemKeydown($event, req, it)" @blur="saveInlineItemEdit(req, it)" />
                                                                        <button v-else type="button" class="rounded px-1 hover:bg-[#e8f1ed] hover:text-[#0F5C4D] cursor-pointer disabled:cursor-default" :disabled="!req.can?.update" title="Klik untuk edit nomor item" @click.stop="startInlineItemEdit(req, it, 'line_no')">{{ itemNo(it, idx) }}</button>
                                                                        <svg v-if="inlineItemEdit?.itemId !== it.id || inlineItemEdit.field !== 'line_no'"
                                                                            class="w-3.5 h-3.5 text-[#4a4a46] transition-transform shrink-0"
                                                                            :class="expandedItemId === it.id ? 'rotate-90 text-[#0F5C4D]' : ''"
                                                                            fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                                                        >
                                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                                                        </svg>
                                                                    </div>
                                                                </td>
                                                                <td class="px-3 py-2 font-medium text-[#1f1e1d]" @click.stop>
                                                                    <ItemAutocomplete
                                                                        v-if="inlineItemEdit?.itemId === it.id && inlineItemEdit.field === 'name_raw'"
                                                                        v-model="inlineItemDraft"
                                                                        :item-id="it.item_id"
                                                                        :commit-on-blur="true"
                                                                        placeholder="Nama item"
                                                                        input-class="inline-item-editor w-full min-w-40 px-2 py-1 border border-[#0F5C4D] rounded text-sm focus:outline-none focus:ring-2 focus:ring-[#0F5C4D]/20"
                                                                        @commit="saveInlineItemEdit(req, it)"
                                                                        @cancel="cancelInlineItemEdit"
                                                                    />
                                                                    <button v-else type="button" class="rounded px-1 hover:bg-[#e8f1ed] hover:text-[#0F5C4D] cursor-pointer disabled:cursor-default" :disabled="!req.can?.update" title="Klik untuk edit nama item" @click.stop="startInlineItemEdit(req, it, 'name_raw')">{{ it.item?.name ?? it.name_raw ?? '-' }}</button>
                                                                </td>
                                                                <td class="px-3 py-2 text-right" @click.stop>
                                                                    <input v-if="inlineItemEdit?.itemId === it.id && inlineItemEdit.field === 'quantity'" v-model="inlineItemDraft" type="number" min="0.0001" step="any" class="inline-item-editor w-24 px-2 py-1 text-right border border-[#0F5C4D] rounded text-sm focus:outline-none focus:ring-2 focus:ring-[#0F5C4D]/20" @keydown="inlineItemKeydown($event, req, it)" @blur="saveInlineItemEdit(req, it)" />
                                                                    <button v-else type="button" class="text-right rounded px-1 hover:bg-[#e8f1ed] hover:text-[#0F5C4D] cursor-pointer disabled:cursor-default" :disabled="!req.can?.update" title="Klik untuk edit jumlah" @click.stop="startInlineItemEdit(req, it, 'quantity')">{{ it.quantity }}</button>
                                                                </td>
                                                                <td class="px-3 py-2 text-[#4a4a46]" @click.stop>
                                                                    <SelectInput v-if="inlineItemEdit?.itemId === it.id && inlineItemEdit.field === 'unit_id'" v-model="inlineItemDraft" :options="units" placeholder="Pilih satuan" @update:modelValue="saveInlineItemEdit(req, it)" @keydown="inlineItemKeydown($event, req, it)" @blur="cancelInlineItemEdit" />
                                                                    <button v-else type="button" class="rounded px-1 hover:bg-[#e8f1ed] hover:text-[#0F5C4D] cursor-pointer disabled:cursor-default" :disabled="!req.can?.update" title="Klik untuk edit satuan" @click.stop="startInlineItemEdit(req, it, 'unit_id')">{{ it.unit?.name ?? it.item?.unit?.name ?? '-' }}</button>
                                                                </td>
                                                                <td class="px-3 py-2 text-[#4a4a46]" @click.stop>
                                                                    <div class="flex items-center gap-2">
                                                                        <SelectInput
                                                                            v-if="inlineItemEdit?.itemId === it.id && inlineItemEdit.field === 'availability'"
                                                                            v-model="inlineItemDraft"
                                                                            :options="[{ value: 'ready', label: 'Ready' }, { value: 'indent', label: 'Indent' }]"
                                                                            @update:modelValue="saveInlineItemEdit(req, it, $event)"
                                                                            @keydown="inlineItemKeydown($event, req, it)"
                                                                            class="w-24"
                                                                        />
                                                                        <button v-else type="button" class="rounded px-1 hover:bg-[#e8f1ed] hover:text-[#0F5C4D] cursor-pointer disabled:cursor-default" :disabled="!req.can?.update" title="Klik untuk edit status barang" @click.stop="startInlineItemEdit(req, it, 'availability')">
                                                                            <span class="inline-flex px-1.5 py-0.5 text-xs font-medium rounded transition-colors duration-300" :class="String(selectedAvailability(it)).toLowerCase() === 'indent' ? 'bg-amber-100 text-amber-800' : 'bg-green-100 text-green-800'">
                                                                                {{ String(selectedAvailability(it)).charAt(0).toUpperCase() + String(selectedAvailability(it)).slice(1) }}
                                                                            </span>
                                                                        </button>
                                                                        <span v-if="selectedPrice(it)?.availability" class="text-[10px] font-medium text-[#0F5C4D]" title="Mengikuti opsi harga terpilih">opsi</span>
                                                                        <template v-if="String(selectedAvailability(it)).toLowerCase() === 'indent'">
                                                                            <span class="text-xs text-[#4a4a46]">·</span>
                                                                            <input
                                                                                v-if="inlineItemEdit?.itemId === it.id && inlineItemEdit.field === 'lead_time'"
                                                                                v-model.number="inlineItemDraft"
                                                                                type="number"
                                                                                min="0"
                                                                                max="3650"
                                                                                class="inline-item-editor w-16 px-2 py-1 border border-[#0F5C4D] rounded text-xs focus:outline-none focus:ring-1 focus:ring-[#0F5C4D]/30"
                                                                                @keydown="inlineItemKeydown($event, req, it)"
                                                                                @blur="handleInlineLeadTimeBlur($event, req, it)"
                                                                            />
                                                                            <select
                                                                                v-if="inlineItemEdit?.itemId === it.id && inlineItemEdit.field === 'lead_time'"
                                                                                v-model="inlineItemUnitDraft"
                                                                                class="inline-item-editor w-24 px-1 py-1 border border-[#0F5C4D] rounded text-xs"
                                                                                @keydown="inlineItemKeydown($event, req, it)"
                                                                                @blur="handleInlineLeadTimeBlur($event, req, it)"
                                                                            >
                                                                                <option v-for="unit in leadTimeUnits" :key="unit.value" :value="unit.value">{{ unit.label }}</option>
                                                                            </select>
                                                                            <button v-else type="button" class="rounded px-1 hover:bg-[#e8f1ed] hover:text-[#0F5C4D] cursor-pointer disabled:cursor-default" :disabled="!req.can?.update" title="Klik untuk edit estimasi indent" @click.stop="startInlineItemEdit(req, it, 'lead_time')">
                                                                                {{ selectedLeadTime(it) ? leadTimeLabel(selectedLeadTime(it), selectedLeadTimeUnit(it)) : '-' }}
                                                                            </button>
                                                                        </template>
                                                                    </div>
                                                                </td>
                                                                <!-- Vendor: antara Satuan dan Harga Terpilih; autocomplete server + auto-simpan vendor baru -->
                                                                <td class="px-3 py-2 text-[#4a4a46]" @click.stop>
                                                                    <VendorAutocomplete
                                                                        v-if="inlineItemEdit?.itemId === it.id && inlineItemEdit.field === 'vendor_id'"
                                                                        v-model="inlineItemDraft"
                                                                        v-model:vendorId="inlineItemVendorId"
                                                                        :commit-on-blur="true"
                                                                        placeholder="Pilih / ketik vendor"
                                                                        input-class="inline-item-editor w-48 px-2 py-1 border border-[#0F5C4D] rounded text-xs focus:outline-none focus:ring-1 focus:ring-[#0F5C4D]/30"
                                                                        @commit="saveInlineItemEdit(req, it, $event)"
                                                                        @cancel="cancelInlineItemEdit"
                                                                    />
                                                                    <button v-else type="button" class="rounded px-1 hover:bg-[#e8f1ed] hover:text-[#0F5C4D] cursor-pointer disabled:cursor-default" :disabled="!req.can?.update" title="Klik untuk edit vendor (cari master atau ketik baru)" @click.stop="startInlineItemEdit(req, it, 'vendor_id')">{{ vendorNameOf(it) || '-' }}</button>
                                                                </td>
                                                                <td class="px-3 py-2 text-right" @click.stop>
                                                                    <input v-if="inlineItemEdit?.itemId === it.id && inlineItemEdit.field === 'price'" v-model="inlineItemDraft" type="number" min="0" step="any" placeholder="0" class="inline-item-editor w-32 px-2 py-1 text-right border border-[#0F5C4D] rounded text-sm focus:outline-none focus:ring-2 focus:ring-[#0F5C4D]/20" @keydown="inlineItemKeydown($event, req, it)" @blur="saveInlineItemEdit(req, it)" />
                                                                    <template v-else-if="selectedPrice(it)">
                                                                        <button type="button" class="font-mono text-[#0F5C4D] rounded px-1 hover:bg-[#e8f1ed] cursor-pointer disabled:cursor-default" :disabled="!req.can?.update || !it.item_id" :title="!it.item_id ? 'Item belum di-map ke master' : 'Klik untuk edit harga'" @click.stop="startInlineItemEdit(req, it, 'price')">{{ formatCurrency(markedUpBreakdown(selectedPrice(it), req).total) }}</button>
                                                                        <div class="text-[10px] text-[#4a4a46]">{{ taxOf(selectedPrice(it))?.name || 'Tanpa pajak' }}<span v-if="markedUpBreakdown(selectedPrice(it), req).marked_up" class="ml-1 text-[#0b4a3d] font-semibold">· markup {{ markedUpBreakdown(selectedPrice(it), req).markup_pct }}%</span></div>
                                                                    </template>
                                                                    <button v-else type="button" class="text-[#9a9995] rounded px-1 hover:bg-[#e8f1ed] hover:text-[#0F5C4D] cursor-pointer disabled:cursor-default" :disabled="!req.can?.update || !it.item_id" :title="!it.item_id ? 'Item belum di-map ke master' : 'Klik untuk isi harga'" @click.stop="startInlineItemEdit(req, it, 'price')">-</button>
                                                                </td>
                                                                <td v-if="hasAnyDelegation(req)" class="px-3 py-2" @click.stop>
                                                                    <select
                                                                        v-if="inlinePicEditItemId === it.id"
                                                                        v-model="inlinePicDraft"
                                                                        :disabled="inlinePicSaving === it.id"
                                                                        class="w-40 px-2 py-1 border border-[#0F5C4D] rounded text-xs focus:outline-none focus:ring-1 focus:ring-[#0F5C4D]/30"
                                                                        @change="saveInlinePic(req, it, inlinePicDraft)"
                                                                        @blur="inlinePicEditItemId = null"
                                                                    >
                                                                        <option :value="null">— {{ req.pic?.name ?? 'PIC Request' }} —</option>
                                                                        <option v-for="p in (detailFor(req).pics || [])" :key="p.id" :value="p.id">{{ p.name }}</option>
                                                                    </select>
                                                                    <button
                                                                        v-else-if="it.pic_id && Number(it.pic_id) !== Number(req.pic_id)"
                                                                        type="button"
                                                                        :disabled="!req.can?.change_owner"
                                                                        class="inline-flex items-center rounded-full bg-[#eef4ff] px-2 py-0.5 text-[11px] font-medium text-[#3457b2] hover:bg-[#dce8ff] disabled:cursor-default"
                                                                        title="Klik untuk ganti PIC"
                                                                        @click.stop="inlinePicEditItemId = it.id; inlinePicDraft = it.pic_id"
                                                                    >{{ it.pic?.name ?? ('PIC #' + it.pic_id) }}</button>
                                                                    <button
                                                                        v-else
                                                                        type="button"
                                                                        :disabled="!req.can?.change_owner"
                                                                        class="text-xs text-[#9a9995] rounded px-1 hover:bg-[#e8f1ed] hover:text-[#0F5C4D] disabled:cursor-default"
                                                                        title="Klik untuk delegasi PIC baris ini"
                                                                        @click.stop="inlinePicEditItemId = it.id; inlinePicDraft = null"
                                                                    >{{ req.pic?.name ?? '-' }}</button>
                                                                </td>
                                                                <td class="px-3 py-2">
                                                                    <div v-if="req.can?.update" class="flex items-center justify-end gap-3">
                                                                        <button v-if="it.sub_line" @click.stop="unsplitItem(req, it)" :disabled="unsplittingItemId === it.id" class="text-xs text-orange-600 hover:underline disabled:opacity-50" title="Kembalikan semua sub-item ke nomor tunggal">Reset Sub</button>
                                                                        <button @click.stop="openItemEdit(req, it)" class="text-xs text-[#0F5C4D] hover:underline">Edit</button>
                                                                        <button @click.stop="confirmDeleteItem(req, it)" class="text-xs text-red-600 hover:underline">Hapus</button>
                                                                    </div>
                                                                    <span v-else class="block text-right text-xs text-[#9a9995]">Hanya lihat</span>
                                                                </td>
                                                            </tr>
                                                            <tr v-else class="bg-[#f0faf6]">
                                                                <td class="px-3 py-2">
                                                                    <input type="number" min="1" step="1" v-model.number="editingItem.line_no" class="w-16 px-2 py-1 border border-[#e5e4df] rounded text-sm focus:border-[#0F5C4D] focus:ring-[#0F5C4D]" />
                                                                </td>
                                                                <td class="px-3 py-2 space-y-1">
                                                                                                                                <ItemAutocomplete
                                                                                                                                    v-model="editingItem.name_raw"
                                                                                                                                    :item-id="editingItem.item_id"
                                                                                                                                    @update:item-id="editingItem.item_id = $event"
                                                                                                                                    @select="(item) => { if (item.unit_id && !editingItem.unit_id) editingItem.unit_id = item.unit_id; }"
                                                                                                                                    placeholder="Nama item"
                                                                                                                                    input-class="w-full min-w-40 px-2 py-1.5 border border-[#e5e4df] rounded text-sm focus:border-[#0F5C4D] focus:ring-[#0F5C4D]"
                                                                                                                                />
                                                                                                                                <input type="text" v-model="editingItem.spec" placeholder="Spesifikasi (opsional)" maxlength="500" class="w-full min-w-40 px-2 py-1 border border-[#e5e4df] rounded text-xs focus:border-[#0F5C4D] focus:ring-[#0F5C4D]" />
                                                                                                                                <input type="text" v-model="editingItem.notes" placeholder="Catatan (opsional)" class="w-full min-w-40 px-2 py-1 border border-[#e5e4df] rounded text-xs focus:border-[#0F5C4D] focus:ring-[#0F5C4D]" />
                                                                                                                            </td>
                                                                <td class="px-3 py-2">
                                                                    <input type="number" min="1" v-model.number="editingItem.quantity" class="w-20 px-2 py-1 border border-[#e5e4df] rounded text-sm" />
                                                                </td>
                                                                <td class="px-3 py-2">
                                                                    <SelectInput v-model="editingItem.unit_id" :options="units" placeholder="Satuan" />
                                                                </td>
                                                                <td class="px-3 py-2">
                                                                    <div class="flex items-center gap-1.5">
                                                                        <SelectInput
                                                                            v-model="editingItem.availability"
                                                                            :options="[
                                                                                { value: 'ready', label: 'Ready' },
                                                                                { value: 'indent', label: 'Indent' },
                                                                            ]"
                                                                            class="w-24"
                                                                        />
                                                                        <template v-if="String(editingItem.availability).toLowerCase() === 'indent'">
                                                                            <span class="text-xs text-[#4a4a46]">·</span>
                                                                            <input
                                                                                type="number"
                                                                                v-model.number="editingItem.lead_time"
                                                                                min="0"
                                                                                max="3650"
                                                                                placeholder="30"
                                                                                class="w-16 px-2 py-1 border border-[#e5e4df] rounded text-xs focus:border-[#0F5C4D] focus:ring-[#0F5C4D]"
                                                                            />
                                                                            <SelectInput v-model="editingItem.lead_time_unit" :options="leadTimeUnits.map(({ value, label }) => ({ value, label }))" class="w-24" />
                                                                        </template>
                                                                    </div>
                                                                </td>
                                                                <td class="px-3 py-2 text-[#4a4a46]">{{ vendorNameOf(it) || '-' }}</td>
                                                                <td class="px-3 py-2 text-[#4a4a46]">-</td>
                                                                <td v-if="hasAnyDelegation(req)" class="px-3 py-2 text-[#4a4a46] text-xs">{{ req.pic?.name ?? '-' }}</td>
                                                                <td class="px-3 py-2">
                                                                    <div class="flex items-center justify-end gap-2">
                                                                        <button @click="saveItem" class="text-xs font-medium text-[#0F5C4D] hover:underline">Simpan</button>
                                                                        <button @click="editingItem = null" class="text-xs text-[#4a4a46] hover:underline">Batal</button>
                                                                    </div>
                                                                </td>
                                                            </tr>

                                                            <!-- Item Detail Row (Price Options) -->
                                                            <tr
                                                                v-if="expandedItemId === it.id && (!editingItem || editingItem.id !== it.id)"
                                                            >
                                                                <td colspan="9" class="p-0 bg-[#fbfbf8]">
                                                                    <div class="px-4 py-3 border-t border-[#e5e4df] space-y-4">
                                                                        <!-- Remark / Deskripsi (baris bisa ditambah, tiap baris bisa dipilih dicetak) -->
                                                                        <div class="space-y-2">
                                                                            <div class="flex items-center justify-between">
                                                                                <span class="text-xs font-semibold uppercase tracking-wide text-[#4a4a46]">Remark / Deskripsi</span>
                                                                                <button
                                                                                    v-if="req.can?.update"
                                                                                    type="button"
                                                                                    @click.stop="addRemarkRow(req)"
                                                                                    class="text-xs font-medium text-[#0F5C4D] hover:underline"
                                                                                >+ Tambah Baris</button>
                                                                            </div>

                                                                            <div v-if="remarkColumnsOf(req).length" class="space-y-1.5">
                                                                                <div
                                                                                    v-for="(col, idx) in remarkColumnsOf(req)"
                                                                                    :key="'rv-' + it.id + '-' + col.id"
                                                                                    class="flex items-start gap-2 bg-white border border-[#e5e4df] rounded-lg px-2.5 py-1.5"
                                                                                >
                                                                                    <span class="text-[10px] font-semibold text-[#4a4a46] mt-2 w-3 shrink-0">{{ idx + 1 }}</span>
                                                                                    <div class="w-32 shrink-0 pt-1.5 space-y-1">
                                                                                                                                                                            <span class="block text-[11px] font-medium text-[#1f1e1d]">Remark / Deskripsi</span>
                                                                                                                                                                            <button
                                                                                                                                                                            v-if="req.can?.update"
                                                                                                                                                                            type="button"
                                                                                                                                                                            @click.stop="togglePrintOnQuotation(req, it, col)"
                                                                                                                                                                                :title="remarkPrintEnabled(it, col) ? 'Klik untuk tidak dicetak pada penawaran' : 'Klik untuk dicetak pada penawaran'"
                                                                                                                                                                                class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded-full font-medium transition cursor-pointer text-[10px] shrink-0"
                                                                                                                                                                                :class="remarkPrintEnabled(it, col) ? 'bg-[#0F5C4D] text-white hover:bg-[#0d4d41]' : 'bg-gray-200 text-gray-600 hover:bg-gray-300'"
                                                                                                                                                                            >
                                                                                                                                                                                <svg v-if="remarkPrintEnabled(it, col)" class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                                                                                                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7" />
                                                                                                                                                                                </svg>
                                                                                                                                                                                <svg v-else class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                                                                                                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12" />
                                                                                                                                                                                </svg>
                                                                                                                                                                                <span>{{ remarkPrintEnabled(it, col) ? 'Cetak' : 'Off' }}</span>
                                                                                                                                                                            </button>
                                                                                                                                                                        </div>
                                                                                    <textarea
                                                                                        rows="2"
                                                                                        :value="remarkValueOf(it, col)"
                                                                                        :readonly="!req.can?.update"
                                                                                        maxlength="500"
                                                                                        @click.stop
                                                                                        @focus="focusRemarkValue(it, col)"
                                                                                        @input="req.can?.update && saveRemarkValue(req, it, col, $event.target.value)"
                                                                                        @blur="req.can?.update && blurRemarkValue(req, it, col)"
                                                                                        placeholder="Isi detail spesifikasi atau keterangan item..."
                                                                                        class="flex-1 min-w-0 px-2 py-1 border border-[#e5e4df] rounded text-xs leading-5 resize-y focus:outline-none focus:ring-1 focus:ring-[#0F5C4D]"
                                                                                    ></textarea>
                                                                                    <button
                                                                                        v-if="req.can?.update"
                                                                                        type="button"
                                                                                        @click.stop="confirmDeleteRemarkColumn(req, col)"
                                                                                        title="Hapus baris ini"
                                                                                        class="text-gray-400 hover:text-red-600 font-bold leading-none transition shrink-0 mt-1"
                                                                                    >×</button>
                                                                                </div>
                                                                            </div>
                                                                            <p v-else class="px-3 py-2 text-xs text-[#4a4a46] bg-white border border-dashed border-[#e5e4df] rounded-lg">Belum ada baris remark. Klik "+ Tambah Baris".</p>
                                                                            <p v-if="remarkErr(req)" class="text-xs text-red-600">{{ remarkErr(req) }}</p>
                                                                        </div>

                                                                        <!-- Opsi Harga -->
                                                                        <div class="space-y-2 pt-3 border-t border-[#e5e4df]">
                                                                            <div class="flex items-center justify-between">
                                                                                <span class="text-xs font-semibold uppercase tracking-wide text-[#4a4a46]">Opsi Sumber & Harga</span>
                                                                                <button 
                                                                                    v-if="req.can?.update" 
                                                                                    type="button" 
                                                                                    :disabled="isPriceBusy(req) || !it.item_id" 
                                                                                    :title="!it.item_id ? 'Item belum di-map ke master. Link item terlebih dahulu.' : `Tambah opsi harga untuk ${it.name || it.description || 'item'}`"
                                                                                    :aria-label="`Tambah opsi harga untuk ${it.name || it.description || 'item'}`" 
                                                                                    @click.stop="openAddPriceOption(req, it)" 
                                                                                    class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-[#0F5C4D] bg-[#0F5C4D] px-3 py-1.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#0B4A3D] hover:border-[#0B4A3D] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0F5C4D] focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:border-[#A9B5AF] disabled:bg-[#E8EDE9] disabled:text-[#66736C] disabled:shadow-none"
                                                                                ><span aria-hidden="true" class="text-lg leading-none">+</span>Tambah opsi</button>
                                                                            </div>
                                                                            <p v-if="!it.item_id" class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded px-2 py-1.5">
                                                                                <span class="font-medium">⚠</span> Item belum di-link ke master. Mapping item diperlukan sebelum input harga.
                                                                            </p>

                                                                            <div v-if="priceOptionsOf(it).length" class="space-y-1.5">
                                                                                <div
                                                                                    v-for="opt in priceOptionsOf(it)"
                                                                                    :key="opt.id"
                                                                                    class="rounded-lg border transition"
                                                                                    :class="editingPriceOptionId === opt.id ? 'border-[#0F5C4D] bg-[#f7fbf9] p-3' : 'flex items-center gap-3 px-3 py-2 border-[#e5e4df] hover:bg-white'"
                                                                                >
                                                                                    <template v-if="editingPriceOptionId === opt.id">
                                                                                        <div class="space-y-2.5" @click.stop @keydown.esc.stop="cancelInlinePriceOptionEdit">
                                                                                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-2">
                                                                                                <div class="sm:col-span-3">
                                                                                                    <label class="block text-[11px] font-medium text-[#4a4a46] mb-0.5">Jenis Sumber</label>
                                                                                                    <SelectInput v-model="editingPriceOptionForm.kind" :options="kindOpts" class="w-full text-xs" />
                                                                                                </div>
                                                                                                <div class="sm:col-span-5">
                                                                                                    <label class="block text-[11px] font-medium text-[#4a4a46] mb-0.5">{{ editingPriceOptionForm.kind === 'vendor' ? 'Nama Vendor *' : 'Label / Nama Sumber *' }}</label>
                                                                                                    <VendorAutocomplete
                                                                                                        v-if="editingPriceOptionForm.kind === 'vendor'"
                                                                                                        v-model="editingPriceOptionForm.label"
                                                                                                        v-model:vendorId="editingPriceOptionForm.vendor_id"
                                                                                                        placeholder="Ketik nama vendor..."
                                                                                                        input-class="w-full px-2 py-1.5 border border-[#e5e4df] rounded text-xs bg-white focus:border-[#0F5C4D] focus:ring-[#0F5C4D]"
                                                                                                    />
                                                                                                    <input
                                                                                                        v-else
                                                                                                        v-model="editingPriceOptionForm.label"
                                                                                                        type="text"
                                                                                                        maxlength="128"
                                                                                                        placeholder="Contoh: Stok Gudang..."
                                                                                                        class="w-full px-2 py-1.5 border border-[#e5e4df] rounded text-xs bg-white focus:border-[#0F5C4D] focus:ring-[#0F5C4D]"
                                                                                                    />
                                                                                                </div>
                                                                                                <div class="sm:col-span-4">
                                                                                                    <label class="block text-[11px] font-medium text-[#4a4a46] mb-0.5">Merek / Brand</label>
                                                                                                    <input
                                                                                                        v-model="editingPriceOptionForm.brand"
                                                                                                        type="text"
                                                                                                        maxlength="128"
                                                                                                        placeholder="Opsional"
                                                                                                        class="w-full px-2 py-1.5 border border-[#e5e4df] rounded text-xs bg-white focus:border-[#0F5C4D] focus:ring-[#0F5C4D]"
                                                                                                    />
                                                                                                </div>
                                                                                            </div>

                                                                                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-2">
                                                                                                <div class="sm:col-span-3">
                                                                                                    <label class="block text-[11px] font-medium text-[#4a4a46] mb-0.5">Mata Uang</label>
                                                                                                    <SelectInput v-model="editingPriceOptionForm.currency_code" :options="currencyOptions" class="w-full text-xs" />
                                                                                                </div>
                                                                                                <div class="sm:col-span-3">
                                                                                                    <label class="block text-[11px] font-medium text-[#4a4a46] mb-0.5">Harga Pokok ({{ editingPriceOptionForm.currency_code }}) *</label>
                                                                                                    <input
                                                                                                        v-model="editingPriceOptionForm.cost_price"
                                                                                                        type="number"
                                                                                                        min="0"
                                                                                                        step="any"
                                                                                                        placeholder="0"
                                                                                                        class="w-full px-2 py-1.5 border border-[#e5e4df] rounded text-xs font-mono bg-white focus:border-[#0F5C4D] focus:ring-[#0F5C4D]"
                                                                                                        @keydown.enter.prevent="saveInlinePriceOptionEdit(req, opt)"
                                                                                                    />
                                                                                                </div>
                                                                                                <div v-if="isForeignCurrency(editingPriceOptionForm.currency_code)" class="sm:col-span-3">
                                                                                                    <label class="block text-[11px] font-medium text-[#4a4a46] mb-0.5">Kurs 1 {{ editingPriceOptionForm.currency_code }} = berapa IDR? *</label>
                                                                                                    <input v-model="editingPriceOptionForm.exchange_rate" type="number" min="0.0001" step="any" class="w-full px-2 py-1.5 border border-[#e5e4df] rounded text-xs font-mono bg-white focus:border-[#0F5C4D] focus:ring-[#0F5C4D]" />
                                                                                                </div>
                                                                                                <div class="sm:col-span-3 text-[10px] text-[#6b6a65] self-end pb-2">
                                                                                                    ≈ {{ formatCurrency(toIdrAmount(editingPriceOptionForm.cost_price, editingPriceOptionForm.currency_code, editingPriceOptionForm.exchange_rate)) }} IDR
                                                                                                </div>
                                                                                                <div class="sm:col-span-3">
                                                                                                    <label class="block text-[11px] font-medium text-[#4a4a46] mb-0.5">Pajak</label>
                                                                                                    <SelectInput v-model="editingPriceOptionForm.tax_rate_id" :options="taxOptions" placeholder="Tanpa Pajak" class="w-full text-xs" />
                                                                                                </div>
                                                                                                <div class="sm:col-span-2">
                                                                                                    <label class="block text-[11px] font-medium text-[#4a4a46] mb-0.5">Diskon (%)</label>
                                                                                                    <input
                                                                                                        v-model.number="editingPriceOptionForm.discount_pct"
                                                                                                        type="number"
                                                                                                        min="0"
                                                                                                        max="100"
                                                                                                        step="any"
                                                                                                        placeholder="0"
                                                                                                        class="w-full px-2 py-1.5 border border-[#e5e4df] rounded text-xs font-mono bg-white focus:border-[#0F5C4D] focus:ring-[#0F5C4D]"
                                                                                                        @keydown.enter.prevent="saveInlinePriceOptionEdit(req, opt)"
                                                                                                    />
                                                                                                </div>
                                                                                                <div class="sm:col-span-3">
                                                                                                    <label class="block text-[11px] font-medium text-[#4a4a46] mb-0.5">Ketersediaan</label>
                                                                                                    <div class="flex items-center gap-1.5">
                                                                                                        <SelectInput
                                                                                                            v-model="editingPriceOptionForm.availability"
                                                                                                            :options="[
                                                                                                                { value: 'ready', label: 'Ready' },
                                                                                                                { value: 'indent', label: 'Indent' },
                                                                                                            ]"
                                                                                                            class="flex-1 text-xs"
                                                                                                        />
                                                                                                        <template v-if="editingPriceOptionForm.availability === 'indent'">
                                                                                                            <input
                                                                                                                v-model.number="editingPriceOptionForm.lead_time_days"
                                                                                                                type="number"
                                                                                                                min="0"
                                                                                                                max="3650"
                                                                                                                placeholder="30"
                                                                                                                class="w-16 px-2 py-1.5 border border-[#e5e4df] rounded text-xs bg-white focus:border-[#0F5C4D] focus:ring-[#0F5C4D]"
                                                                                                            />
                                                                                                            <SelectInput v-model="editingPriceOptionForm.lead_time_unit" :options="leadTimeUnits.map(({ value, label }) => ({ value, label }))" class="w-24 shrink-0" />
                                                                                                        </template>
                                                                                                    </div>
                                                                                                </div>
                                                                                            </div>

                                                                                            <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                                                                                <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                                                                                    <input
                                                                                                        type="checkbox"
                                                                                                        v-model="editingPriceOptionForm.price_includes_tax"
                                                                                                        class="rounded border-[#e5e4df] text-[#0F5C4D] focus:ring-[#0F5C4D]"
                                                                                                    />
                                                                                                    <span class="text-[#1f1e1d]">Harga sudah termasuk pajak</span>
                                                                                                </label>
                                                                                                <div class="text-[11px] text-[#4a4a46] font-mono">
                                                                                                    <template v-if="editingBreakdown.discount > 0">Diskon -{{ formatCurrency(editingBreakdown.discount) }} · </template>DPP {{ formatCurrency(editingBreakdown.dpp) }} · Pajak {{ formatCurrency(editingBreakdown.tax) }} · <span class="font-semibold text-[#0F5C4D]">Total {{ formatCurrency(editingBreakdown.total) }}</span>
                                                                                                </div>
                                                                                            </div>

                                                                                            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                                                                                                <input
                                                                                                    v-model="editingPriceOptionForm.note"
                                                                                                    type="text"
                                                                                                    maxlength="500"
                                                                                                    placeholder="Catatan tambahan (opsional)"
                                                                                                    class="flex-1 px-2 py-1.5 border border-[#e5e4df] rounded text-xs bg-white focus:border-[#0F5C4D] focus:ring-[#0F5C4D]"
                                                                                                    @keydown.enter.prevent="saveInlinePriceOptionEdit(req, opt)"
                                                                                                />
                                                                                                <div class="flex items-center justify-end gap-2 shrink-0">
                                                                                                    <button
                                                                                                        type="button"
                                                                                                        :disabled="isPriceBusy(req)"
                                                                                                        @click="cancelInlinePriceOptionEdit"
                                                                                                        class="px-2.5 py-1 text-xs text-[#4a4a46] hover:text-[#1f1e1d] border border-[#e5e4df] bg-white rounded disabled:opacity-50"
                                                                                                    >Batal</button>
                                                                                                    <button
                                                                                                        type="button"
                                                                                                        :disabled="isPriceBusy(req)"
                                                                                                        @click="saveInlinePriceOptionEdit(req, opt)"
                                                                                                        class="px-3 py-1 text-xs font-medium text-white bg-[#0F5C4D] hover:bg-[#0B4A3D] rounded disabled:opacity-50"
                                                                                                    >Simpan</button>
                                                                                                </div>
                                                                                            </div>
                                                                                        </div>
                                                                                    </template>

                                                                                    <template v-else>
                                                                                        <input
                                                                                            type="radio"
                                                                                            :name="'opt-' + it.id"
                                                                                            :checked="!!opt.is_selected"
                                                                                            :disabled="!req.can?.update"
                                                                                            @change="selectPriceOption(req, opt)"
                                                                                            class="text-[#0F5C4D] focus:ring-[#0F5C4D] disabled:opacity-60 cursor-pointer"
                                                                                        />
                                                                                        <div class="flex-1 min-w-0 cursor-pointer" @click="req.can?.update && !opt.is_selected && selectPriceOption(req, opt)">
                                                                                            <div class="text-sm font-medium text-[#1f1e1d] break-words">{{ opt.label || (opt.kind === 'vendor' ? 'Vendor' : 'Stok') }}</div>
                                                                                            <div class="text-xs text-[#4a4a46] flex flex-wrap items-center gap-x-1.5 gap-y-0.5">
                                                                                                <span>{{ opt.kind === 'vendor' ? 'Vendor' : (opt.kind === 'stock' ? 'Stok Internal' : 'Lainnya') }}</span>
                                                                                                <span v-if="opt.vendor?.name">· {{ opt.vendor.name }}</span>
                                                                                                <span v-if="opt.availability" class="inline-flex px-1.5 py-0.5 text-[10px] font-medium rounded" :class="opt.availability === 'indent' ? 'bg-amber-100 text-amber-800' : 'bg-green-100 text-green-800'">
                                                                                                    {{ opt.availability === 'indent' ? `Indent${opt.lead_time_days ? ` ${leadTimeLabel(opt.lead_time_days, opt.lead_time_unit)}` : ''}` : 'Ready' }}
                                                                                                </span>
                                                                                            </div>
                                                                                            <div v-if="opt.brand" class="mt-1 inline-flex items-center gap-1 rounded bg-[#f0faf6] px-2 py-0.5 text-xs text-[#0F5C4D]"><span class="font-semibold">Merek:</span> {{ opt.brand }}</div>
                                                                                            <div v-if="opt.note" class="mt-1 text-xs text-[#4a4a46] whitespace-pre-line">{{ opt.note }}</div>
                                                                                            <div v-if="(opt.attachments || []).length" class="mt-2 space-y-1">
                                                                                                <div v-for="att in opt.attachments" :key="att.id" class="flex items-center gap-2 rounded border border-[#e5e4df] bg-white px-2 py-1" @click.stop>
                                                                                                    <a v-if="att.is_image" :href="att.url" target="_blank" rel="noopener" class="shrink-0">
                                                                                                        <img :src="att.url" :alt="att.name" class="h-10 w-10 rounded object-cover border border-[#e5e4df]" />
                                                                                                    </a>
                                                                                                    <span v-else class="shrink-0 inline-flex h-10 w-10 items-center justify-center rounded bg-[#f0faf6] text-[10px] font-bold uppercase text-[#0F5C4D]">{{ att.extension }}</span>
                                                                                                    <div class="min-w-0 flex-1">
                                                                                                        <a :href="att.url" target="_blank" rel="noopener" class="block truncate text-xs font-medium text-[#0F5C4D] hover:underline">{{ att.name }}</a>
                                                                                                        <div class="text-[10px] text-[#4a4a46]">{{ (att.size / 1024 / 1024).toFixed(2) }} MB · {{ att.is_image ? 'Klik untuk lihat' : 'Klik untuk unduh' }}</div>
                                                                                                    </div>
                                                                                                    <button v-if="req.can?.update" type="button" @click.stop.prevent="deletePriceOptionAttachment(req, opt, att)" class="shrink-0 text-xs text-red-500 hover:text-red-700">Hapus</button>
                                                                                                </div>
                                                                                            </div>
                                                                                            <label v-if="req.can?.update" class="mt-2 inline-flex cursor-pointer items-center gap-1 text-[11px] font-medium text-[#0F5C4D] hover:underline" @click.stop>
                                                                                                <input type="file" class="hidden" accept=".pdf,.xls,.xlsx,.jpg,.jpeg" @change="uploadInlinePriceOptionAttachment(req, opt, $event)" />
                                                                                                {{ (opt.attachments || []).length ? 'Ganti lampiran' : '+ Lampiran (PDF/Excel/JPG, maks. 20 MB)' }}
                                                                                            </label>
                                                                                        </div>
                                                                                        <div class="text-right">
                                                                                            <div class="text-sm font-mono text-[#0F5C4D]">{{ formatCurrency(markedUpBreakdown(opt, req).total) }}</div>
                                                                                            <div class="text-[10px] text-[#4a4a46]">
                                                                                                <template v-if="Number(opt.discount_pct) > 0">
                                                                                                    Diskon {{ Number(opt.discount_pct) }}% · 
                                                                                                </template>
                                                                                                <template v-if="taxOf(opt) && Number(taxOf(opt).rate) > 0">
                                                                                                    {{ taxOf(opt).name }} · DPP {{ formatCurrency(markedUpBreakdown(opt, req).dpp) }}<span v-if="opt.price_includes_tax"> · termasuk</span>
                                                                                                </template>
                                                                                                <template v-else>Tanpa pajak</template>
                                                                                            </div>
                                                                                        </div>
                                                                                        <button v-if="req.can?.update" type="button" :disabled="isPriceBusy(req)" @click.stop="startInlinePriceOptionEdit(req, opt)" class="text-xs font-medium text-[#0F5C4D] hover:underline px-1 disabled:opacity-50">Edit</button>
                                                                                        <button v-if="req.can?.update" type="button" :disabled="isPriceBusy(req)" @click.stop="confirmDeletePriceOption(req, it, opt)" class="text-red-500 hover:text-red-700 text-lg leading-none px-1 disabled:opacity-50">×</button>
                                                                                    </template>
                                                                                </div>
                                                                            </div>

                                                                            <p v-else class="px-3 py-2 text-xs text-[#4a4a46]">Belum ada opsi harga untuk item ini.</p>
                                                                            <p v-if="priceErr(req)" class="text-xs text-red-600">{{ priceErr(req) }}</p>
                                                                        </div>
                                                                    </div>
                                                                </td>
                                                            </tr>
                                                        </template>

                                                        <!-- Baris tambah item baru: di luar v-for karena item baru belum punya id -->
                                                        <tr v-if="editingItem && !editingItem.id && editingItem.requestId === req.id" class="bg-[#f0faf6]">
                                                            <td class="px-3 py-2">
                                                                <input type="number" min="1" step="1" v-model.number="editingItem.line_no" placeholder="Auto" title="Kosongkan untuk isi nomor urut otomatis (mengisi nomor yang kosong dulu)" class="w-16 px-2 py-1 border border-[#e5e4df] rounded text-sm focus:border-[#0F5C4D] focus:ring-[#0F5C4D]" />
                                                            </td>
                                                            <td class="px-3 py-2 space-y-1">
                                                                                                                            <ItemAutocomplete
                                                                                                                                v-model="editingItem.name_raw"
                                                                                                                                :item-id="editingItem.item_id"
                                                                                                                                @update:item-id="editingItem.item_id = $event"
                                                                                                                                @select="(item) => { if (item.unit_id && !editingItem.unit_id) editingItem.unit_id = item.unit_id; }"
                                                                                                                                placeholder="Nama item"
                                                                                                                                input-class="w-full min-w-40 px-2 py-1.5 border border-[#e5e4df] rounded text-sm focus:border-[#0F5C4D] focus:ring-[#0F5C4D]"
                                                                                                                            />
                                                                                                                            <input type="text" v-model="editingItem.spec" placeholder="Spesifikasi (opsional)" maxlength="500" class="w-full min-w-40 px-2 py-1 border border-[#e5e4df] rounded text-xs focus:border-[#0F5C4D] focus:ring-[#0F5C4D]" />
                                                                                                                            <input type="text" v-model="editingItem.notes" placeholder="Catatan (opsional)" class="w-full min-w-40 px-2 py-1 border border-[#e5e4df] rounded text-xs focus:border-[#0F5C4D] focus:ring-[#0F5C4D]" />
                                                                                                                        </td>
                                                            <td class="px-3 py-2">
                                                                <input type="number" min="1" v-model.number="editingItem.quantity" class="w-20 px-2 py-1 border border-[#e5e4df] rounded text-sm" />
                                                            </td>
                                                            <td class="px-3 py-2">
                                                                <SelectInput v-model="editingItem.unit_id" :options="units" placeholder="Satuan" />
                                                            </td>
                                                            <td class="px-3 py-2">
                                                                <div class="flex items-center gap-1.5">
                                                                    <SelectInput v-model="editingItem.availability" :options="[{ value: 'ready', label: 'Ready' }, { value: 'indent', label: 'Indent' }]" class="w-24" />
                                                                    <template v-if="String(editingItem.availability).toLowerCase() === 'indent'">
                                                                        <input type="number" v-model.number="editingItem.lead_time" min="0" max="3650" placeholder="30" class="w-16 px-2 py-1 border border-[#e5e4df] rounded text-xs focus:border-[#0F5C4D] focus:ring-[#0F5C4D]" />
                                                                        <SelectInput v-model="editingItem.lead_time_unit" :options="leadTimeUnits.map(({ value, label }) => ({ value, label }))" class="w-24" />
                                                                    </template>
                                                                </div>
                                                            </td>
                                                            <td class="px-3 py-2 text-[#4a4a46]">-</td>
                                                            <td class="px-3 py-2">
                                                                <div class="flex items-center justify-end gap-2">
                                                                    <button @click="saveItem" class="text-xs font-medium text-[#0F5C4D] hover:underline">Simpan</button>
                                                                    <button @click="editingItem = null" class="text-xs text-[#4a4a46] hover:underline">Batal</button>
                                                                </div>
                                                            </td>
                                                        </tr>

                                                        <tr v-if="!detailFor(req).items?.length && !editingItem && !detailLoading(req)" class="bg-[#f0faf6]">
                                                            <td colspan="9" class="px-3 py-6 text-center text-[#4a4a46]">Belum ada item. Klik "Tambah Item".</td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                            <InputError :message="versionErrors.item" class="mt-2" />
                                        </section>

                                                                                <section class="border-t border-[#e5e4df] pt-4">
                                                                                    <div class="flex items-start justify-between gap-4 mb-3">
                                                                                        <div>
                                                                                            <h4 class="font-semibold text-[#1f1e1d]">Lampiran</h4>
                                                                                            <p class="text-xs text-[#4a4a46] mt-1">PDF, Excel (.xls/.xlsx), atau gambar JPG/JPEG. Maks. 20 MB per file.</p>
                                                                                        </div>
                                                                                        <div class="flex items-center gap-2" v-if="req.can?.update">
                                                                                            <input :ref="el => { if (el) attachmentInputs[req.id] = el }" type="file" multiple accept=".pdf,.xls,.xlsx,.jpg,.jpeg" class="hidden" @change="uploadRequestAttachments(req, $event)" />
                                                                                            <button type="button" @click="attachmentInputs[req.id]?.click()" :disabled="uploadingRequestId === req.id" class="px-3 py-1.5 text-sm font-medium text-white bg-[#0F5C4D] rounded-lg hover:bg-[#0d4d41] transition disabled:opacity-60">
                                                                                                {{ uploadingRequestId === req.id ? 'Mengunggah…' : '+ Unggah File' }}
                                                                                            </button>
                                                                                        </div>
                                                                                    </div>

                                                                                    <p v-if="attachmentErrors[req.id]" class="text-sm text-red-600 mb-3">{{ attachmentErrors[req.id] }}</p>

                                                                                    <div class="divide-y divide-[#e5e4df] border border-[#e5e4df] rounded-lg overflow-hidden">
                                                                                        <div v-for="a in attachmentListFor(req)" :key="a.id" class="flex items-center justify-between gap-3 px-3 py-2.5">
                                                                                            <div class="flex items-center gap-3 min-w-0">
                                                                                                <span class="shrink-0 w-8 h-8 rounded-md grid place-items-center text-[10px] font-bold uppercase"
                                                                                                      :class="{
                                                                                                          'bg-red-50 text-red-600': a.extension === 'pdf',
                                                                                                          'bg-green-50 text-green-700': a.extension === 'xls' || a.extension === 'xlsx',
                                                                                                          'bg-blue-50 text-blue-600': a.extension === 'jpg' || a.extension === 'jpeg',
                                                                                                      }">
                                                                                                    {{ a.extension }}
                                                                                                </span>
                                                                                                <div class="min-w-0">
                                                                                                    <a :href="a.url" class="block text-sm font-medium text-[#0F5C4D] hover:underline truncate" :title="a.name">{{ a.name }}</a>
                                                                                                    <span class="text-xs text-[#4a4a46]">{{ formatBytes(a.size) }}</span>
                                                                                                </div>
                                                                                            </div>
                                                                                            <div class="flex items-center gap-2 shrink-0">
                                                                                                <a :href="a.url" class="text-xs px-2 py-1 rounded border border-[#e5e4df] text-[#4a4a46] hover:bg-[#faf9f5]">Unduh</a>
                                                                                                <button v-if="req.can?.update" type="button" @click="deleteAttachment(req, a)"
                                                                                                        class="text-xs px-2 py-1 rounded border border-red-200 text-red-600 hover:bg-red-50">
                                                                                                    Hapus
                                                                                                </button>
                                                                                            </div>
                                                                                        </div>
                                                                                        <div v-if="!attachmentListFor(req).length" class="px-3 py-6 text-center text-sm text-[#4a4a46]">
                                                                                            Belum ada lampiran.
                                                                                        </div>
                                                                                    </div>
                                                                                </section>

                                                                                <section class="border-t border-[#e5e4df] pt-4">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <a
                                                    v-if="['approved', 'sent', 'complete'].includes(req.extraction_status)"
                                                    :href="route('print.request-quotation', req.id)"
                                                    target="_blank"
                                                    class="px-3 py-1.5 text-sm font-medium rounded-lg border border-[#0F5C4D] text-[#0F5C4D] hover:bg-[#ecf7f5] transition"
                                                >
                                                    Cetak Quotation A4
                                                </a>
                                                <a
                                                    :href="route('print.request-rfq', req.id)"
                                                    target="_blank"
                                                    class="px-3 py-1.5 text-sm font-medium rounded-lg border border-[#4b6a62] text-[#4b6a62] hover:bg-[#f4f9f7] transition"
                                                >
                                                    Preview RFQ
                                                </a>
                                                <a
                                                    :href="route('print.request-rfq', req.id) + '?format=pdf'"
                                                    target="_blank"
                                                    class="px-3 py-1.5 text-sm font-medium rounded-lg bg-[#0F5C4D] text-white hover:bg-[#0d4d41] transition"
                                                >
                                                    Unduh PDF RFQ
                                                </a>
                                                <template v-if="hasAnyDelegation(req)">
                                                    <span class="text-xs text-[#4a4a46] mx-2 self-center">Per PIC:</span>
                                                    <a
                                                        v-for="pic in uniquePicsInRequest(req)"
                                                        :key="pic.id"
                                                        :href="printRfqFor(req, pic.id)"
                                                        target="_blank"
                                                        class="px-3 py-1.5 text-sm font-medium rounded-lg border border-[#4b6a62] text-[#4b6a62] hover:bg-[#f4f9f7] transition"
                                                    >
                                                        Preview RFQ {{ pic.name }}
                                                    </a>
                                                    <a
                                                        v-for="pic in uniquePicsInRequest(req)"
                                                        :key="'pdf-'+pic.id"
                                                        :href="printRfqFor(req, pic.id) + '&format=pdf'"
                                                        target="_blank"
                                                        class="px-3 py-1.5 text-sm font-medium rounded-lg border border-[#4b6a62] text-[#4b6a62] hover:bg-[#f4f9f7] transition"
                                                    >
                                                        PDF {{ pic.name }}
                                                    </a>
                                                </template>
                                                <button
                                                    v-if="req.can?.delete"
                                                    type="button"
                                                    @click="confirmDeleteRequest(req)"
                                                    class="px-3 py-1.5 text-sm font-medium rounded-lg border border-red-300 text-red-600 hover:bg-red-50 transition"
                                                >
                                                    Hapus Request
                                                </button>
                                                <template v-for="action in ['review', 'price', 'submit', 'approve', 'return', 'unapprove', 'send', 'complete', 'cancel', 'uncancel']" :key="action">
                                                    <button
                                                        v-if="canTransition(req, action)"
                                                        @click="openStatusModal(req, action)"
                                                        class="px-3 py-1.5 text-sm font-medium rounded-lg transition"
                                                        :class="actionVariant(action) === 'primary' ? 'bg-[#0F5C4D] text-white hover:bg-[#0d4d41]'
                                                            : actionVariant(action) === 'danger' ? 'bg-red-600 text-white hover:bg-red-500'
                                                            : 'bg-white border border-[#e5e4df] text-[#4a4a46] hover:bg-[#faf9f5]'"
                                                    >
                                                        {{ actionLabels[action] }}
                                                    </button>
                                                </template>
                                                <span class="text-xs text-[#4a4a46] ml-auto">versi {{ req.version }}</span>
                                            </div>
                                            <InputError :message="versionErrors.transition" class="mt-2" />
                                        </section>
                                    </div>
                                </td>
                            </tr>
                        </template>

                        <tr v-if="!items.data.length">
                            <td colspan="8" class="px-4 py-10 text-center text-[#4a4a46]">Tidak ada request ditemukan.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="viewMode === 'kanban'" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 mt-4">
                <section v-for="group in statusViewRows" :key="group.key" class="rounded-xl border border-[#e5e4df] bg-[#faf9f5] p-3 min-h-40">
                    <header class="flex items-center justify-between mb-3">
                        <h3 class="font-semibold text-sm text-[#1f1e1d]">{{ group.label }}</h3>
                        <span class="text-xs rounded-full bg-white border border-[#e5e4df] px-2 py-0.5">{{ group.count }}</span>
                    </header>
                    <div class="space-y-2">
                        <button v-for="req in group.requests" :key="req.id" type="button" @click="toggleExpand(req)" class="w-full text-left rounded-lg bg-white border border-[#e5e4df] p-3 hover:border-[#0F5C4D] transition">
                            <div class="font-semibold text-sm text-[#0F5C4D]">{{ req.request_number }}</div>
                            <div class="text-xs text-[#4a4a46] mt-1">{{ req.customer?.name || '-' }} · {{ req.vessel?.name || req.vessel_name_custom || '-' }}</div>
                            <div class="flex justify-between text-xs text-[#4a4a46] mt-2"><span>{{ req.pic?.name || 'Tanpa PIC' }}</span><span>{{ req.items_count || 0 }} item</span></div>
                        </button>
                        <p v-if="!group.requests.length" class="text-xs text-[#9b9994] py-3 text-center">Tidak ada request</p>
                    </div>
                </section>
                <p v-if="!statusViewRows.length" class="text-sm text-[#4a4a46] col-span-full py-8 text-center">Tidak ada data pada halaman ini.</p>
            </div>

            <div v-else-if="viewMode === 'pivot'" class="overflow-x-auto mt-4">
                <table class="w-full text-sm">
                    <thead><tr class="border-b border-[#e5e4df] bg-[#faf9f5]"><th class="text-left px-3 py-2">PIC</th><th class="text-right px-3 py-2">Jumlah Request</th><th class="text-right px-3 py-2">Jumlah Item</th><th class="text-left px-3 py-2">Status</th></tr></thead>
                    <tbody class="divide-y divide-[#e5e4df]">
                        <tr v-for="row in picPivotRows" :key="row.name">
                            <td class="px-3 py-2">{{ row.name }}</td>
                            <td class="px-3 py-2 text-right">{{ row.requests }}</td>
                            <td class="px-3 py-2 text-right">{{ row.items }}</td>
                            <td class="px-3 py-2">
                                <div class="flex flex-wrap gap-1">
                                    <span v-for="(count, status) in row.statuses" :key="status" :class="['inline-flex items-center px-2 py-0.5 rounded text-xs font-medium', getBadgeClass(status)]">
                                        {{ statusLabel(status) }} {{ count }}
                                    </span>
                                    <span v-if="!Object.keys(row.statuses).length" class="text-xs text-[#9b9994]">—</span>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!picPivotRows.length"><td colspan="4" class="px-3 py-8 text-center text-[#4a4a46]">Tidak ada data.</td></tr>
                        <tr v-if="picPivotRows.length && picPivotTotals" class="border-t-2 border-[#1f1e1d] font-semibold bg-[#faf9f5]">
                            <td class="px-3 py-2">Total</td>
                            <td class="px-3 py-2 text-right">{{ picPivotTotals.requests }}</td>
                            <td class="px-3 py-2 text-right">{{ picPivotTotals.items }}</td>
                            <td class="px-3 py-2 text-[#4a4a46] text-xs">Ringkasan seluruh filter aktif</td>
                        </tr>
                    </tbody>
                </table>
                <p class="text-xs text-[#9b9994] mt-2">Ringkasan dihitung dari seluruh hasil filter aktif.</p>
            </div>

            <div v-else-if="viewMode === 'graph'" class="space-y-3 mt-4 max-w-3xl">
                <div v-for="row in statusViewRows" :key="row.key" class="grid grid-cols-[8rem_1fr_3rem] items-center gap-3 text-sm">
                    <span class="truncate text-[#4a4a46]">{{ row.label }}</span>
                    <div class="h-3 rounded-full bg-[#f0efea] overflow-hidden"><div class="h-full rounded-full bg-[#0F5C4D] transition-all" :style="{ width: `${(row.count / maxStatusCount) * 100}%` }"></div></div>
                    <span class="text-right font-medium">{{ row.count }}</span>
                </div>
                <p v-if="!statusViewRows.length" class="text-sm text-[#4a4a46] py-8 text-center">Tidak ada data pada halaman ini.</p>
                <p class="text-xs text-[#9b9994]">Jumlah request per status, dihitung dari data halaman aktif.</p>
            </div>

            <Pagination :links="items.links" class="mt-4" v-if="viewMode === 'table' && items.last_page > 1" />
        </div>

        <Modal :show="showDeleteModal" @close="showDeleteModal = false" maxWidth="sm">
            <div class="p-6">
                <h3 class="text-base font-semibold text-[#1f1e1d] mb-2">Hapus item ini?</h3>
                <p class="text-sm text-[#4a4a46] mb-3">Item akan dihapus dari request dan riwayatnya tetap tersimpan.</p>
                <InputLabel value="Alasan penghapusan" />
                <TextInput v-model="deleteReason" class="w-full mt-1 mb-2" required />
                <InputError :message="versionErrors.item" />
                <div class="flex justify-end gap-2">
                    <SecondaryButton @click="showDeleteModal = false">Batal</SecondaryButton>
                    <DangerButton @click="deleteItem">Hapus</DangerButton>
                </div>
            </div>
        </Modal>

        <Modal :show="showStatusModal" @close="showStatusModal = false" maxWidth="md">
            <div class="p-6">
                <h3 class="text-base font-semibold text-[#1f1e1d] mb-1">{{ actionLabels[pendingTransition?.action] }} — {{ pendingTransition?.request?.request_number }}</h3>
                <p class="text-sm text-[#4a4a46] mb-4">Status saat ini: {{ statusLabel(pendingTransition?.request?.extraction_status) }}</p>

                <div v-if="needsReason(pendingTransition?.action)" class="mb-4">
                    <InputLabel :value="pendingTransition?.action === 'cancel' ? 'Alasan pembatalan (wajib)' : 'Alasan penolakan harga (wajib)'" />
                    <textarea
                        v-model="statusReason"
                        rows="3"
                        :placeholder="pendingTransition?.action === 'cancel' ? 'Contoh: PO dibatalkan oleh vendor / duplikat PR' : 'Contoh: harga di atas HPS'"
                        class="mt-1 w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-[#0F5C4D] focus:border-transparent"
                    />
                    <p class="mt-1 text-xs text-[#4a4a46]">Alasan disimpan pada audit log dan ditampilkan pada riwayat status.</p>
                </div>

                <InputError :message="versionErrors.transition" class="mb-4" />

                <div class="flex justify-end gap-2">
                    <SecondaryButton @click="showStatusModal = false">Batal</SecondaryButton>
                    <button
                        @click="executeTransition"
                        :disabled="processingTransition"
                        class="px-4 py-2 text-sm font-medium rounded-lg transition disabled:opacity-60 disabled:cursor-not-allowed"
                        :class="actionVariant(pendingTransition?.action) === 'danger' ? 'bg-red-600 text-white hover:bg-red-500' : 'bg-[#0F5C4D] text-white hover:bg-[#0d4d41]'"
                    >
                        {{ processingTransition ? 'Memproses...' : actionLabels[pendingTransition?.action] }}
                    </button>
                </div>
            </div>
        </Modal>

        <!-- Add Remark Column Modal -->
        <Modal :show="showRemarkColumnModal" @close="showRemarkColumnModal = false" maxWidth="md">
            <div class="p-6">
                <h3 class="text-base font-semibold text-[#1f1e1d] mb-1">Tambah Kolom Keterangan Dinamis</h3>
                <p class="text-xs text-[#4a4a46] mb-4">Kolom kustom untuk mencatat spesifikasi, nomor referensi, atau detail tambahan per item.</p>

                <div class="space-y-4">
                    <div>
                        <InputLabel value="Nama Kolom *" />
                        <TextInput
                            v-model="remarkColumnForm.label"
                            placeholder="Contoh: Part Number, Serial Number, Catatan Teknis..."
                            class="mt-1 w-full"
                            @keydown.enter="submitRemarkColumn"
                        />
                    </div>
                    <div>
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input
                                type="checkbox"
                                v-model="remarkColumnForm.print_on_quotation"
                                class="rounded border-[#e5e4df] text-[#0F5C4D] focus:ring-[#0F5C4D]"
                            />
                            <span class="text-sm text-[#1f1e1d]">Cetak kolom ini pada dokumen Quotation</span>
                        </label>
                    </div>
                    <InputError :message="versionErrors.remarkColumn" />
                </div>

                <div class="flex justify-end gap-2 mt-6">
                    <SecondaryButton @click="showRemarkColumnModal = false">Batal</SecondaryButton>
                    <PrimaryButton @click="submitRemarkColumn">Simpan Kolom</PrimaryButton>
                </div>
            </div>
        </Modal>

        <!-- Delete Remark Column Modal -->
        <Modal :show="showDeleteColumnModal" @close="showDeleteColumnModal = false" maxWidth="sm">
            <div class="p-6">
                <h3 class="text-base font-semibold text-[#1f1e1d] mb-2">Hapus Kolom Keterangan</h3>
                <p class="text-sm text-[#4a4a46] mb-4">
                    Kolom <span class="font-semibold text-[#1f1e1d]">"{{ deletingColumn?.column?.label }}"</span> beserta seluruh isian pada item di request ini akan dihapus.
                </p>
                <div class="flex justify-end gap-2">
                    <SecondaryButton @click="showDeleteColumnModal = false">Batal</SecondaryButton>
                    <DangerButton @click="deleteRemarkColumn">Hapus Kolom</DangerButton>
                </div>
            </div>
        </Modal>

        <!-- Add Price Option Modal -->
        <Modal :show="showPriceOptionModal" @close="showPriceOptionModal = false" maxWidth="lg">
            <div class="p-6">
                <h3 class="text-base font-semibold text-[#1f1e1d] mb-1">Tambah Opsi Harga</h3>
                <p class="text-sm text-[#4a4a46] mb-4">
                    Item: <span class="font-medium text-[#1f1e1d]">{{ pendingPriceOptionItem?.item?.item?.name ?? pendingPriceOptionItem?.item?.name_raw ?? 'Item' }}</span>
                </p>

                <div class="mb-4 rounded-lg border border-[#d6e7e1] bg-[#f4faf8] p-3">
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <span class="text-xs font-semibold text-[#0F5C4D]">Referensi Harga — semua barang (urut kemiripan nama)</span>
                        <span class="text-[11px] text-[#4a4a46] shrink-0">
                            <template v-if="priceSuggestionsLoading">Memuat...</template>
                            <template v-else>{{ priceSuggestions.length }} data</template>
                        </span>
                    </div>
                    <div class="mb-2">
                        <input
                            v-model="priceSuggestionsSearchQuery"
                            type="text"
                            placeholder="Cari barang / vendor / brand / No. PR yang sudah ada di daftar harga..."
                            class="w-full px-2.5 py-1.5 border border-[#e5e4df] rounded-md text-xs focus:outline-none focus:ring-1 focus:ring-[#0F5C4D] focus:border-transparent bg-white"
                        />
                    </div>
                    <div v-if="priceSuggestions.length > 0" class="space-y-1.5 max-h-64 overflow-y-auto pr-1">
                        <div
                            v-for="s in priceSuggestions"
                            :key="s.id"
                            class="flex items-center justify-between gap-2 rounded border border-[#e5e4df] bg-white px-2.5 py-1.5 text-xs"
                            :class="s.similarity >= 90 ? 'border-l-4 border-l-emerald-500' : ''"
                        >
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="font-medium text-[#1f1e1d] truncate">{{ s.vendor_name || '-' }}</span>
                                    <span v-if="s.brand" class="text-[11px] text-[#4a4a46]">({{ s.brand }})</span>
                                    <span
                                        v-if="s.similarity >= 90"
                                        class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-semibold"
                                        :title="`Kemiripan nama barang ${s.similarity}%`"
                                    >{{ s.similarity }}% mirip</span>
                                    <span v-else class="text-[10px] text-[#8a8885]">{{ s.similarity }}%</span>
                                    <span v-if="s.is_own_pic" class="px-1.5 py-0.5 rounded bg-purple-100 text-purple-800 text-[10px] font-semibold">PIC Sendiri</span>
                                    <span v-if="s.is_approved" class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-semibold">Approved</span>
                                    <span v-else-if="s.is_other_pic" class="px-1.5 py-0.5 rounded bg-blue-100 text-blue-800 text-[10px] font-medium">PIC: {{ s.pic_name || 'Lain' }}</span>
                                </div>
                                <div class="text-[11px] text-[#4a4a46] mt-0.5">
                                    <span class="font-mono font-semibold text-[#0F5C4D]">{{ formatCurrency(s.cost_price) }}</span>
                                    · {{ s.tax_rate_name || 'Tanpa pajak' }}
                                    · {{ s.availability === 'indent' ? `Indent ${s.lead_time_days ? leadTimeLabel(s.lead_time_days, s.lead_time_unit) : '?'}` : 'Ready' }}
                                    <span v-if="s.request_number"> · {{ s.request_number }}</span>
                                    <span v-if="s.request_date"> ({{ s.request_date }})</span>
                                </div>
                                <div v-if="s.item_name || s.printed_remark" class="text-[11px] text-[#4b4a48] mt-0.5 truncate">
                                    <span class="font-medium">{{ s.item_name }}</span>
                                    <span v-if="s.printed_remark" class="text-[#4a4a46]"> · Remark cetak: {{ s.printed_remark }}</span>
                                </div>
                            </div>
                            <button
                                type="button"
                                class="shrink-0 px-2.5 py-1 rounded bg-[#0F5C4D] text-white text-[11px] font-medium hover:bg-[#0b4a3d] transition"
                                @click="applyPriceSuggestion(s)"
                            >
                                Pakai
                            </button>
                        </div>
                    </div>
                    <p v-else-if="!priceSuggestionsLoading" class="text-[11px] text-[#4a4a46] px-1 py-2">
                        {{ priceSuggestionsSearchQuery ? 'Tidak ada harga yang cocok dengan pencarian.' : 'Belum ada riwayat harga untuk ditampilkan.' }}
                    </p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
                    <div>
                        <InputLabel value="Jenis Sumber *" />
                        <SelectInput v-model="priceOptionForm.kind" :options="kindOpts" class="mt-1" />
                    </div>
                    <div v-if="priceOptionForm.kind === 'vendor'" class="sm:col-span-2">
                        <InputLabel value="Nama Vendor * (ketik untuk cari master atau tambah otomatis)" />
                        <VendorAutocomplete
                            v-model="priceOptionForm.label"
                            v-model:vendorId="priceOptionForm.vendor_id"
                            placeholder="Ketik nama vendor... (otomatis tersimpan ke master bila baru)"
                            input-class="mt-1 w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:border-[#0F5C4D] focus:ring-[#0F5C4D]"
                        />
                    </div>
                    <div v-else class="sm:col-span-2">
                        <InputLabel value="Label / Nama Sumber *" />
                        <TextInput
                            v-model="priceOptionForm.label"
                            placeholder="Contoh: Stok Gudang Surabaya, Sumber Lainnya..."
                            class="mt-1 w-full"
                        />
                    </div>
                    <div>
                        <InputLabel value="Merek / Brand (Opsional)" />
                        <TextInput
                            v-model="priceOptionForm.brand"
                            placeholder="Contoh: Yanmar, CAT, Mitsubishi..."
                            class="mt-1 w-full"
                        />
                    </div>
                    <div>
                        <InputLabel value="Ketersediaan Barang *" />
                        <div class="flex items-center gap-2 mt-1">
                            <SelectInput
                                v-model="priceOptionForm.availability"
                                :options="[
                                    { value: 'ready', label: 'Ready (Stok tersedia)' },
                                    { value: 'indent', label: 'Indent (Pesan ke vendor)' },
                                ]"
                                class="flex-1"
                            />
                            <template v-if="priceOptionForm.availability === 'indent'">
                                <TextInput
                                    v-model.number="priceOptionForm.lead_time_days"
                                    type="number"
                                    min="0"
                                    max="3650"
                                    placeholder="30"
                                    class="w-20"
                                />
                                <SelectInput v-model="priceOptionForm.lead_time_unit" :options="leadTimeUnits.map(({ value, label }) => ({ value, label }))" class="w-24 shrink-0" />
                            </template>
                        </div>
                    </div>
                    <div>
                        <InputLabel value="Mata Uang" />
                        <SelectInput v-model="priceOptionForm.currency_code" :options="currencyOptions" class="mt-1" />
                    </div>
                    <div>
                        <InputLabel :value="`Harga Pokok (${priceOptionForm.currency_code}) *`" />
                        <TextInput
                            v-model="priceOptionForm.cost_price"
                            type="number"
                            min="0"
                            step="any"
                            placeholder="0"
                            class="mt-1 w-full"
                        />
                    </div>
                    <div v-if="isForeignCurrency(priceOptionForm.currency_code)">
                        <InputLabel :value="`Kurs 1 ${priceOptionForm.currency_code} = berapa IDR? *`" />
                        <TextInput v-model="priceOptionForm.exchange_rate" type="number" min="0.0001" step="any" placeholder="Contoh: kurs hari ini" class="mt-1 w-full" />
                    </div>
                    <div class="flex items-end text-xs text-[#6b6a65] pb-2">
                        ≈ {{ formatCurrency(toIdrAmount(priceOptionForm.cost_price, priceOptionForm.currency_code, priceOptionForm.exchange_rate)) }} IDR
                    </div>
                    <div>
                        <InputLabel value="Pajak" />
                        <SelectInput
                            v-model="priceOptionForm.tax_rate_id"
                            :options="taxOptions"
                            placeholder="Tanpa Pajak"
                            class="mt-1"
                        />
                    </div>
                    <div>
                        <InputLabel value="Diskon (%)" />
                        <TextInput
                            v-model="priceOptionForm.discount_pct"
                            type="number"
                            min="0"
                            max="100"
                            step="any"
                            placeholder="0"
                            class="mt-1 w-full"
                        />
                    </div>
                    <div class="sm:col-span-2 rounded-lg border border-[#e5e4df] bg-[#faf9f5] px-3 py-2 space-y-1 text-sm">
                        <div v-if="formBreakdown.discount > 0" class="flex justify-between text-[#4a4a46]">
                            <span>Diskon ({{ Number(formBreakdown.discount_pct).toFixed(formBreakdown.discount_pct % 1 === 0 ? 0 : 2) }}%)</span>
                            <span class="font-mono text-red-600">-{{ formatCurrency(formBreakdown.discount) }}</span>
                        </div>
                        <div class="flex justify-between text-[#4a4a46]">
                            <span>DPP</span>
                            <span class="font-mono">{{ formatCurrency(formBreakdown.dpp) }}</span>
                        </div>
                        <div class="flex justify-between text-[#4a4a46]">
                            <span>Pajak ({{ (formBreakdown.rate * 100).toFixed(formBreakdown.rate * 100 % 1 === 0 ? 0 : 1) }}%)</span>
                            <span class="font-mono">{{ formatCurrency(formBreakdown.tax) }}</span>
                        </div>
                        <div class="flex justify-between font-semibold text-[#0F5C4D] border-t border-[#e5e4df] pt-1">
                            <span>Total</span>
                            <span class="font-mono">{{ formatCurrency(formBreakdown.total) }}</span>
                        </div>
                        <p v-if="priceOptionForm.price_includes_tax" class="text-[11px] text-[#4a4a46]">
                            Harga pokok dianggap sudah termasuk pajak; DPP dihitung mundur.
                        </p>
                    </div>
                    <div class="sm:col-span-2 flex flex-col sm:flex-row gap-4 pt-1">
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input
                                type="checkbox"
                                v-model="priceOptionForm.price_includes_tax"
                                class="rounded border-[#e5e4df] text-[#0F5C4D] focus:ring-[#0F5C4D]"
                            />
                            <span class="text-sm text-[#1f1e1d]">Harga pokok sudah termasuk pajak</span>
                        </label>
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input
                                type="checkbox"
                                v-model="priceOptionForm.is_selected"
                                class="rounded border-[#e5e4df] text-[#0F5C4D] focus:ring-[#0F5C4D]"
                            />
                            <span class="text-sm text-[#1f1e1d]">Jadikan opsi harga terpilih langsung</span>
                        </label>
                    </div>
                    <div class="sm:col-span-2 rounded-lg border border-dashed border-[#c8d8d2] bg-[#f7fbf9] p-3">
                        <InputLabel value="Lampiran Opsi Harga (Opsional)" />
                        <p class="mt-1 text-xs text-[#4a4a46]">Pilih satu file PDF, Excel (.xls/.xlsx), atau foto JPG/JPEG. Maksimal 20 MB. File akan ditampilkan pada preview dan cetak RFQ.</p>
                        <input type="file" accept=".pdf,.xls,.xlsx,.jpg,.jpeg" @change="onPriceOptionModalFileChange" class="mt-2 block w-full text-sm text-[#1f1e1d] file:mr-3 file:rounded-md file:border-0 file:bg-[#0F5C4D] file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-white hover:file:bg-[#0B4A3D]" />
                        <p v-if="priceOptionForm.attachment" class="mt-2 text-xs text-[#0F5C4D]">Terpilih: {{ priceOptionForm.attachment.name }} ({{ (priceOptionForm.attachment.size / 1024 / 1024).toFixed(2) }} MB)</p>
                    </div>
                    <div class="sm:col-span-2">
                        <InputLabel value="Catatan Tambahan (Opsional)" />
                        <textarea
                            v-model="priceOptionForm.note"
                            rows="2"
                            placeholder="Contoh: Pengiriman 3 hari kerja, garansi 6 bulan..."
                            class="mt-1 w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-[#0F5C4D] focus:border-transparent"
                        />
                    </div>
                    <InputError :message="versionErrors.priceOption" class="sm:col-span-2" />
                </div>

                <div class="flex justify-end gap-2 mt-6">
                    <SecondaryButton @click="showPriceOptionModal = false">Batal</SecondaryButton>
                    <PrimaryButton @click="submitPriceOption">Simpan Opsi Harga</PrimaryButton>
                </div>
            </div>
        </Modal>

        <!-- Delete Price Option Modal -->
        <Modal :show="showDeletePriceOptionModal" @close="showDeletePriceOptionModal = false" maxWidth="sm">
            <div class="p-6">
                <h3 class="text-base font-semibold text-[#1f1e1d] mb-2">Hapus Opsi Harga</h3>
                <p class="text-sm text-[#4a4a46] mb-4">
                    Hapus opsi harga <span class="font-semibold text-[#1f1e1d]">"{{ deletingPriceOptionData?.option?.label }}"</span>?
                </p>
                <div class="flex justify-end gap-2">
                    <SecondaryButton @click="showDeletePriceOptionModal = false">Batal</SecondaryButton>
                    <DangerButton @click="deletePriceOption">Hapus</DangerButton>
                </div>
            </div>
        </Modal>

        <!-- Hapus Request Modal -->
        <Modal :show="showDeleteRequestModal" @close="showDeleteRequestModal = false" maxWidth="md">
            <div class="p-6">
                <h3 class="text-base font-semibold text-[#1f1e1d] mb-2">Hapus Request</h3>
                <p class="text-sm text-[#4a4a46] mb-4">
                    Hapus request <span class="font-semibold text-[#1f1e1d]">{{ deletingRequest?.request_number }}</span>?
                    Request akan dibatalkan dan dihapus (soft delete), riwayat tetap tercatat di audit.
                </p>
                <InputLabel value="Alasan penghapusan (wajib)" />
                <textarea
                    v-model="deleteRequestReason"
                    rows="3"
                    placeholder="Contoh: dokumen duplikat, salah upload, request dibatalkan customer..."
                    class="mt-1 w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-[#0F5C4D] focus:border-transparent"
                />
                <p v-if="versionErrors.deleteRequest" class="mt-1 text-xs text-red-600">{{ versionErrors.deleteRequest }}</p>
                <div class="flex justify-end gap-2 mt-5">
                    <SecondaryButton @click="showDeleteRequestModal = false">Batal</SecondaryButton>
                    <DangerButton @click="executeDeleteRequest">Hapus Request</DangerButton>
                </div>
            </div>
        </Modal>

        <!-- Upload PDF PR Modal -->
        <Modal :show="showUploadPdfModal" @close="showUploadPdfModal = false" maxWidth="md">
            <div class="p-6 space-y-4">
                <h3 class="text-base font-semibold text-[#1f1e1d]">Upload Dokumen Purchase Request</h3>
                <p class="text-sm text-[#4a4a46]">Pilih file PDF atau Excel (XLSX/XLS) PR dari customer. Sistem akan mengekstrak header dan item secara otomatis.</p>

                <div v-if="uploadPdfForm.errors.file" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
                    {{ uploadPdfForm.errors.file }}
                </div>

                <div>
                    <InputLabel value="File Dokumen *"/>
                    <input
                        type="file"
                        accept=".pdf,.xlsx,.xls"
                        @change="onPdfFileSelected"
                        class="mt-1 w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-[#0F5C4D] focus:border-transparent"
                    />
                    <p class="text-xs text-[#4a4a46] mt-1">Max 10MB. Format PDF, XLSX, atau XLS.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <InputLabel value="Pelanggan (Opsional)"/>
                        <SelectInput v-model="uploadPdfForm.customer_id" :options="customers" class="mt-1 w-full" placeholder="Sistem coba deteksi otomatis"/>
                    </div>
                    <div>
                        <InputLabel value="Kapal (Opsional)"/>
                        <SelectInput v-model="uploadPdfForm.vessel_id" :options="vessels" class="mt-1 w-full" placeholder="Sistem coba deteksi otomatis"/>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-4 border-t border-[#e5e4df]">
                    <SecondaryButton @click="showUploadPdfModal = false">Batal</SecondaryButton>
                    <PrimaryButton :disabled="!uploadPdfForm.file" @click="submitUploadPdf">
                        Upload & Ekstrak
                    </PrimaryButton>
                </div>
            </div>
        </Modal>

        
    </AuthenticatedLayout>
</template>