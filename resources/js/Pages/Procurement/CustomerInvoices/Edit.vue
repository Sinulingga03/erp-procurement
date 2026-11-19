<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SelectInput from '@/Components/SelectInput.vue';
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    customerInvoice: { type: Object, required: true },
    companies: { type: Array, default: () => [] },
    customers: { type: Array, default: () => [] },
    deliveryOrders: { type: Array, default: () => [] },
    items: { type: Array, default: () => [] }
});

const companiesOptions = computed(() => props.companies.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));
const customersOptions = computed(() => props.customers.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));
const deliveryOrdersOptions = computed(() => props.deliveryOrders.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));
const itemsOptions = computed(() => props.items.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.id) })));

const form = useForm({
    invoice_date: props.customerInvoice.invoice_date ? String(props.customerInvoice.invoice_date).substring(0, 10) : '',
    due_date: props.customerInvoice.due_date ? String(props.customerInvoice.due_date).substring(0, 10) : '',
    company_id: props.customerInvoice.company_id ?? '',
    customer_id: props.customerInvoice.customer_id ?? '',
    delivery_order_id: props.customerInvoice.delivery_order_id ?? '',
    subtotal: props.customerInvoice.subtotal ?? 0,
    tax_rate: props.customerInvoice.tax_rate ?? 0,
    tax_amount: props.customerInvoice.tax_amount ?? 0,
    total_amount: props.customerInvoice.total_amount ?? 0,
    notes: props.customerInvoice.notes ?? '',
    items: props.customerInvoice.items?.length ? props.customerInvoice.items.map(it => ({ item_id: it.item_id ?? '', quantity: it.quantity ?? '', unit_price: it.unit_price ?? '' })) : [ { item_id: '', quantity: 1, unit_price: 0 } ]
});

const addItem = () => form.items.push({ item_id: '', quantity: 1, unit_price: 0 });
const removeItem = (idx) => { if (form.items.length > 1) form.items.splice(idx, 1); };

const submit = () => form.put(route('customer-invoices.update', props.customerInvoice.id));
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-[#1f1e1d]">Edit Invoice Customer</h2>
                    <p class="text-xs text-[#6b6a68]">{{ customerInvoice.invoice_number ?? '' }}</p>
                </div>
                <a :href="route('customer-invoices.index')" class="px-3 py-1.5 text-sm rounded-lg border border-[#e5e4df] text-[#6b6a68] hover:bg-white transition">Kembali</a>
            </div>
        </template>

        <form @submit.prevent="submit" class="max-w-5xl mx-auto space-y-6">
            <div class="bg-white rounded-xl border border-[#e5e4df] p-6 space-y-4">
                <h3 class="text-base font-semibold text-[#1f1e1d]">Informasi Utama</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Tanggal Invoice *</label>
                        <input type="date" v-model="form.invoice_date" required class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.invoice_date" class="text-xs text-red-600">{{ form.errors.invoice_date }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Jatuh Tempo *</label>
                        <input type="date" v-model="form.due_date" required class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.due_date" class="text-xs text-red-600">{{ form.errors.due_date }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Perusahaan *</label>
                        <SelectInput v-model="form.company_id" :options="companiesOptions" placeholder="Pilih..." />
                        <span v-if="form.errors.company_id" class="text-xs text-red-600">{{ form.errors.company_id }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Pelanggan *</label>
                        <SelectInput v-model="form.customer_id" :options="customersOptions" placeholder="Pilih..." />
                        <span v-if="form.errors.customer_id" class="text-xs text-red-600">{{ form.errors.customer_id }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Delivery Order</label>
                        <SelectInput v-model="form.delivery_order_id" :options="deliveryOrdersOptions" placeholder="Pilih..." />
                        <span v-if="form.errors.delivery_order_id" class="text-xs text-red-600">{{ form.errors.delivery_order_id }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Subtotal</label>
                        <input type="number" v-model.number="form.subtotal" step="any" class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.subtotal" class="text-xs text-red-600">{{ form.errors.subtotal }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Pajak (%)</label>
                        <input type="number" v-model.number="form.tax_rate" step="any" class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.tax_rate" class="text-xs text-red-600">{{ form.errors.tax_rate }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Nilai Pajak</label>
                        <input type="number" v-model.number="form.tax_amount" step="any" class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.tax_amount" class="text-xs text-red-600">{{ form.errors.tax_amount }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Total</label>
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
                <a :href="route('customer-invoices.index')" class="px-4 py-2 border border-[#e5e4df] rounded-lg text-sm text-[#6b6a68] hover:bg-white transition">Batal</a>
                <button type="submit" :disabled="form.processing" class="px-5 py-2 bg-[#0F5C4D] text-white rounded-lg text-sm font-medium hover:bg-[#0d4d41] transition disabled:opacity-50">
                    {{ form.processing ? 'Menyimpan...' : 'Perbarui' }}
                </button>
            </div>
        </form>
    </AuthenticatedLayout>
</template>