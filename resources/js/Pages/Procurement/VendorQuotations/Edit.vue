<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SelectInput from '@/Components/SelectInput.vue';
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    vendorQuotation: { type: Object, required: true },
    items: { type: Array, default: () => [] },
    vendorPrs: { type: Array, default: () => [] },
    vendors: { type: Array, default: () => [] }
});

const vendorsOptions = computed(() => props.vendors.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));
const vendorPrsOptions = computed(() => props.vendorPrs.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));
const itemsOptions = computed(() => props.items.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.id) })));

const form = useForm({
    quotation_number: props.vendorQuotation.quotation_number ?? '',
    quotation_date: props.vendorQuotation.quotation_date ? String(props.vendorQuotation.quotation_date).substring(0, 10) : '',
    vendor_id: props.vendorQuotation.vendor_id ?? '',
    vendor_pr_id: props.vendorQuotation.vendor_pr_id ?? '',
    items: props.vendorQuotation.items?.length ? props.vendorQuotation.items.map(it => ({ item_id: it.item_id ?? '', quantity: it.quantity ?? '', unit_price: it.unit_price ?? '' })) : [ { item_id: '', quantity: 1, unit_price: 0 } ]
});

const addItem = () => form.items.push({ item_id: '', quantity: 1, unit_price: 0 });
const removeItem = (idx) => { if (form.items.length > 1) form.items.splice(idx, 1); };

const submit = () => form.put(route('vendor-quotations.update', props.vendorQuotation.id));
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-[#1f1e1d]">Edit Quotation Vendor</h2>
                    <p class="text-xs text-[#6b6a68]">{{ vendorQuotation.quotation_number ?? '' }}</p>
                </div>
                <a :href="route('vendor-quotations.index')" class="px-3 py-1.5 text-sm rounded-lg border border-[#e5e4df] text-[#6b6a68] hover:bg-white transition">Kembali</a>
            </div>
        </template>

        <form @submit.prevent="submit" class="max-w-5xl mx-auto space-y-6">
            <div class="bg-white rounded-xl border border-[#e5e4df] p-6 space-y-4">
                <h3 class="text-base font-semibold text-[#1f1e1d]">Informasi Utama</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">No. Quotation Vendor *</label>
                        <input type="text" v-model="form.quotation_number" required class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.quotation_number" class="text-xs text-red-600">{{ form.errors.quotation_number }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Tanggal Quotation *</label>
                        <input type="date" v-model="form.quotation_date" required class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.quotation_date" class="text-xs text-red-600">{{ form.errors.quotation_date }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Vendor *</label>
                        <SelectInput v-model="form.vendor_id" :options="vendorsOptions" placeholder="Pilih..." />
                        <span v-if="form.errors.vendor_id" class="text-xs text-red-600">{{ form.errors.vendor_id }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">PR Vendor</label>
                        <SelectInput v-model="form.vendor_pr_id" :options="vendorPrsOptions" placeholder="Pilih..." />
                        <span v-if="form.errors.vendor_pr_id" class="text-xs text-red-600">{{ form.errors.vendor_pr_id }}</span>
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
                        <thead><tr class="border-b border-[#e5e4df] bg-[#faf9f5]"><th class="px-3 py-2 text-left font-medium text-[#6b6a68]">Item</th><th class="px-3 py-2 text-left font-medium text-[#6b6a68]">Qty</th><th class="px-3 py-2 text-left font-medium text-[#6b6a68]">Harga Satuan</th><th class="px-3 py-2 text-center w-12"></th></tr></thead>
                        <tbody class="divide-y divide-[#e5e4df]"><tr v-for="(it, idx) in form.items" :key="idx">
<td class="px-3 py-2">
                                    <SelectInput v-model="it.item_id" :options="itemsOptions" placeholder="Pilih..." />
                                </td><td class="px-3 py-2 text-right">
                                    <input type="number" v-model.number="it.quantity" step="any" class="w-28 px-2 py-1.5 border border-[#e5e4df] rounded text-right text-sm" />
                                </td><td class="px-3 py-2 text-right">
                                    <input type="number" v-model.number="it.unit_price" step="any" class="w-28 px-2 py-1.5 border border-[#e5e4df] rounded text-right text-sm" />
                                </td><td class="px-3 py-2 text-center">
                                    <button type="button" @click="removeItem(idx)" class="text-red-500 hover:text-red-700 font-bold" :disabled="form.items.length === 1">✕</button>
                                </td>
</tr></tbody>
                    </table>
                </div>
            </div>
            <div class="flex justify-end gap-3">
                <a :href="route('vendor-quotations.index')" class="px-4 py-2 border border-[#e5e4df] rounded-lg text-sm text-[#6b6a68] hover:bg-white transition">Batal</a>
                <button type="submit" :disabled="form.processing" class="px-5 py-2 bg-[#0F5C4D] text-white rounded-lg text-sm font-medium hover:bg-[#0d4d41] transition disabled:opacity-50">
                    {{ form.processing ? 'Menyimpan...' : 'Perbarui' }}
                </button>
            </div>
        </form>
    </AuthenticatedLayout>
</template>