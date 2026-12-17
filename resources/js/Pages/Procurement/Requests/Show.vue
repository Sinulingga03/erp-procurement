<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';

const props = defineProps({
    request: { type: Object, required: true },
    sourcePdf: { type: Object, default: null },
    canManageAttachments: { type: Boolean, default: false },
    canChangeNumber: { type: Boolean, default: false },
    pics: { type: Array, default: () => [] },
    canDelegate: { type: Boolean, default: false },
});

const showChangeNumberModal = ref(false);
const submittingChangeNumber = ref(false);
const changeNumberError = ref('');
const changeNumberForm = ref({
    request_number: '',
    reason: '',
});

const openChangeNumberModal = () => {
    changeNumberForm.value = {
        request_number: props.request.request_number || '',
        reason: '',
    };
    changeNumberError.value = '';
    showChangeNumberModal.value = true;
};

const closeChangeNumberModal = () => {
    showChangeNumberModal.value = false;
    changeNumberError.value = '';
};

const submitChangeNumber = () => {
    if (!changeNumberForm.value.request_number.trim()) {
        changeNumberError.value = 'Nomor request tidak boleh kosong.';
        return;
    }
    submittingChangeNumber.value = true;
    changeNumberError.value = '';

    router.patch(route('requests.number.update', props.request.id), changeNumberForm.value, {
        preserveScroll: true,
        onSuccess: () => {
            closeChangeNumberModal();
        },
        onError: (errors) => {
            changeNumberError.value = Object.values(errors).flat().join(' ');
        },
        onFinish: () => {
            submittingChangeNumber.value = false;
        },
    });
};

const attachmentFiles = ref([]);
const attachmentInput = ref(null);
const uploadingAttachments = ref(false);
const deletingAttachmentId = ref(null);
const attachmentError = ref('');

const uploadAttachments = () => {
    const files = Array.from(attachmentInput.value?.files || []);
    if (!files.length) return;
    attachmentError.value = '';
    uploadingAttachments.value = true;
    router.post(route('requests.attachments.store', props.request.id), { files }, {
        forceFormData: true,
        preserveScroll: true,
        onError: (errors) => { attachmentError.value = Object.values(errors).flat().join(' '); },
        onFinish: () => { uploadingAttachments.value = false; if (attachmentInput.value) attachmentInput.value.value = ''; },
    });
};

const deleteAttachment = (attachment) => {
    if (!window.confirm(`Hapus lampiran "${attachment.name}"?`)) return;
    deletingAttachmentId.value = attachment.id;
    router.delete(route('requests.attachments.destroy', [props.request.id, attachment.id]), {
        preserveScroll: true,
        onFinish: () => { deletingAttachmentId.value = null; },
    });
};

// Nama file PDF di dalam catatan dijadikan tautan ke PDF sumber.
const notesSegments = computed(() => {
    const text = props.request.notes || '';
    const name = props.sourcePdf?.name;
    if (!name || !text.includes(name)) {
        return [{ text, link: false }];
    }
    return text.split(name).flatMap((part, i, arr) => {
        const segs = [{ text: part, link: false }];
        if (i < arr.length - 1) segs.push({ text: name, link: true });
        return segs;
    });
});

const notesHasPdfLink = computed(() => Boolean(props.sourcePdf) && (props.request.notes || '').includes(props.sourcePdf.name));

const formatBytes = (bytes) => {
    if (!bytes) return '';
    const units = ['B', 'KB', 'MB', 'GB'];
    let i = 0;
    let n = Number(bytes);
    while (n >= 1024 && i < units.length - 1) { n /= 1024; i++; }
    return `${n.toFixed(n >= 10 || i === 0 ? 0 : 1)} ${units[i]}`;
};

const formatDate = (val) => val ? new Date(val).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }) : '-';
const formatCurrency = (val) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(val || 0);

const getBadgeClass = (status) => {
    const map = {
        draft: 'bg-gray-100 text-gray-700',
        submitted: 'bg-blue-100 text-blue-800',
        in_quotation: 'bg-purple-100 text-purple-800',
        po_received: 'bg-indigo-100 text-indigo-800',
        completed: 'bg-green-100 text-green-800',
        cancelled: 'bg-red-100 text-red-800',
    };
    return map[status] || 'bg-gray-100 text-gray-700';
};
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <div class="flex items-center gap-3">
                        <h2 class="text-xl font-semibold text-[#1f1e1d]">{{ request.request_number }}</h2>
                        <span class="inline-flex px-2 py-0.5 text-xs font-medium rounded-full" :class="getBadgeClass(request.status)">
                            {{ request.status }}
                        </span>
                    </div>
                    <p class="text-xs text-[#6b6a68]">Dibuat: {{ formatDate(request.created_at) }}</p>
                </div>
                <div class="flex items-center gap-2">
                    <a :href="route('print.request', request.id)" target="_blank" class="px-3 py-1.5 text-sm rounded-lg border border-[#e5e4df] text-[#6b6a68] hover:bg-white transition flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4H7v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" /></svg>
                        Cetak
                    </a>
                    <a
                        :href="route('print.request-quotation', request.id)"
                        target="_blank"
                        class="px-3 py-1.5 text-sm font-medium rounded-lg border border-[#0F5C4D] text-[#0F5C4D] hover:bg-[#ecf7f5] transition"
                    >
                        Cetak Quotation A4
                    </a>
                    <a
                        :href="route('print.request-rfq', request.id)"
                        target="_blank"
                        class="px-3 py-1.5 text-sm font-medium rounded-lg border border-[#4b6a62] text-[#4b6a62] hover:bg-[#f4f9f7] transition"
                    >
                        Preview RFQ
                    </a>
                    <a
                        :href="route('print.request-rfq', request.id) + '?format=pdf'"
                        target="_blank"
                        class="px-3 py-1.5 text-sm font-medium rounded-lg bg-[#0F5C4D] text-white hover:bg-[#0d4d41] transition"
                    >
                        Unduh PDF RFQ
                    </a>
                    <a v-if="canManageAttachments" :href="route('requests.edit', request.id)" class="px-3 py-1.5 text-sm font-medium text-white bg-[#0F5C4D] rounded-lg hover:bg-[#0d4d41] transition">Edit</a>
                    <button v-if="canManageAttachments && canChangeNumber" @click="openChangeNumberModal" class="px-3 py-1.5 text-sm font-medium text-white bg-[#F59E0B] rounded-lg hover:bg-[#D97706] transition flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                        Ganti Nomor
                    </button>
                    <a :href="route('requests.index')" class="px-3 py-1.5 text-sm rounded-lg border border-[#e5e4df] text-[#6b6a68] hover:bg-white transition">Kembali</a>
                </div>
            </div>
        </template>

                <div v-if="showChangeNumberModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40" @click.self="closeChangeNumberModal">
                    <div class="w-full max-w-md bg-white rounded-xl border border-[#e5e4df] p-6 shadow-xl">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-lg font-semibold text-[#1f1e1d]">Ganti Nomor Request</h3>
                            <button @click="closeChangeNumberModal" class="text-[#6b6a68] hover:text-[#1f1e1d]">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                            </button>
                        </div>
                        <p class="text-sm text-[#6b6a68] mb-4">Mengganti nomor request akan mempengaruhi pencarian dan referensi. Lanjutkan?</p>
                        <div class="space-y-4">
                            <div>
                                <label class="block text-sm font-medium text-[#6b6a68] mb-1">Nomor Request Saat Ini</label>
                                <input type="text" :value="request.request_number" readonly class="w-full px-3 py-2 text-sm border border-[#e5e4df] rounded-lg bg-[#faf9f5] text-[#1f1e1d]" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-[#6b6a68] mb-1">Nomor Request Baru <span class="text-red-500">*</span></label>
                                <input v-model="changeNumberForm.request_number" type="text" class="w-full px-3 py-2 text-sm border border-[#e5e4df] rounded-lg text-[#1f1e1d] focus:outline-none focus:ring-2 focus:ring-[#0F5C4D] focus:border-transparent" placeholder="Masukkan nomor baru" />
                                <p v-if="changeNumberError" class="mt-1 text-sm text-red-500">{{ changeNumberError }}</p>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-[#6b6a68] mb-1">Alasan Perubahan (opsional)</label>
                                <textarea v-model="changeNumberForm.reason" rows="3" class="w-full px-3 py-2 text-sm border border-[#e5e4df] rounded-lg text-[#1f1e1d] focus:outline-none focus:ring-2 focus:ring-[#0F5C4D] focus:border-transparent" placeholder="Catat alasan perubahan nomor..."></textarea>
                            </div>
                        </div>
                        <div class="flex justify-end gap-2 mt-6">
                            <button @click="closeChangeNumberModal" class="px-4 py-2 text-sm font-medium text-[#6b6a68] bg-white border border-[#e5e4df] rounded-lg hover:bg-[#faf9f5] transition">Batal</button>
                            <button @click="submitChangeNumber" :disabled="submittingChangeNumber" class="px-4 py-2 text-sm font-medium text-white bg-[#F59E0B] rounded-lg hover:bg-[#D97706] transition disabled:opacity-50">
                                <span v-if="submittingChangeNumber">Menyimpan...</span>
                                <span v-else>Simpan Perubahan</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="max-w-5xl mx-auto space-y-6">
            <div class="bg-white rounded-xl border border-[#e5e4df] p-6">
                <h3 class="text-base font-semibold text-[#1f1e1d] mb-4">Informasi Request</h3>
                <dl class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 text-sm">
                    <div>
                        <dt class="text-[#6b6a68]">Tanggal Request</dt>
                        <dd class="font-medium text-[#1f1e1d]">{{ formatDate(request.request_date) }}</dd>
                    </div>
                    <div>
                        <dt class="text-[#6b6a68]">Pelanggan</dt>
                        <dd class="font-medium text-[#1f1e1d]">{{ request.customer?.name ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[#6b6a68]">Kapal</dt>
                        <dd class="font-medium text-[#1f1e1d]">{{ request.vessel?.name ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[#6b6a68]">PIC</dt>
                        <dd class="font-medium text-[#1f1e1d]">{{ request.pic?.name ?? '-' }}</dd>
                    </div>
                    <div class="md:col-span-2 lg:col-span-4" v-if="request.notes || sourcePdf">
                        <dt class="text-[#6b6a68]">Catatan / Dokumen sumber</dt>
                        <dd class="text-[#1f1e1d] whitespace-pre-line"><template v-for="(seg, i) in notesSegments" :key="i"><a v-if="seg.link" :href="sourcePdf.url" target="_blank" rel="noopener" class="text-[#0F5C4D] underline break-all" :title="'Buka PDF sumber: ' + sourcePdf.name">{{ seg.text }}</a><span v-else>{{ seg.text }}</span></template><template v-if="!request.notes">-</template></dd>
                        <dd v-if="sourcePdf && !notesHasPdfLink" class="mt-1">
                            <a :href="sourcePdf.url" target="_blank" rel="noopener"
                               class="inline-flex items-center gap-1 text-sm text-[#0F5C4D] hover:underline break-all"
                               :title="'Buka PDF sumber: ' + sourcePdf.name">
                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                                <span>{{ sourcePdf.name }}</span>
                                <span class="text-xs text-[#6b6a68]">({{ formatBytes(sourcePdf.size) }})</span>
                            </a>
                        </dd>
                    </div>
                </dl>
            </div>

            <div class="bg-white rounded-xl border border-[#e5e4df] p-6">
                <h3 class="text-base font-semibold text-[#1f1e1d] mb-4">Daftar Item</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-[#e5e4df] bg-[#faf9f5]">
                                <th class="px-4 py-2 text-left font-medium text-[#6b6a68]">No</th>
                                <th class="px-4 py-2 text-left font-medium text-[#6b6a68]">Item</th>
                                <th class="px-4 py-2 text-right font-medium text-[#6b6a68]">Qty</th>
                                <th class="px-4 py-2 text-left font-medium text-[#6b6a68]">Satuan</th>
                                <th class="px-4 py-2 text-right font-medium text-[#6b6a68]">Harga Satuan</th>
                                <th class="px-4 py-2 text-right font-medium text-[#6b6a68]">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#e5e4df]">
                                                    <tr v-for="(it, idx) in request.items" :key="it.id">
                                                        <td class="px-4 py-2 text-[#6b6a68]">{{ idx + 1 }}</td>
                                                        <td class="px-4 py-2 font-medium text-[#1f1e1d]">{{ it.item?.name ?? it.name_raw ?? '-' }}</td>
                                                        <td class="px-4 py-2 text-right">{{ it.quantity }}</td>
                                                        <td class="px-4 py-2 text-[#6b6a68]">{{ it.unit?.name ?? it.item?.unit?.name ?? '-' }}</td>
                                                        <td class="px-4 py-2 text-right">{{ formatCurrency(it.unit_price) }}</td>
                                                        <td class="px-4 py-2 text-right font-mono text-[#0F5C4D]">{{ formatCurrency(it.quantity * it.unit_price) }}</td>
                                                    </tr>
                                                    <tr v-if="!request.items?.length">
                                                        <td colspan="6" class="px-4 py-6 text-center text-[#6b6a68]">Tidak ada item</td>
                                                    </tr>
                                                </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-[#e5e4df] p-6" v-if="request.quotations?.length">
                <h3 class="text-base font-semibold text-[#1f1e1d] mb-4">Quotation Terkait</h3>
                <div class="space-y-2">
                    <div v-for="q in request.quotations" :key="q.id" class="flex items-center justify-between p-3 border border-[#e5e4df] rounded-lg">
                        <span class="font-medium text-[#0F5C4D]">{{ q.quotation_number }}</span>
                        <span class="text-xs px-2 py-0.5 rounded-full" :class="getBadgeClass(q.status)">{{ q.status }}</span>
                    </div>
                </div>
            </div>

            <!-- Lampiran di bagian bawah halaman request -->
            <div class="bg-white rounded-xl border border-[#e5e4df] p-6">
                <div class="flex items-start justify-between gap-4 mb-4">
                    <div>
                        <h3 class="text-base font-semibold text-[#1f1e1d]">Lampiran</h3>
                        <p class="text-xs text-[#6b6a68] mt-1">PDF, Excel (.xls/.xlsx), atau gambar JPG/JPEG. Maks. 20 MB per file.</p>
                    </div>
                    <div class="flex items-center gap-2" v-if="canManageAttachments">
                        <input ref="attachmentInput" type="file" multiple accept=".pdf,.xls,.xlsx,.jpg,.jpeg" class="hidden" @change="uploadAttachments" />
                        <button type="button" @click="attachmentInput?.click()" :disabled="uploadingAttachments"
                                class="px-3 py-1.5 text-sm font-medium text-white bg-[#0F5C4D] rounded-lg hover:bg-[#0d4d41] transition disabled:opacity-60">
                            {{ uploadingAttachments ? 'Mengunggah…' : '+ Unggah File' }}
                        </button>
                    </div>
                </div>

                <p v-if="attachmentError" class="text-sm text-red-600 mb-3">{{ attachmentError }}</p>

                <div class="divide-y divide-[#e5e4df] border border-[#e5e4df] rounded-lg overflow-hidden">
                    <div v-for="a in (request.attachments || [])" :key="a.id" class="flex items-center justify-between gap-3 px-3 py-2.5">
                        <div class="flex items-center gap-3 min-w-0">
                            <span class="shrink-0 w-9 h-9 rounded-md grid place-items-center text-[10px] font-bold uppercase"
                                  :class="{
                                      'bg-red-50 text-red-600': a.extension === 'pdf',
                                      'bg-green-50 text-green-700': a.extension === 'xls' || a.extension === 'xlsx',
                                      'bg-blue-50 text-blue-600': a.extension === 'jpg' || a.extension === 'jpeg',
                                  }">
                                {{ a.extension }}
                            </span>
                            <div class="min-w-0">
                                <a :href="a.url" class="block text-sm font-medium text-[#0F5C4D] hover:underline truncate" :title="a.name">{{ a.name }}</a>
                                <span class="text-xs text-[#6b6a68]">{{ formatBytes(a.size) }}</span>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <a :href="a.url" class="text-xs px-2 py-1 rounded border border-[#e5e4df] text-[#6b6a68] hover:bg-[#faf9f5]">Unduh</a>
                            <button v-if="canManageAttachments" type="button" @click="deleteAttachment(a)"
                                    :disabled="deletingAttachmentId === a.id"
                                    class="text-xs px-2 py-1 rounded border border-red-200 text-red-600 hover:bg-red-50 disabled:opacity-60">
                                {{ deletingAttachmentId === a.id ? 'Menghapus…' : 'Hapus' }}
                            </button>
                        </div>
                    </div>
                    <div v-if="!(request.attachments || []).length" class="px-3 py-6 text-center text-sm text-[#6b6a68]">
                        Belum ada lampiran.
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>