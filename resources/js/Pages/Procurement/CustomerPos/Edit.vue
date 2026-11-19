<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SelectInput from '@/Components/SelectInput.vue';
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

const props = defineProps({
    customerPo: { type: Object, required: true },
    customers: { type: Array, default: () => [] },
    items: { type: Array, default: () => [] },
    quotations: { type: Array, default: () => [] },
    vessels: { type: Array, default: () => [] }
});

const customersOptions = computed(() => props.customers.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));
const filteredVessels = computed(() => {
    if (!form.customer_id) {
        return props.vessels;
    }
    const list = props.vessels.filter(v => Number(v.customer_id) === Number(form.customer_id));
    if (form.vessel_id && !list.some(v => Number(v.id) === Number(form.vessel_id))) {
        const current = props.vessels.find(v => Number(v.id) === Number(form.vessel_id));
        if (current) {
            return [...list, current];
        }
    }
    return list;
});
const vesselsOptions = computed(() => filteredVessels.value.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));
const quotationsOptions = computed(() => props.quotations.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));
const itemsOptions = computed(() => props.items.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.id) })));

const form = useForm({
    po_number: props.customerPo.po_number ?? '',
    po_date: props.customerPo.po_date ? String(props.customerPo.po_date).substring(0, 10) : '',
    customer_id: props.customerPo.customer_id ?? '',
    vessel_id: props.customerPo.vessel_id ?? '',
    quotation_id: props.customerPo.quotation_id ?? '',
    delivery_due_date: props.customerPo.delivery_due_date ? String(props.customerPo.delivery_due_date).substring(0, 10) : '',
    total_amount: props.customerPo.total_amount ?? 0,
    notes: props.customerPo.notes ?? '',
    items: props.customerPo.items?.length ? props.customerPo.items.map(it => ({ item_id: it.item_id ?? '', quantity: it.quantity ?? '', unit_price: it.unit_price ?? '' })) : [ { item_id: '', quantity: 1, unit_price: 0 } ]
});

watch(() => form.customer_id, (newCustId, oldCustId) => {
    if (!newCustId || newCustId === oldCustId) {
        return;
    }
    const matching = props.vessels.filter(v => Number(v.customer_id) === Number(newCustId));
    if (matching.length === 1) {
        form.vessel_id = matching[0].id;
    } else if (!matching.some(v => Number(v.id) === Number(form.vessel_id))) {
        form.vessel_id = '';
    }
});

const addItem = () => form.items.push({ item_id: '', quantity: 1, unit_price: 0 });
const removeItem = (idx) => { if (form.items.length > 1) form.items.splice(idx, 1); };

const submit = () => form.put(route('customer-pos.update', props.customerPo.id));
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-[#1f1e1d]">Edit PO Customer</h2>
                    <p class="text-xs text-[#6b6a68]">{{ customerPo.po_number ?? '' }}</p>
                </div>
                <a :href="route('customer-pos.index')" class="px-3 py-1.5 text-sm rounded-lg border border-[#e5e4df] text-[#6b6a68] hover:bg-white transition">Kembali</a>
            </div>
        </template>

        <form @submit.prevent="submit" class="max-w-5xl mx-auto space-y-6">
            <div class="bg-white rounded-xl border border-[#e5e4df] p-6 space-y-4">
                <h3 class="text-base font-semibold text-[#1f1e1d]">Informasi Utama</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">No. PO *</label>
                        <input type="text" v-model="form.po_number" required class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.po_number" class="text-xs text-red-600">{{ form.errors.po_number }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Tanggal PO *</label>
                        <input type="date" v-model="form.po_date" required class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.po_date" class="text-xs text-red-600">{{ form.errors.po_date }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Pelanggan *</label>
                        <SelectInput v-model="form.customer_id" :options="customersOptions" placeholder="Pilih..." />
                        <span v-if="form.errors.customer_id" class="text-xs text-red-600">{{ form.errors.customer_id }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Kapal</label>
                        <SelectInput v-model="form.vessel_id" :options="vesselsOptions" placeholder="Pilih..." />
                        <span v-if="form.errors.vessel_id" class="text-xs text-red-600">{{ form.errors.vessel_id }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Quotation</label>
                        <SelectInput v-model="form.quotation_id" :options="quotationsOptions" placeholder="Pilih..." />
                        <span v-if="form.errors.quotation_id" class="text-xs text-red-600">{{ form.errors.quotation_id }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Due Date</label>
                        <input type="date" v-model="form.delivery_due_date"  class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.delivery_due_date" class="text-xs text-red-600">{{ form.errors.delivery_due_date }}</span>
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
                <a :href="route('customer-pos.index')" class="px-4 py-2 border border-[#e5e4df] rounded-lg text-sm text-[#6b6a68] hover:bg-white transition">Batal</a>
                <button type="submit" :disabled="form.processing" class="px-5 py-2 bg-[#0F5C4D] text-white rounded-lg text-sm font-medium hover:bg-[#0d4d41] transition disabled:opacity-50">
                    {{ form.processing ? 'Menyimpan...' : 'Perbarui' }}
                </button>
            </div>
        </form>
    </AuthenticatedLayout>
</template>