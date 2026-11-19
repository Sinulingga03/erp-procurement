<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SelectInput from '@/Components/SelectInput.vue';
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    goodsReceipt: { type: Object, required: true },
    items: { type: Array, default: () => [] },
    vendorPos: { type: Array, default: () => [] }
});

const vendorPosOptions = computed(() => props.vendorPos.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));
const itemsOptions = computed(() => props.items.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.id) })));

const form = useForm({
    receipt_date: props.goodsReceipt.receipt_date ? String(props.goodsReceipt.receipt_date).substring(0, 10) : '',
    vendor_po_id: props.goodsReceipt.vendor_po_id ?? '',
    vendor_delivery_note_number: props.goodsReceipt.vendor_delivery_note_number ?? '',
    notes: props.goodsReceipt.notes ?? '',
    items: props.goodsReceipt.items?.length ? props.goodsReceipt.items.map(it => ({ item_id: it.item_id ?? '', quantity_received: it.quantity_received ?? '', condition: it.condition ?? '', notes: it.notes ?? '' })) : [ { item_id: '', quantity_received: 1, condition: '', notes: '' } ]
});

const addItem = () => form.items.push({ item_id: '', quantity_received: 1, condition: '', notes: '' });
const removeItem = (idx) => { if (form.items.length > 1) form.items.splice(idx, 1); };

const submit = () => form.put(route('goods-receipts.update', props.goodsReceipt.id));
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-[#1f1e1d]">Edit Penerimaan Barang</h2>
                    <p class="text-xs text-[#6b6a68]">{{ goodsReceipt.receipt_number ?? '' }}</p>
                </div>
                <a :href="route('goods-receipts.index')" class="px-3 py-1.5 text-sm rounded-lg border border-[#e5e4df] text-[#6b6a68] hover:bg-white transition">Kembali</a>
            </div>
        </template>

        <form @submit.prevent="submit" class="max-w-5xl mx-auto space-y-6">
            <div class="bg-white rounded-xl border border-[#e5e4df] p-6 space-y-4">
                <h3 class="text-base font-semibold text-[#1f1e1d]">Informasi Utama</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Tanggal Terima *</label>
                        <input type="date" v-model="form.receipt_date" required class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.receipt_date" class="text-xs text-red-600">{{ form.errors.receipt_date }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">PO Vendor *</label>
                        <SelectInput v-model="form.vendor_po_id" :options="vendorPosOptions" placeholder="Pilih..." />
                        <span v-if="form.errors.vendor_po_id" class="text-xs text-red-600">{{ form.errors.vendor_po_id }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">No. Surat Jalan Vendor</label>
                        <input type="text" v-model="form.vendor_delivery_note_number"  class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.vendor_delivery_note_number" class="text-xs text-red-600">{{ form.errors.vendor_delivery_note_number }}</span>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Catatan</label>
                        <textarea v-model="form.notes" rows="3" class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]"></textarea>
                        <span v-if="form.errors.notes" class="text-xs text-red-600">{{ form.errors.notes }}</span>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-[#e5e4df] p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <h3 class="text-base font-semibold text-[#1f1e1d]">Daftar Item</h3>
                    <button type="button" @click="addItem" class="px-3 py-1.5 text-xs font-medium text-[#0F5C4D] bg-[#ecf7f5] rounded-lg hover:bg-[#d8f0ec] transition">+ Tambah Baris</button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b border-[#e5e4df] bg-[#faf9f5]"><th class="px-3 py-2 text-left font-medium text-[#6b6a68]">Item</th><th class="px-3 py-2 text-left font-medium text-[#6b6a68]">Qty Diterima</th><th class="px-3 py-2 text-left font-medium text-[#6b6a68]">Kondisi (good/damaged/partial)</th><th class="px-3 py-2 text-left font-medium text-[#6b6a68]">Catatan</th><th class="px-3 py-2 text-center w-12"></th></tr></thead>
                        <tbody class="divide-y divide-[#e5e4df]"><tr v-for="(it, idx) in form.items" :key="idx">
<td class="px-3 py-2">
                                    <SelectInput v-model="it.item_id" :options="itemsOptions" placeholder="Pilih..." />
                                </td><td class="px-3 py-2 text-right">
                                    <input type="number" v-model.number="it.quantity_received" step="any" class="w-28 px-2 py-1.5 border border-[#e5e4df] rounded text-right text-sm" />
                                </td><td class="px-3 py-2">
                                    <input type="text" v-model="it.condition" placeholder="Kondisi (good/damaged/partial)" class="w-full px-2 py-1.5 border border-[#e5e4df] rounded text-sm" />
                                </td><td class="px-3 py-2">
                                    <input type="text" v-model="it.notes" placeholder="Catatan" class="w-full px-2 py-1.5 border border-[#e5e4df] rounded text-sm" />
                                </td><td class="px-3 py-2 text-center">
                                    <button type="button" @click="removeItem(idx)" class="text-red-500 hover:text-red-700 font-bold" :disabled="form.items.length === 1">✕</button>
                                </td>
</tr></tbody>
                    </table>
                </div>
            </div>
            <div class="flex justify-end gap-3">
                <a :href="route('goods-receipts.index')" class="px-4 py-2 border border-[#e5e4df] rounded-lg text-sm text-[#6b6a68] hover:bg-white transition">Batal</a>
                <button type="submit" :disabled="form.processing" class="px-5 py-2 bg-[#0F5C4D] text-white rounded-lg text-sm font-medium hover:bg-[#0d4d41] transition disabled:opacity-50">
                    {{ form.processing ? 'Menyimpan...' : 'Perbarui' }}
                </button>
            </div>
        </form>
    </AuthenticatedLayout>
</template>