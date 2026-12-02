<script setup>
import { ref, computed, watch, onMounted, toRaw } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import SelectInput from '@/Components/SelectInput.vue';

const props = defineProps({
    request: Object,
    can: { type: Object, default: () => ({ update: true }) },
    latestRun: Object,
    units: Array,
    companies: { type: Array, default: () => [] },
    customers: Array,
    vessels: Array,
    items: Array,
    sourcePdf: Object,
    canDelegate: { type: Boolean, default: false },
    picOptions: { type: Array, default: () => [] },
    requestNumberOwners: { type: Array, default: () => [] },
    extractedDuplicateOwner: { type: Object, default: null },
    currentPicId: { type: [Number, String], default: null },
    requestCustomerId: { type: [Number, String], default: null },
    requestNumber: { type: String, default: '' },
});

const formatBytes = (bytes) => {
    if (!bytes) return '0 B';
    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
};

const companyOptions = () => (props.companies || []).map(c => ({ value: c.id, label: c.code ? `${c.name} (${c.code})` : c.name }));
const defaultCompanyId = () => (props.companies || [])[0]?.id ?? '';

const headerForm = ref({
    customer_id: props.request.customer_id,
    company_id: props.request.company_id || defaultCompanyId(),
    vessel_id: props.request.vessel_id,
    request_date: props.request.request_date ? props.request.request_date.substring(0, 10) : '',
    ordered_by: props.request.ordered_by || '',
    notes: props.request.notes || '',
    manual_request_number: props.request.request_number || '',
    pic_id: props.currentPicId || '',
});

const duplicateNumberOwner = computed(() => {
    const number = String(headerForm.value.manual_request_number || '').trim().toLowerCase();
    if (number) {
        const sameCustomerMatch = props.requestNumberOwners.find(owner => Number(owner.id) !== Number(props.request.id)
            && Number(owner.customer_id) === Number(headerForm.value.customer_id)
            && String(owner.request_number || '').trim().toLowerCase() === number
            && Number(owner.pic_id) !== Number(headerForm.value.pic_id));
        if (sameCustomerMatch) {
            return {
                request_number: sameCustomerMatch.request_number,
                pic_name: sameCustomerMatch.pic?.name || sameCustomerMatch.pic_name || 'PIC tidak diketahui',
                same_customer: true,
            };
        }

        const anyCustomerMatch = props.requestNumberOwners.find(owner => Number(owner.id) !== Number(props.request.id)
            && String(owner.request_number || '').trim().toLowerCase() === number
            && Number(owner.pic_id) !== Number(headerForm.value.pic_id));
        if (anyCustomerMatch) {
            return {
                request_number: anyCustomerMatch.request_number,
                pic_name: anyCustomerMatch.pic?.name || anyCustomerMatch.pic_name || 'PIC tidak diketahui',
                same_customer: false,
            };
        }
    }

    if (props.extractedDuplicateOwner && Number(props.extractedDuplicateOwner.pic_id) !== Number(headerForm.value.pic_id)) {
        return {
            request_number: props.extractedDuplicateOwner.request_number,
            pic_name: props.extractedDuplicateOwner.pic_name || 'PIC tidak diketahui',
            same_customer: false,
        };
    }

    return null;
});

const picOpts = computed(() => (props.picOptions || []).map(pic => ({ value: pic.id, label: pic.name })));

const reviewItems = ref(
    (props.request.items || []).map((it, idx) => ({
        id: it.id,
        line_no: it.line_no || (idx + 1),
        name_raw: it.name_raw || it.item?.name || '',
        item_id: it.item_id || '',
        quantity: parseFloat(it.quantity) || 1,
        unit_id: it.unit_id || it.item?.unit_id || '',
        spec: it.spec || '',
        needs_review: Boolean(it.needs_review),
    }))
);

const customerOpts = computed(() => props.customers.map(c => ({ value: c.id, label: c.name })));
const filteredVessels = computed(() => {
    if (!headerForm.value.customer_id) {
        return props.vessels;
    }
    const list = props.vessels.filter(v => Number(v.customer_id) === Number(headerForm.value.customer_id));
    if (headerForm.value.vessel_id && !list.some(v => Number(v.id) === Number(headerForm.value.vessel_id))) {
        const current = props.vessels.find(v => Number(v.id) === Number(headerForm.value.vessel_id));
        if (current) {
            return [...list, current];
        }
    }
    return list;
});
const vesselOpts = computed(() => filteredVessels.value.map(v => ({ value: v.id, label: v.name })));
const unitOpts = props.units.map(u => ({ value: u.id, label: u.name }));
const masterItemOpts = [
    { value: '', label: '-- Pilih Master Item (Opsional) --' },
    ...props.items.map(i => ({ value: i.id, label: i.name })),
];

watch(() => headerForm.value.customer_id, (newCustId, oldCustId) => {
    if (!newCustId || newCustId === oldCustId) {
        return;
    }
    const matching = props.vessels.filter(v => Number(v.customer_id) === Number(newCustId));
    // Jangan menebak kapal: ganti pelanggan hanya membatalkan kapal yang tidak cocok.
    if (headerForm.value.vessel_id && !matching.some(v => Number(v.id) === Number(headerForm.value.vessel_id))) {
        headerForm.value.vessel_id = '';
    }
});

// Arah sebaliknya: kapal menentukan pelanggan. Dipakai saat ekstraksi hanya
// menemukan nama kapal (dokumen store deck tidak mencantumkan perusahaan).
const syncCustomerFromVessel = () => {
    const vesselId = Number(headerForm.value.vessel_id);
    if (!vesselId) return;
    const vessel = props.vessels.find(v => Number(v.id) === vesselId);
    if (vessel?.customer_id && String(headerForm.value.customer_id) !== String(vessel.customer_id)) {
        headerForm.value.customer_id = vessel.customer_id;
    }
};
watch(() => headerForm.value.vessel_id, syncCustomerFromVessel);
onMounted(syncCustomerFromVessel);

const onMasterItemChange = (row) => {
    if (row.item_id) {
        const found = props.items.find(i => i.id === row.item_id);
        if (found) {
            if (!row.name_raw) row.name_raw = found.name;
            if (found.unit_id && !row.unit_id) row.unit_id = found.unit_id;
            if (found.spec && !row.spec) row.spec = found.spec;
            row.needs_review = false;
        }
    }
};

const addItemRow = () => {
    reviewItems.value.push({
        id: null,
        line_no: reviewItems.value.length + 1,
        name_raw: '',
        item_id: '',
        quantity: 1,
        unit_id: '',
        spec: '',
        needs_review: false,
    });
};

const removeItemRow = (idx) => {
    reviewItems.value.splice(idx, 1);
    reviewItems.value.forEach((it, i) => { it.line_no = i + 1; });
};

const submitting = ref(false);
const numberConfirmation = ref(false);
const submitReview = () => {
    submitting.value = true;
    // Vue refs contain proxies; send a detached plain payload to Inertia so nested
    // fields cannot serialize inconsistently through reactive objects.
    const payload = JSON.parse(JSON.stringify({
        header: toRaw(headerForm.value),
        items: toRaw(reviewItems.value),
        number_confirmation: numberConfirmation.value,
        manual_request_number: headerForm.value.manual_request_number,
        ...(duplicateNumberOwner.value?.same_customer ? { number_action: 'keep_new' } : {}),
        version: Number(props.request.version),
    }));

    router.post(route('requests.confirm-extraction', props.request), payload, {
        onFinish: () => { submitting.value = false; },
    });
};

const needsNumberConfirmation = computed(() => Boolean(props.request.number_needs_confirmation));
const canEdit = computed(() => props.can?.update !== false);
const missingRequirements = computed(() => {
    const missing = [];
    if (reviewItems.value.length === 0) missing.push('tambah minimal satu item');
    if (!headerForm.value.customer_id) missing.push('pilih pelanggan');
    if (needsNumberConfirmation.value && !numberConfirmation.value) missing.push('centang konfirmasi nomor request');
    return missing;
});
const confirmDisabled = computed(() => submitting.value || missingRequirements.value.length > 0);
const page = usePage();
const errors = computed(() => page.props.errors || {});
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="px-2.5 py-0.5 text-xs font-semibold uppercase tracking-wider rounded bg-amber-100 text-amber-800">
                            Review Ekstraksi {{ sourcePdf?.kind === 'excel' ? 'Excel' : 'PDF' }}
                        </span>
                        <h2 class="text-xl font-bold text-[#1f1e1d]">{{ request.request_number }}</h2>
                    </div>
                    <p class="text-xs text-[#6b6a68] mt-1">Periksa kelengkapan item dan mapping master data sebelum lanjut ke input harga.</p>
                </div>
                <div v-if="errors.number_confirmation || errors.request_number || errors.version || errors.items" class="flex flex-col gap-1 mt-2 text-xs text-red-700">
                    <span v-if="errors.number_confirmation">⚠ {{ errors.number_confirmation }}</span>
                    <span v-if="errors.request_number">⚠ {{ errors.request_number }}</span>
                    <span v-if="errors.version">⚠ {{ errors.version }}</span>
                    <span v-if="errors.items">⚠ {{ errors.items }}</span>
                </div>
                <div class="flex items-center gap-2">
                    <a :href="route('requests.index')" class="px-3 py-1.5 text-sm font-medium text-[#6b6a68] hover:text-[#1f1e1d]">Batal</a>
                    <PrimaryButton v-if="canEdit" :disabled="confirmDisabled" @click="submitReview">
                        {{ submitting ? 'Menyimpan...' : 'Konfirmasi & Lanjut Input Harga' }}
                    </PrimaryButton>
                    <p v-if="canEdit && missingRequirements.length" class="text-xs text-amber-700 text-right">
                        Lengkapi dulu: {{ missingRequirements.join(', ') }}.
                    </p>
                    <span v-if="!canEdit" class="text-xs text-[#6b6a68]">Mode lihat — hanya PIC pemilik request yang bisa mengonfirmasi.</span>
                </div>
            </div>
        </template>

        <div class="grid lg:grid-cols-12 gap-6">
            <!-- Preview dokumen sumber: PDF atau Excel -->
            <div v-if="sourcePdf" class="lg:col-span-5 hidden lg:block">
                <div class="sticky top-4 bg-white border border-[#e5e4df] rounded-xl overflow-hidden h-[calc(100vh-8rem)] flex flex-col">
                    <div class="px-4 py-3 border-b border-[#e5e4df] bg-[#faf9f5] flex items-center justify-between gap-3">
                        <div class="flex items-center gap-2 min-w-0">
                            <svg class="w-4 h-4 text-[#6b6a68] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span class="text-sm font-semibold text-[#1f1e1d] truncate">Preview {{ sourcePdf.kind === 'excel' ? 'Excel' : 'PDF' }} Sumber</span>
                        </div>
                        <a :href="sourcePdf.url" target="_blank" rel="noopener" class="text-xs text-[#0F5C4D] hover:underline shrink-0">{{ sourcePdf.kind === 'excel' ? 'Unduh Excel' : 'Buka penuh' }}</a>
                    </div>
                    <div v-if="duplicateNumberOwner" class="px-4 py-2.5 bg-amber-50 border-b border-amber-300 text-xs text-amber-900">
                        <span class="font-semibold">⚠ Peringatan:</span> Nomor request <strong>{{ duplicateNumberOwner.request_number }}</strong> sudah dimiliki oleh PIC lain: <strong>{{ duplicateNumberOwner.pic_name }}</strong>.
                    </div>
                    <div class="flex-1 p-2 min-h-0 bg-[#f3f4f2]">
                        <iframe
                            :src="sourcePdf.preview_url || sourcePdf.url"
                            class="w-full h-full border-0 rounded-lg bg-white"
                            :title="'Preview dokumen sumber ' + sourcePdf.name"
                        ></iframe>
                    </div>
                    <div class="px-4 py-2 border-t border-[#e5e4df] bg-[#faf9f5] text-xs text-[#6b6a68] truncate">
                        <a :href="sourcePdf.url" target="_blank" rel="noopener" class="text-[#0F5C4D] hover:underline" :title="sourcePdf.name">{{ sourcePdf.name }}</a>
                        ({{ formatBytes(sourcePdf.size) }})
                    </div>
                </div>
            </div>

            <!-- Form Pane (right) -->
            <div class="lg:col-span-7 space-y-6">
            <!-- Source Attachment & Extraction Log -->
            <div v-if="latestRun" class="bg-blue-50 border border-blue-200 rounded-xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs text-blue-900">
                <div class="space-y-1">
                    <div class="font-semibold flex items-center gap-2">
                        <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        Ekstraksi Berhasil (Metode: {{ latestRun.method }}, Durasi: {{ latestRun.duration_ms }} ms)
                    </div>
                    <div class="text-blue-700">Ditemukan {{ reviewItems.length }} item baris dari dokumen {{ sourcePdf?.kind === 'excel' ? 'Excel' : 'PDF' }}.</div>
                </div>
                <span class="px-2 py-1 rounded bg-blue-100 text-blue-800 font-medium">Status: {{ latestRun.status }}</span>
            </div>

            <!-- Peringatan nomor request sudah dimiliki PIC lain -->
            <div v-if="duplicateNumberOwner" class="bg-amber-50 border border-amber-300 rounded-xl p-4 text-sm text-amber-900">
                <p class="font-semibold">⚠ Nomor request {{ duplicateNumberOwner.request_number }} sudah milik PIC lain</p>
                <p class="mt-1">Pemilik nomor request saat ini: <strong>{{ duplicateNumberOwner.pic_name }}</strong>. Kamu tetap dapat melanjutkan, dan nomor akan disesuaikan bila pelanggan sama.</p>
            </div>

            <!-- Header Info -->
            <div class="bg-white rounded-xl border border-[#e5e4df] p-4 sm:p-6 space-y-4">
                <h3 class="text-sm font-bold text-[#1f1e1d] uppercase tracking-wide">Informasi Header Request</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 text-sm">
                    <div>
                        <InputLabel value="Nomor PR hasil ekstraksi" />
                        <TextInput v-model="headerForm.manual_request_number" maxlength="100" class="mt-1 w-full" />
                        <p class="mt-1 text-[11px] text-[#6b6a68]">Edit langsung jika nomor PR pada dokumen berbeda dari hasil ekstraksi.</p>
                        <p v-if="errors.manual_request_number" class="mt-1 text-xs text-red-600">{{ errors.manual_request_number }}</p>
                    </div>
                    <div>
                                            <InputLabel value="Pelanggan *" />
                                            <SelectInput v-model="headerForm.customer_id" :options="customerOpts" class="mt-1 w-full" />
                                            <p v-if="errors['header.customer_id']" class="mt-1 text-xs text-red-600">{{ errors['header.customer_id'] }}</p>
                                        </div>
                                        <div v-if="canDelegate" class="sm:col-span-2 lg:col-span-4">
                                            <InputLabel value="Delegasikan ke PIC Purchasing" />
                                            <SelectInput v-model="headerForm.pic_id" :options="picOpts" placeholder="Pilih PIC..." class="mt-1 w-full" />
                                            <p class="mt-1 text-[11px] text-[#6b6a68]">Pindahkan tanggung jawab request ini ke PIC purchasing lain.</p>
                                            <p v-if="duplicateNumberOwner" class="mt-2 text-sm text-amber-800 bg-amber-50 border border-amber-300 rounded-lg p-2">
                                                ⚠ Nomor request <strong>{{ duplicateNumberOwner.request_number }}</strong> sudah dimiliki oleh PIC lain: <strong>{{ duplicateNumberOwner.pic_name }}</strong>.
                                                <br>Kamu tetap bisa melanjutkan, tetapi nomor request ini akan diduplikasi.
                                            </p>
                                            <p v-if="errors['header.pic_id']" class="mt-1 text-xs text-red-600">{{ errors['header.pic_id'] }}</p>
                                        </div>
                    <div>
                        <InputLabel value="Perusahaan (PT/CV) *" />
                        <SelectInput v-model="headerForm.company_id" :options="companyOptions()" class="mt-1 w-full" />
                        <p class="mt-1 text-[11px] text-[#6b6a68]">Menentukan kop surat dokumen yang dicetak.</p>
                        <p v-if="errors['header.company_id']" class="mt-1 text-xs text-red-600">{{ errors['header.company_id'] }}</p>
                    </div>
                    <div>
                        <InputLabel value="Kapal" />
                        <SelectInput v-model="headerForm.vessel_id" :options="vesselOpts" class="mt-1 w-full" />
                    </div>
                    <div>
                        <InputLabel value="Tanggal Request" />
                        <TextInput type="date" v-model="headerForm.request_date" class="mt-1 w-full" />
                    </div>
                    <div>
                        <InputLabel value="Pemesan / PIC Kapal" />
                        <TextInput type="text" v-model="headerForm.ordered_by" placeholder="Nama pemesan di PDF" class="mt-1 w-full" />
                    </div>
                    <div class="sm:col-span-2 lg:col-span-4">
                        <InputLabel value="Catatan" />
                        <textarea v-model="headerForm.notes" rows="2" class="mt-1 w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-xs focus:ring-[#0F5C4D] focus:border-[#0F5C4D]"></textarea>
                    </div>
                </div>
            </div>

            <div v-if="needsNumberConfirmation" class="bg-amber-50 border border-amber-300 rounded-xl p-4 text-sm text-amber-950">
                <p class="font-semibold">Nomor request perlu pemeriksaan manual.</p>
                <p class="mt-1">{{ request.number_conflict_note || 'Konfirmasi bahwa nomor di atas sesuai dengan dokumen sumber.' }}</p>
                <label class="mt-3 flex items-start gap-2">
                    <input v-model="numberConfirmation" type="checkbox" class="mt-0.5 rounded border-amber-400 text-[#0F5C4D] focus:ring-[#0F5C4D]">
                    <span>Saya sudah mencocokkan nomor request dengan dokumen sumber.</span>
                </label>
                <p v-if="errors.number_confirmation" class="mt-1 text-xs text-red-600">{{ errors.number_confirmation }}</p>
            </div>

            <!-- Items Table -->
            <div class="bg-white rounded-xl border border-[#e5e4df] p-4 sm:p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-bold text-[#1f1e1d] uppercase tracking-wide">Item Hasil Ekstraksi ({{ reviewItems.length }})</h3>
                    </div>
                    <button type="button" @click="addItemRow" class="px-3 py-1.5 text-xs font-semibold text-white bg-[#0F5C4D] rounded-lg hover:bg-[#0d4d41] transition">
                        + Tambah Baris Item
                    </button>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-xs min-w-[850px]">
                        <thead>
                            <tr class="border-b border-[#e5e4df] bg-[#faf9f5]">
                                <th class="px-3 py-2 text-left w-12 font-semibold text-[#6b6a68]">No</th>
                                <th class="px-3 py-2 text-left font-semibold text-[#6b6a68]">Teks Item Asli PDF / Nama</th>
                                <th class="px-3 py-2 text-left w-48 font-semibold text-[#6b6a68]">Hubungkan Master</th>
                                <th class="px-3 py-2 text-right w-24 font-semibold text-[#6b6a68]">Qty</th>
                                <th class="px-3 py-2 text-left w-28 font-semibold text-[#6b6a68]">Satuan</th>
                                <th class="px-3 py-2 text-left w-48 font-semibold text-[#6b6a68]">Spesifikasi / Spec</th>
                                <th class="px-3 py-2 text-center w-12 font-semibold text-[#6b6a68]">Hapus</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#e5e4df]">
                            <tr v-for="(it, idx) in reviewItems" :key="idx" class="hover:bg-[#faf9f5] align-top">
                                <td class="px-3 py-2.5 font-medium text-[#6b6a68] pt-3">{{ it.line_no }}</td>
                                <td class="px-3 py-2">
                                    <textarea rows="2" v-model="it.name_raw" class="w-full px-2 py-1 border border-[#e5e4df] rounded text-xs focus:ring-[#0F5C4D] focus:border-[#0F5C4D]" placeholder="Nama item barang..."></textarea>
                                </td>
                                <td class="px-3 py-2">
                                    <SelectInput v-model="it.item_id" :options="masterItemOpts" @change="onMasterItemChange(it)" class="w-full text-xs" />
                                </td>
                                <td class="px-3 py-2">
                                    <TextInput type="number" step="any" v-model.number="it.quantity" class="w-full text-right text-xs" />
                                </td>
                                <td class="px-3 py-2">
                                    <SelectInput v-model="it.unit_id" :options="unitOpts" class="w-full text-xs" />
                                </td>
                                <td class="px-3 py-2">
                                    <textarea rows="2" v-model="it.spec" class="w-full px-2 py-1 border border-[#e5e4df] rounded text-xs focus:ring-[#0F5C4D] focus:border-[#0F5C4D]" placeholder="Spesifikasi..."></textarea>
                                </td>
                                <td class="px-3 py-2 text-center pt-2.5">
                                    <button type="button" @click="removeItemRow(idx)" class="text-gray-400 hover:text-red-600 font-bold text-sm">×</button>
                                </td>
                            </tr>
                            <tr v-if="reviewItems.length === 0">
                                <td colspan="7" class="px-3 py-6 text-center text-[#6b6a68]">
                                    Belum ada baris item. Silakan klik "+ Tambah Baris Item".
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="flex justify-end pt-4 border-t border-[#e5e4df]">
                    <PrimaryButton v-if="canEdit" :disabled="confirmDisabled" @click="submitReview">
                        {{ submitting ? 'Menyimpan...' : 'Konfirmasi & Lanjut Input Harga' }}
                    </PrimaryButton>
                    <p v-if="canEdit && missingRequirements.length" class="text-xs text-amber-700 text-right">
                        Lengkapi dulu: {{ missingRequirements.join(', ') }}.
                    </p>
                    <span v-if="!canEdit" class="text-xs text-[#6b6a68]">Mode lihat — hanya PIC pemilik request yang bisa mengonfirmasi.</span>
                </div>
            </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>