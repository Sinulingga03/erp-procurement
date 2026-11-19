<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SelectInput from '@/Components/SelectInput.vue';
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    vendorPo: { type: Object, required: true },
    companies: { type: Array, default: () => [] },
    customerPos: { type: Array, default: () => [] },
    items: { type: Array, default: () => [] },
    vendorQuotations: { type: Array, default: () => [] },
    vendors: { type: Array, default: () => [] }
});

const companiesOptions = computed(() => props.companies.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));
const vendorsOptions = computed(() => props.vendors.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));
const vendorQuotationsOptions = computed(() => props.vendorQuotations.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));
const customerPosOptions = computed(() => props.customerPos.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));
const itemsOptions = computed(() => props.items.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.id) })));

const form = useForm({
    po_date: props.vendorPo.po_date ? String(props.vendorPo.po_date).substring(0, 10) : '',
    company_id: props.vendorPo.company_id ?? '',
    vendor_id: props.vendorPo.vendor_id ?? '',
    vendor_quotation_id: props.vendorPo.vendor_quotation_id ?? '',
    customer_po_id: props.vendorPo.customer_po_id ?? '',
    top_days: props.vendorPo.top_days ?? 0,
    total_amount: props.vendorPo.total_amount ?? 0,
    notes: props.vendorPo.notes ?? '',
    items: props.vendorPo.items?.length ? props.vendorPo.items.map(it => ({ item_id: it.item_id ?? '', quantity: it.quantity ?? '', unit_price: it.unit_price ?? '' })) : [ { item_id: '', quantity: 1, unit_price: 0 } ]
});

const addItem = () => form.items.push({ item_id: '', quantity: 1, unit_price: 0 });
const removeItem = (idx) => { if (form.items.length > 1) form.items.splice(idx, 1); };

const submit = () => form.put(route('vendor-pos.update', props.vendorPo.id));
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-[#1f1e1d]">Edit PO Vendor</h2>
                    <p class="text-xs text-[#6b6a68]">{{ vendorPo.po_number ?? '' }}</p>
                </div>
                <a :href="route('vendor-pos.index')" class="px-3 py-1.5 text-sm rounded-lg border border-[#e5e4df] text-[#6b6a68] hover:bg-white transition">Kembali</a>
            </div>
        </template>

        <form @submit.prevent="submit" class="max-w-5xl mx-auto space-y-6">
            <div class="bg-white rounded-xl border border-[#e5e4df] p-6 space-y-4">
                <h3 class="text-base font-semibold text-[#1f1e1d]">Informasi Utama</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Tanggal PO *</label>
                        <input type="date" v-model="form.po_date" required class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.po_date" class="text-xs text-red-600">{{ form.errors.po_date }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Perusahaan *</label>
                        <SelectInput v-model="form.company_id" :options="companiesOptions" placeholder="Pilih..." />
                        <span v-if="form.errors.company_id" class="text-xs text-red-600">{{ form.errors.company_id }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Vendor *</label>
                        <SelectInput v-model="form.vendor_id" :options="vendorsOptions" placeholder="Pilih..." />
                        <span v-if="form.errors.vendor_id" class="text-xs text-red-600">{{ form.errors.vendor_id }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Quotation Vendor</label>
                        <SelectInput v-model="form.vendor_quotation_id" :options="vendorQuotationsOptions" placeholder="Pilih..." />
                        <span v-if="form.errors.vendor_quotation_id" class="text-xs text-red-600">{{ form.errors.vendor_quotation_id }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">PO Customer</label>
                        <SelectInput v-model="form.customer_po_id" :options="customerPosOptions" placeholder="Pilih..." />
                        <span v-if="form.errors.customer_po_id" class="text-xs text-red-600">{{ form.errors.customer_po_id }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">TOP (Hari) *</label>
                        <input type="number" v-model.number="form.top_days" step="any" class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.top_days" class="text-xs text-red-600">{{ form.errors.top_days }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Total Amount</label>
                        <input type="number" v-model.number="form.total_amount" step="any" class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.total_amount" class="text-xs text-red-600">{{ form.errors.total_amount }}</span>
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
                <a :href="route('vendor-pos.index')" class="px-4 py-2 border border-[#e5e4df] rounded-lg text-sm text-[#6b6a68] hover:bg-white transition">Batal</a>
                <button type="submit" :disabled="form.processing" class="px-5 py-2 bg-[#0F5C4D] text-white rounded-lg text-sm font-medium hover:bg-[#0d4d41] transition disabled:opacity-50">
                    {{ form.processing ? 'Menyimpan...' : 'Perbarui' }}
                </button>
            </div>
        </form>
    </AuthenticatedLayout>
</template>