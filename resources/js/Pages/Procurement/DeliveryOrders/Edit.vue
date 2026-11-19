<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SelectInput from '@/Components/SelectInput.vue';
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

const props = defineProps({
    deliveryOrder: { type: Object, required: true },
    companies: { type: Array, default: () => [] },
    customerPos: { type: Array, default: () => [] },
    customers: { type: Array, default: () => [] },
    items: { type: Array, default: () => [] },
    vessels: { type: Array, default: () => [] }
});

const companiesOptions = computed(() => props.companies.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));
const customersOptions = computed(() => props.customers.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));
const vesselsOptions = computed(() => filteredVessels.value.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));
const customerPosOptions = computed(() => props.customerPos.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));
const itemsOptions = computed(() => props.items.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.id) })));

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

const form = useForm({
    do_date: props.deliveryOrder.do_date ? String(props.deliveryOrder.do_date).substring(0, 10) : '',
    company_id: props.deliveryOrder.company_id ?? '',
    customer_id: props.deliveryOrder.customer_id ?? '',
    vessel_id: props.deliveryOrder.vessel_id ?? '',
    customer_po_id: props.deliveryOrder.customer_po_id ?? '',
    delivery_destination_type: props.deliveryOrder.delivery_destination_type ?? '',
    driver_name: props.deliveryOrder.driver_name ?? '',
    driver_phone: props.deliveryOrder.driver_phone ?? '',
    recipient_name: props.deliveryOrder.recipient_name ?? '',
    notes: props.deliveryOrder.notes ?? '',
    items: props.deliveryOrder.items?.length ? props.deliveryOrder.items.map(it => ({ item_id: it.item_id ?? '', quantity: it.quantity ?? '', notes: it.notes ?? '' })) : [ { item_id: '', quantity: 1, notes: '' } ]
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

    const addItem = () => form.items.push({ item_id: '', quantity: 1, notes: '' });
const removeItem = (idx) => { if (form.items.length > 1) form.items.splice(idx, 1); };

const submit = () => form.put(route('delivery-orders.update', props.deliveryOrder.id));
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-[#1f1e1d]">Edit Delivery Order</h2>
                    <p class="text-xs text-[#6b6a68]">{{ deliveryOrder.do_number ?? '' }}</p>
                </div>
                <a :href="route('delivery-orders.index')" class="px-3 py-1.5 text-sm rounded-lg border border-[#e5e4df] text-[#6b6a68] hover:bg-white transition">Kembali</a>
            </div>
        </template>

        <form @submit.prevent="submit" class="max-w-5xl mx-auto space-y-6">
            <div class="bg-white rounded-xl border border-[#e5e4df] p-6 space-y-4">
                <h3 class="text-base font-semibold text-[#1f1e1d]">Informasi Utama</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Tanggal DO *</label>
                        <input type="date" v-model="form.do_date" required class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.do_date" class="text-xs text-red-600">{{ form.errors.do_date }}</span>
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
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Kapal</label>
                        <SelectInput v-model="form.vessel_id" :options="vesselsOptions" placeholder="Pilih..." />
                        <span v-if="form.errors.vessel_id" class="text-xs text-red-600">{{ form.errors.vessel_id }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">PO Customer</label>
                        <SelectInput v-model="form.customer_po_id" :options="customerPosOptions" placeholder="Pilih..." />
                        <span v-if="form.errors.customer_po_id" class="text-xs text-red-600">{{ form.errors.customer_po_id }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Tujuan (vessel/warehouse/other) *</label>
                        <input type="text" v-model="form.delivery_destination_type" required class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.delivery_destination_type" class="text-xs text-red-600">{{ form.errors.delivery_destination_type }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Nama Driver</label>
                        <input type="text" v-model="form.driver_name"  class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.driver_name" class="text-xs text-red-600">{{ form.errors.driver_name }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">No. HP Driver</label>
                        <input type="text" v-model="form.driver_phone"  class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.driver_phone" class="text-xs text-red-600">{{ form.errors.driver_phone }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Nama Penerima</label>
                        <input type="text" v-model="form.recipient_name"  class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.recipient_name" class="text-xs text-red-600">{{ form.errors.recipient_name }}</span>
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
                        <thead><tr class="border-b border-[#e5e4df] bg-[#faf9f5]"><th class="px-3 py-2 text-left font-medium text-[#6b6a68]">Item</th><th class="px-3 py-2 text-left font-medium text-[#6b6a68]">Qty</th><th class="px-3 py-2 text-left font-medium text-[#6b6a68]">Catatan</th><th class="px-3 py-2 text-center w-12"></th></tr></thead>
                        <tbody class="divide-y divide-[#e5e4df]"><tr v-for="(it, idx) in form.items" :key="idx">
<td class="px-3 py-2">
                                    <SelectInput v-model="it.item_id" :options="itemsOptions" placeholder="Pilih..." />
                                </td><td class="px-3 py-2 text-right">
                                    <input type="number" v-model.number="it.quantity" step="any" class="w-28 px-2 py-1.5 border border-[#e5e4df] rounded text-right text-sm" />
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
                <a :href="route('delivery-orders.index')" class="px-4 py-2 border border-[#e5e4df] rounded-lg text-sm text-[#6b6a68] hover:bg-white transition">Batal</a>
                <button type="submit" :disabled="form.processing" class="px-5 py-2 bg-[#0F5C4D] text-white rounded-lg text-sm font-medium hover:bg-[#0d4d41] transition disabled:opacity-50">
                    {{ form.processing ? 'Menyimpan...' : 'Perbarui' }}
                </button>
            </div>
        </form>
    </AuthenticatedLayout>
</template>